<?php

namespace Tests\Feature;

use App\Models\Master\KodeBarang;
use App\Models\Master\Pegawai;
use App\Models\Master\Ruang;
use App\Models\Master\Sekolah;
use App\Models\PencatatanBm\Dokumen;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\User;
use App\Services\Master\PenugasanPegawaiService;
use App\Services\PencatatanBm\PendaftaranInventarisService;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Support\PdfText;
use Tests\TestCase;

/**
 * Golden render sepuluh PDF Pencatatan BM: teks hasil render, jumlah halaman,
 * dan ukuran kertas dibandingkan dengan `tests/fixtures/pencatatan-bm/pdf-golden.json`.
 *
 * Regenerasi fixture hanya saat kontrak cetak memang berubah:
 * `PDF_GOLDEN_WRITE=1 php artisan test --filter=InventarisPdfGoldenTest`.
 */
class InventarisPdfGoldenTest extends TestCase
{
    use RefreshDatabase;

    private const GOLDEN = 'tests/fixtures/pencatatan-bm/pdf-golden.json';

    /** @var array<string, array{0: float, 1: float}> */
    private const KERTAS = [
        'kir' => [935.43, 609.45],
        'sensus' => [935.43, 609.45],
        'buku_inventaris' => [935.43, 609.45],
        'rekap_penyaluran' => [935.43, 609.45],
        // Blade memakai `@page 215mm 330mm` (partials/gaya), sama seperti peta cetak.
        'kartu_barang' => [609.45, 935.43],
        'bast' => [609.45, 935.43],
        'fakta_integritas' => [609.45, 935.43],
        'pengembalian' => [609.45, 935.43],
        'surat_pengembalian' => [609.45, 935.43],
        'label' => [609.45, 935.43],
    ];

    /** @var array<string, array<int, string>> */
    private const WAJIB = [
        'kir' => ['KARTU INVENTARIS RUANGAN (KIR)', 'Jenis Barang / Nama Barang', 'Keadaan Barang', 'Mengetahui,'],
        'sensus' => ['SENSUS BARANG MILIK DAERAH PERALATAN DAN MESIN', 'NAMA PEGAWAI', 'NO. REGISTER', 'BARANG / ASET', 'LOKASI', 'VOL/SATUAN'],
        'buku_inventaris' => ['BUKU INVENTARIS', 'PERALATAN DAN MESIN', 'KAB/KOTA', 'NO. KODE LOKASI', 'PROVINSI : JAWA BARAT'],
        'bast' => ['Berita Acara', 'Nama', 'NIP', 'Pangkat/Gol.'],
        'fakta_integritas' => ['Pakta Integritas', 'Nama', 'NIP', 'Sub. Bidang'],
        'pengembalian' => ['Berita Acara Pengembalian', 'Nama', 'NIP'],
        'surat_pengembalian' => ['Nomor', 'Sifat', 'Perihal : Permohonan Pengembalian'],
        'label' => ['11.01.32.', '1.3.2.10.01.02.002', 'Laptop'],
        'rekap_penyaluran' => ['REKAP PENYALURAN BELANJA MODAL', 'NAMA BARANG', 'KODE BARANG', 'PENGADAAN', 'PENYALURAN', 'NAMA PENERIMA'],
        'kartu_barang' => ['KODE BARANG :', 'REGISTER :', 'Nama Barang', 'Laptop'],
    ];

    private Sekolah $sekolah;

    private User $operator;

    private Ruang $ruang;

    private Pegawai $pegawai;

    /** @var array<int, InventarisUnit> */
    private array $units = [];

    private Dokumen $dokumenBast;

    private Dokumen $dokumenFakta;

    private Dokumen $dokumenPengembalian;

    private Dokumen $dokumenSurat;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-20 09:00:00');
        $this->seed(PeranDanHakAksesSeeder::class);

        $this->sekolah = activity()->withoutLogging(fn (): Sekolah => Sekolah::create([
            'nama_sekolah' => 'SMAN 1 Cirebon',
            'kota_kab' => 'Kota Cirebon',
            'npsn' => '20246369',
            'alamat' => 'Jl. Siliwangi No. 1',
            'telepon' => '0231123456',
            'email' => 'sman1@example.test',
            'kode_pos' => '45123',
            'kode_bast' => 'BAST/2026',
            'kode_pengembalian' => 'PGB/2026',
            'kode_fakta' => 'PAKTA/2026',
        ]));

