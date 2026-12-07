<?php

namespace Tests\Feature;

use App\Models\DistribusiBhp\Dokumen;
use App\Models\DistribusiBhp\Pengajuan;
use App\Models\Master\Jabatan;
use App\Models\Master\Sekolah;
use App\Models\User;
use App\Services\Master\PenugasanPegawaiService;
use App\Support\DistribusiBhp\SumberDana;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BhpStokOpnameMandiriTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolah;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);
        $this->sekolah = Sekolah::create(['nama_sekolah' => 'SMKN Opname Mandiri', 'kota_kab' => 'Kuningan']);
        $this->operator = User::factory()->create(['sekolah_id' => $this->sekolah->id, 'password_changed_at' => now()]);
        $this->operator->assignRole('operator_sekolah');
        foreach (Jabatan::KODE_PENANDATANGAN as $kode) {
            app(PenugasanPegawaiService::class)->simpan($this->sekolah->id, $this->operator->id, [
                'jabatan' => $kode, 'nama' => 'Pejabat '.$kode, 'mulai_menjabat' => '2026-01-01',
            ]);
        }
    }

    public function test_opname_bos_bopd_dapat_dibuat_tanpa_pengajuan_dan_diunduh(): void
    {
        foreach (['bos', 'bopd'] as $dana) {
            $this->actingAs($this->operator)->post(route("distribusi-bhp.{$dana}.laporan.stok-opname.store"), ['tanggal' => '2026-07-15'])
                ->assertRedirect()->assertSessionHas('success');

            SumberDana::dengan(strtoupper($dana), function () use ($dana): void {
                $dokumen = Dokumen::sole();
                $this->assertNull($dokumen->bhp_pengajuan_id);
                $this->assertSame($this->sekolah->id, $dokumen->sekolah_id);
                $this->assertSame('Pejabat kepala_sekolah', $dokumen->payload['penandatangan']['kepala_sekolah']['nama']);

                $this->actingAs($this->operator)->get(route("distribusi-bhp.{$dana}.laporan.stok-opname.pdf", $dokumen))
                    ->assertOk()->assertHeader('content-type', 'application/pdf');
                $this->actingAs($this->operator)->get(route("distribusi-bhp.{$dana}.laporan.stok-opname", ['tahun' => 2026, 'bulan' => 7]))
                    ->assertOk()->assertInertia(fn ($page) => $page->has('items.data', 1)->where('items.data.0.pengajuan', null));
            });
        }
    }

    public function test_opname_idempotent_per_sekolah_dana_bulan_dan_bisa_dibuat_bulan_berikutnya(): void
    {
        $route = route('distribusi-bhp.bos.laporan.stok-opname.store');
        foreach (['2026-07-15', '2026-07-16', '2026-08-03'] as $tanggal) {
            $this->actingAs($this->operator)->post($route, ['tanggal' => $tanggal])->assertSessionHas('success');
        }
        $this->assertSame(2, Dokumen::sumberDana('BOS')->count());
        $this->assertSame('2026-07-15', Dokumen::whereMonth('tanggal_titimangsa', 7)->sole()->tanggal_titimangsa->toDateString());
    }

    public function test_arsip_dapat_difilter_periode_dan_menolak_periode_tidak_valid(): void
    {
        foreach (['2026-07-15', '2026-08-03'] as $tanggal) {
            $this->actingAs($this->operator)->post(route('distribusi-bhp.bos.laporan.stok-opname.store'), ['tanggal' => $tanggal])->assertSessionHas('success');
        }
        $this->get(route('distribusi-bhp.bos.laporan.stok-opname', ['tahun' => 2026, 'bulan' => 7]))
            ->assertInertia(fn ($page) => $page->where('semuaPeriode', false)->has('items.data', 1)->where('items.data.0.tanggal', '2026-07-15'));
        $this->get(route('distribusi-bhp.bos.laporan.stok-opname'))
            ->assertInertia(fn ($page) => $page->where('semuaPeriode', true)->has('items.data', 2));
        $this->get(route('distribusi-bhp.bos.laporan.stok-opname', ['bulan' => 13]))->assertSessionHasErrors('bulan');
    }

    public function test_sekolah_lain_tidak_dapat_melihat_mencetak_atau_memalsukan_pemilik_opname(): void
    {
        $this->actingAs($this->operator)->post(route('distribusi-bhp.bos.laporan.stok-opname.store'), ['tanggal' => '2026-07-15'])->assertSessionHas('success');
        $dokumen = Dokumen::sumberDana('BOS')->sole();
        $sekolahLain = Sekolah::create(['nama_sekolah' => 'SMKN Lain', 'kota_kab' => 'Kuningan']);
        $operatorLain = User::factory()->create(['sekolah_id' => $sekolahLain->id, 'password_changed_at' => now()]);
        $operatorLain->assignRole('operator_sekolah');

        $this->actingAs($operatorLain)->get(route('distribusi-bhp.bos.laporan.stok-opname', ['sekolah_id' => $this->sekolah->id]))
            ->assertInertia(fn ($page) => $page->has('items.data', 0)->where('sekolahId', $sekolahLain->id));
        $this->get(route('distribusi-bhp.bos.laporan.stok-opname.pdf', $dokumen))->assertForbidden();
        $this->post(route('distribusi-bhp.bos.laporan.stok-opname.store'), ['tanggal' => '2026-08-03', 'sekolah_id' => $this->sekolah->id])
            ->assertSessionHas('error');
        $this->assertSame(1, Dokumen::sumberDana('BOS')->count());

        $this->actingAs($this->operator)->get(route('distribusi-bhp.bopd.laporan.stok-opname.pdf', $dokumen))->assertNotFound();
    }

    public function test_opname_menolak_hari_libur_tanggal_masa_depan_dan_pejabat_tidak_lengkap(): void
    {
        $route = route('distribusi-bhp.bos.laporan.stok-opname.store');
        $this->actingAs($this->operator)->post($route, ['tanggal' => '2026-07-18'])->assertSessionHas('error');
        $this->post($route, ['tanggal' => now()->addYear()->toDateString()])->assertSessionHasErrors('tanggal');
        $this->post($route, ['tanggal' => '2025-07-15'])->assertSessionHas('error');
        $this->assertSame(0, Dokumen::sumberDana('BOS')->count());
    }

    public function test_admin_harus_memilih_sekolah_dan_izin_cetak_diperlukan(): void
    {
        $admin = User::factory()->create(['sekolah_id' => null, 'password_changed_at' => now()]);
        $admin->assignRole('admin_kcd');
        $this->actingAs($admin)->post(route('distribusi-bhp.bos.laporan.stok-opname.store'), ['tanggal' => '2026-07-15'])->assertUnprocessable();
        $this->post(route('distribusi-bhp.bos.laporan.stok-opname.store'), ['tanggal' => '2026-07-15', 'sekolah_id' => $this->sekolah->id])->assertSessionHas('success');

        $this->operator->syncRoles([]);
        $this->operator->givePermissionTo('lihat-distribusi-bhp');
        $this->actingAs($this->operator)->post(route('distribusi-bhp.bos.laporan.stok-opname.store'), ['tanggal' => '2026-08-03'])->assertForbidden();
    }

    public function test_endpoint_pdf_opname_mendukung_dokumen_lama_dan_menolak_jenis_atau_pemilik_tidak_valid(): void
    {
        $pengajuan = Pengajuan::create([
            'sekolah_id' => $this->sekolah->id, 'user_id' => $this->operator->id,
            'sumber_dana' => 'BOS', 'status' => 'approved', 'tanggal' => '2026-07-15',
        ]);
        $lama = $pengajuan->dokumen()->create([
            'jenis' => 'stok_opname', 'nomor' => 'SO-LAMA', 'tanggal_titimangsa' => '2026-07-15',
            'payload' => ['items' => [], 'penandatangan' => app(PenugasanPegawaiService::class)->snapshotPenandatangan($this->sekolah->id, '2026-07-15')],
        ]);
        $this->actingAs($this->operator)->get(route('distribusi-bhp.bos.laporan.stok-opname.pdf', $lama))->assertOk();
        $jenisLain = Dokumen::create(['sekolah_id' => $this->sekolah->id, 'jenis' => 'bap', 'nomor' => 'BAP']);
        $this->get(route('distribusi-bhp.bos.laporan.stok-opname.pdf', $jenisLain))->assertNotFound();
        $tanpaPemilik = Dokumen::create(['jenis' => 'stok_opname', 'nomor' => 'TANPA-PEMILIK']);
        $this->get(route('distribusi-bhp.bos.laporan.stok-opname.pdf', $tanpaPemilik))->assertForbidden();
    }

    public function test_operator_divisi_tanpa_sekolah_tidak_jatuh_ke_arsip_semua_sekolah(): void
    {
        $operatorDivisi = User::factory()->create(['sekolah_id' => null, 'password_changed_at' => now()]);
        $operatorDivisi->assignRole('operator_divisi');
        $this->actingAs($operatorDivisi)->get(route('distribusi-bhp.bos.laporan.stok-opname'))->assertForbidden();
    }
}
