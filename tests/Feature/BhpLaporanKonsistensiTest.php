<?php

namespace Tests\Feature;

use App\Exports\DistribusiBhp\BhpPengeluaranExport;
use App\Exports\DistribusiBhp\BhpStokExport;
use App\Models\DistribusiBhp\Barang;
use App\Models\DistribusiBhp\Penerimaan;
use App\Models\DistribusiBhp\PenerimaanDetail;
use App\Models\DistribusiBhp\Pengajuan;
use App\Models\DistribusiBhp\PengajuanDetail;
use App\Models\Master\Sekolah;
use App\Models\User;
use App\Services\DistribusiBhp\LaporanService;
use App\Services\DistribusiBhp\StokService;
use App\Support\DistribusiBhp\Periode;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Konsistensi angka antar output Distribusi BHP.
 *
 * Fokus pada titik di mana input (penerimaan/pengajuan) dan output (laporan
 * stok, kartu, buku, rekonsiliasi, export) bisa menyimpang satu sama lain.
 */
class BhpLaporanKonsistensiTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolah;

    private User $operator;

    private User $reviewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);

        $this->sekolah = Sekolah::create([
            'nama_sekolah' => 'SMKN Konsisten',
            'kota_kab' => 'Kuningan',
        ]);
        $this->operator = $this->user('op.konsisten', 'operator_sekolah');
        $this->reviewer = $this->user('rev.konsisten', 'admin_kcd');
    }

    private function user(string $username, string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role),
            'username' => $username,
            'password' => bcrypt('password'),
            'sekolah_id' => $this->sekolah->id,
            'password_changed_at' => now(),
        ]);
        $user->assignRole($role);

        return $user;
    }

    private function barang(int $harga = 50_000): Barang
    {
        $barang = Barang::create([
            'kode_barang' => '1.1.7.90',
            'nama_barang' => 'Kertas HVS',
            'satuan' => 'Rim',
            'sumber_dana' => 'BOS',
        ]);
        $barang->harga()->create(['harga_satuan' => $harga]);

        return $barang;
    }

    private function saldoAwal(Barang $barang, int $jumlah, int $periode = 2026): void
    {
        $harga = $barang->hargaSatuanTerakhir();

        $penerimaan = Penerimaan::create([
            'sekolah_id' => $this->sekolah->id,
            'sumber_dana' => $barang->sumber_dana,
            'is_saldo_awal' => true,
            'periode_tahun' => $periode,
            'tanggal_titimangsa' => sprintf('%d-01-01', $periode),
        ]);

        PenerimaanDetail::create([
            'bhp_penerimaan_id' => $penerimaan->id,
            'barang_id' => $barang->id,
            'jumlah' => $jumlah,
            'harga_satuan' => $harga,
            'nilai_total' => $jumlah * $harga,
        ]);
    }

    private function terimaBiasa(Barang $barang, int $jumlah, ?string $tanggalBast, ?string $titimangsa = null): void
    {
        $harga = $barang->hargaSatuanTerakhir();

        $penerimaan = Penerimaan::create([
            'sekolah_id' => $this->sekolah->id,
            'sumber_dana' => $barang->sumber_dana,
            'is_saldo_awal' => false,
            'tanggal_bast' => $tanggalBast,
            'tanggal_titimangsa' => $titimangsa,
        ]);

        PenerimaanDetail::create([
            'bhp_penerimaan_id' => $penerimaan->id,
            'barang_id' => $barang->id,
            'jumlah' => $jumlah,
            'harga_satuan' => $harga,
            'nilai_total' => $jumlah * $harga,
        ]);
    }

    private function setujui(Barang $barang, int $jumlah, ?string $tanggal): Pengajuan
    {
        $pengajuan = Pengajuan::create([
            'sekolah_id' => $this->sekolah->id,
            'sumber_dana' => $barang->sumber_dana,
            'user_id' => $this->operator->id,
            'status' => 'approved',
            'tanggal' => $tanggal,
        ]);

        $pengajuan->details()->create([
            'barang_id' => $barang->id,
            'jumlah_diminta' => $jumlah,
            'jumlah_disetujui' => $jumlah,
        ]);

        return $pengajuan;
    }

    public function test_pengajuan_menyimpan_harga_master_dan_buku_pengeluaran_bernilai(): void
    {
        $this->travelTo(Carbon::parse('2026-06-10 09:00:00'));

        $barang = $this->barang(65_000);
        $this->saldoAwal($barang, 100);

        $this->actingAs($this->operator)
            ->post(route('distribusi-bhp.bos.pengajuan.store'), [
                'sumber_dana' => 'BOS',
                'tanggal' => '2026-06-17',
                'items' => [['barang_id' => $barang->id, 'jumlah_diminta' => 10]],
            ])
            ->assertSessionHas('success');

        $detail = PengajuanDetail::firstOrFail();
        $this->assertSame(65_000, (int) $detail->harga_satuan);

        app(StokService::class)->approve(Pengajuan::firstOrFail()->fresh('details'), $this->reviewer);

        $buku = app(LaporanService::class)->bukuPengeluaran('BOS', $this->sekolah->id, Periode::bulan(2026, 6));

        $this->assertCount(1, $buku);
        $this->assertSame(65_000, $buku[0]['harga_satuan']);
        $this->assertSame(650_000, $buku[0]['nilai_total']);
    }

    public function test_baris_lama_tanpa_harga_memakai_harga_master_terakhir(): void
    {
        $barang = $this->barang(40_000);
        $this->saldoAwal($barang, 50);
        $this->setujui($barang, 5, '2026-06-20');

        $buku = app(LaporanService::class)->bukuPengeluaran('BOS', $this->sekolah->id, Periode::bulan(2026, 6));

        $this->assertCount(1, $buku);
        $this->assertSame(40_000, $buku[0]['harga_satuan']);
        $this->assertSame(200_000, $buku[0]['nilai_total']);
    }

    public function test_halaman_laporan_default_rekonsiliasi_mengikuti_bulan_laporan(): void
    {
        $this->travelTo(Carbon::parse('2026-06-10 09:00:00'));

        $barang = $this->barang(50_000);
        $this->saldoAwal($barang, 100);
        $this->setujui($barang, 30, '2026-06-20');

        $this->actingAs($this->operator)
            ->get(route('distribusi-bhp.bos.laporan.index', ['tahun' => 2026, 'bulan' => 6]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('bulanAwal', 6)
                ->where('bulanAkhir', 6)
                ->where('rekonsiliasi.bulan_awal', 6)
                ->where('rekonsiliasi.bulan_akhir', 6)
                // Stok (fisik - terpakai) June harus sama dengan Tutup June.
                ->where('stok.0.fisik_nyata', 70)
                ->where('rekonsiliasi.barang.0.saldo_akhir', 70)
                ->where('stok.0.nilai_total', 70 * 50_000));
    }

    public function test_rekonsiliasi_memakai_titimangsa_bila_bast_kosong(): void
    {
        $this->travelTo(Carbon::parse('2026-10-27 10:00:00'));

        $barang = $this->barang(50_000);
        // Tanpa BAST, bertitimangsa Juni, tetapi diinput Oktober.
        $this->terimaBiasa($barang, 25, null, '2026-06-15');

        $rekap = app(LaporanService::class)->rekonsiliasiBulanan('BOS', 2026, $this->sekolah->id, 6, 6);
        $stok = app(LaporanService::class)->laporanStok('BOS', $this->sekolah->id, Periode::bulan(2026, 6));

        $this->assertSame(25, $rekap['barang'][0]['bulan']['6']['masuk']);
        $this->assertSame(25, $rekap['barang'][0]['saldo_akhir']);
        $this->assertSame(25, $stok[0]['fisik_nyata']);
    }

    public function test_rekonsiliasi_menghitung_pengajuan_tanpa_tanggal_pada_tanggal_input(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 09:00:00'));

        $barang = $this->barang(50_000);
        $this->saldoAwal($barang, 40);
        $this->setujui($barang, 10, null);

        $rekap = app(LaporanService::class)->rekonsiliasiBulanan('BOS', 2026, $this->sekolah->id, 6, 6);

        $this->assertSame([], $rekap['anomali']);
        $this->assertSame(10, $rekap['barang'][0]['bulan']['6']['keluar']);
        $this->assertSame(30, $rekap['barang'][0]['saldo_akhir']);
    }

    public function test_penerimaan_bertanggal_masa_depan_belum_menambah_stok(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 09:00:00'));

        $barang = $this->barang(50_000);
        $this->saldoAwal($barang, 10);
        $this->terimaBiasa($barang, 90, '2026-07-01');
        $this->setujui($barang, 5, '2026-07-02');

        $stok = app(StokService::class);
        $laporan = app(LaporanService::class);

        $this->assertSame(10, $stok->fisik($barang, $this->sekolah->id));
        $this->assertSame(10, $stok->tersedia($barang, $this->sekolah->id));

        $baris = $laporan->laporanStok('BOS', $this->sekolah->id)[0];
        $this->assertSame(10, $baris['fisik']);
        $this->assertSame(
            $baris['fisik'],
            (int) collect($laporan->bukuPenerimaan('BOS', $this->sekolah->id))->sum('jumlah'),
            'Laporan stok dan buku penerimaan harus memakai batas tanggal yang sama.',
        );
        $this->assertSame(
            [],
            $laporan->bukuPengeluaran('BOS', $this->sekolah->id),
            'Pengeluaran bertanggal masa depan belum boleh masuk buku.',
        );
    }

    public function test_export_stok_dan_pengeluaran_membawa_nilai(): void
    {
        $barang = $this->barang(60_000);
        $this->saldoAwal($barang, 20);
        $this->setujui($barang, 5, '2026-06-10');

        $stok = app(LaporanService::class)->laporanStok('BOS', $this->sekolah->id);
        $stokRow = (new BhpStokExport($stok))->collection()->first();

        $this->assertSame(60_000, $stokRow[7]);
        $this->assertSame(15 * 60_000, $stokRow[8]);

        $buku = app(LaporanService::class)->bukuPengeluaran('BOS', $this->sekolah->id, Periode::bulan(2026, 6));
        $keluarRow = (new BhpPengeluaranExport($buku))->collection()->first();

        $this->assertSame(60_000, $keluarRow[5]);
        $this->assertSame(5 * 60_000, $keluarRow[6]);
    }

    public function test_baris_disetujui_nol_tidak_masuk_buku_kartu_maupun_rekonsiliasi(): void
    {
        $barang = $this->barang(50_000);
        $this->saldoAwal($barang, 30);

        // Satu pengajuan: satu barang disetujui 5, satu barang lain disetujui 0.
        $pengajuan = Pengajuan::create([
            'sekolah_id' => $this->sekolah->id,
            'sumber_dana' => 'BOS',
            'user_id' => $this->operator->id,
            'status' => 'approved',
            'tanggal' => '2026-06-12',
        ]);
        $pengajuan->details()->create(['barang_id' => $barang->id, 'jumlah_diminta' => 5, 'jumlah_disetujui' => 5]);
        $pengajuan->details()->create(['barang_id' => $barang->id, 'jumlah_diminta' => 4, 'jumlah_disetujui' => 0]);

        $laporan = app(LaporanService::class);

        $buku = $laporan->bukuPengeluaran('BOS', $this->sekolah->id, Periode::bulan(2026, 6));
        $this->assertCount(1, $buku);
        $this->assertSame(5, $buku[0]['jumlah']);

        $kartu = $laporan->kartuPersediaan($barang->id, 'BOS', $this->sekolah->id, Periode::bulan(2026, 6));
        $this->assertSame(5, $kartu['barang']['total_keluar']);
        $this->assertSame(25, $kartu['barang']['saldo_akhir']);

        $rekap = $laporan->rekonsiliasiBulanan('BOS', 2026, $this->sekolah->id, 6, 6);
        $this->assertSame(5, $rekap['barang'][0]['bulan']['6']['keluar']);
        $this->assertSame(25, $rekap['barang'][0]['saldo_akhir']);
    }
}
