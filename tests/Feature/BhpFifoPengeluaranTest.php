<?php

namespace Tests\Feature;

use App\Models\DistribusiBhp\Barang;
use App\Models\DistribusiBhp\Penerimaan;
use App\Models\DistribusiBhp\PenerimaanDetail;
use App\Models\DistribusiBhp\Pengajuan;
use App\Models\DistribusiBhp\PengajuanDetail;
use App\Models\Master\Sekolah;
use App\Models\User;
use App\Services\DistribusiBhp\FifoService;
use App\Services\DistribusiBhp\LaporanService;
use App\Services\DistribusiBhp\StokService;
use App\Support\DistribusiBhp\Periode;
use App\Support\DistribusiBhp\SumberDana;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\TestCase;

/**
 * Penilaian FIFO: barang keluar dinilai dari layer penerimaan tertua.
 *
 * Ekspektasi dihitung manual dari harga layer, bukan dari service yang diuji.
 */
class BhpFifoPengeluaranTest extends TestCase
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
            'nama_sekolah' => 'SMKN FIFO',
            'kota_kab' => 'Kuningan',
        ]);

        $this->operator = $this->user('op.fifo', 'operator_sekolah');
        $this->reviewer = $this->user('rev.fifo', 'admin_kcd');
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

    private function barang(int $hargaMaster = 9_000, string $sumberDana = 'BOS'): Barang
    {
        $barang = Barang::create([
            'kode_barang' => '1.1.7.91',
            'nama_barang' => 'Kertas HVS',
            'satuan' => 'Rim',
            'sumber_dana' => $sumberDana,
        ]);
        $barang->harga()->create(['harga_satuan' => $hargaMaster]);

        return $barang;
    }

    /** Penerimaan biasa dengan harga & tanggal BAST eksplisit. */
    private function terima(Barang $barang, int $jumlah, int $harga, string $tanggalBast): void
    {
        $penerimaan = Penerimaan::create([
            'sekolah_id' => $this->sekolah->id,
            'sumber_dana' => $barang->sumber_dana,
            'is_saldo_awal' => false,
            'no_bast' => 'BAST/'.$tanggalBast,
            'tanggal_bast' => $tanggalBast,
        ]);

        PenerimaanDetail::create([
            'bhp_penerimaan_id' => $penerimaan->id,
            'barang_id' => $barang->id,
            'jumlah' => $jumlah,
            'harga_satuan' => $harga,
            'nilai_total' => $jumlah * $harga,
        ]);
    }

    /**
     * @param  list<array{barang:Barang,qty:int}>  $baris
     */
    private function setujui(array $baris, string $tanggal): Pengajuan
    {
        $pengajuan = Pengajuan::create([
            'sekolah_id' => $this->sekolah->id,
            'sumber_dana' => $baris[0]['barang']->sumber_dana,
            'user_id' => $this->operator->id,
            'status' => 'submitted',
            'tanggal' => $tanggal,
        ]);

        foreach ($baris as $item) {
            $pengajuan->details()->create([
                'barang_id' => $item['barang']->id,
                'jumlah_diminta' => $item['qty'],
                'jumlah_direservasi' => $item['qty'],
                'status_reservasi' => 'direservasi',
            ]);
        }

        return app(StokService::class)->approve($pengajuan->fresh('details'), $this->reviewer)->load('details');
    }

    public function test_pengeluaran_memakai_layer_tertua_bukan_harga_master(): void
    {
        $barang = $this->barang(9_000);
        $this->terima($barang, 10, 1_000, '2026-01-05');
        $this->terima($barang, 10, 2_000, '2026-02-05');

        $pengajuan = $this->setujui([['barang' => $barang, 'qty' => 15]], '2026-03-10');
        $detail = $pengajuan->details->firstOrFail();

        // 10 x 1.000 + 5 x 2.000 = 20.000 (bukan 15 x 9.000 = 135.000).
        $this->assertSame(20_000, (int) $detail->nilai_total);
        $this->assertSame(1_333, (int) $detail->harga_satuan, 'Harga satuan = nilai / jumlah, dibulatkan.');

        $buku = app(LaporanService::class)->bukuPengeluaran('BOS', $this->sekolah->id, Periode::bulan(2026, 3));

        $this->assertCount(1, $buku);
        $this->assertSame(20_000, $buku[0]['nilai_total']);
        $this->assertSame(1_333, $buku[0]['harga_satuan']);
    }

    public function test_pengeluaran_sehari_tidak_memakai_ulang_layer_yang_sudah_habis(): void
    {
        foreach (SumberDana::SEMUA as $dana) {
            SumberDana::dengan($dana, function () use ($dana): void {
                $barang = $this->barang(sumberDana: $dana);
                $this->terima($barang, 10, 1_000, '2026-01-05');
                $this->terima($barang, 10, 2_000, '2026-02-05');

                $pertama = $this->setujui([['barang' => $barang, 'qty' => 10]], '2026-03-10');
                $kedua = $this->setujui([['barang' => $barang, 'qty' => 5]], '2026-03-10');

                $this->assertSame(10_000, (int) $pertama->details->firstOrFail()->nilai_total);
                $this->assertSame(10_000, (int) $kedua->details->firstOrFail()->nilai_total);
                $stok = app(LaporanService::class)->laporanStok($barang->sumber_dana, $this->sekolah->id, Periode::bulan(2026, 3));
                $this->assertSame(10_000, $stok[0]['nilai_total']);
            });
        }
    }

    public function test_nilai_persediaan_adalah_sisa_layer_fifo(): void
    {
        $barang = $this->barang(9_000);
        $this->terima($barang, 10, 1_000, '2026-01-05');
        $this->terima($barang, 10, 2_000, '2026-02-05');

        $this->setujui([['barang' => $barang, 'qty' => 15]], '2026-03-10');

        $stok = app(LaporanService::class)->laporanStok('BOS', $this->sekolah->id, Periode::bulan(2026, 3))[0];

        $this->assertSame(20, $stok['fisik']);
        $this->assertSame(15, $stok['terpakai']);
        $this->assertSame(5, $stok['fisik_nyata']);
        // Sisa 5 unit semuanya dari layer 2.000.
        $this->assertSame(10_000, $stok['nilai_total']);
        $this->assertSame(2_000, $stok['harga_satuan']);
    }

    public function test_dua_baris_barang_sama_memakai_satu_rantai_fifo(): void
    {
        $barang = $this->barang(9_000);
        $this->terima($barang, 10, 1_000, '2026-01-05');
        $this->terima($barang, 10, 2_000, '2026-02-05');

        $pengajuan = $this->setujui([
            ['barang' => $barang, 'qty' => 6],
            ['barang' => $barang, 'qty' => 9],
        ], '2026-03-10');

        $nilai = $pengajuan->details->sortBy('created_at')->pluck('nilai_total')->map(fn ($v): int => (int) $v)->values();

        // Baris 1: 6 x 1.000 = 6.000. Baris 2: 4 x 1.000 + 5 x 2.000 = 14.000.
        $this->assertSame([6_000, 14_000], $nilai->all());
        $this->assertSame(20_000, (int) $nilai->sum());
    }

    public function test_nilai_tersimpan_tidak_berubah_setelah_ada_penerimaan_baru(): void
    {
        $barang = $this->barang(9_000);
        $this->terima($barang, 10, 1_000, '2026-01-05');
        $this->terima($barang, 10, 2_000, '2026-02-05');
        $pengajuan = $this->setujui([['barang' => $barang, 'qty' => 15]], '2026-03-10');

        // Penerimaan lebih murah masuk setelah approval (reprint harus sama).
        $this->terima($barang, 10, 500, '2026-03-20');

        $this->assertSame(
            20_000,
            (int) PengajuanDetail::where('bhp_pengajuan_id', $pengajuan->id)->sole()->nilai_total,
        );
    }

    public function test_approval_backdated_ditolak_bila_stok_pada_tanggal_pengajuan_tidak_cukup(): void
    {
        $this->travelTo(Carbon::parse('2026-07-01 09:00:00'));

        $barang = $this->barang(9_000);
        $this->terima($barang, 10, 1_000, '2026-01-05');
        // Diterima setelah tanggal pengajuan: tidak boleh menutup kekurangan.
        $this->terima($barang, 10, 2_000, '2026-06-05');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('melebihi stok tersedia');

        $this->setujui([['barang' => $barang, 'qty' => 15]], '2026-02-10');
    }

    public function test_approval_backdated_dinilai_dari_layer_sampai_tanggal_pengajuan(): void
    {
        $this->travelTo(Carbon::parse('2026-07-01 09:00:00'));

        $barang = $this->barang(9_000);
        $this->terima($barang, 10, 1_000, '2026-01-05');
        $this->terima($barang, 5, 3_000, '2026-02-01');
        // Diterima setelah tanggal pengajuan: tidak boleh ikut menilai.
        $this->terima($barang, 10, 2_000, '2026-06-05');

        $pengajuan = $this->setujui([['barang' => $barang, 'qty' => 12]], '2026-02-10');
        $detail = $pengajuan->details->firstOrFail();

        // 10 x 1.000 + 2 x 3.000 = 16.000 (bukan memakai penerimaan Juni).
        $this->assertSame(16_000, (int) $detail->nilai_total);
        $this->assertSame(1_333, (int) $detail->harga_satuan);
    }

    public function test_penerimaan_bertanggal_mundur_setelah_approval_tidak_memutus_nilai_persediaan(): void
    {
        $barang = $this->barang(9_000);
        $this->terima($barang, 10, 1_000, '2026-01-05');
        $this->terima($barang, 10, 2_000, '2026-02-05');

        $pengajuan = $this->setujui([['barang' => $barang, 'qty' => 15]], '2026-03-10');
        $hpp = (int) $pengajuan->details->firstOrFail()->nilai_total;

        // Penerimaan lebih murah masuk belakangan dengan tanggal efektif Januari.
        $this->terima($barang, 5, 500, '2026-01-01');

        $stok = app(LaporanService::class)->laporanStok($barang->sumber_dana, $this->sekolah->id, Periode::bulan(2026, 3))[0];

        $nilaiMasuk = 10 * 1_000 + 10 * 2_000 + 5 * 500;
        $this->assertSame(20_000, $hpp);
        $this->assertSame(10, $stok['fisik_nyata']);
        // Identitas akuntansi: nilai sisa = masuk - HPP tersimpan.
        $this->assertSame($nilaiMasuk - $hpp, $stok['nilai_total']);
    }

    public function test_penerimaan_mundur_tidak_dipakai_ulang_oleh_approval_setelahnya(): void
    {
        $barang = $this->barang(9_000);
        $this->terima($barang, 2, 100, '2026-03-10');

        $this->travelTo(Carbon::parse('2026-03-11 10:00:00'));
        $pertama = $this->setujui([['barang' => $barang, 'qty' => 2]], '2026-03-11');
        $hppPertama = (int) $pertama->details->firstOrFail()->nilai_total;

        // Harga jauh lebih murah diinput belakangan, tanggal efektif lebih tua.
        $this->travelTo(Carbon::parse('2026-03-11 12:00:00'));
        $this->terima($barang, 2, 10, '2026-03-09');
        $this->travelTo(Carbon::parse('2026-03-12 10:00:00'));
        $kedua = $this->setujui([['barang' => $barang, 'qty' => 2]], '2026-03-12');

        $this->assertSame(200, $hppPertama);
        $this->assertSame(20, (int) $kedua->details->firstOrFail()->nilai_total);

        $nilai = app(FifoService::class)
            ->nilaiPersediaanBanyak([$barang], $this->sekolah->id, '2026-03-31');

        $this->assertSame(0, (int) $nilai[(string) $barang->id]);
    }
}
