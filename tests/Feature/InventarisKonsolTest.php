<?php

namespace Tests\Feature;

use App\Models\Master\KodeBarang;
use App\Models\Master\Pegawai;
use App\Models\Master\Ruang;
use App\Models\Master\Sekolah;
use App\Models\PencatatanBm\InventarisRegisterSequence;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\PencatatanBm\Mutasi;
use App\Models\User;
use App\Services\PencatatanBm\PendaftaranInventarisService;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Konsol inventaris: edit, hapus, hapus semua, dan pratinjau nomor register.
 */
class InventarisKonsolTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolah;

    private Sekolah $sekolahLain;

    private User $operator;

    private InventarisUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);

        $this->sekolah = activity()->withoutLogging(fn () => Sekolah::create([
            'nama_sekolah' => 'SMA Konsol',
            'kota_kab' => 'Kota Bandung',
        ]));

        $this->sekolahLain = activity()->withoutLogging(fn () => Sekolah::create([
            'nama_sekolah' => 'SMA Konsol Lain',
            'kota_kab' => 'Kota Bogor',
        ]));

        $this->operator = activity()->withoutLogging(fn () => User::create([
            'name' => 'Operator Konsol',
            'username' => 'op_konsol',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $this->sekolah->id,
            'password_changed_at' => now(),
        ]));
        $this->operator->assignRole('operator_sekolah');

        $this->unit = app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.002',
            'nama_barang' => 'Laptop',
            'merk_tipe' => 'Lenovo',
            'volume' => 1,
            'harga_satuan' => 9000000,
            'tanggal_perolehan' => '2026-03-10',
        ])[0];
    }

    private function payload(array $ganti = []): array
    {
        return array_merge([
            'kode_barang' => '1.3.2.10.01.02.002',
            'nama_barang' => 'Laptop',
            'merk_tipe' => 'Lenovo',
            'bahan' => 'Logam',
            'satuan' => 'Unit',
            'harga_satuan' => 9500000,
            'nilai_perolehan_unit' => 9500000,
            'asal_perolehan' => 'BOSP',
            'tanggal_perolehan' => '2026-03-10',
            'kondisi' => 'B',
        ], $ganti);
    }

    public function test_edit_mengubah_atribut_tanpa_menggeser_register(): void
    {
        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.update', $this->unit), $this->payload())
            ->assertRedirect()
            ->assertSessionHas('success');

        $unit = $this->unit->fresh();

        $this->assertSame('Lenovo', $unit->merk_tipe);
        $this->assertSame('Logam', $unit->bahan);
        $this->assertSame('001', $unit->nomor_register);
        $this->assertSame('9500000.00', $unit->harga_satuan);
    }

    public function test_edit_kode_barang_menyelaraskan_jenis_aset_dari_katalog(): void
    {
        activity()->withoutLogging(fn () => KodeBarang::create([
            'kode_barang' => '1.3.2.10.01.02.002',
            'uraian' => 'Laptop',
            'jenis_aset' => 'PERSONAL KOMPUTER',
            'satuan' => 'Unit',
        ]));
        activity()->withoutLogging(fn () => KodeBarang::create([
            'kode_barang' => '1.3.2.10.01.02.003',
            'uraian' => 'Proyektor',
            'jenis_aset' => 'ALAT LABORATORIUM',
            'satuan' => 'Unit',
        ]));

        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.update', $this->unit), $this->payload([
                'kode_barang' => '1.3.2.10.01.02.003',
                'nama_barang' => 'Proyektor',
            ]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('ALAT LABORATORIUM', $this->unit->fresh()->jenis_aset);
    }

    /**
     * Unit hasil impor/sinkronisasi lama bisa tersimpan tanpa `jenis_aset`.
     * Menyimpan edit tanpa mengganti kode tetap harus mengisi kolom itu dari
     * katalog, supaya form edit dan dokumen cetak tidak menampilkan kosong.
     */
    public function test_edit_mengisi_jenis_aset_kosong_dari_katalog(): void
    {
        activity()->withoutLogging(fn () => KodeBarang::create([
            'kode_barang' => '1.3.2.10.01.02.002',
            'uraian' => 'Lap Top',
            'jenis_aset' => 'PERSONAL KOMPUTER',
            'satuan' => 'Unit',
        ]));
        activity()->withoutLogging(fn () => $this->unit->update(['jenis_aset' => null]));

        $this->assertNull($this->unit->fresh()->jenis_aset);

        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.update', $this->unit), $this->payload([
                'kode_barang' => '1.3.2.10.01.02.002',
                'nama_barang' => 'Lap Top',
            ]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('PERSONAL KOMPUTER', $this->unit->fresh()->jenis_aset);
    }

    public function test_edit_menolak_register_bentrok_saat_kode_diubah(): void
    {
        app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.003',
            'nama_barang' => 'Proyektor',
            'volume' => 1,
            'tanggal_perolehan' => '2026-03-10',
        ]);

        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.update', $this->unit), $this->payload(['kode_barang' => '1.3.2.10.01.02.003']))
            ->assertSessionHasErrors('kode_barang');

        $this->assertSame('1.3.2.10.01.02.002', $this->unit->fresh()->kode_barang);
    }

    public function test_hapus_menandai_unit_dan_mengeluarkannya_dari_daftar(): void
    {
        $this->actingAs($this->operator)
            ->delete(route('pencatatan-bm.inventaris.destroy', $this->unit))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(InventarisUnit::STATUS_DIHAPUS_MANUAL, $this->unit->fresh()->status);

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.inventaris.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('units', 0));
    }

    public function test_kondisi_per_baris_mengubah_semua_unit_dan_mencatat_koreksi(): void
    {
        $kedua = app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.002',
            'nama_barang' => 'Laptop',
            'merk_tipe' => 'Lenovo',
            'volume' => 1,
            'harga_satuan' => 9000000,
            'tanggal_perolehan' => '2026-03-10',
        ])[0];

        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.kondisi', $this->unit), [
                'items' => [
                    ['id' => $this->unit->id, 'kondisi' => 'RR'],
                    ['id' => $kedua->id, 'kondisi' => 'RB'],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('RR', $this->unit->fresh()->kondisi);
        $this->assertSame('RB', $kedua->fresh()->kondisi);
        $this->assertSame(2, Mutasi::where('jenis', 'koreksi')->count());
    }

    public function test_kondisi_per_baris_menolak_unit_sekolah_lain(): void
    {
        $lain = app(PendaftaranInventarisService::class)->daftarkan($this->sekolahLain->id, [
            'kode_barang' => '1.3.2.10.01.02.002',
            'nama_barang' => 'Laptop',
            'volume' => 1,
            'harga_satuan' => 9000000,
            'tanggal_perolehan' => '2026-03-10',
        ])[0];

        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.kondisi', $this->unit), [
                'items' => [
                    ['id' => $this->unit->id, 'kondisi' => 'RR'],
                    ['id' => $lain->id, 'kondisi' => 'RR'],
                ],
            ])
            ->assertNotFound();

        $this->assertSame('B', $this->unit->fresh()->kondisi);
    }

    public function test_edit_menambah_volume_membuat_unit_baru(): void
    {
        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.update', $this->unit), $this->payload([
                'volume' => 3,
                'unit_ids' => [$this->unit->id],
            ]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $unit = InventarisUnit::query()
            ->where('sekolah_id', $this->sekolah->id)
            ->whereIn('status', [InventarisUnit::STATUS_AKTIF])
            ->orderBy('nomor_register')
            ->get();

        $this->assertCount(3, $unit);
        $this->assertSame(['001', '002', '003'], $unit->pluck('nomor_register')->all());
        $this->assertSame(['Lenovo'], $unit->pluck('merk_tipe')->unique()->values()->all());
    }

    public function test_edit_mengurangi_volume_menandai_unit_terakhir_dihapus(): void
    {
        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.update', $this->unit), $this->payload([
                'volume' => 2,
                'unit_ids' => [$this->unit->id],
            ]))
            ->assertRedirect();

        $unit = InventarisUnit::query()
            ->where('sekolah_id', $this->sekolah->id)
            ->orderBy('nomor_register')
            ->get();

        $this->assertSame(['001', '002'], $unit->pluck('nomor_register')->all());

        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.update', $this->unit), $this->payload([
                'volume' => 1,
                'unit_ids' => $unit->pluck('id')->all(),
            ]))
            ->assertRedirect();

        $this->assertSame(
            InventarisUnit::STATUS_DIHAPUS_MANUAL,
            InventarisUnit::where('nomor_register', '002')->firstOrFail()->status,
        );
    }

    public function test_pratinjau_register_tidak_menaikkan_sequence(): void
    {
        // Acuan menyisipkan baris baru SEBELUM baris pertama yang tanggalnya
        // >= tanggal baru (`import_barang.php:197-205`), jadi tanggal sama
        // menghasilkan nomor 001 dan tanggal lebih baru menghasilkan 002.
        $this->actingAs($this->operator)
            ->getJson(route('pencatatan-bm.inventaris.register-berikutnya', [
                'kode_barang' => '1.3.2.10.01.02.002',
                'tahun' => 2026,
                'tanggal_perolehan' => '2026-03-10',
            ]))
            ->assertOk()
            ->assertJson(['register' => '001']);

        $response = $this->actingAs($this->operator)
            ->getJson(route('pencatatan-bm.inventaris.register-berikutnya', [
                'kode_barang' => '1.3.2.10.01.02.002',
                'tahun' => 2026,
                'tanggal_perolehan' => '2026-04-01',
            ]))
            ->assertOk();

        $this->assertSame('002', $response->json('register'));
        $this->assertSame(
            2,
            (int) InventarisRegisterSequence::query()
                ->where('sekolah_id', $this->sekolah->id)
                ->where('kode_barang', '1.3.2.10.01.02.002')
                ->where('tahun', 2026)
                ->value('next_number'),
        );
    }

    public function test_pratinjau_register_kode_baru_mulai_dari_001(): void
    {
        $this->actingAs($this->operator)
            ->getJson(route('pencatatan-bm.inventaris.register-berikutnya', [
                'kode_barang' => '1.3.2.10.01.02.999',
                'tahun' => 2026,
            ]))
            ->assertOk()
            ->assertJson(['register' => '001']);

        $this->assertSame(0, InventarisRegisterSequence::query()
            ->where('kode_barang', '1.3.2.10.01.02.999')
            ->count());
    }

    public function test_kondisi_hanya_tidak_mengosongkan_penempatan(): void
    {
        $ruang = activity()->withoutLogging(fn () => Ruang::create([
            'sekolah_id' => $this->sekolah->id, 'nama_ruang' => 'Ruang Guru',
        ]));
        $pegawai = activity()->withoutLogging(fn () => Pegawai::create([
            'sekolah_id' => $this->sekolah->id, 'nama_lengkap' => 'Budi',
        ]));

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => [$this->unit->id],
                    'ruang_id' => $ruang->id,
                    'pegawai_id' => $pegawai->id,
                    'tanggal' => '2026-03-11',
                ]],
            ])
            ->assertRedirect();

        // Modal edit kondisi hanya mengirim `id`+`kondisi`; penempatan harus tetap.
        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.kondisi', $this->unit), [
                'items' => [['id' => $this->unit->id, 'kondisi' => 'RR']],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $unit = $this->unit->fresh();
        $this->assertSame('RR', $unit->kondisi);
        $this->assertSame($ruang->id, $unit->ruang_id);
        $this->assertSame($pegawai->id, $unit->pegawai_id);
    }

    public function test_dua_pembelian_identik_tetap_dua_baris(): void
    {
        $kedua = app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.002',
            'nama_barang' => 'Laptop',
            'merk_tipe' => 'Lenovo',
            'bahan' => 'Logam',
            'satuan' => 'Unit',
            'volume' => 1,
            'harga_satuan' => 9000000,
            'tanggal_perolehan' => '2026-03-10',
        ])[0];

        $this->assertNotSame($this->unit->pembelian_id, $kedua->pembelian_id);

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.inventaris.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('units', 2));
    }

    public function test_batas_items_kondisi_lima_ratus_diterima(): void
    {
        // Acuan tidak membatasi jumlah unit per suntingan; batas lama 200
        // menolak modal edit seluruh baris yang lebih besar.
        $banyak = app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.003',
            'nama_barang' => 'Kursi',
            'merk_tipe' => 'Chitose',
            'bahan' => 'Kayu',
            'satuan' => 'Unit',
            'volume' => 201,
            'harga_satuan' => 500000,
            'tanggal_perolehan' => '2026-03-10',
        ]);

        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.kondisi', $banyak[0]), [
                'items' => collect($banyak)
                    ->map(fn ($unit): array => ['id' => $unit->id, 'kondisi' => 'RR'])
                    ->all(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(201, InventarisUnit::where('kondisi', 'RR')->count());
    }
}
