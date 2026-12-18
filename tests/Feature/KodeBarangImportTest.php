<?php

namespace Tests\Feature;

use App\Models\Master\KodeBarang;
use App\Models\User;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class KodeBarangImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);
    }

    private function admin(): User
    {
        $admin = User::create(['name' => 'Admin', 'username' => 'admin_imp', 'password' => bcrypt('password')]);
        $admin->assignRole('admin_kcd');

        return $admin;
    }

    /** @param array<int, array<int, mixed>> $rows */
    private function xlsx(array $rows, string $name = 'kb.xlsx'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'kb').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_import_membaca_lima_kolom_acuan(): void
    {
        $file = $this->xlsx([
            ['Kode', 'Uraian', 'Kodering', 'Jenis', 'Umur'],
            ['1.3.2.01.01', 'Meja', '5.2.02.01', 'Peralatan dan Mesin', 5],
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.kode-barang.import'), ['file' => $file])
            ->assertRedirect();

        $this->assertDatabaseHas('master_data_kode_barang', [
            'kode_barang' => '1.3.2.01.01',
            'uraian' => 'Meja',
            'kodering_aset' => '5.2.02.01',
            'jenis_aset' => 'Peralatan dan Mesin',
            'umur_ekonomis' => 5,
        ]);
    }

    public function test_import_melewati_kode_kosong(): void
    {
        $file = $this->xlsx([
            ['Kode', 'Uraian', 'Kodering', 'Jenis', 'Umur'],
            ['', 'Baris Kosong', '', '', ''],
            ['1.3.2.01.02', 'Kursi', '', '', ''],
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.kode-barang.import'), ['file' => $file])
            ->assertRedirect();

        $this->assertSame(1, KodeBarang::count());
        $this->assertDatabaseHas('master_data_kode_barang', ['kode_barang' => '1.3.2.01.02']);
    }

    public function test_import_is_idempotent_update_or_create(): void
    {
        $admin = $this->admin();

        foreach (['Awal', 'Diubah'] as $uraian) {
            $file = $this->xlsx([
                ['Kode', 'Uraian', 'Kodering', 'Jenis', 'Umur'],
                ['1.3.2.01.03', $uraian, '', '', 3],
            ]);
            $this->actingAs($admin)->post(route('admin.kode-barang.import'), ['file' => $file])->assertRedirect();
        }

        $this->assertSame(1, KodeBarang::where('kode_barang', '1.3.2.01.03')->count());
        $this->assertSame('Diubah', KodeBarang::where('kode_barang', '1.3.2.01.03')->value('uraian'));
    }

    public function test_import_menolak_csv_seperti_acuan(): void
    {
        $file = UploadedFile::fake()->createWithContent('kb.csv', "Kode,Uraian\n1.3.2.01.04,Meja\n");

        $this->actingAs($this->admin())
            ->post(route('admin.kode-barang.import'), ['file' => $file])
            ->assertSessionHas('error', 'Gagal membaca file Excel!');

        $this->assertDatabaseCount('master_data_kode_barang', 0);
    }

    public function test_import_xlsx_rusak_tidak_menyimpan_apa_pun(): void
    {
        $file = UploadedFile::fake()->createWithContent('rusak.xlsx', 'bukan zip sama sekali');

        $this->actingAs($this->admin())
            ->post(route('admin.kode-barang.import'), ['file' => $file])
            ->assertSessionHas('error', 'Gagal membaca file Excel!')
            ->assertRedirect();

        $this->assertDatabaseCount('master_data_kode_barang', 0);
    }

    public function test_index_mendukung_json_untuk_autocomplete(): void
    {
        $this->actingAs($this->admin());
        activity()->withoutLogging(fn () => KodeBarang::create([
            'kode_barang' => '1.3.2.09', 'uraian' => 'Autocomplete',
        ]));

        $this->getJson(route('admin.kode-barang.index', ['search' => 'Autocomplete']))
            ->assertOk()
            ->assertJsonFragment(['kode_barang' => '1.3.2.09']);
    }
}
