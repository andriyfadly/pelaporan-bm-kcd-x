<?php

namespace Tests\Feature;

use App\Models\Master\Pegawai;
use App\Models\Master\Ruang;
use App\Models\Master\Sekolah;
use App\Models\PelaporanBm\KunciLaporan;
use App\Models\PelaporanBm\Realisasi;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\PencatatanBm\Mutasi;
use App\Models\User;
use App\Services\PencatatanBm\SinkronisasiInventarisService;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class InventarisMutationTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolah;

    private User $operator;

    private InventarisUnit $unit;

    private Ruang $ruangA;

    private Ruang $ruangB;

    private Pegawai $pegawai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-05-01 12:00:00'));
        $this->seed(PeranDanHakAksesSeeder::class);

        $this->sekolah = $this->buatSekolah('SMA Mutasi');
        $this->operator = $this->buatUser($this->sekolah, 'op_mutasi');
        $this->unit = $this->buatUnit($this->sekolah);

        $this->ruangA = activity()->withoutLogging(fn () => Ruang::create([
            'sekolah_id' => $this->sekolah->id, 'nama_ruang' => 'Ruang Guru',
        ]));
        $this->ruangB = activity()->withoutLogging(fn () => Ruang::create([
            'sekolah_id' => $this->sekolah->id, 'nama_ruang' => 'Lab Komputer',
        ]));
        $this->pegawai = activity()->withoutLogging(fn () => Pegawai::create([
            'sekolah_id' => $this->sekolah->id, 'nama_lengkap' => 'Budi Santoso',
        ]));
    }

    private function buatSekolah(string $nama): Sekolah
    {
        return activity()->withoutLogging(fn () => Sekolah::create([
            'nama_sekolah' => $nama,
            'kota_kab' => 'Kota Bandung',
            'npsn' => '20246369',
            'kode_bast' => 'AR.03.05-CADISDIK.WIL-X',
            'kode_fakta' => 'AR.03.05-CADISDIK.WIL-X',
        ]));
    }

    private function buatUser(Sekolah $sekolah, string $username): User
    {
        $user = activity()->withoutLogging(fn () => User::create([
            'name' => $username,
            'username' => $username,
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $sekolah->id,
            'password_changed_at' => now(),
        ]));
        $user->assignRole('operator_sekolah');

        return $user;
    }

    private function buatUnit(Sekolah $sekolah, string $kode = '5.2.02.01.004'): InventarisUnit
    {
        KunciLaporan::firstOrCreate(
            ['sekolah_id' => $sekolah->id, 'bulan' => 3, 'tahun' => 2026],
            ['status_kirim' => 'disetujui'],
        );

        $realisasi = activity()->withoutLogging(fn () => Realisasi::create([
            'sekolah_id' => $sekolah->id,
            'bulan_realisasi' => 3,
            'tahun' => 2026,
            'kode_barang' => $kode,
            'nama_barang' => 'Laptop',
            'volume' => 1,
            'harga_satuan' => 9000000,
            'nilai_perolehan' => 9000000,
        ]));

        app(SinkronisasiInventarisService::class)->syncRealisasi($realisasi);

        return InventarisUnit::where('realisasi_id', $realisasi->id)->firstOrFail();
    }

    private function salurkan(Ruang $ruang): void
    {
        // Penerima wajib: acuan menolak penyaluran tanpa penerima
        // (`buku_salur.php:452`), jadi helper selalu memakai pegawai fixture.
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

        // Pengembalian menunggu nomor BA diisi, sama seperti aplikasi acuan.
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.dokumen.bast-baris'), [
                'unit_ids' => [$this->unit->id],
                'tanggal' => '2026-03-12',
                'nomor' => 'BAST-01',
            ])
            ->assertRedirect();
    }

    public function test_penyaluran_pertama_membuat_histori_dan_mengisi_state_unit(): void
    {
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => [$this->unit->id],
                    'ruang_id' => $this->ruangA->id,
                    'pegawai_id' => $this->pegawai->id,
                    'tanggal' => '2026-03-10',
                    'keterangan' => 'Penyaluran awal',
                ]],
            ])
            ->assertRedirect();

        $unit = $this->unit->fresh();
        $this->assertSame($this->ruangA->id, $unit->ruang_id);
        $this->assertSame($this->pegawai->id, $unit->pegawai_id);
        $this->assertSame(InventarisUnit::STATUS_AKTIF, $unit->status);
        $this->assertSame($this->sekolah->id, $unit->sekolah_id, 'Penyaluran tidak boleh mengubah sekolah pemilik.');

        $mutasi = Mutasi::where('inventaris_unit_id', $unit->id)->firstOrFail();
        $this->assertSame('penyaluran', $mutasi->jenis);
        $this->assertNull($mutasi->asal_ruang_id);
        $this->assertSame($this->ruangA->id, $mutasi->tujuan_ruang_id);
        $this->assertSame('2026-03-10', $mutasi->tanggal->format('Y-m-d'));
        $this->assertSame($this->operator->id, $mutasi->user_id);
    }

    public function test_mutasi_ditolak_untuk_unit_yang_belum_disalurkan(): void
    {
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.mutasi.store', $this->unit), [
                'ruang_id' => $this->ruangA->id,
                'tanggal' => '2026-03-10',
            ])
            ->assertSessionHasErrors('unit');

        $this->assertSame(0, Mutasi::count());
    }

    public function test_penyaluran_kedua_ditolak_karena_harus_lewat_mutasi(): void
    {
        $this->salurkan($this->ruangA);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => [$this->unit->id],
                    'ruang_id' => $this->ruangB->id,
                    'pegawai_id' => $this->pegawai->id,
                    'tanggal' => '2026-04-01',
                ]],
            ])
            ->assertSessionHasErrors('unit');

        $this->assertSame($this->ruangA->id, $this->unit->fresh()->ruang_id);
    }

    public function test_mutasi_kedua_mencatat_asal_dan_tujuan(): void
    {
        $this->travelTo(Carbon::parse('2026-04-01 12:00:00'));
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), ['baris' => [[
                'unit_ids' => [$this->unit->id],
                'ruang_id' => $this->ruangA->id,
                'pegawai_id' => $this->pegawai->id,
                'tanggal' => '2026-03-10',
            ]]])
            ->assertRedirect();
        $kondisiAwal = $this->unit->fresh()->kondisi;

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.mutasi.store', $this->unit), [
                'ruang_id' => $this->ruangB->id,
                'tanggal' => '2026-04-01',
            ])
            ->assertRedirect();

        $unit = $this->unit->fresh();
        $this->assertSame($this->ruangB->id, $unit->ruang_id);
        $this->assertSame($this->sekolah->id, $unit->sekolah_id);

        $mutasi = Mutasi::where('inventaris_unit_id', $unit->id)->latest('tanggal')->firstOrFail();
        $this->assertSame('mutasi', $mutasi->jenis);
        $this->assertSame($this->ruangA->id, $mutasi->asal_ruang_id);
        $this->assertSame($this->ruangB->id, $mutasi->tujuan_ruang_id);
        $this->assertSame($kondisiAwal, $mutasi->asal_kondisi);

        $this->assertSame(2, Mutasi::where('inventaris_unit_id', $unit->id)->count(), 'Histori lama tidak dihapus.');
    }

    public function test_mutasi_menolak_ruang_sekolah_lain(): void
    {
        $lain = $this->buatSekolah('SMA Lain');
        $ruangLain = activity()->withoutLogging(fn () => Ruang::create([
            'sekolah_id' => $lain->id, 'nama_ruang' => 'Ruang Lain',
        ]));

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.mutasi.store', $this->unit), [
                'ruang_id' => $ruangLain->id,
                'tanggal' => '2026-03-10',
            ])
            ->assertSessionHasErrors('ruang_id');

        $this->assertSame(0, Mutasi::count());
        $this->assertNull($this->unit->fresh()->ruang_id);
    }

    public function test_mutasi_menolak_pegawai_sekolah_lain(): void
    {
        $lain = $this->buatSekolah('SMA Lain');
        $pegawaiLain = activity()->withoutLogging(fn () => Pegawai::create([
            'sekolah_id' => $lain->id, 'nama_lengkap' => 'Pegawai Lain',
        ]));

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.mutasi.store', $this->unit), [
                'pegawai_id' => $pegawaiLain->id,
                'tanggal' => '2026-03-10',
            ])
            ->assertSessionHasErrors('pegawai_id');
    }

    public function test_tidak_bisa_mutasi_unit_sekolah_lain_dengan_uuid(): void
    {
        $sekolahB = $this->buatSekolah('SMA B');
        $unitB = $this->buatUnit($sekolahB);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.mutasi.store', $unitB), [
                'ruang_id' => $this->ruangA->id,
                'tanggal' => '2026-03-10',
            ])
            ->assertNotFound();

        $this->assertNull($unitB->fresh()->ruang_id);
    }

    public function test_unit_dihapus_koreksi_tidak_boleh_ditempatkan(): void
    {
        $this->unit->update(['status' => InventarisUnit::STATUS_DIHAPUS_KOREKSI]);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.mutasi.store', $this->unit), [
                'ruang_id' => $this->ruangA->id,
                'tanggal' => '2026-03-10',
            ])
            ->assertSessionHasErrors('unit');

        $this->assertSame(0, Mutasi::count());
    }

    public function test_unit_dikembalikan_bisa_disalurkan_lagi_tanpa_hapus_histori(): void
    {
        $this->salurkan($this->ruangA);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.pengembalian.store'), ['unit_ids' => [$this->unit->id],
                'kondisi' => 'RR',
                'tanggal' => '2026-05-01',
            ])
            ->assertRedirect();

        // Barang kembali ke gudang, jadi pilihan berikutnya penyaluran lagi —
        // bukan mutasi, karena mutasi hanya untuk unit yang sedang di lokasi.
        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.penyaluran.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('baris', 1)
                ->where('baris.0.nomor_register', InventarisUnit::firstOrFail()->nomor_register)
                ->where('baris.0.sudah_disalurkan', false));

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.mutasi.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('units', 0));

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => [$this->unit->id],
                    'ruang_id' => $this->ruangB->id,
                    'pegawai_id' => $this->pegawai->id,
                    'tanggal' => '2026-06-01',
                ]],
            ])
            ->assertRedirect();

        $unit = $this->unit->fresh();
        $this->assertSame(InventarisUnit::STATUS_AKTIF, $unit->status);
        $this->assertSame($this->ruangB->id, $unit->ruang_id);
        // penyaluran → pengembalian → penyaluran lagi
        $this->assertSame(3, Mutasi::where('inventaris_unit_id', $unit->id)->count());
    }

    public function test_koreksi_kondisi_saja_tidak_membuka_status_dikembalikan(): void
    {
        $this->salurkan($this->ruangA);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.pengembalian.store'), ['unit_ids' => [$this->unit->id],
                'kondisi' => 'RR',
                'tanggal' => '2026-05-01',
            ])
            ->assertRedirect();

        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.kondisi', $this->unit), ['kondisi' => 'RB'])
            ->assertRedirect();

        $unit = $this->unit->fresh();
        $this->assertSame(InventarisUnit::STATUS_DIKEMBALIKAN, $unit->status);
        $this->assertNull($unit->ruang_id);
        $this->assertSame('RB', $unit->kondisi);

        $koreksi = Mutasi::where('inventaris_unit_id', $unit->id)->where('jenis', 'koreksi')->firstOrFail();
        $this->assertSame('RR', $koreksi->asal_kondisi);
        $this->assertSame('RB', $koreksi->tujuan_kondisi);
    }

    public function test_ubah_kondisi_lewat_detail_mencatat_histori(): void
    {
        $this->actingAs($this->operator)
            ->put(route('pencatatan-bm.inventaris.kondisi', $this->unit), [
                'kondisi' => 'RR',
                'keterangan' => 'Layar retak',
            ])
            ->assertRedirect();

        $unit = $this->unit->fresh();
        $this->assertSame('RR', $unit->kondisi);
        $this->assertSame('Layar retak', $unit->keterangan);

        $mutasi = Mutasi::where('inventaris_unit_id', $unit->id)->firstOrFail();
        $this->assertSame('koreksi', $mutasi->jenis);
        $this->assertSame('B', $mutasi->asal_kondisi);
        $this->assertSame('RR', $mutasi->tujuan_kondisi);
    }
}
