<?php

namespace Tests\Feature;

use App\Models\DistribusiBhp\Barang;
use App\Models\DistribusiBhp\Penerimaan;
use App\Models\DistribusiBhp\Pengajuan;
use App\Models\Master\Sekolah;
use App\Services\DistribusiBhp\LaporanService;
use App\Support\DistribusiBhp\Periode;
use App\Support\DistribusiBhp\SumberDana;
use Database\Seeders\DemoDistribusiBhpSmkn4KuninganSeeder;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Penutupan nilai persediaan BHP:
 *
 * nilai penerimaan − HPP pengeluaran = nilai persediaan.
 *
 * Diuji pada dataset demo (BOS & BOPD, Jan–Jun 2026) supaya buku penerimaan,
 * buku pengeluaran, dan laporan stok tiga-tiganya menutup ke angka yang sama.
 */
class BhpMoneyClosureTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolah;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);

        $this->sekolah = Sekolah::create([
            'nama_sekolah' => 'SMK NEGERI 4 KUNINGAN',
            'npsn' => DemoDistribusiBhpSmkn4KuninganSeeder::NPSN,
            'kota_kab' => 'KUNINGAN',
        ]);

        $this->seed(DemoDistribusiBhpSmkn4KuninganSeeder::class);
    }

    public function test_semester_money_closure_untuk_bos_dan_bopd(): void
    {
        $laporan = app(LaporanService::class);

        foreach (SumberDana::SEMUA as $dana) {
            $masuk = collect();
            $keluar = collect();

            for ($bulan = 1; $bulan <= 6; $bulan++) {
                $masuk = $masuk->merge(
                    $laporan->bukuPenerimaan($dana, $this->sekolah->id, Periode::bulan(2026, $bulan)),
                );
                $keluar = $keluar->merge(
                    $laporan->bukuPengeluaran($dana, $this->sekolah->id, Periode::bulan(2026, $bulan)),
                );
            }

            $stok = collect($laporan->laporanStok($dana, $this->sekolah->id, Periode::bulan(2026, 6)));

            $this->assertNotEmpty($masuk, "Buku penerimaan {$dana} harus berisi data demo.");
            $this->assertNotEmpty($stok, "Laporan stok {$dana} harus berisi data demo.");

            $this->assertSame(
                (int) $masuk->sum('nilai_total') - (int) $keluar->sum('nilai_total'),
                (int) $stok->sum('nilai_total'),
                "Nilai persediaan {$dana} harus sama dengan nilai penerimaan - HPP pengeluaran.",
            );
        }
    }

    public function test_harga_satuan_stok_adalah_rata_rata_nilai_terhadap_fisik_nyata(): void
    {
        foreach (SumberDana::SEMUA as $dana) {
            $stok = collect(app(LaporanService::class)->laporanStok($dana, $this->sekolah->id, Periode::bulan(2026, 6)));

            foreach ($stok as $row) {
                $this->assertSame(
                    $row['fisik'] - $row['terpakai'],
                    $row['fisik_nyata'],
                    "Fisik nyata {$dana} harus fisik - terpakai.",
                );

                $harapan = $row['fisik_nyata'] > 0
                    ? (int) round($row['nilai_total'] / $row['fisik_nyata'])
                    : 0;

                $this->assertSame($harapan, $row['harga_satuan'], "Harga satuan rata-rata {$dana}.");
            }
        }
    }

    /**
     * Data lama yang terlanjur over-issue (approved > penerimaan) tidak boleh
     * mencetak nilai persediaan negatif. Rekonsiliasi tetap menandainya sebagai
     * anomali kuantitas — laporan stok hanya menjaga nomina tidak negatif.
     */
    public function test_over_issue_tidak_mencetak_nilai_negatif(): void
    {
        $barang = $this->barang('OVER-1');
        $this->terima($barang, 10, 1000, '2026-01-05');

        $pengajuan = Pengajuan::create([
            'sekolah_id' => $this->sekolah->id,
            'sumber_dana' => 'BOS',
            'status' => 'approved',
            'tanggal' => '2026-01-10',
        ]);
        $pengajuan->details()->create([
            'barang_id' => $barang->id,
            'jumlah_diminta' => 20,
            'jumlah_disetujui' => 20,
            'harga_satuan' => 1000,
            'nilai_total' => 20_000,
            'status_reservasi' => 'tidak_direservasi',
        ]);

        $row = collect(app(LaporanService::class)->laporanStok('BOS', $this->sekolah->id, Periode::bulan(2026, 1)))
            ->firstWhere('barang_id', $barang->id);

        $this->assertNotNull($row);
        $this->assertSame(0, $row['fisik_nyata'], 'Fisik nyata tidak boleh negatif.');
        $this->assertSame(0, $row['nilai_total'], 'Nilai persediaan tidak boleh negatif.');
        $this->assertSame(0, $row['harga_satuan']);
    }

    private function barang(string $kode): Barang
    {
        return Barang::create([
            'sekolah_id' => $this->sekolah->id,
            'kode_barang' => $kode,
            'nama_barang' => 'Barang '.$kode,
            'satuan' => 'Rim',
            'sumber_dana' => 'BOS',
        ]);
    }

    private function terima(Barang $barang, int $jumlah, int $harga, string $tanggal): void
    {
        $penerimaan = Penerimaan::create([
            'sekolah_id' => $this->sekolah->id,
            'sumber_dana' => 'BOS',
            'tanggal_bast' => $tanggal,
            'no_bast' => 'BAST-'.$tanggal,
        ]);

        $penerimaan->details()->create([
            'barang_id' => $barang->id,
            'jumlah' => $jumlah,
            'harga_satuan' => $harga,
            'nilai_total' => $jumlah * $harga,
        ]);
    }
}
