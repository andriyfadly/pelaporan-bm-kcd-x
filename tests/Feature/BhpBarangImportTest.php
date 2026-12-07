<?php

namespace Tests\Feature;

use App\Models\DistribusiBhp\Barang;
use App\Models\DistribusiBhp\HargaBarang;
use App\Models\DistribusiBhp\KodeRekening;
use App\Models\Master\Sekolah;
use App\Models\User;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class BhpBarangImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);
    }

    private ?Sekolah $sekolah = null;

    private function sekolah(): Sekolah
    {
        return $this->sekolah ??= Sekolah::create(['nama_sekolah' => 'SMKN Barang', 'kota_kab' => 'Kota Bandung']);
    }

    private function operator(): User
    {
        $user = User::create([
            'name' => 'Operator',
            'username' => 'op.barang',
            'password' => bcrypt('password'),
            'sekolah_id' => $this->sekolah()->id,
            'password_changed_at' => now(),
        ]);
        $user->assignRole('operator_sekolah');

        return $user;
    }

    private function rekening(string $kode = '5.1.02.01.01.0001', ?string $kodeBarang = '1.1.7.01.01', string $sumberDana = 'BOS'): KodeRekening
    {
        return KodeRekening::create([
            'sekolah_id' => $this->sekolah()->id,
            'kode' => $kode,
            'nama' => 'Rekening Bahan',
            'kode_barang' => $kodeBarang,
            'uraian_kode_barang' => $kodeBarang ? 'Bahan' : null,
            'sumber_dana' => $sumberDana,
        ]);
    }

    /** @param array<int, array<int, string|int|float|null>> $rows */
    private function xlsx(array $rows, array $teksCells = []): UploadedFile
    {
        $ss = new Spreadsheet;
        $sheet = $ss->getActiveSheet();

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $colIndex => $nilai) {
                if ($nilai === null) {
                    continue;
                }

                $koordinat = Coordinate::stringFromColumnIndex($colIndex + 1).($rowIndex + 1);
                if (in_array($colIndex, $teksCells[$rowIndex] ?? [], true)) {
                    $sheet->setCellValueExplicit($koordinat, (string) $nilai, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($koordinat, $nilai);
                }
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'barang-import').'.xlsx';
        (new Xlsx($ss))->save($path);

        return new UploadedFile($path, 'barang.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private const HEADER = ['Kode Rekening*', 'Nama Barang*', 'Satuan*', 'Harga Satuan*'];

    public function test_import_barang_berhasil_membuat_barang_dan_harga(): void
    {
        $this->rekening();
        $file = $this->xlsx([
            self::HEADER,
            ['5.1.02.01.01.0001', 'Kertas HVS', 'Rim', 50000],
        ]);

        $this->actingAs($this->operator())
            ->post(route('distribusi-bhp.bos.barang.import'), ['file' => $file, 'sumber_dana' => 'BOS'])
            ->assertRedirect();

        $barang = Barang::firstOrFail();
        $this->assertSame('Kertas HVS', $barang->nama_barang);
        $this->assertSame('1.1.7.01.01.001', $barang->kode_barang);
        $this->assertSame('1.1.7.01.01.001', $barang->spesifikasi_barang_nusp);
        $this->assertSame(1, HargaBarang::where('barang_id', $barang->id)->count());
        $this->assertSame(50000, (int) HargaBarang::first()->harga_satuan);
    }

    public function test_import_nama_sama_menambah_varian_harga(): void
    {
        $this->rekening();
        $file = $this->xlsx([
            self::HEADER,
            ['5.1.02.01.01.0001', 'Kertas HVS', 'Rim', 50000],
            ['5.1.02.01.01.0001', 'Kertas HVS', 'Rim', 55000],
        ]);

        $this->actingAs($this->operator())
            ->post(route('distribusi-bhp.bos.barang.import'), ['file' => $file, 'sumber_dana' => 'BOS'])
            ->assertRedirect();

        $this->assertSame(1, Barang::count());
        $this->assertSame(2, HargaBarang::count());
    }

    public function test_import_menolak_duplikat_nama_dan_harga_sama(): void
    {
        $this->rekening();
        $file = $this->xlsx([
            self::HEADER,
            ['5.1.02.01.01.0001', 'Kertas HVS', 'Rim', 50000],
            ['5.1.02.01.01.0001', 'Kertas HVS', 'Rim', 50000],
        ]);

        $this->actingAs($this->operator())
            ->post(route('distribusi-bhp.bos.barang.import'), ['file' => $file, 'sumber_dana' => 'BOS'])
            ->assertSessionHas('error');

        $this->assertSame(0, Barang::count());
    }

    public function test_import_menomori_nusp_berurutan_per_kode_rekening(): void
    {
        $this->rekening();
        $file = $this->xlsx([
            self::HEADER,
            ['5.1.02.01.01.0001', 'Kertas HVS', 'Rim', 50000],
            ['5.1.02.01.01.0001', 'Pulpen', 'Pcs', 5000],
        ]);

        $this->actingAs($this->operator())
            ->post(route('distribusi-bhp.bos.barang.import'), ['file' => $file, 'sumber_dana' => 'BOS'])
            ->assertRedirect();

        $kode = Barang::orderBy('kode_barang')->pluck('kode_barang')->all();
        $this->assertSame(['1.1.7.01.01.001', '1.1.7.01.01.002'], $kode);
    }

    public function test_import_batal_semua_saat_ada_baris_invalid(): void
    {
        $this->rekening();
        $file = $this->xlsx([
            self::HEADER,
            ['5.1.02.01.01.0001', 'Kertas HVS', 'Rim', 50000],
            ['5.1.02.01.01.9999', 'Pulpen', 'Pcs', 5000], // rekening tidak ada
            ['5.1.02.01.01.0001', '', 'Pcs', 5000], // nama kosong
        ]);

        $this->actingAs($this->operator())
            ->post(route('distribusi-bhp.bos.barang.import'), ['file' => $file, 'sumber_dana' => 'BOS'])
            ->assertSessionHas('error');

        $this->assertSame(0, Barang::count());
        $this->assertSame(0, HargaBarang::count());
    }

    public function test_import_menolak_rekening_tanpa_kode_barang(): void
    {
        $this->rekening('5.1.02.01.01.0003', null);
        $file = $this->xlsx([
            self::HEADER,
            ['5.1.02.01.01.0003', 'Kertas HVS', 'Rim', 50000],
        ]);

        $this->actingAs($this->operator())
            ->post(route('distribusi-bhp.bos.barang.import'), ['file' => $file, 'sumber_dana' => 'BOS'])
            ->assertSessionHas('error');

        $this->assertSame(0, Barang::count());
    }

    public function test_import_menolak_harga_nol_atau_negatif(): void
    {
        $this->rekening();
        $file = $this->xlsx([
            self::HEADER,
            ['5.1.02.01.01.0001', 'Kertas HVS', 'Rim', 0],
        ]);

        $this->actingAs($this->operator())
            ->post(route('distribusi-bhp.bos.barang.import'), ['file' => $file, 'sumber_dana' => 'BOS'])
            ->assertSessionHas('error');

        $this->assertSame(0, Barang::count());
    }

    public function test_import_menolak_berkas_tanpa_baris_data(): void
    {
        $file = $this->xlsx([self::HEADER]);

        $this->actingAs($this->operator())
            ->post(route('distribusi-bhp.bos.barang.import'), ['file' => $file, 'sumber_dana' => 'BOS'])
            ->assertSessionHas('error');

        $this->assertSame(0, Barang::count());
    }

    public function test_import_menerima_harga_berformat_ribuan(): void
    {
        $this->rekening();
        $file = $this->xlsx([
            self::HEADER,
            ['5.1.02.01.01.0001', 'Kertas HVS', 'Rim', '1.500.000'],
        ], teksCells: [1 => [3]]);

        $this->actingAs($this->operator())
            ->post(route('distribusi-bhp.bos.barang.import'), ['file' => $file, 'sumber_dana' => 'BOS'])
            ->assertRedirect();

        $this->assertSame(1500000, (int) HargaBarang::first()->harga_satuan);
    }

    public function test_import_mengikuti_sumber_dana_bopd(): void
    {
        $this->rekening('5.1.02.01.01.0002', '1.1.7.01.01', 'BOPD');
        $file = $this->xlsx([
            self::HEADER,
            ['5.1.02.01.01.0002', 'Semen', 'Sak', 60000],
        ]);

        $this->actingAs($this->operator())
            ->post(route('distribusi-bhp.bopd.barang.import'), ['file' => $file, 'sumber_dana' => 'BOPD'])
            ->assertRedirect();

        $barang = Barang::firstOrFail();
        $this->assertSame('BOPD', $barang->sumber_dana);
    }

    public function test_template_dapat_diunduh(): void
    {
        $this->rekening();

        $this->actingAs($this->operator())
            ->get(route('distribusi-bhp.bos.barang.template', ['sumber_dana' => 'BOS']))
            ->assertOk();
    }

    public function test_bendahara_tanpa_permission_ditolak(): void
    {
        $sekolah = $this->sekolah();
        $bendahara = User::create([
            'name' => 'Bendahara',
            'username' => 'bendahara.barang',
            'password' => bcrypt('password'),
            'sekolah_id' => $sekolah->id,
            'password_changed_at' => now(),
        ]);
        $bendahara->assignRole('bendahara_sekolah');

        $file = $this->xlsx([self::HEADER]);

        $this->actingAs($bendahara)
            ->post(route('distribusi-bhp.bos.barang.import'), ['file' => $file, 'sumber_dana' => 'BOS'])
            ->assertForbidden();
    }

    public function test_preview_tidak_menyimpan_barang_harga_atau_audit_dan_commit_memvalidasi_ulang(): void
    {
        $this->rekening();
        $operator = $this->operator();
        $rows = [self::HEADER, ['5.1.02.01.01.0001', 'Kertas Preview', 'Rim', 50000]];
        $audit = DB::table('activity_log')->count();

        $this->actingAs($operator)->postJson(route('distribusi-bhp.bos.barang.import.preview'), ['file' => $this->xlsx($rows), 'sumber_dana' => 'BOS'])
            ->assertJsonPath('valid', true)
            ->assertJsonPath('sumber_dana', 'BOS')
            ->assertJsonPath('rows.0.baris', 2)
            ->assertJsonPath('rows.0.kolom.3', '50000');

        $this->assertSame(0, Barang::count());
        $this->assertSame(0, HargaBarang::count());
        $this->assertSame($audit, DB::table('activity_log')->count());
        $this->actingAs($operator)->post(route('distribusi-bhp.bos.barang.import'), ['file' => $this->xlsx($rows), 'sumber_dana' => 'BOS'])->assertSessionHas('success');
        $this->actingAs($operator)->post(route('distribusi-bhp.bos.barang.import'), ['file' => $this->xlsx($rows), 'sumber_dana' => 'BOS'])->assertSessionHas('error');
        $this->assertSame(1, Barang::count());
        $this->assertSame(1, HargaBarang::count());
    }

    public function test_preview_mempertahankan_nomor_baris_excel_dan_semua_kesalahan(): void
    {
        $this->rekening();
        $file = $this->xlsx([self::HEADER, ['', '', '', null], ['TIDAK-ADA', '', '', 0]]);

        $this->actingAs($this->operator())->postJson(route('distribusi-bhp.bos.barang.import.preview'), ['file' => $file, 'sumber_dana' => 'BOS'])
            ->assertJsonPath('valid', false)
            ->assertJsonPath('rows.0.baris', 3)
            ->assertJsonCount(4, 'rows.0.errors');

        $this->assertSame(0, Barang::count());
        $this->assertSame(0, HargaBarang::count());
    }

    public function test_preview_bopd_tidak_membaca_rekening_bos(): void
    {
        $this->rekening();
        $operator = $this->operator();
        $file = $this->xlsx([self::HEADER, ['5.1.02.01.01.0001', 'Kertas', 'Rim', 50000]]);
        $this->actingAs($operator)->postJson(route('distribusi-bhp.bopd.barang.import.preview'), ['file' => $file, 'sumber_dana' => 'BOPD'])->assertJsonPath('valid', false);

        $this->rekening('5.1.02.01.01.0002', '1.1.7.02.01', 'BOPD');
        $file = $this->xlsx([self::HEADER, ['5.1.02.01.01.0002', 'Bahan BOPD', 'Unit', 60000]]);
        $this->actingAs($operator)->postJson(route('distribusi-bhp.bopd.barang.import.preview'), ['file' => $file, 'sumber_dana' => 'BOPD'])->assertJsonPath('valid', true)->assertJsonPath('sumber_dana', 'BOPD');
        $this->assertSame(0, Barang::sumberDana('BOPD')->count());
    }

    public function test_preview_menolak_batas_baris_berkas_besar_dan_field_panjang(): void
    {
        $this->rekening();
        $operator = $this->operator();
        $rows = [self::HEADER, ...array_fill(0, 1001, ['5.1.02.01.01.0001', 'Kertas', 'Rim', 50000])];
        $this->actingAs($operator)->postJson(route('distribusi-bhp.bos.barang.import.preview'), ['file' => $this->xlsx($rows), 'sumber_dana' => 'BOS'])->assertJsonPath('valid', false)->assertJsonPath('errors.0', 'Berkas terlalu besar: maksimal 1000 baris data per impor.');
        $this->actingAs($operator)->postJson(route('distribusi-bhp.bos.barang.import.preview'), ['file' => UploadedFile::fake()->create('besar.xlsx', 10241), 'sumber_dana' => 'BOS'])->assertUnprocessable()->assertJsonValidationErrors('file');
        $file = $this->xlsx([self::HEADER, ['5.1.02.01.01.0001', str_repeat('a', 256), str_repeat('a', 51), 50000]]);
        $this->actingAs($operator)->postJson(route('distribusi-bhp.bos.barang.import.preview'), ['file' => $file, 'sumber_dana' => 'BOS'])->assertJsonPath('valid', false)->assertJsonCount(2, 'rows.0.errors');
        $this->assertSame(0, Barang::count());
    }

    public function test_preview_memerlukan_auth_izin_dan_berkas_excel_valid(): void
    {
        $url = route('distribusi-bhp.bos.barang.import.preview');
        $this->post($url)->assertRedirect(route('login'));
        $operator = $this->operator();
        $operator->syncRoles(['bendahara_sekolah']);
        $this->actingAs($operator)->postJson($url, ['sumber_dana' => 'BOS'])->assertForbidden();
        $operator->syncRoles(['operator_sekolah']);
        $this->actingAs($operator)->postJson($url, ['file' => UploadedFile::fake()->createWithContent('bukan.xlsx', 'not excel'), 'sumber_dana' => 'BOS'])->assertJsonPath('valid', false)->assertJsonPath('errors.0', 'Berkas tidak dapat dibaca. Pastikan format .xlsx atau .xls yang valid.');
        $this->actingAs($operator)->postJson($url, ['file' => $this->xlsx([self::HEADER]), 'sumber_dana' => 'INVALID'])->assertUnprocessable();
        $this->assertSame(0, Barang::count());
    }
}
