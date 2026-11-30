<?php

namespace Tests\Feature;

use App\Models\Master\KodeBarang;
use App\Models\Master\Sekolah;
use App\Models\User;
use Database\Seeders\KodeBarangSeeder;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Katalog kode barang standar wajib ada setelah seeding: autocomplete
 * inventaris (`/pencatatan-bm/inventaris/cari-kode-barang`) hanya membaca
 * tabel `master_data_kode_barang`, sehingga database yang kosong membuat
 * pencarian kode seperti "1.3" tidak pernah menemukan apa pun.
 */
class KodeBarangSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_bundled_catalog_memuat_seluruh_kode_legacy(): void
    {
        $this->seed(KodeBarangSeeder::class);

        // Sumber legacy berisi 12.942 kode unik; batas bawah menjaga file
        // bundle tidak terpotong saat diperbarui.
        $this->assertGreaterThan(12000, KodeBarang::count());
        $this->assertSame(1, KodeBarang::where('kode_barang', '1.3.2.10.01.02.002')->count());
        $this->assertSame(1, KodeBarang::where('kode_barang', '1.3.....')->count());
    }

    public function test_seeder_dapat_diulang_tanpa_menggandakan_baris(): void
    {
        $this->seed(KodeBarangSeeder::class);
        $awal = KodeBarang::count();

        $this->seed(KodeBarangSeeder::class);

        $this->assertSame($awal, KodeBarang::count());
    }

    public function test_autocomplete_menemukan_kode_leaf_dari_katalog_bundled(): void
    {
        $this->seed(PeranDanHakAksesSeeder::class);
        $this->seed(KodeBarangSeeder::class);

        $sekolah = activity()->withoutLogging(fn () => Sekolah::create([
            'nama_sekolah' => 'SMA Katalog',
            'kota_kab' => 'Kota Bandung',
            'npsn' => '20246370',
        ]));

        $operator = activity()->withoutLogging(fn () => User::create([
            'name' => 'Operator Katalog',
            'username' => 'op_katalog',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $sekolah->id,
            'password_changed_at' => now(),
        ]));
        $operator->assignRole('operator_sekolah');

        $this->actingAs($operator)
            ->getJson(route('pencatatan-bm.inventaris.cari-kode-barang', ['q' => '1.3.2.10.01.02.002']))
            ->assertOk()
            ->assertJsonPath('0.kode_barang', '1.3.2.10.01.02.002');

        // Pencarian prefix "1.3" juga harus menemukan kode, bukan kosong.
        $this->actingAs($operator)
            ->getJson(route('pencatatan-bm.inventaris.cari-kode-barang', ['q' => '1.3']))
            ->assertOk()
            ->assertJsonCount(100);
    }
}
