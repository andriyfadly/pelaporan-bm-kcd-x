<?php

namespace Tests\Feature;

use App\Models\Master\Sekolah;
use App\Models\PencatatanBm\Foto;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\User;
use App\Services\PencatatanBm\PendaftaranInventarisService;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DataBarangControllerTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolah;

    private Sekolah $sekolahLain;

    private User $operator;

    /** @var list<InventarisUnit> */
    private array $units;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);
        $this->sekolah = Sekolah::create(['nama_sekolah' => 'SMA Data Barang', 'kota_kab' => 'Bandung']);
        $this->sekolahLain = Sekolah::create(['nama_sekolah' => 'SMA Lain', 'kota_kab' => 'Bogor']);
        $this->operator = User::factory()->create(['sekolah_id' => $this->sekolah->id, 'password_changed_at' => now()]);
        $this->operator->assignRole('operator_sekolah');
        $this->units = app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.002', 'nama_barang' => 'Laptop',
            'volume' => 2, 'harga_satuan' => 9_000_000, 'tanggal_perolehan' => '2026-03-10',
        ]);
    }

    public function test_daftar_mengelompokkan_pembelian_menampilkan_foto_dan_mengisolasi_sekolah(): void
    {
        app(PendaftaranInventarisService::class)->daftarkan($this->sekolahLain->id, [
            'kode_barang' => '1.3.2.10.01.02.002', 'nama_barang' => 'Barang Sekolah Lain',
            'volume' => 1, 'tanggal_perolehan' => '2026-03-10',
        ]);
        $foto = Foto::create([
            'sekolah_id' => $this->sekolah->id, 'inventaris_unit_id' => $this->units[1]->id,
            'path' => 'inventaris/foto.jpg', 'mime' => 'image/jpeg', 'size' => 12, 'checksum' => str_repeat('a', 64),
        ]);
        $this->actingAs($this->operator)->get(route('pencatatan-bm.data-barang.index', ['sekolah_id' => $this->sekolahLain->id]))
            ->assertOk()->assertInertia(fn ($page) => $page
            ->component('PencatatanBm/DataBarang/Index')->has('baris', 1)
            ->where('baris.0.nama_barang', 'Laptop')->where('baris.0.volume', 2)
            ->where('baris.0.foto_terbaru.id', $foto->id)->where('canKelola', true));
    }

    public function test_edit_massal_hanya_mengubah_keadaan_harga_dan_keterangan(): void
    {
        $this->actingAs($this->operator)->put(route('pencatatan-bm.data-barang.update', $this->units[0]), [
            'unit_ids' => array_map(fn (InventarisUnit $unit): string => $unit->id, $this->units), 'keadaan_perolehan' => 'KB',
            'harga_satuan' => 8_000_000, 'keterangan' => 'Perlu diperiksa', 'nama_barang' => 'Tidak boleh berubah',
        ])->assertRedirect()->assertSessionHas('success');

        foreach ($this->units as $unit) {
            $unit->refresh();
            $this->assertSame('Laptop', $unit->nama_barang);
            $this->assertSame('KB', $unit->keadaan_perolehan);
            $this->assertSame('8000000.00', $unit->harga_satuan);
            $this->assertSame('8000000.00', $unit->nilai_perolehan_unit);
            $this->assertSame('Perlu diperiksa', $unit->keterangan);
        }
    }

    public function test_edit_tunggal_tanpa_daftar_id_tetap_dapat_disimpan(): void
    {
        $this->actingAs($this->operator)->put(route('pencatatan-bm.data-barang.update', $this->units[0]), [
            'keadaan_perolehan' => 'B', 'harga_satuan' => 7_000_000,
        ])->assertSessionHas('success');
        $this->assertSame('7000000.00', $this->units[0]->fresh()->harga_satuan);
        $this->assertSame('9000000.00', $this->units[1]->fresh()->harga_satuan);
    }

    public function test_unit_sekolah_lain_dalam_edit_massal_ditolak_tanpa_perubahan_sebagian(): void
    {
        $asing = app(PendaftaranInventarisService::class)->daftarkan($this->sekolahLain->id, [
            'kode_barang' => '1.3.2.10.01.02.002', 'nama_barang' => 'Laptop Asing',
            'volume' => 1, 'tanggal_perolehan' => '2026-03-10',
        ])[0];
        $this->actingAs($this->operator)->put(route('pencatatan-bm.data-barang.update', $this->units[0]), [
            'unit_ids' => [$this->units[0]->id, $asing->id], 'keadaan_perolehan' => 'RB', 'harga_satuan' => 1,
        ])->assertSessionHasErrors('unit');
        $this->assertSame('9000000.00', $this->units[0]->fresh()->harga_satuan);
        $this->put(route('pencatatan-bm.data-barang.update', $asing), ['keadaan_perolehan' => 'B', 'harga_satuan' => 1])->assertNotFound();
    }

    public function test_unit_dihapus_dan_nilai_form_tidak_valid_ditolak(): void
    {
        $this->units[0]->update(['status' => InventarisUnit::STATUS_DIHAPUS_MANUAL]);
        $this->actingAs($this->operator)->put(route('pencatatan-bm.data-barang.update', $this->units[0]), [
            'keadaan_perolehan' => 'B', 'harga_satuan' => 1,
        ])->assertSessionHasErrors('unit');
        $this->put(route('pencatatan-bm.data-barang.update', $this->units[1]), [
            'keadaan_perolehan' => 'H', 'harga_satuan' => -1,
        ])->assertSessionHasErrors(['keadaan_perolehan', 'harga_satuan']);
    }

    public function test_izin_kelola_wajib_untuk_mengubah_data_barang(): void
    {
        $this->operator->syncRoles([]);
        $this->operator->givePermissionTo('lihat-pencatatan-bm');
        $this->actingAs($this->operator)->get(route('pencatatan-bm.data-barang.index'))
            ->assertInertia(fn ($page) => $page->where('canKelola', false));
        $this->put(route('pencatatan-bm.data-barang.update', $this->units[0]), [
            'keadaan_perolehan' => 'B', 'harga_satuan' => 1,
        ])->assertForbidden();

    }
}
