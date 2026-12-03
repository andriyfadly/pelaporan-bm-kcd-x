<?php

namespace Tests\Feature;

use App\Models\Master\Pegawai;
use App\Models\Master\Ruang;
use App\Models\Master\Sekolah;
use App\Models\PelaporanBm\KunciLaporan;
use App\Models\PelaporanBm\Realisasi;
use App\Models\PencatatanBm\Dokumen;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\PencatatanBm\Mutasi;
use App\Models\User;
use App\Services\PencatatanBm\PendaftaranInventarisService;
use App\Services\PencatatanBm\SinkronisasiInventarisService;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Halaman indeks mutasi/pengembalian/dokumen dan cabang penolakan yang belum
 * tersentuh test alur utama.
 */
class InventarisHalamanTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolah;

    private User $operator;

    private InventarisUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);

        $this->sekolah = activity()->withoutLogging(fn () => Sekolah::create([
            'nama_sekolah' => 'SMA Halaman',
            'kota_kab' => 'Kota Bandung',
            'npsn' => '20246369',
            'kode_bast' => 'AR.03.05-CADISDIK.WIL-X',
            'kode_fakta' => 'AR.03.05-CADISDIK.WIL-X',
        ]));

        $this->operator = activity()->withoutLogging(fn () => User::create([
            'name' => 'Operator Halaman',
            'username' => 'op_halaman',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $this->sekolah->id,
            'password_changed_at' => now(),
        ]));
        $this->operator->assignRole('operator_sekolah');

        KunciLaporan::create([
            'sekolah_id' => $this->sekolah->id,
            'bulan' => 3,
            'tahun' => 2026,
            'status_kirim' => 'disetujui',
        ]);

        $realisasi = activity()->withoutLogging(fn () => Realisasi::create([
            'sekolah_id' => $this->sekolah->id,
            'bulan_realisasi' => 3,
            'tahun' => 2026,
            'kode_barang' => '5.2.02.01.004',
            'nama_barang' => 'Laptop',
            'volume' => 1,
            'harga_satuan' => 9000000,
            'nilai_perolehan' => 9000000,
        ]));

        app(SinkronisasiInventarisService::class)->syncRealisasi($realisasi);
        $this->unit = InventarisUnit::firstOrFail();
    }

    public function test_data_barang_inventaris_mengelompokkan_quantity_lebih_dari_satu_sebagai_rentang(): void
    {
        app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.009',
            'nama_barang' => 'Kursi Siswa',
            'merk_tipe' => 'Chitose',
            'volume' => 4,
            'tanggal_perolehan' => '2026-04-01',
        ]);

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.inventaris.index', ['search' => 'Kursi Siswa']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('units', 1)
                ->where('units.0.nomor_register', '001-004')
                ->where('units.0.volume', 4));
    }

    public function test_pencarian_kode_dan_kondisi_campuran_mencakup_unit_impor_yang_belum_diset(): void
    {
        $units = app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.010',
            'nama_barang' => 'Kursi Praktik',
            'volume' => 3,
            'tanggal_perolehan' => '2026-04-01',
        ], true);
        $units[1]->update(['kondisi' => 'RR']);
        $units[2]->update(['kondisi' => 'RB']);

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.inventaris.index', ['search' => '1.3.2.10.01.02.010']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('units', 1)
                ->where('units.0.nama_barang', 'Kursi Praktik')
                ->where('units.0.volume', 3)
                ->where('units.0.kondisi_counts', ['B' => 1, 'RR' => 1, 'RB' => 1]));
    }

    public function test_detail_inventaris_dan_ubah_kondisi_penempatan_mencakup_semua_unit_dalam_rentang(): void
    {
        $ruangA = activity()->withoutLogging(fn () => Ruang::create(['sekolah_id' => $this->sekolah->id, 'nama_ruang' => 'Lab A']));
        $ruangB = activity()->withoutLogging(fn () => Ruang::create(['sekolah_id' => $this->sekolah->id, 'nama_ruang' => 'Lab B']));
        $pegawai = activity()->withoutLogging(fn () => Pegawai::create(['sekolah_id' => $this->sekolah->id, 'nama_lengkap' => 'Siti']));

        $units = app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.011',
            'nama_barang' => 'Proyektor',
            'merk_tipe' => 'Epson',
            'volume' => 3,
            'tanggal_perolehan' => '2026-04-02',
        ]);

        // Salurkan unit ke-1 dan ke-2 ke Lab A; unit ke-3 tetap belum disalurkan.
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => [$units[0]->id, $units[1]->id],
                    'ruang_id' => $ruangA->id,
                    'pegawai_id' => $pegawai->id,
                    'tanggal' => '2026-04-03',
                ]],
            ])
            ->assertRedirect();

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.inventaris.show', $units[0]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('rentangRegister', '001-003')
                ->has('unitRentang', 3));

        // Ubah kondisi & penempatan semua detail item sekaligus.
        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.kondisi', $units[0]), [
                'items' => [
                    [
                        'id' => $units[0]->id,
                        'kondisi' => 'RR',
                        'ruang_id' => $ruangB->id,
                        'pegawai_id' => $pegawai->id,
                        'keterangan' => 'Pindah Lab B',
                    ],
                    [
                        'id' => $units[1]->id,
                        'kondisi' => 'RB',
                        'ruang_id' => $ruangB->id,
                        'pegawai_id' => null,
                        'keterangan' => 'Lampu mati',
                    ],
                    [
                        'id' => $units[2]->id,
                        'kondisi' => 'RR',
                        'ruang_id' => $ruangB->id,
                        'pegawai_id' => $pegawai->id,
                        'keterangan' => 'Koreksi gudang',
                    ],
                ],
            ])
            ->assertRedirect();

        $units[0]->refresh();
        $units[1]->refresh();
        $units[2]->refresh();

        $this->assertSame('RR', $units[0]->kondisi);
        $this->assertSame($ruangB->id, $units[0]->ruang_id);
        $this->assertSame($pegawai->id, $units[0]->pegawai_id);

        $this->assertSame('RB', $units[1]->kondisi);
        $this->assertSame($ruangB->id, $units[1]->ruang_id);

        $this->assertSame('RR', $units[2]->kondisi);
        // Penempatan kedua field ikut tersimpan: acuan tidak punya aturan
        // "belum disalurkan berarti kosong" pada suntingan kondisi.
        $this->assertSame($ruangB->id, $units[2]->ruang_id);
        $this->assertSame($pegawai->id, $units[2]->pegawai_id);
    }

    public function test_halaman_mutasi_menampilkan_riwayat_dan_pilihan(): void
    {
        $ruang = activity()->withoutLogging(fn () => Ruang::create(['sekolah_id' => $this->sekolah->id, 'nama_ruang' => 'Ruang Guru']));
        $pegawai = activity()->withoutLogging(fn () => Pegawai::create(['sekolah_id' => $this->sekolah->id, 'nama_lengkap' => 'Budi']));

        // Mutasi hanya untuk unit yang sudah disalurkan.
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => [$this->unit->id],
                    'ruang_id' => $ruang->id,
                    'pegawai_id' => $pegawai->id,
                    'tanggal' => '2026-03-10',
                ]],
            ])
            ->assertRedirect();

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.mutasi.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('riwayat.data', 1)
                ->has('units', 1)
                ->has('ruangList', 1)
                ->has('pegawaiList', 1));
    }

    public function test_mutasi_tanpa_perubahan_apa_pun_ditolak(): void
    {
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => [$this->unit->id],
                    'tanggal' => '2026-03-10',
                ]],
            ])
            ->assertSessionHasErrors('baris.0.ruang_id');

        $this->assertSame(0, Mutasi::count());
    }

    public function test_halaman_pengembalian_menampilkan_unit_ditempatkan(): void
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
                    'tanggal' => '2026-03-10',
                ]],
            ])
            ->assertRedirect();

        // Daftar pengembalian hanya memuat unit yang BAST-nya sudah terbit.
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.dokumen.bast-baris'), ['unit_ids' => [$this->unit->id], 'tanggal' => '2026-03-12'])
            ->assertRedirect();

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.pengembalian.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('baris', 1)->has('riwayat', 0));
    }

    public function test_halaman_dokumen_menyediakan_ruang_untuk_cetak_kir(): void
    {
        // Acuan hanya menawarkan ruangan yang berisi aset
        // (`kartu_inventaris_ruangan.php:261-268`).
        $ruang = activity()->withoutLogging(fn () => Ruang::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_ruang' => 'Ruang Cetak',
        ]));

        app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.002',
            'nama_barang' => 'Laptop',
            'merk_tipe' => 'Lenovo',
            'bahan' => 'Plastik',
            'satuan' => 'Unit',
            'volume' => 1,
            'tanggal_perolehan' => '2026-03-10',
            'keadaan_perolehan' => 'B',
        ])[0]->update(['ruang_id' => $ruang->id]);

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.dokumen.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('ruangList', 1)
                ->has('ruangList.0', fn ($item) => $item->hasAll(['id', 'nama_ruang'])->etc()));
    }

    public function test_surat_pengembalian_pegawai_wajib_bernomor(): void
    {
        $pegawai = activity()->withoutLogging(fn () => Pegawai::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_lengkap' => 'Budi Santoso',
        ]));

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.dokumen.surat-pengembalian-pegawai', $pegawai), ['tanggal' => '2026-05-02'])
            ->assertSessionHasErrors('nomor');

        $this->assertSame(0, Dokumen::count());
    }

    public function test_sinkronisasi_store_menolak_sekolah_tidak_ada(): void
    {
        $super = activity()->withoutLogging(fn () => User::create([
            'name' => 'Super Halaman',
            'username' => 'super_halaman',
            'password' => bcrypt('Password123!'),
            'password_changed_at' => now(),
        ]));
        $super->assignRole('super_admin');

        $this->actingAs($super)
            ->post(route('pencatatan-bm.sinkronisasi.store'), [
                'sekolah_id' => (string) Str::uuid(),
                'bulan' => 3,
                'tahun' => 2026,
            ])
            ->assertSessionHasErrors('sekolah_id');
    }

    public function test_halaman_sinkronisasi_tanpa_sekolah_menampilkan_pilihan_sekolah(): void
    {
        $super = activity()->withoutLogging(fn () => User::create([
            'name' => 'Super Pilihan',
            'username' => 'super_pilihan',
            'password' => bcrypt('Password123!'),
            'password_changed_at' => now(),
        ]));
        $super->assignRole('super_admin');

        $this->actingAs($super)
            ->get(route('pencatatan-bm.sinkronisasi.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('sekolahList', 1));
    }
}
