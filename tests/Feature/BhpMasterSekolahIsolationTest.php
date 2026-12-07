<?php

namespace Tests\Feature;

use App\Models\DistribusiBhp\Barang;
use App\Models\DistribusiBhp\KodeRekening;
use App\Models\DistribusiBhp\Penyedia;
use App\Models\DistribusiBhp\Settings;
use App\Models\Master\Sekolah;
use App\Models\User;
use App\Services\DistribusiBhp\NuspService;
use App\Services\DistribusiBhp\SettingsService;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Master BHP adalah milik satu sekolah: barang, kode rekening, penyedia, dan
 * settings tidak boleh dibaca atau diubah sekolah lain, termasuk lewat UUID
 * langsung. Nomor NUSP juga berjalan sendiri-sendiri per sekolah.
 */
class BhpMasterSekolahIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolahA;

    private Sekolah $sekolahB;

    private User $operatorA;

    private User $operatorB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);

        $this->sekolahA = Sekolah::create(['nama_sekolah' => 'SMKN Master A', 'kota_kab' => 'Kota Bandung']);
        $this->sekolahB = Sekolah::create(['nama_sekolah' => 'SMKN Master B', 'kota_kab' => 'Kota Bandung']);

        $this->operatorA = $this->operator($this->sekolahA, 'op.master.a');
        $this->operatorB = $this->operator($this->sekolahB, 'op.master.b');
    }

    private function operator(Sekolah $sekolah, string $username): User
    {
        $user = User::create([
            'name' => ucfirst($username),
            'username' => $username,
            'password' => bcrypt('password'),
            'sekolah_id' => $sekolah->id,
            'password_changed_at' => now(),
        ]);
        $user->assignRole('operator_sekolah');

        return $user;
    }

    private function rekening(Sekolah $sekolah, string $kode = '5.1.02.01.01.0001'): KodeRekening
    {
        return KodeRekening::create([
            'sekolah_id' => $sekolah->id,
            'kode' => $kode,
            'nama' => 'Bahan '.$sekolah->nama_sekolah,
            'kode_barang' => '1.1.7.01.01',
            'uraian_kode_barang' => 'Bahan',
        ]);
    }

    private function barang(Sekolah $sekolah, KodeRekening $rekening, string $nama): Barang
    {
        return Barang::create([
            'sekolah_id' => $sekolah->id,
            'kode_barang' => '1.1.7.01.01.'.substr(md5($nama), 0, 3),
            'nama_barang' => $nama,
            'satuan' => 'Rim',
            'kode_rekening_id' => $rekening->id,
        ]);
    }

    public function test_halaman_master_hanya_menampilkan_data_sekolah_sendiri(): void
    {
        $rekeningA = $this->rekening($this->sekolahA);
        $rekeningB = $this->rekening($this->sekolahB, '5.1.02.01.01.0002');
        $this->barang($this->sekolahA, $rekeningA, 'Kertas A');
        $this->barang($this->sekolahB, $rekeningB, 'Kertas B');
        Penyedia::create(['sekolah_id' => $this->sekolahA->id, 'nama' => 'CV A']);
        Penyedia::create(['sekolah_id' => $this->sekolahB->id, 'nama' => 'CV B']);

        $this->actingAs($this->operatorA)
            ->get(route('distribusi-bhp.bos.barang.index'))
            ->assertInertia(fn ($page) => $page
                ->has('items', 1)
                ->where('items.0.nama_barang', 'Kertas A')
                ->where('sekolahOptions', []));

        $this->actingAs($this->operatorA)
            ->get(route('distribusi-bhp.bos.kode-rekening.index'))
            ->assertInertia(fn ($page) => $page
                ->has('items.data', 1)
                ->where('items.data.0.kode', $rekeningA->kode));

        $this->actingAs($this->operatorA)
            ->get(route('distribusi-bhp.penyedia.index'))
            ->assertInertia(fn ($page) => $page
                ->has('items.data', 1)
                ->where('items.data.0.nama', 'CV A'));
    }

    public function test_operator_tidak_bisa_mengubah_atau_menghapus_master_sekolah_lain(): void
    {
        $rekeningB = $this->rekening($this->sekolahB);
        $barangB = $this->barang($this->sekolahB, $rekeningB, 'Kertas B');
        $penyediaB = Penyedia::create(['sekolah_id' => $this->sekolahB->id, 'nama' => 'CV B']);

        $this->actingAs($this->operatorA)
            ->put(route('distribusi-bhp.bos.barang.update', $barangB), [
                'nama_barang' => 'Diubah A',
                'kode_rekening_id' => $rekeningB->id,
                'sumber_dana' => 'BOS',
            ])
            ->assertNotFound();

        $this->actingAs($this->operatorA)
            ->delete(route('distribusi-bhp.bos.barang.destroy', $barangB))
            ->assertNotFound();

        $this->actingAs($this->operatorA)
            ->put(route('distribusi-bhp.penyedia.update', $penyediaB), ['nama' => 'CV Diubah'])
            ->assertNotFound();

        $this->actingAs($this->operatorA)
            ->delete(route('distribusi-bhp.penyedia.destroy', $penyediaB))
            ->assertNotFound();

        $this->assertSame('Kertas B', $barangB->fresh()->nama_barang);
        $this->assertSame('CV B', $penyediaB->fresh()->nama);
    }

    public function test_kode_rekening_tidak_bisa_dipakai_lintas_sekolah(): void
    {
        $rekeningB = $this->rekening($this->sekolahB);

        $this->actingAs($this->operatorA)
            ->post(route('distribusi-bhp.bos.barang.store'), [
                'nama_barang' => 'Barang Curian',
                'satuan' => 'Rim',
                'kode_rekening_id' => $rekeningB->id,
                'sumber_dana' => 'BOS',
                'harga_satuan' => 50000,
            ])
            ->assertSessionHasErrors('kode_rekening_id');

        $this->assertSame(0, Barang::where('sekolah_id', $this->sekolahA->id)->count());
    }

    public function test_penyedia_dan_rekening_duplikat_diizinkan_di_sekolah_berbeda(): void
    {
        Penyedia::create(['sekolah_id' => $this->sekolahA->id, 'nama' => 'CV Sama']);
        $this->actingAs($this->operatorB)
            ->post(route('distribusi-bhp.penyedia.store'), ['nama' => 'CV Sama'])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, Penyedia::where('nama', 'CV Sama')->count());

        $this->rekening($this->sekolahA, '5.1.02.01.01.0009');

        // Kode rekening dijaga `kelola-master-bhp`; admin memilih sekolah B.
        $admin = User::create([
            'name' => 'Admin KCD',
            'username' => 'admin.rekening.duplikat',
            'password' => bcrypt('password'),
            'password_changed_at' => now(),
        ]);
        $admin->assignRole('admin_kcd');

        $this->actingAs($admin)
            ->post(route('distribusi-bhp.bos.kode-rekening.store'), [
                'kode' => '5.1.02.01.01.0009',
                'nama' => 'Bahan B',
                'sumber_dana' => 'BOS',
                'sekolah_id' => $this->sekolahB->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, KodeRekening::where('kode', '5.1.02.01.01.0009')->count());
    }

    public function test_nusp_dan_settings_dihitung_per_sekolah(): void
    {
        $rekeningA = $this->rekening($this->sekolahA);
        $rekeningB = $this->rekening($this->sekolahB);

        $nusp = app(NuspService::class);
        $this->assertSame('1.1.7.01.01.001', $nusp->generate($rekeningA, $this->sekolahA->id));
        $this->assertSame('1.1.7.01.01.001', $nusp->generate($rekeningB, $this->sekolahB->id));

        $layanan = app(SettingsService::class);
        $formatA = $layanan->get('BOS', $this->sekolahA->id);
        $formatB = $layanan->get('BOS', $this->sekolahB->id);

        $this->assertNotSame($formatA->id, $formatB->id);

        $layanan->update(['format_nomor' => '{urut:3}/A/{tahun}'], 'BOS', $this->sekolahA->id);

        $this->assertSame('{urut:3}/A/{tahun}', $layanan->get('BOS', $this->sekolahA->id)->format_nomor);
        $this->assertNotSame('{urut:3}/A/{tahun}', $layanan->get('BOS', $this->sekolahB->id)->format_nomor);
        $this->assertSame(1, Settings::sumberDana('BOS')->where('sekolah_id', $this->sekolahA->id)->count());
    }

    public function test_batch_assign_menolak_kode_rekening_sekolah_lain(): void
    {
        $rekeningB = $this->rekening($this->sekolahB, '5.1.02.01.01.0031');

        $admin = User::create([
            'name' => 'Admin Assign',
            'username' => 'admin.assign.isolasi',
            'password' => bcrypt('password'),
            'password_changed_at' => now(),
        ]);
        $admin->assignRole('admin_kcd');

        $this->actingAs($admin)
            ->post(route('distribusi-bhp.bos.kode-rekening.batch-assign'), [
                'sumber_dana' => 'BOS',
                'sekolah_id' => $this->sekolahA->id,
                'assignments' => [['id' => $rekeningB->id, 'kode_barang' => '1.1.7.01.02']],
            ])
            ->assertSessionHasErrors('assignments.0.id');

        $this->assertSame('1.1.7.01.01', $rekeningB->fresh()->kode_barang);
    }

    public function test_admin_kcd_memilih_sekolah_dan_hanya_menulis_untuk_sekolah_itu(): void
    {
        $this->rekening($this->sekolahA);
        $this->rekening($this->sekolahB, '5.1.02.01.01.0002');

        $admin = User::create([
            'name' => 'Admin KCD',
            'username' => 'admin.master.isolasi',
            'password' => bcrypt('password'),
            'password_changed_at' => now(),
        ]);
        $admin->assignRole('admin_kcd');

        $this->actingAs($admin)
            ->get(route('distribusi-bhp.bos.kode-rekening.index', ['sekolah_id' => $this->sekolahB->id]))
            ->assertInertia(fn ($page) => $page
                ->has('items.data', 1)
                ->where('items.data.0.kode', '5.1.02.01.01.0002')
                ->has('sekolahOptions', 2));

        // Tanpa konteks sekolah admin tidak boleh menulis master.
        $this->actingAs($admin)
            ->post(route('distribusi-bhp.penyedia.store'), ['nama' => 'CV Tanpa Sekolah'])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->post(route('distribusi-bhp.penyedia.store'), [
                'nama' => 'CV Sekolah B',
                'sekolah_id' => $this->sekolahB->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Penyedia::where('sekolah_id', $this->sekolahB->id)->count());
        $this->assertSame(0, Penyedia::where('sekolah_id', $this->sekolahA->id)->count());
    }
}
