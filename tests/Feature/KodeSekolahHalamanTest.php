<?php

namespace Tests\Feature;

use App\Models\Master\Sekolah;
use App\Models\User;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

/**
 * Halaman Kode Sekolah (`kode_sekolah.php` acuan): daftar lintas sekolah,
 * hanya-baca, dengan pencarian nama sekolah / kode sub pengguna.
 */
class KodeSekolahHalamanTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);

        activity()->withoutLogging(function (): void {
            Sekolah::create([
                'nama_sekolah' => 'SMKN 4 Kuningan',
                'kota_kab' => 'Kab. Kuningan',
                'kode_sub_pengguna' => '20246369',
                'kode_wilayah' => '10.24',
            ]);

            Sekolah::create([
                'nama_sekolah' => 'SMAN 1 Cirebon',
                'kota_kab' => 'Kota Cirebon',
                'kode_sub_pengguna' => '20211001',
                'kode_wilayah' => '10.11',
            ]);
        });

        $this->admin = activity()->withoutLogging(fn (): User => User::create([
            'name' => 'Admin Kode',
            'username' => 'admin.kode',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => null,
            'password_changed_at' => now(),
        ]));
        $this->admin->assignRole('admin_kcd');
    }

    public function test_halaman_menampilkan_lima_kolom_acuan(): void
    {
        $this->actingAs($this->admin)
            ->get(route('master-data.kode-sekolah.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('MasterData/KodeSekolah/Index')
                ->has('sekolah', 2)
                ->where('sekolah.0.nama_sekolah', 'SMAN 1 Cirebon')
                ->where('sekolah.0.kota_kab', 'Kota Cirebon')
                ->where('sekolah.0.kode_sub_pengguna', '20211001')
                ->where('sekolah.0.kode_wilayah', '10.11')
                ->where('ringkasan.total', 2)
                ->where('ringkasan.kota', 2));
    }

    public function test_pencarian_mencocokkan_nama_sekolah_dan_kode_sub_pengguna(): void
    {
        $this->actingAs($this->admin)
            ->get(route('master-data.kode-sekolah.index', ['search' => 'kuningan']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('sekolah', 1)
                ->where('sekolah.0.nama_sekolah', 'SMKN 4 Kuningan')
                ->where('ringkasan.ditampilkan', 1)
                ->where('ringkasan.total', 2));

        $this->actingAs($this->admin)
            ->get(route('master-data.kode-sekolah.index', ['search' => '20211001']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('sekolah', 1)
                ->where('sekolah.0.nama_sekolah', 'SMAN 1 Cirebon'));
    }

    public function test_import_dan_template_kode_sekolah_tersedia(): void
    {
        // Acuan punya unduh template + impor Excel (`kode_sekolah.php:126-150`).
        $template = $this->actingAs($this->admin)
            ->get(route('master-data.kode-sekolah.template'))
            ->assertOk();

        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $template->headers->get('content-type'),
        );

        $base = $template->baseResponse;

        if (! $base instanceof BinaryFileResponse) {
            $this->fail('Template kode sekolah harus dikirim sebagai unduhan berkas.');
        }

        $spreadsheet = IOFactory::load($base->getFile()->getPathname());
        $header = $spreadsheet->getActiveSheet()->rangeToArray('A1:D1')[0];

        $this->assertSame([
            'NO', 'NAMA SEKOLAH', 'KOTA / KAB', 'KODE SUB PENGGUNA BARANG (SEKOLAH)',
        ], $header);

        $berkas = UploadedFile::fake()->createWithContent(
            'sekolah.csv',
            "NO,NAMA SEKOLAH,KOTA / KAB,KODE SUB PENGGUNA BARANG (SEKOLAH)\n"
            ."3,SMAN 2 Kuningan,Kab. Kuningan,20246370\n"
            ."4,,Kota Cirebon,20211002\n",
        );

        $this->actingAs($this->admin)
            ->post(route('master-data.kode-sekolah.import'), ['file' => $berkas])
            ->assertRedirect()
            ->assertSessionHas('success', fn (string $pesan): bool => str_contains($pesan, '1 sekolah ditambahkan'));

        $this->assertDatabaseHas('master_data_sekolah', [
            'nama_sekolah' => 'SMAN 2 Kuningan',
            'kode_sub_pengguna' => '20246370',
        ]);
    }

    public function test_urutan_daftar_memakai_kode_sub_pengguna(): void
    {
        // Acuan: `ORDER BY kode_sub_pengguna ASC` (`kode_sekolah.php:30-36`).
        $this->actingAs($this->admin)
            ->get(route('master-data.kode-sekolah.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('sekolah.0.kode_sub_pengguna', '20211001'));
    }
}
