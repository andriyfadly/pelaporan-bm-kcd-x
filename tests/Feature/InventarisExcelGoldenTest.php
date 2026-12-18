<?php

namespace Tests\Feature;

use App\Models\Master\KodeBarang;
use App\Models\Master\Pegawai;
use App\Models\Master\Ruang;
use App\Models\Master\Sekolah;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\User;
use App\Services\PencatatanBm\PendaftaranInventarisService;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

/**
 * Golden keluaran Excel Pencatatan BM: nama berkas, header, sheet, dan nilai
 * baris dibaca ulang dari berkas hasil unduhan (format yang sama dibaca Excel).
 */
class InventarisExcelGoldenTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolah;

    private User $operator;

    private InventarisUnit $unit;

    private Pegawai $pegawai;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-03-20 09:00:00');
        $this->seed(PeranDanHakAksesSeeder::class);

        $this->sekolah = activity()->withoutLogging(fn (): Sekolah => Sekolah::create([
            'nama_sekolah' => 'SMA Excel',
            'kota_kab' => 'Kota Bandung',
            'kode_bast' => 'AR.03.05-CADISDIK.WIL-X',
        ]));

        $this->operator = activity()->withoutLogging(fn (): User => User::create([
            'name' => 'Operator Excel',
            'username' => 'op_excel',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $this->sekolah->id,
            'password_changed_at' => now(),
        ]));
        $this->operator->assignRole('operator_sekolah');

        $this->pegawai = activity()->withoutLogging(fn (): Pegawai => Pegawai::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_lengkap' => 'Budi Santoso',
            'nip' => '198001012005011001',
        ]));

        $ruang = activity()->withoutLogging(fn (): Ruang => Ruang::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_ruang' => 'Ruang Guru',
        ]));

        $this->unit = app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.002',
            'nama_barang' => 'Laptop',
            'merk_tipe' => 'Lenovo',
            'volume' => 1,
            'tanggal_perolehan' => '2026-03-10',
        ])[0];

        InventarisUnit::query()->update(['ruang_id' => $ruang->id, 'pegawai_id' => $this->pegawai->id]);

        activity()->withoutLogging(fn (): KodeBarang => KodeBarang::create([
            'kode_barang' => '1.3.2.10.01.02.002',
            'uraian' => 'Laptop',
            'jenis_aset' => 'Peralatan dan Mesin',
            'satuan' => 'Unit',
            'umur_ekonomis' => 5,
            'harga_standar' => 9000000,
        ]));

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => [$this->unit->id],
                    'ruang_id' => $ruang->id,
                    'pegawai_id' => $this->pegawai->id,
                    'tanggal' => '2026-03-10',
                ]],
            ])
            ->assertRedirect();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_rekapan_ba_xlsx_header_nilai_dan_sheet(): void
    {
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.dokumen.bast-baris'), [
                'unit_ids' => [$this->unit->id],
                'nomor' => '001/QA/2026',
                'tanggal' => '2026-03-12',
            ])
            ->assertRedirect();

        $response = $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.berita-acara.export'))
            ->assertOk()
            ->assertDownload('Laporan_Rekapan_BAST_2026-03-20.xlsx');

        $sheet = $this->sheet($response);

        $this->assertSame('Rekapan BAST', $sheet->getTitle());
        $this->assertSame([
            'No', 'Nomor Urut', 'Nomor Surat Lengkap', 'Nama Barang', 'No. Reg', 'Kondisi Barang',
            'Nama Penerima', 'Tanggal BA',
        ], $sheet->rangeToArray('A1:H1')[0]);

        $this->assertSame([
            '1', '001', '001/QA/2026', 'Laptop', '001', 'Baik', 'BUDI SANTOSO', '12 Mar 2026',
        ], $sheet->rangeToArray('A2:H2')[0]);

        // Kolom No harus sel numerik, bukan teks (acuan menulis angka).
        $this->assertSame('n', $sheet->getCell('A2')->getDataType());
    }

    public function test_template_impor_inventaris_header_dan_contoh(): void
    {
        $response = $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.inventaris.template'))
            ->assertOk()
            ->assertDownload('template_import_inventaris.xlsx');

        $sheet = $this->sheet($response);

        $this->assertSame([
            'Kode Barang', 'Nama Barang', 'Merek / Type', 'Tanggal',
            'Bulan Perolehan', 'Tahun Perolehan', 'Satuan', 'Volume', 'Harga Satuan',
        ], $sheet->rangeToArray('A1:I1')[0]);

        $this->assertSame([
            '1.3.2.10.01.02.002', 'Laptop', null, '20', '3', '2026', 'Unit', '1', '9000000',
        ], $sheet->rangeToArray('A2:I2')[0]);

        foreach (['D2', 'E2', 'F2', 'H2', 'I2'] as $sel) {
            $this->assertSame('n', $sheet->getCell($sel)->getDataType(), "{$sel} harus numerik seperti acuan.");
        }
    }

    public function test_template_kode_barang_header_dan_contoh(): void
    {
        $this->operator->assignRole('super_admin');

        $response = $this->actingAs($this->operator)
            ->get(route('admin.kode-barang.template'))
            ->assertOk()
            ->assertDownload('template-kode-barang.xlsx');

        $sheet = $this->sheet($response);

        $this->assertSame([
            'Kode Barang', 'Uraian', 'Kodering Aset', 'Jenis Aset', 'Umur Ekonomis', 'Satuan', 'Harga Standar',
        ], $sheet->rangeToArray('A1:G1')[0]);

        $this->assertSame([
            '1.3.2.10.01.02.002', 'Laptop', '1.3.2.10.01.02.002', 'Peralatan dan Mesin', '5', 'Unit', '9000000',
        ], $sheet->rangeToArray('A2:G2')[0]);

        $this->assertSame('n', $sheet->getCell('E2')->getDataType());
        $this->assertSame('n', $sheet->getCell('G2')->getDataType());
    }

    public function test_template_kode_sekolah_header_dan_contoh(): void
    {
        $this->operator->assignRole('super_admin');

        $response = $this->actingAs($this->operator)
            ->get(route('master-data.kode-sekolah.template'))
            ->assertOk()
            ->assertDownload('template_kode_sekolah.xlsx');

        $sheet = $this->sheet($response);

        $this->assertSame([
            'NO', 'NAMA SEKOLAH', 'KOTA / KAB', 'KODE SUB PENGGUNA BARANG (SEKOLAH)',
        ], $sheet->rangeToArray('A1:D1')[0]);

        $this->assertSame(['SMKN 1 Contoh', 'Kota Bandung', '02010101'], array_slice($sheet->rangeToArray('A2:D2')[0], 1));
    }

    private function sheet(TestResponse $response): Worksheet
    {
        $base = $response->baseResponse;

        if (! $base instanceof BinaryFileResponse) {
            $this->fail('Keluaran Excel harus dikirim sebagai unduhan berkas.');
        }

        return IOFactory::load($base->getFile()->getPathname())->getActiveSheet();
    }
}
