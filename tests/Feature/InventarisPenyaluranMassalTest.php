<?php

namespace Tests\Feature;

use App\Models\Master\Pegawai;
use App\Models\Master\Ruang;
use App\Models\Master\Sekolah;
use App\Models\PencatatanBm\Dokumen;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\PencatatanBm\Mutasi;
use App\Models\User;
use App\Services\PencatatanBm\PendaftaranInventarisService;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Buku Penyaluran: simpan massal satu baris = satu rentang register, restart
 * penyaluran, dan edit penerima.
 */
class InventarisPenyaluranMassalTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolah;

    private User $operator;

    private Ruang $ruang;

    /** @var array<int, InventarisUnit> */
    private array $units = [];

    private Pegawai $pegawai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);

        $this->sekolah = activity()->withoutLogging(fn () => Sekolah::create([
            'nama_sekolah' => 'SMA Massal',
            'kota_kab' => 'Kota Bandung',
            'kode_bast' => 'BAST-X',
            'kode_fakta' => 'FAKTA-X',
        ]));

        $this->operator = activity()->withoutLogging(fn () => User::create([
            'name' => 'Operator Massal',
            'username' => 'op_massal',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $this->sekolah->id,
            'password_changed_at' => now(),
        ]));
        $this->operator->assignRole('operator_sekolah');

        $this->ruang = activity()->withoutLogging(fn () => Ruang::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_ruang' => 'Ruang Guru',
        ]));

        $this->units = app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.002',
            'nama_barang' => 'Laptop',
            'merk_tipe' => 'Lenovo',
            'volume' => 3,
            'tanggal_perolehan' => '2026-03-10',
        ]);

        $this->pegawai = activity()->withoutLogging(fn () => Pegawai::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_lengkap' => 'Budi Santoso',
        ]));
    }

    public function test_simpan_massal_menyalurkan_semua_unit_dalam_baris(): void
    {
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => array_map(fn (InventarisUnit $unit): string => $unit->id, $this->units),
                    'ruang_id' => $this->ruang->id,
                    'pegawai_id' => $this->pegawai->id,
                    'tanggal' => '2026-03-11',
                    'keterangan' => 'Penyaluran awal',
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(3, Mutasi::where('jenis', 'penyaluran')->count());
        $this->assertSame(3, InventarisUnit::where('ruang_id', $this->ruang->id)->count());
    }

    public function test_buku_penyaluran_memecah_setiap_unit_menjadi_satu_baris(): void
    {
        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.penyaluran.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('baris', 3)
                ->where('baris.0.nomor_register', '001')
                ->where('baris.0.volume', 1)
                ->where('baris.0.hari_perolehan', 10)
                ->where('baris.0.sudah_disalurkan', false)
                ->where('baris.1.nomor_register', '002')
                ->where('baris.2.nomor_register', '003'));
    }

    public function test_baris_mengirim_volume_pengadaan_dan_nomor_bast(): void
    {
        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.penyaluran.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                // Acuan: Vol pengadaan = total unit satu batch pembelian, berbeda
                // dari Vol penyaluran per baris (1 unit per baris).
                ->where('baris.0.volume_pengadaan', 3)
                ->where('baris.0.volume', 1)
                ->where('bulanList', [3])
                ->where('tahunList', [2026])
                ->where('nomorBastBerikutnya', '001/BAST-X')
                // Modal FAKTA memakai pratinjau server seperti BAST
                // (`buku_salur.php:1730-1745`).
                ->where('nomorFaktaBerikutnya', '001/FAKTA-X'));
    }

    public function test_volume_pengadaan_tetap_saat_register_tidak_berurutan(): void
    {
        InventarisUnit::query()->where('nomor_register', '003')->update(['nomor_register' => '010']);

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.penyaluran.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('baris', 3)
                ->where('baris.0.volume', 1)
                ->where('baris.0.volume_pengadaan', 3)
                ->where('baris.2.nomor_register', '010')
                ->where('baris.2.volume_pengadaan', 3));
    }

    public function test_satu_baris_paket_menyalurkan_beberapa_unit_sekaligus(): void
    {
        // `buatPaket` di acuan menyimpan beberapa nomor register sebagai satu
        // rentang (`001-003`) dalam satu request; grid tetap 1 baris per unit.
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => array_map(fn (InventarisUnit $unit): string => $unit->id, $this->units),
                    'vol' => 3,
                    'ruang_id' => $this->ruang->id,
                    'pegawai_id' => $this->pegawai->id,
                    'keterangan' => 'Paket 001-003',
                    'tanggal' => '2026-03-11',
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(3, InventarisUnit::where('ruang_id', $this->ruang->id)->count());
        $this->assertSame(3, Mutasi::where('jenis', 'penyaluran')->count());

        // Keterangan paket tercatat pada ketiga unit, bukan hanya kepala paket.
        $this->assertSame(3, Mutasi::where('keterangan', 'Paket 001-003')->count());
    }

    public function test_vol_menyalurkan_sebagian_unit_dan_langsung_bisa_cetak_bast_serta_fakta(): void
    {
        $pegawai = $this->pegawai;

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => array_map(fn (InventarisUnit $unit): string => $unit->id, $this->units),
                    'vol' => 2,
                    'ruang_id' => $this->ruang->id,
                    'pegawai_id' => $pegawai->id,
                    'tanggal' => '2026-03-11',
                ]],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(2, InventarisUnit::where('ruang_id', $this->ruang->id)->count());
        $this->assertSame(1, InventarisUnit::whereNull('ruang_id')->count());
        $this->assertSame(2, Mutasi::where('jenis', 'penyaluran')->count());

        // Dua unit pertama sudah tersalur, unit ketiga masih tersisa.
        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.penyaluran.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('baris.0.sisa', 0)
                ->where('baris.0.sudah_disalurkan', true)
                ->where('baris.1.sudah_disalurkan', true)
                ->where('baris.2.sisa', 1)
                ->where('baris.2.sudah_disalurkan', false));

        // Cetak BAST lalu Fakta Integritas langsung berhasil setelah simpan.
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.dokumen.bast-baris'), [
                'unit_ids' => [$this->units[0]->id],
                'tanggal' => '2026-03-11',
            ])
            ->assertRedirect()
            ->assertSessionHas('dokumen_id');

        $this->actingAs($this->operator)
            ->post("/pencatatan-bm/dokumen/fakta-integritas/{$pegawai->id}", [
                'unit_ids' => [$this->units[0]->id],
                'tanggal' => '2026-03-11',
            ])
            ->assertRedirect()
            ->assertSessionHas('dokumen_id');
    }

    public function test_vol_melebihi_sisa_ditolak(): void
    {
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => array_map(fn (InventarisUnit $unit): string => $unit->id, $this->units),
                    'vol' => 4,
                    'ruang_id' => $this->ruang->id,
                    'pegawai_id' => $this->pegawai->id,
                    'tanggal' => '2026-03-11',
                ]],
            ])
            ->assertSessionHasErrors('baris');

        $this->assertSame(0, Mutasi::count());
    }

    public function test_tanpa_penerima_ditolak(): void
    {
        // Acuan mewajibkan lokasi DAN penerima (`buku_salur.php:452,1066`):
        // baris tanpa penerima tidak bisa ditindaklanjuti BAST/Pakta.
        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => [$this->units[0]->id],
                    'ruang_id' => $this->ruang->id,
                    'tanggal' => '2026-03-11',
                ]],
            ])
            ->assertSessionHasErrors(['baris.0.pegawai_id' => 'Pilih penerima dulu!']);

        $this->assertSame(0, Mutasi::count());
    }

    public function test_ubah_penerima_tanpa_penerima_ditolak(): void
    {
        $unit = $this->units[0];
        $unit->update(['ruang_id' => $this->ruang->id, 'pegawai_id' => $this->pegawai->id]);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.penerima-massal'), [
                'unit_ids' => [$unit->id],
                'ruang_id' => $this->ruang->id,
            ])
            ->assertSessionHasErrors(['pegawai_id' => 'Pilih penerima dulu!']);

        $this->assertSame($this->pegawai->id, $unit->fresh()->pegawai_id);
    }

    public function test_riwayat_bast_dan_fakta_dibatasi_tenant_dan_baris(): void
    {
        $unit = $this->units[0];
        $unit->update(['ruang_id' => $this->ruang->id, 'pegawai_id' => $this->pegawai->id]);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.dokumen.bast-baris'), [
                'unit_ids' => [$unit->id],
                'tanggal' => '2026-03-11',
            ])
            ->assertRedirect();

        $this->actingAs($this->operator)
            ->post("/pencatatan-bm/dokumen/fakta-integritas/{$this->pegawai->id}", [
                'unit_ids' => [$unit->id],
                'tanggal' => '2026-03-11',
            ])
            ->assertRedirect();

        $bast = $this->actingAs($this->operator)
            ->getJson(route('pencatatan-bm.penyaluran.riwayat', [
                'unit_ids' => [$unit->id],
                'jenis' => 'bast',
            ]))
            ->assertOk()
            ->json();

        $this->assertCount(1, $bast);
        $this->assertSame('001/BAST-X', $bast[0]['nomor']);

        $fakta = $this->actingAs($this->operator)
            ->getJson(route('pencatatan-bm.penyaluran.riwayat', [
                'unit_ids' => [$unit->id],
                'jenis' => 'fakta_integritas',
            ]))
            ->assertOk()
            ->json();

        $this->assertCount(1, $fakta);

        // Unit sekolah lain tidak membuka riwayat milik sekolah ini.
        $lain = activity()->withoutLogging(fn () => Sekolah::create([
            'nama_sekolah' => 'SMA Lain',
            'kota_kab' => 'Kota Cirebon',
        ]));
        $userLain = activity()->withoutLogging(fn () => User::create([
            'name' => 'Operator Lain',
            'username' => 'op_lain_riwayat',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $lain->id,
            'password_changed_at' => now(),
        ]));
        $userLain->assignRole('operator_sekolah');

        $this->actingAs($userLain)
            ->getJson(route('pencatatan-bm.penyaluran.riwayat', [
                'unit_ids' => [$unit->id],
                'jenis' => 'bast',
            ]))
            ->assertNotFound();
    }

    public function test_ket_baris_dibaca_dari_histori_penyaluran_bukan_keterangan_aset(): void
    {
        // Acuan membaca `penyaluran.keterangan` untuk kolom KET
        // (`buku_salur.php:1019,1087`); keterangan aset dari form inventaris
        // tidak boleh menimpanya.
        InventarisUnit::query()->update(['keterangan' => 'Keterangan aset']);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.massal'), [
                'baris' => [[
                    'unit_ids' => array_map(fn (InventarisUnit $unit): string => $unit->id, $this->units),
                    'ruang_id' => $this->ruang->id,
                    'pegawai_id' => $this->pegawai->id,
                    'keterangan' => 'Keterangan penyaluran',
                    'tanggal' => '2026-03-11',
                ]],
            ])
            ->assertRedirect();

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.penyaluran.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('baris.0.keterangan', 'Keterangan penyaluran')
                // Keterangan aset dari form inventaris tidak boleh bocor ke KET.
                ->where('baris.0.keterangan', fn (string $nilai): bool => $nilai !== 'Keterangan aset'));
    }

    public function test_pembatas_barang_ditandai_saat_nama_barang_berganti(): void
    {
        // Acuan memberi garis hijau saat nama/merk/kode/harga berganti
        // (`buku_salur.php:1319-1340`), berbeda dari pembatas tahun.
        app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.003',
            'nama_barang' => 'Kursi',
            'merk_tipe' => 'Chitose',
            'volume' => 1,
            'tanggal_perolehan' => '2026-03-10',
        ]);

        $baris = $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.penyaluran.index'))
            ->assertOk()
            ->viewData('page')['props']['baris'];

        $this->assertFalse($baris[0]['pembatas_barang']);

        $kursi = collect($baris)->firstWhere('nama_barang', 'Kursi');

        $this->assertNotNull($kursi);
        $this->assertTrue($kursi['pembatas_barang']);
    }

    public function test_riwayat_dokumen_menyertakan_nama_penerima(): void
    {
        $unit = $this->units[0];
        $unit->update(['ruang_id' => $this->ruang->id, 'pegawai_id' => $this->pegawai->id]);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.dokumen.bast-baris'), [
                'unit_ids' => [$unit->id],
                'tanggal' => '2026-03-11',
            ])
            ->assertRedirect();

        // Acuan menampilkan `Nama Penerima` pada kartu history
        // (`buku_salur.php:1620-1650`).
        $this->actingAs($this->operator)
            ->getJson(route('pencatatan-bm.penyaluran.riwayat', [
                'unit_ids' => [$unit->id],
                'jenis' => 'bast',
            ]))
            ->assertOk()
            ->assertJsonPath('0.nama_penerima', 'Budi Santoso');
    }

    public function test_pembatas_tahun_ditandai_saat_barang_sama_beda_tahun(): void
    {
        // Barang identik (nama, merk, kode, harga) dengan tahun perolehan berbeda:
        // acuan menyisipkan pembatas hijau di antara kedua kelompok.
        app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.002',
            'nama_barang' => 'Laptop',
            'merk_tipe' => 'Lenovo',
            'volume' => 1,
            'harga_satuan' => 0,
            'tanggal_perolehan' => '2025-03-10',
        ]);

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.penyaluran.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                // Urutan acuan: tahun terbaru dulu, jadi baris 2026 di depan.
                ->where('baris.0.tahun_perolehan', 2026)
                ->where('baris.0.pemisah_tahun', false)
                ->where('baris.3.tahun_perolehan', 2025)
                ->where('baris.3.pemisah_tahun', true));
    }

    public function test_restart_penyaluran_mengosongkan_lokasi_dan_mencatat_koreksi(): void
    {
        $unit = $this->units[0];
        $unit->update(['ruang_id' => $this->ruang->id]);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.reset-massal'), ['unit_ids' => [$unit->id]])
            ->assertRedirect()
            ->assertSessionHas('success');

        $unit = $unit->fresh();

        $this->assertNull($unit->ruang_id);
        $this->assertNull($unit->pegawai_id);
        $this->assertSame(InventarisUnit::STATUS_AKTIF, $unit->status);
        $this->assertSame(
            1,
            Mutasi::where('inventaris_unit_id', $unit->id)
                ->where('keterangan', 'Penyaluran direset')
                ->count(),
        );
    }

    public function test_restart_ditolak_untuk_unit_yang_sudah_dikembalikan(): void
    {
        $unit = $this->units[0];
        $unit->update(['status' => InventarisUnit::STATUS_DIKEMBALIKAN]);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.reset-massal'), ['unit_ids' => [$unit->id]])
            ->assertSessionHasErrors('unit');

        $this->assertSame(InventarisUnit::STATUS_DIKEMBALIKAN, $unit->fresh()->status);
    }

    public function test_ubah_penerima_memindahkan_lokasi(): void
    {
        $unit = $this->units[0];
        $unit->update(['ruang_id' => $this->ruang->id]);

        $tujuan = activity()->withoutLogging(fn () => Ruang::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_ruang' => 'Ruang Tata Usaha',
        ]));

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.penerima-massal'), [
                'unit_ids' => [$unit->id],
                'ruang_id' => $tujuan->id,
                'pegawai_id' => $this->pegawai->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame($tujuan->id, $unit->fresh()->ruang_id);
    }

    public function test_reset_massal_menyentuh_semua_unit_dalam_baris(): void
    {
        $ids = array_map(fn (InventarisUnit $unit): string => $unit->id, $this->units);
        InventarisUnit::whereIn('id', $ids)->update([
            'ruang_id' => $this->ruang->id,
            'status' => InventarisUnit::STATUS_AKTIF,
        ]);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.reset-massal'), ['unit_ids' => $ids])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, InventarisUnit::whereIn('id', $ids)->whereNotNull('ruang_id')->count());
        $this->assertSame(3, Mutasi::where('keterangan', 'Penyaluran direset')->count());
    }

    public function test_ubah_penerima_massal_memindahkan_semua_unit_dalam_baris(): void
    {
        $ids = array_map(fn (InventarisUnit $unit): string => $unit->id, $this->units);
        InventarisUnit::whereIn('id', $ids)->update(['ruang_id' => $this->ruang->id]);

        $tujuan = activity()->withoutLogging(fn () => Ruang::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_ruang' => 'Ruang Tata Usaha',
        ]));

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.penerima-massal'), [
                'unit_ids' => $ids,
                'ruang_id' => $tujuan->id,
                'pegawai_id' => $this->pegawai->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(3, InventarisUnit::whereIn('id', $ids)->where('ruang_id', $tujuan->id)->count());
    }

    public function test_aksi_massal_menolak_unit_duplikat(): void
    {
        $unit = $this->units[0];
        $unit->update(['ruang_id' => $this->ruang->id]);

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.penyaluran.reset-massal'), [
                'unit_ids' => [$unit->id, $unit->id],
            ])
            ->assertSessionHasErrors('unit_ids.1');
    }

    public function test_riwayat_bast_rentang_tampil_untuk_anggota_tengah(): void
    {
        // Acuan mencetak history per baris `penyaluran` yang memuat rentang
        // register, jadi BAST satu rentang harus terlihat di semua anggotanya
        // (`buku_salur.php:1595-1650`).
        $units = collect($this->units)->take(3)->values();
        $units->each(fn ($unit) => $unit->update([
            'ruang_id' => $this->ruang->id,
            'pegawai_id' => $this->pegawai->id,
        ]));

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.dokumen.bast-baris'), [
                'unit_ids' => $units->pluck('id')->all(),
                'tanggal' => '2026-03-11',
            ])
            ->assertRedirect();

        $tengah = $units[1];
        $bastNomor = (string) Dokumen::query()
            ->where('jenis', 'bast')
            ->latest('created_at')
            ->value('nomor');

        $riwayat = $this->actingAs($this->operator)
            ->getJson(route('pencatatan-bm.penyaluran.riwayat', [
                'unit_ids' => [$tengah->id],
                'jenis' => 'bast',
            ]))
            ->assertOk()
            ->json();

        $this->assertCount(1, $riwayat);
        $this->assertSame($bastNomor, $riwayat[0]['nomor']);
        $this->assertSame('Budi Santoso', $riwayat[0]['nama_penerima']);
    }
}
