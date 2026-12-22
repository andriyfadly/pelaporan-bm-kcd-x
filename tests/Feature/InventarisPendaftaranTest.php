<?php

namespace Tests\Feature;

use App\Models\Master\KodeBarang;
use App\Models\Master\Sekolah;
use App\Models\PencatatanBm\InventarisRegisterSequence;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\User;
use App\Services\PencatatanBm\PendaftaranInventarisService;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

/**
 * Pendaftaran unit inventaris di luar realisasi (input manual + impor Excel),
 * menyamai alur import_barang.php pada aplikasi acuan.
 */
class InventarisPendaftaranTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolah;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);

        $this->sekolah = activity()->withoutLogging(fn () => Sekolah::create([
            'nama_sekolah' => 'SMA Daftar',
            'kota_kab' => 'Kota Bandung',
            'npsn' => '20246369',
        ]));

        $this->operator = activity()->withoutLogging(fn () => User::create([
            'name' => 'Operator Daftar',
            'username' => 'op_daftar',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $this->sekolah->id,
            'password_changed_at' => now(),
        ]));
        $this->operator->assignRole('operator_sekolah');

        activity()->withoutLogging(fn () => KodeBarang::create([
            'kode_barang' => '1.3.2.10.01.02.002',
            'uraian' => 'Laptop',
            'jenis_aset' => 'Peralatan dan Mesin',
            'satuan' => 'Unit',
        ]));
    }

    public function test_tambah_manual_membuat_satu_unit_per_volume(): void
    {
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.store'), [
                'kode_barang' => '1.3.2.10.01.02.002',
                'bahan' => 'Bahan',
                'satuan' => 'Unit',
                'nama_barang' => 'Laptop Lenovo',
                'merk_tipe' => 'Lenovo',
                'volume' => 3,
                'harga_satuan' => 9000000,
                'asal_perolehan' => 'BOSP',
                'tanggal_perolehan' => '2026-02-10',

                'keadaan_perolehan' => 'B', ])
            ->assertRedirect();

        $units = InventarisUnit::orderBy('nomor_register')->get();

        $this->assertCount(3, $units);
        $this->assertSame(['001', '002', '003'], $units->pluck('nomor_register')->all());
        $this->assertSame($this->sekolah->id, $units[0]->sekolah_id);
        $this->assertNull($units[0]->realisasi_id);
        $this->assertSame('BOSP', $units[0]->asal_perolehan);
        $this->assertSame(2, $units[0]->bulan_perolehan);
        $this->assertSame(2026, $units[0]->tahun_perolehan);
        $this->assertSame('B', $units[0]->kondisi);
    }

    public function test_register_melanjutkan_nomor_yang_sudah_terbit(): void
    {
        InventarisRegisterSequence::create([
            'sekolah_id' => $this->sekolah->id,
            'kode_barang' => '1.3.2.10.01.02.002',
            'tahun' => 2026,
            'next_number' => 5,
        ]);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.store'), [
                'kode_barang' => '1.3.2.10.01.02.002',
                'merk_tipe' => 'Lenovo',
                'bahan' => 'Bahan',
                'satuan' => 'Unit',
                'harga_satuan' => 1000000,
                'nama_barang' => 'Laptop',
                'volume' => 2,
                'tanggal_perolehan' => '2026-02-10',

                'keadaan_perolehan' => 'B', ])
            ->assertRedirect();

        $this->assertSame(
            ['005', '006'],
            InventarisUnit::orderBy('nomor_register')->pluck('nomor_register')->all(),
        );
    }

    public function test_register_diulang_dari_001_untuk_tahun_berbeda(): void
    {
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.store'), [
                'kode_barang' => '1.3.2.10.01.02.002',
                'merk_tipe' => 'Lenovo',
                'bahan' => 'Bahan',
                'satuan' => 'Unit',
                'harga_satuan' => 1000000,
                'nama_barang' => 'Laptop',
                'volume' => 2,
                'tanggal_perolehan' => '2025-05-10',

                'keadaan_perolehan' => 'B', ])
            ->assertRedirect();

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.store'), [
                'kode_barang' => '1.3.2.10.01.02.002',
                'merk_tipe' => 'Lenovo',
                'bahan' => 'Bahan',
                'satuan' => 'Unit',
                'harga_satuan' => 1000000,
                'nama_barang' => 'Laptop',
                'volume' => 2,
                'tanggal_perolehan' => '2026-02-10',

                'keadaan_perolehan' => 'B', ])
            ->assertRedirect();

        $perTahun = InventarisUnit::orderBy('tahun_perolehan')
            ->orderBy('nomor_register')
            ->get()
            ->groupBy('tahun_perolehan')
            ->map(fn ($rows) => $rows->pluck('nomor_register')->all());

        $this->assertSame([2025 => ['001', '002'], 2026 => ['001', '002']], $perTahun->all());
    }

    public function test_tahun_sama_melanjutkan_nomor_tahun_itu_saja(): void
    {
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.store'), [
                'kode_barang' => '1.3.2.10.01.02.002',
                'merk_tipe' => 'Lenovo',
                'bahan' => 'Bahan',
                'satuan' => 'Unit',
                'harga_satuan' => 1000000,
                'nama_barang' => 'Laptop',
                'volume' => 1,
                'tanggal_perolehan' => '2025-05-10',

                'keadaan_perolehan' => 'B', ])
            ->assertRedirect();

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.store'), [
                'kode_barang' => '1.3.2.10.01.02.002',
                'merk_tipe' => 'Lenovo',
                'bahan' => 'Bahan',
                'satuan' => 'Unit',
                'harga_satuan' => 1000000,
                'nama_barang' => 'Laptop',
                'volume' => 1,
                'tanggal_perolehan' => '2025-11-20',

                'keadaan_perolehan' => 'B', ])
            ->assertRedirect();

        $this->assertSame(
            ['001', '002'],
            InventarisUnit::orderBy('nomor_register')->pluck('nomor_register')->all(),
        );
        $this->assertSame(1, InventarisRegisterSequence::where('tahun', 2025)->count());
    }

    public function test_nama_dan_satuan_kosong_memakai_master_kode_barang(): void
    {
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.store'), [
                'kode_barang' => '1.3.2.10.01.02.002',
                'merk_tipe' => 'Lenovo',
                'bahan' => 'Bahan',
                'satuan' => 'Unit',
                'harga_satuan' => 1000000,
                'nama_barang' => 'Laptop',
                'volume' => 1,
                'tanggal_perolehan' => '2026-02-10',

                'keadaan_perolehan' => 'B', ])
            ->assertRedirect();

        $unit = InventarisUnit::firstOrFail();

        $this->assertSame('Laptop', $unit->nama_barang);
        $this->assertSame('Unit', $unit->satuan);
        $this->assertSame('Peralatan dan Mesin', $unit->jenis_aset);
    }

    public function test_kode_di_luar_katalog_tetap_boleh_didaftarkan(): void
    {
        // Aplikasi acuan menerima kode bebas; katalog hanya untuk nilai default.
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.store'), [
                'kode_barang' => '9.9.9.99.99',
                'merk_tipe' => 'Lenovo',
                'bahan' => 'Bahan',
                'satuan' => 'Unit',
                'harga_satuan' => 1000000,
                'nama_barang' => 'Barang Baru',
                'volume' => 1,
                'tanggal_perolehan' => '2026-02-10',

                'keadaan_perolehan' => 'B', ])
            ->assertRedirect();

        $unit = InventarisUnit::firstOrFail();

        $this->assertSame('9.9.9.99.99', $unit->kode_barang);
        $this->assertSame('Barang Baru', $unit->nama_barang);
    }

    public function test_validasi_volume_dan_kode(): void
    {
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.store'), ['volume' => 1])
            ->assertSessionHasErrors('kode_barang');

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.store'), [
                'kode_barang' => '1.3.2.10.01.02.002',
                'merk_tipe' => 'Lenovo',
                'bahan' => 'Bahan',
                'satuan' => 'Unit',
                'harga_satuan' => 1000000,
                'nama_barang' => 'Laptop',
                'volume' => 0,
                'tanggal_perolehan' => '2026-02-10',

                'keadaan_perolehan' => 'B', ])
            ->assertSessionHasErrors('volume');

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.store'), [
                'kode_barang' => '1.3.2.10.01.02.002',
                'merk_tipe' => 'Lenovo',
                'bahan' => 'Bahan',
                'satuan' => 'Unit',
                'harga_satuan' => 1000000,
                'nama_barang' => 'Laptop',
                'volume' => 1,

                'keadaan_perolehan' => 'B', ])
            ->assertSessionHasErrors('tanggal_perolehan');

        $this->assertSame(0, InventarisUnit::count());
    }

    public function test_impor_memakai_urutan_kolom_acuan(): void
    {
        $csv = "Kode Barang,Nama Barang,Merek / Type,Tanggal,Bulan Perolehan,Tahun Perolehan,Satuan,Volume,Harga Satuan\n"
            ."1.3.2.10.01.02.002,Laptop,Lenovo,10,2,2026,Unit,2,9000000\n"
            ."1.3.2.10.01.02.002,Laptop,HP,15,3,2026,Unit,1,8000000\n";

        $file = UploadedFile::fake()->createWithContent('inventaris.csv', $csv);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import'), ['file' => $file])
            ->assertRedirect(route('pencatatan-bm.inventaris.verifikasi'));

        // Tahap unggah tidak menulis apa pun; baris menunggu verifikasi di session.
        $this->assertSame(0, InventarisUnit::count());
        $this->assertCount(2, session('inventaris_import_baris'));
    }

    public function test_header_sebelas_kolom_ditolak(): void
    {
        $csv = "Kode Barang,Sumber Perolehan,Nama Barang,Merek / Type,Bahan,Tanggal,Bulan Perolehan,Tahun Perolehan,Satuan,Volume,Harga Satuan\n"
            ."1.3.2.10.01.02.002,BOSP,Laptop,Lenovo,Logam,10,2,2026,Unit,1,9000000\n";

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import'), [
                'file' => UploadedFile::fake()->createWithContent('lama.csv', $csv),
            ])
            ->assertSessionHas('error', 'Header template tidak sesuai. Unduh template terbaru.');

        $this->assertSame(0, InventarisUnit::count());
        $this->assertNull(session('inventaris_import_baris'));
    }

    public function test_impor_tanpa_kondisi_menyimpan_strip_dan_masuk_agregat_baik(): void
    {
        // Jalur impor tidak menulis rincian kondisi (`simpan_import.php:11-136`);
        // sisa volume tetap menambah kartu "Baik" (`index.php:52-54`).
        $unit = (new PendaftaranInventarisService)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.002',
            'nama_barang' => 'Laptop',
            'tanggal_perolehan' => '2026-02-10',
            'volume' => 1,
            'harga_satuan' => 9000000,
        ], true);

        $this->assertSame(InventarisUnit::KONDISI_BELUM_DISET, $unit[0]->kondisi);

        $this->actingAs($this->operator)
            ->getJson(route('pencatatan-bm.statistik'))
            ->assertOk()
            ->assertJsonPath('ringkasan.kondisi.B', 1)
            ->assertJsonPath('ringkasan.totalUnit', 1);
    }

    public function test_simpan_verifikasi_menulis_kondisi_dan_isian_wajib(): void
    {
        $csv = "Kode Barang,Nama Barang,Merek / Type,Tanggal,Bulan Perolehan,Tahun Perolehan,Satuan,Volume,Harga Satuan\n"
            ."1.3.2.10.01.02.002,Laptop,Lenovo,10,2,2026,Unit,1,9000000\n";

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import'), [
                'file' => UploadedFile::fake()->createWithContent('inventaris.csv', $csv),
            ]);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import.simpan'), [
                'items' => [[
                    'nomor' => 1,
                    'bahan' => 'Logam',
                    'asal_perolehan' => 'BOSP',
                    'kondisi' => 'B',
                ]],
            ])
            // Acuan mendarat di dashboard setelah simpan (`preview_import.php:481`).
            ->assertRedirect(route('pencatatan-bm.dashboard'))
            ->assertSessionHas('success', 'Berhasil! Seluruh 1 data barang sukses disimpan ke database.');

        $unit = InventarisUnit::firstOrFail();
        $this->assertSame('Logam', $unit->bahan);
        $this->assertSame('BOSP', $unit->asal_perolehan);
        // Impor tidak menulis rincian kondisi; pilihan verifikasi masuk ke
        // keadaan perolehan (`data_barang.keadaan_barang`).
        $this->assertSame(InventarisUnit::KONDISI_BELUM_DISET, $unit->kondisi);
        $this->assertSame('B', $unit->keadaan_perolehan);
        $this->assertSame('2026-02-10', $unit->tanggal_perolehan->toDateString());
        $this->assertNull(session('inventaris_import_baris'));
    }

    public function test_simpan_verifikasi_menolak_isian_wajib_kosong(): void
    {
        $csv = "Kode Barang,Nama Barang,Merek / Type,Tanggal,Bulan Perolehan,Tahun Perolehan,Satuan,Volume,Harga Satuan\n"
            ."1.3.2.10.01.02.002,Laptop,Lenovo,10,2,2026,Unit,1,9000000\n";

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import'), [
                'file' => UploadedFile::fake()->createWithContent('inventaris.csv', $csv),
            ]);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import.simpan'), [
                'items' => [['nomor' => 1, 'asal_perolehan' => 'BOSP', 'kondisi' => 'B']],
            ])
            ->assertSessionHasErrors('items.0.bahan');

        $this->assertSame(0, InventarisUnit::count());
    }

    public function test_halaman_verifikasi_menampilkan_pratinjau_register(): void
    {
        $csv = "Kode Barang,Nama Barang,Merek / Type,Tanggal,Bulan Perolehan,Tahun Perolehan,Satuan,Volume,Harga Satuan\n"
            ."1.3.2.10.01.02.002,Laptop,Lenovo,10,2,2026,Unit,3,9000000\n";

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import'), [
                'file' => UploadedFile::fake()->createWithContent('inventaris.csv', $csv),
            ]);

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.inventaris.verifikasi'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('PencatatanBm/Inventaris/Verifikasi')
                ->where('items.0.register', '001-003')
                ->where('items.0.tahun_perolehan', 2026)
                ->where('items.0.nama_barang', 'Laptop')
            );
    }

    public function test_halaman_verifikasi_tanpa_session_dialihkan(): void
    {
        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.inventaris.verifikasi'))
            ->assertRedirect(route('pencatatan-bm.inventaris.index'))
            ->assertSessionHas('error', 'Tidak ada berkas impor untuk diverifikasi.');
    }

    public function test_impor_melewati_baris_tanpa_nama_seperti_acuan(): void
    {
        $csv = "Kode Barang,Nama Barang,Merek / Type,Tanggal,Bulan Perolehan,Tahun Perolehan,Satuan,Volume,Harga Satuan\n"
            ."1.3.2.10.01.02.002,,Lenovo,10,2,2026,Unit,1,0\n"
            ."1.3.2.10.01.02.002,Laptop,,10,2,2026,Unit,1,0\n";

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import'), [
                'file' => UploadedFile::fake()->createWithContent('inventaris.csv', $csv),
            ]);

        $this->assertCount(1, session('inventaris_import_baris'));
        $this->assertSame(0, InventarisUnit::count());
    }

    public function test_impor_gagal_di_tengah_membatalkan_seluruh_berkas(): void
    {
        // Baris pertama valid, baris kedua tanggalnya tidak bisa di-parse:
        // seluruh impor harus batal supaya register tidak terbit percuma.
        $csv = "Kode Barang,Nama Barang,Merek / Type,Tanggal,Bulan Perolehan,Tahun Perolehan,Satuan,Volume,Harga Satuan\n"
            ."1.3.2.10.01.02.002,Laptop,Lenovo,10,2,2026,Unit,1,9000000\n"
            ."1.3.2.10.01.02.002,Kursi,Lokal,bukan-tanggal,2,2026,Unit,1,200000\n";

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import'), [
                'file' => UploadedFile::fake()->createWithContent('gagal.csv', $csv),
            ])
            ->assertSessionHasErrors('baris.3.tanggal_perolehan');

        $this->assertNull(session('inventaris_import_baris'));
        $this->assertSame(0, InventarisUnit::count());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function nilaiImporTidakValid(): array
    {
        // header + satu baris data; kolom H (volume) dan I (harga) diuji.
        return [
            'volume nol' => ['1.3.2.10.01.02.002,Laptop,,10,2,2026,Unit,0,0', 'baris.2.volume'],
            'volume negatif' => ['1.3.2.10.01.02.002,Laptop,,10,2,2026,Unit,-2,0', 'baris.2.volume'],
            'volume teks' => ['1.3.2.10.01.02.002,Laptop,,10,2,2026,Unit,abc,0', 'baris.2.volume'],
            'harga negatif' => ['1.3.2.10.01.02.002,Laptop,,10,2,2026,Unit,1,-100', 'baris.2.harga_satuan'],
            'tanggal mustahil' => ['1.3.2.10.01.02.002,Laptop,,31,2,2026,Unit,1,0', 'baris.2.tanggal_perolehan'],
        ];
    }

    /**
     * @dataProvider nilaiImporTidakValid
     */
    #[DataProvider('nilaiImporTidakValid')]
    public function test_impor_menolak_nilai_tidak_valid(string $baris, string $kunci): void
    {
        $csv = "Kode Barang,Nama Barang,Merek / Type,Tanggal,Bulan Perolehan,Tahun Perolehan,Satuan,Volume,Harga Satuan\n"
            .$baris."\n";

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import'), [
                'file' => UploadedFile::fake()->createWithContent('invalid.csv', $csv),
            ])
            ->assertSessionHasErrors($kunci);

        $this->assertNull(session('inventaris_import_baris'));
        $this->assertSame(0, InventarisUnit::count());
    }

    public function test_impor_berkas_kosong_ditolak(): void
    {
        $csv = "Kode Barang,Nama Barang,Merek / Type,Tanggal,Bulan Perolehan,Tahun Perolehan,Satuan,Volume,Harga Satuan\n";

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import'), [
                'file' => UploadedFile::fake()->createWithContent('kosong.csv', $csv),
            ])
            ->assertSessionHas('error');

        $this->assertSame(0, InventarisUnit::count());
    }

    public function test_template_impor_bisa_diunduh(): void
    {
        $response = $this->actingAs($this->operator)->get(route('pencatatan-bm.inventaris.template'));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->assertDownload('template_import_inventaris.xlsx');

        // Header harus sama dengan urutan yang dibaca parser impor, kalau tidak
        // berkas yang diunduh operator akan masuk ke kolom yang salah.
        $base = $response->baseResponse;

        if (! $base instanceof BinaryFileResponse) {
            $this->fail('Template impor harus dikirim sebagai unduhan berkas.');
        }

        $spreadsheet = IOFactory::load($base->getFile()->getPathname());
        $header = $spreadsheet->getActiveSheet()->rangeToArray('A1:I1')[0];

        $this->assertSame([
            'Kode Barang', 'Nama Barang', 'Merek / Type', 'Tanggal',
            'Bulan Perolehan', 'Tahun Perolehan', 'Satuan', 'Volume', 'Harga Satuan',
        ], $header);
    }

    public function test_sekolah_id_dari_request_diabaikan(): void
    {
        $lain = activity()->withoutLogging(fn () => Sekolah::create([
            'nama_sekolah' => 'SMA Lain Daftar',
            'kota_kab' => 'Kota Bandung',
        ]));

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.store'), [
                'kode_barang' => '1.3.2.10.01.02.002',
                'merk_tipe' => 'Lenovo',
                'bahan' => 'Bahan',
                'satuan' => 'Unit',
                'harga_satuan' => 1000000,
                'nama_barang' => 'Laptop',
                'volume' => 1,
                'tanggal_perolehan' => '2026-02-10',
                'sekolah_id' => $lain->id,

                'keadaan_perolehan' => 'B', ])
            ->assertRedirect();

        $this->assertSame($this->sekolah->id, InventarisUnit::firstOrFail()->sekolah_id);
    }

    public function test_tanpa_izin_kelola_inventaris_ditolak(): void
    {
        $pengguna = activity()->withoutLogging(fn () => User::create([
            'name' => 'Tanpa Izin',
            'username' => 'tanpa_izin_inv',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $this->sekolah->id,
            'password_changed_at' => now(),
        ]));
        $pengguna->assignRole('operator_divisi');

        $this->actingAs($pengguna)
            ->post(route('pencatatan-bm.inventaris.store'), [
                'kode_barang' => '1.3.2.10.01.02.002',
                'merk_tipe' => 'Lenovo',
                'bahan' => 'Bahan',
                'satuan' => 'Unit',
                'harga_satuan' => 1000000,
                'nama_barang' => 'Laptop',
                'volume' => 1,

                'keadaan_perolehan' => 'B', ])
            ->assertForbidden();

        $this->assertSame(0, InventarisUnit::count());
    }

    public function test_halaman_inventaris_menandai_hak_kelola(): void
    {
        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.inventaris.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('canKelola', true));

        $pengguna = activity()->withoutLogging(fn () => User::create([
            'name' => 'Hanya Lihat',
            'username' => 'hanya_lihat_inv',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $this->sekolah->id,
            'password_changed_at' => now(),
        ]));
        $pengguna->assignRole('operator_divisi');

        $this->actingAs($pengguna)
            ->get(route('pencatatan-bm.inventaris.index'))
            ->assertForbidden();
    }

    public function test_cari_kode_barang_hanya_membuang_pola_titik_acuan(): void
    {
        KodeBarang::create([
            'kode_barang' => '1.3.2.10.01',
            'uraian' => 'Komputer Unit Induk',
            'jenis_aset' => 'KOMPUTER',
            'satuan' => 'Unit',
        ]);
        KodeBarang::create([
            'kode_barang' => '1.3.2.10..',
            'uraian' => 'Induk Padding Titik',
            'satuan' => 'Unit',
        ]);
        KodeBarang::create([
            'kode_barang' => '1.3.2.10.01.02.003',
            'uraian' => 'Notebook',
            'satuan' => 'Unit',
        ]);

        // Query kosong mengembalikan array kosong
        $this->actingAs($this->operator)
            ->getJson(route('pencatatan-bm.inventaris.cari-kode-barang', ['q' => '   ']))
            ->assertOk()
            ->assertExactJson([]);

        // Acuan hanya membuang kode berpola titik ganda dan berakhiran titik
        // (`import_barang.php:139-155`): kode induk normal tetap muncul.
        $this->actingAs($this->operator)
            ->getJson(route('pencatatan-bm.inventaris.cari-kode-barang', ['q' => '1.3.2.10']))
            ->assertOk()
            ->assertJsonFragment(['kode_barang' => '1.3.2.10.01.02.003', 'uraian' => 'Notebook', 'satuan' => 'Unit'])
            ->assertJsonFragment(['kode_barang' => '1.3.2.10.01', 'uraian' => 'Komputer Unit Induk', 'jenis_aset' => 'KOMPUTER', 'satuan' => 'Unit'])
            ->assertJsonMissing(['kode_barang' => '1.3.2.10..']);

        // Pencarian berdasarkan nama barang (case-insensitive)
        $this->actingAs($this->operator)
            ->getJson(route('pencatatan-bm.inventaris.cari-kode-barang', ['q' => 'notebook']))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.kode_barang', '1.3.2.10.01.02.003')
            ->assertJsonPath('0.uraian', 'Notebook');
    }

    public function test_urutan_item_impor_mengikuti_kode_dan_tahun(): void
    {
        // Acuan mengurutkan `strtolower(kode)`, lalu tahun (`preview_import.php:49-55`).
        $csv = "Kode Barang,Nama Barang,Merek / Type,Tanggal,Bulan Perolehan,Tahun Perolehan,Satuan,Volume,Harga Satuan\n"
            ."9.9.9.99.99,Zeta,Lenovo,10,2,2026,Unit,1,1000000\n"
            ."1.3.2.10.01.02.002,Alpha Tua,Lenovo,10,2,2027,Unit,1,1000000\n"
            ."1.3.2.10.01.02.002,Alpha Baru,Lenovo,10,2,2026,Unit,1,1000000\n";

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import'), [
                'file' => UploadedFile::fake()->createWithContent('inventaris.csv', $csv),
            ])
            ->assertRedirect(route('pencatatan-bm.inventaris.verifikasi'));

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.inventaris.verifikasi'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('items.0.nama_barang', 'Alpha Baru')
                ->where('items.1.nama_barang', 'Alpha Tua')
                ->where('items.2.nama_barang', 'Zeta'));
    }

    public function test_batal_impor_kembali_ke_dashboard(): void
    {
        // Acuan mendarat di dashboard, bukan daftar inventaris
        // (`preview_import.php:36`).
        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.inventaris.verifikasi.batalkan'))
            ->assertRedirect(route('pencatatan-bm.dashboard'));
    }

    public function test_impor_langsung_menulis_unit_tanpa_verifikasi(): void
    {
        $csv = "Sumber Perolehan,Kode Barang,Nama Barang,Merek / Type,Bahan,Tanggal,Bulan Perolehan,Tahun Perolehan,Satuan,Volume,Harga Satuan\n"
            ."BOSP,1.3.2.10.01.02.002,Laptop,Lenovo,Logam,10,2,2026,Unit,2,9000000\n"
            ."APBN,1.3.2.10.01.02.002,Laptop,HP,Plastik,15,3,2026,Unit,1,8000000\n";

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import-langsung'), [
                'file' => UploadedFile::fake()->createWithContent('langsung.csv', $csv),
            ])
            ->assertRedirect(route('pencatatan-bm.inventaris.index'))
            ->assertSessionHas('success', fn (string $pesan): bool => str_contains($pesan, 'Total 2 barang'));

        $units = InventarisUnit::orderBy('nomor_register')->get();

        $this->assertCount(3, $units);
        $this->assertSame(['001', '002', '003'], $units->pluck('nomor_register')->all());
        $this->assertSame('BOSP', $units[0]->asal_perolehan);
        $this->assertSame('Logam', $units[0]->bahan);
        $this->assertSame(InventarisUnit::KONDISI_BELUM_DISET, $units[0]->kondisi);
        $this->assertSame('-', $units[0]->keadaan_perolehan);
        $this->assertNull(session('inventaris_import_baris'));
    }

    public function test_impor_langsung_menolak_header_sembilan_kolom(): void
    {
        $csv = "Kode Barang,Nama Barang,Merek / Type,Tanggal,Bulan Perolehan,Tahun Perolehan,Satuan,Volume,Harga Satuan\n"
            ."1.3.2.10.01.02.002,Laptop,Lenovo,10,2,2026,Unit,1,9000000\n";

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import-langsung'), [
                'file' => UploadedFile::fake()->createWithContent('salah.csv', $csv),
            ])
            ->assertSessionHas('error', 'Header template impor langsung tidak sesuai. Unduh template terbaru.');

        $this->assertSame(0, InventarisUnit::count());
    }

    public function test_impor_langsung_menolak_baris_tidak_valid(): void
    {
        $csv = "Sumber Perolehan,Kode Barang,Nama Barang,Merek / Type,Bahan,Tanggal,Bulan Perolehan,Tahun Perolehan,Satuan,Volume,Harga Satuan\n"
            ."BOSP,1.3.2.10.01.02.002,Laptop,Lenovo,Logam,10,2,2026,Unit,0,abc\n"
            .str_repeat('A', 151).',1.3.2.10.01.02.002,Laptop,HP,'.str_repeat('B', 101).",15,3,2026,Unit,1,8000000\n";

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.inventaris.import-langsung'), [
                'file' => UploadedFile::fake()->createWithContent('rusak.csv', $csv),
            ])
            ->assertSessionHasErrors([
                'baris.2.volume', 'baris.2.harga_satuan',
                'baris.3.bahan', 'baris.3.asal_perolehan',
            ]);

        $this->assertSame(0, InventarisUnit::count());
    }

    public function test_template_impor_langsung_sebelas_kolom(): void
    {
        $response = $this->actingAs($this->operator)->get(route('pencatatan-bm.inventaris.template-langsung'));

        $response->assertOk();
        $response->assertDownload('template_import_inventaris_langsung.xlsx');

        $base = $response->baseResponse;

        if (! $base instanceof BinaryFileResponse) {
            $this->fail('Template impor langsung harus dikirim sebagai unduhan berkas.');
        }

        $spreadsheet = IOFactory::load($base->getFile()->getPathname());
        $header = $spreadsheet->getActiveSheet()->rangeToArray('A1:K1')[0];

        $this->assertSame([
            'Sumber Perolehan', 'Kode Barang', 'Nama Barang', 'Merek / Type', 'Bahan',
            'Tanggal', 'Bulan Perolehan', 'Tahun Perolehan', 'Satuan', 'Volume', 'Harga Satuan',
        ], $header);
    }
}