        $this->operator = activity()->withoutLogging(fn (): User => User::create([
            'name' => 'Operator Cetak',
            'username' => 'op_golden',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $this->sekolah->id,
            'password_changed_at' => now(),
        ]));
        $this->operator->assignRole('operator_sekolah');

        $this->ruang = activity()->withoutLogging(fn (): Ruang => Ruang::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_ruang' => 'Ruang Guru',
        ]));

        $this->pegawai = activity()->withoutLogging(fn (): Pegawai => Pegawai::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_lengkap' => 'Budi Santoso',
            'nip' => '198001012005011001',
            'pangkat_golongan' => 'Pembina / IV a',
            'jabatan' => 'Guru',
        ]));

        $this->penugasan('kepala_sekolah', 'Dra. Siti Aminah', '197001012000032001');
        $this->penugasan('wakasek_sarpras', 'Budi Hartono', '197505052000031002');
        $this->penugasan('pengurus_barang', 'Rina Wati', '198202022006042003');

        activity()->withoutLogging(fn (): KodeBarang => KodeBarang::create([
            'kode_barang' => '1.3.2.10.01.02.002',
            'uraian' => 'Laptop',
            'jenis_aset' => 'Peralatan dan Mesin',
            'satuan' => 'Unit',
            'umur_ekonomis' => 5,
        ]));

        $pendaftaran = app(PendaftaranInventarisService::class);

        foreach ([
            ['2026-02-10', 'Lenovo', 'Logam', 9000000],
            ['2026-03-05', 'HP', 'Plastik', 8000000],
        ] as [$tanggal, $merk, $bahan, $harga]) {
            $unit = $pendaftaran->daftarkan($this->sekolah->id, [
                'kode_barang' => '1.3.2.10.01.02.002',
                'nama_barang' => 'Laptop',
                'merk_tipe' => $merk,
                'bahan' => $bahan,
                'satuan' => 'Unit',
                'volume' => 1,
                'tanggal_perolehan' => $tanggal,
                'harga_satuan' => $harga,
            ]);

            $this->units[] = $unit[0];
        }

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => array_map(fn (InventarisUnit $unit): string => $unit->id, $this->units),
                    'ruang_id' => $this->ruang->id,
                    'pegawai_id' => $this->pegawai->id,
                    'tanggal' => '2026-03-10',
                    'keterangan' => 'Penyaluran awal',
                ]],
            ])
            ->assertRedirect();

        $this->buatBast($this->units, 'BAST/001/2026', '2026-03-12');

        $this->dokumenBast = Dokumen::query()->where('jenis', 'bast')->firstOrFail();

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.dokumen.fakta-integritas', $this->pegawai), [
                'unit_ids' => [$this->units[0]->id],
                'tanggal' => '2026-03-13',
            ])
            ->assertRedirect();

        $this->dokumenFakta = Dokumen::query()->where('jenis', 'fakta_integritas')->firstOrFail();

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.pengembalian.store'), [
                'unit_ids' => [$this->units[1]->id],
                'kondisi' => 'RB',
                'tanggal' => '2026-03-20',
                'keterangan' => 'Rusak berat',
            ])
            ->assertRedirect();

        $this->dokumenPengembalian = Dokumen::query()->where('jenis', 'pengembalian')->firstOrFail();

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.dokumen.surat-pengembalian-pegawai', $this->pegawai), [
                'nomor' => 'PGB/001/2026',
                'tanggal' => '2026-03-20',
            ])
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->dokumenSurat = Dokumen::query()->where('jenis', 'surat_pengembalian')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_golden_sepuluh_pdf_sesuai_acuan_render(): void
    {
        $responses = $this->renderSemua();
        $hasil = [];

        foreach ($responses as $slug => $response) {
            $response->assertOk();
            $response->assertHeader('content-type', 'application/pdf');

            $pdf = (string) $response->getContent();
            $this->assertStringStartsWith('%PDF', $pdf, "{$slug}: bukan berkas PDF.");

            $hasil[$slug] = PdfText::extract($pdf);

            $this->assertSame(
                self::KERTAS[$slug],
                $hasil[$slug]['media_box'],
                "{$slug}: ukuran kertas tidak sesuai acuan.",
            );

            $this->assertGreaterThanOrEqual(1, $hasil[$slug]['pages'], "{$slug}: jumlah halaman.");

            foreach (self::WAJIB[$slug] as $teks) {
                $this->assertStringContainsString(
                    $teks,
                    $hasil[$slug]['text'],
                    "{$slug}: teks acuan `{$teks}` tidak terender.",
                );
            }
        }

        $path = base_path(self::GOLDEN);

        if (getenv('PDF_GOLDEN_WRITE') === '1') {
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0777, true);
            }

            file_put_contents(
                $path,
                json_encode($hasil, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n",
            );

            return;
        }

        $this->assertFileExists($path, 'Golden PDF belum dibuat. Jalankan PDF_GOLDEN_WRITE=1.');

        $golden = json_decode((string) file_get_contents($path), true);

        $this->assertIsArray($golden);
        $this->assertSame(array_keys($hasil), array_keys($golden), 'Daftar dokumen golden berubah.');

        foreach ($hasil as $slug => $data) {
            $this->assertSame($golden[$slug]['pages'], $data['pages'], "{$slug}: jumlah halaman berbeda.");
            $this->assertSame($golden[$slug]['media_box'], $data['media_box'], "{$slug}: ukuran kertas berbeda.");
            $this->assertSame($golden[$slug]['text'], $data['text'], "{$slug}: teks render berbeda dari golden.");
        }
    }

    public function test_pdf_tanpa_data_tetap_valid(): void
    {
        $kosong = activity()->withoutLogging(fn (): Ruang => Ruang::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_ruang' => 'Ruang Kosong',
        ]));

        $kir = $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.dokumen.kir', ['ruang' => $kosong->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $teks = PdfText::extract((string) $kir->getContent());
        $this->assertSame(1, $teks['pages']);
        $this->assertStringContainsString('Data barang tidak ditemukan.', $teks['text']);

        $buku = $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.dokumen.buku-inventaris', ['tahun' => 1999]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertStringStartsWith('%PDF', (string) $buku->getContent());
    }

    /**
     * @return array<string, TestResponse>
     */
    private function renderSemua(): array
    {
        return [
            'kir' => $this->actingAs($this->operator)
                ->get(route('pencatatan-bm.dokumen.kir', [
                    'ruang' => $this->ruang->id,
                    'show_ks' => 1,
                    'show_wks' => 1,
                    'show_pb' => 1,
                    'tanggal' => '2026-03-20',
                ])),
            'sensus' => $this->actingAs($this->operator)
                ->get(route('pencatatan-bm.dokumen.sensus')),
            'buku_inventaris' => $this->actingAs($this->operator)
                ->get(route('pencatatan-bm.dokumen.buku-inventaris', [
                    'tanggal' => '2026-03-20',
                    'tahun' => 2026,
                ])),
            'bast' => $this->actingAs($this->operator)
                ->get(route('pencatatan-bm.dokumen.pdf', $this->dokumenBast)),
            'fakta_integritas' => $this->actingAs($this->operator)
                ->get(route('pencatatan-bm.dokumen.pdf', $this->dokumenFakta)),
            'pengembalian' => $this->actingAs($this->operator)
                ->get(route('pencatatan-bm.dokumen.pdf', $this->dokumenPengembalian)),
            'surat_pengembalian' => $this->actingAs($this->operator)
                ->get(route('pencatatan-bm.dokumen.pdf', $this->dokumenSurat)),
            'label' => $this->actingAs($this->operator)
                ->post(route('pencatatan-bm.label.cetak'), [
                    'unit_ids' => array_map(fn (InventarisUnit $unit): string => $unit->id, $this->units),
                ]),
            'rekap_penyaluran' => $this->actingAs($this->operator)
                ->get(route('pencatatan-bm.rekap-penyaluran.unduh', ['filter' => 'semua'])),
            'kartu_barang' => $this->actingAs($this->operator)
                ->get(route('pencatatan-bm.inventaris.kartu', $this->units[0])),
        ];
    }

    /**
     * @param  array<int, InventarisUnit>  $units
     */
    private function buatBast(array $units, string $nomor, string $tanggal): void
    {
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.dokumen.bast-baris'), [
                'unit_ids' => array_map(fn (InventarisUnit $unit): string => $unit->id, $units),
                'nomor' => $nomor,
                'tanggal' => $tanggal,
            ])
            ->assertRedirect();
    }

    private function penugasan(string $jabatan, string $nama, string $nip): void
    {
        app(PenugasanPegawaiService::class)->simpan($this->sekolah->id, (string) $this->operator->id, [
            'jabatan' => $jabatan,
            'nama' => $nama,
            'nip' => $nip,
            'mulai_menjabat' => '2024-01-01',
        ]);
    }
}
