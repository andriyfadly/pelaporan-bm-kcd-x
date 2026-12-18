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

class KodeBarangTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);
    }

    public function test_admin_can_manage_and_import_kode_barang(): void
    {
        $admin = User::create([
            'name' => 'Admin KCD',
            'username' => 'admin_kb',
            'password' => bcrypt('password'),
        ]);
        $admin->assignRole('admin_kcd');

        // Index without & with search
        $this->actingAs($admin)
            ->get(route('admin.kode-barang.index'))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('admin.kode-barang.index', ['search' => 'Laptop']))
            ->assertOk();

        // Store
        $this->actingAs($admin)
            ->post(route('admin.kode-barang.store'), [
                'kode_barang' => '1.3.2.05.01',
                'uraian' => 'Laptop Core i7',
                'kodering_aset' => '5.2.02.01',
                'jenis_aset' => 'Peralatan dan Mesin',
                'umur_ekonomis' => 5,
                'satuan' => 'Unit',
                'harga_standar' => 15000000,
            ])
            ->assertRedirect();

        $kb = KodeBarang::where('kode_barang', '1.3.2.05.01')->first();
        $this->assertNotNull($kb);
        $this->assertEquals('5.2.02.01', $kb->kodering_aset);
        $this->assertEquals(5, $kb->umur_ekonomis);

        // Ajax Search
        $this->actingAs($admin)
            ->get(route('admin.kode-barang.index', ['ajax' => 1, 'q' => 'Laptop']))
            ->assertOk()
            ->assertJsonFragment(['kode_barang' => '1.3.2.05.01']);

        // Import XLSX 5 kolom
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Kode', 'Uraian', 'Kodering', 'Jenis', 'Umur'],
            ['1.3.2.05.02', 'Komputer PC', '5.2.02.02', 'Peralatan dan Mesin', 5],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'kode').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();
        $file = new UploadedFile($path, 'kode_barang.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($admin)
            ->post(route('admin.kode-barang.import'), [
                'file' => $file,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('master_data_kode_barang', [
            'kode_barang' => '1.3.2.05.02',
            'kodering_aset' => '5.2.02.02',
        ]);
        @unlink($path);

        // Destroy
        $this->actingAs($admin)
            ->delete(route('admin.kode-barang.destroy', $kb))
            ->assertRedirect();

        $this->assertDatabaseMissing('master_data_kode_barang', [
            'id' => $kb->id,
        ]);
    }
}
