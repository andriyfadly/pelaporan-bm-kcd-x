<?php

namespace Tests\Feature;

use App\Models\Master\Sekolah;
use App\Models\PencatatanBm\InventarisRegisterSequence;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\User;
use App\Services\PencatatanBm\PendaftaranInventarisService;
use App\Services\PencatatanBm\RegisterKronologisService;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Paritas `urutkanUlangRegister()` acuan (`import_barang.php:24-58`): nomor
 * register disusun ulang kronologis setiap daftar dibuka, dan menyusut setelah
 * hapus.
 */
class InventarisRegisterKronologisTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolah;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);

        $this->sekolah = activity()->withoutLogging(fn () => Sekolah::create([
            'nama_sekolah' => 'SMA Register',
            'kota_kab' => 'Kota Bandung',
            'npsn' => '20246370',
        ]));

        $this->operator = activity()->withoutLogging(fn () => User::create([
            'name' => 'Operator Register',
            'username' => 'op_register',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $this->sekolah->id,
            'password_changed_at' => now(),
        ]));
        $this->operator->assignRole('operator_sekolah');
    }

    public function test_nomor_diurutkan_menurut_tanggal_bukan_urutan_input(): void
    {
        $service = app(PendaftaranInventarisService::class);

        // Diinput terbalik: 2026 dulu, baru 2025.
        $service->daftarkan($this->sekolah->id, $this->data(['tanggal_perolehan' => '2026-03-10']));
        $service->daftarkan($this->sekolah->id, $this->data(['tanggal_perolehan' => '2025-07-01']));

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.inventaris.index'))
            ->assertOk();

        $this->assertSame('001', InventarisUnit::where('tahun_perolehan', 2025)->value('nomor_register'));
        $this->assertSame('001', InventarisUnit::where('tahun_perolehan', 2026)->value('nomor_register'));
    }

    public function test_volume_tiga_mendapat_nomor_berurutan(): void
    {
        app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, $this->data(['volume' => 3]));

        app(RegisterKronologisService::class)->susunUlang($this->sekolah->id);

        $this->assertSame(
            ['001', '002', '003'],
            InventarisUnit::orderBy('nomor_register')->pluck('nomor_register')->all(),
        );
    }

    public function test_hapus_unit_menutup_celah_nomor(): void
    {
        app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, $this->data(['volume' => 3]));

        $tengah = InventarisUnit::where('nomor_register', '002')->firstOrFail();

        $this->actingAs($this->operator)
            ->delete(route('pencatatan-bm.inventaris.destroy', $tengah), ['unit_ids' => [$tengah->id]])
            ->assertRedirect();

        $this->assertSame(
            ['001', '002'],
            InventarisUnit::whereIn('status', [InventarisUnit::STATUS_AKTIF])
                ->orderBy('nomor_register')
                ->pluck('nomor_register')
                ->all(),
        );
        $this->assertSame(InventarisUnit::STATUS_DIHAPUS_MANUAL, $tengah->fresh()->status);
    }

    public function test_sequence_ikut_disesuaikan_setelah_penyusunan_ulang(): void
    {
        app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, $this->data(['volume' => 3]));

        $tengah = InventarisUnit::where('nomor_register', '002')->firstOrFail();
        $tengah->update(['status' => InventarisUnit::STATUS_DIHAPUS_MANUAL]);

        app(RegisterKronologisService::class)->susunUlang($this->sekolah->id);

        $this->assertSame(
            3,
            (int) InventarisRegisterSequence::where('sekolah_id', $this->sekolah->id)->value('next_number'),
            'Nomor berikutnya harus melanjutkan unit aktif, bukan nomor sementara.',
        );

        $baru = app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, $this->data());

        $this->assertSame('003', $baru[0]->nomor_register);
    }

    public function test_ubah_volume_mereset_kondisi_dan_menyusun_ulang_register(): void
    {
        app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, $this->data(['volume' => 3]));

        InventarisUnit::query()->update(['kondisi' => 'RR']);

        $unit = InventarisUnit::orderBy('nomor_register')->firstOrFail();
        $ids = InventarisUnit::orderBy('nomor_register')->pluck('id')->all();

        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.update', $unit), [
                'kode_barang' => $unit->kode_barang,
                'nama_barang' => $unit->nama_barang,
                'merk_tipe' => 'Lenovo',
                'bahan' => 'Plastik',
                'satuan' => 'Unit',
                'tanggal_perolehan' => '2026-02-10',
                'harga_satuan' => 1000,
                'volume' => 2,
                'unit_ids' => $ids,
            ])
            ->assertRedirect();

        $aktif = InventarisUnit::where('status', InventarisUnit::STATUS_AKTIF)
            ->orderBy('nomor_register')
            ->get();

        $this->assertCount(2, $aktif);
        $this->assertSame(['001', '002'], $aktif->pluck('nomor_register')->all());
        $this->assertSame(['B', 'B'], $aktif->pluck('kondisi')->all());
    }

    /**
     * @param  array<string, mixed>  $ubah
     * @return array<string, mixed>
     */
    private function data(array $ubah = []): array
    {
        return $ubah + [
            'kode_barang' => '1.3.2.10.01.02.002',
            'nama_barang' => 'Laptop',
            'merk_tipe' => 'Lenovo',
            'bahan' => 'Logam',
            'volume' => 1,
            'tanggal_perolehan' => '2026-02-10',
            'harga_satuan' => 9000000,
        ];
    }
}
