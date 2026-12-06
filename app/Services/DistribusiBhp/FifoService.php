<?php

namespace App\Services\DistribusiBhp;

use App\Models\DistribusiBhp\Barang;
use App\Models\DistribusiBhp\PenerimaanDetail;
use App\Models\DistribusiBhp\PengajuanDetail;
use App\Support\DistribusiBhp\SumberDana;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Penilaian persediaan BHP metode FIFO (first in, first out).
 *
 * Barang keluar dinilai dari layer penerimaan tertua yang masih bersisa, bukan
 * dari harga master terakhir. Satu baris pengeluaran bisa memakai lebih dari
 * satu layer, jadi pemanggil menerima nilai total eksak plus harga satuan
 * rata-rata per unit untuk ditampilkan.
 *
 * Urutan layer memakai aturan tanggal yang sama dengan kartu persediaan:
 * tanggal efektif penerimaan (saldo awal = 1 Januari periode, lalu BAST,
 * titimangsa, tanggal input), tie-break tanggal input dan id.
 *
 * Pemakaian diurutkan menurut tanggal bisnis pengajuan yang sudah approved.
 * Dua pengajuan bertanggal sama tidak saling melihat (keduanya menilai dari
 * layer yang sama); kuantitasnya tetap divalidasi stok, jadi yang bisa berbeda
 * hanya nilai pada kasus itu, bukan saldo.
 */
class FifoService
{
    /**
     * HPP FIFO untuk baris-baris pengeluaran dari SATU barang, berurutan.
     *
     * @param  list<array{id:string,qty:int}>  $kuantitas
     * @return array<string,array{harga_satuan:int,nilai_total:int}> keyed by id baris
     */
    public function hpp(Barang $barang, ?string $sekolahId, array $kuantitas, ?CarbonImmutable $sebelumTanggal, ?string $kecualiPengajuanId = null): array
    {
        if ($kuantitas === []) {
            return [];
        }

        $sisa = $this->potong(
            $this->layerSampai($barang, $sekolahId, ($sebelumTanggal ?? CarbonImmutable::now())->toDateString()),
            $this->keluar($barang, $sekolahId, null, $sebelumTanggal, $kecualiPengajuanId),
        );
        $cadangan = $this->hargaCadangan($barang, $sisa);

        $hasil = [];

        foreach ($kuantitas as $baris) {
            $qty = (int) $baris['qty'];

            if ($qty <= 0) {
                $hasil[(string) $baris['id']] = ['harga_satuan' => $cadangan, 'nilai_total' => 0];

                continue;
            }

            $nilai = $this->ambil($sisa, $qty, $cadangan);

            $hasil[(string) $baris['id']] = [
                'harga_satuan' => (int) round($nilai / $qty),
                'nilai_total' => $nilai,
            ];
        }

        return $hasil;
    }

    /**
     * Nilai persediaan sisa (FIFO) untuk banyak barang — dua query total.
     *
     * @param  iterable<Barang>  $barangs
     * @return array<string,int> barang_id => nilai sisa
     */
    public function nilaiPersediaanBanyak(iterable $barangs, ?string $sekolahId, string $sampai): array
    {
        $daftar = collect($barangs);
        $barangIds = $daftar->pluck('id')->all();

        if ($barangIds === []) {
            return [];
        }

        $dana = $daftar->first()->sumber_dana ?? SumberDana::aktif() ?? SumberDana::BOS;

        return SumberDana::dengan($dana, function () use ($barangIds, $sekolahId, $sampai): array {
            $layer = PenerimaanDetail::query()
                ->with(self::KOLOM_PENERIMAAN)
                ->whereIn('barang_id', $barangIds)
                ->whereHas('penerimaan', fn ($q) => $q
                    ->when($sekolahId !== null, fn ($w) => $w->where('sekolah_id', $sekolahId))
                    ->efektifSampai($sampai))
                ->get()
                ->groupBy('barang_id');

            $keluar = PengajuanDetail::query()
                ->whereIn('barang_id', $barangIds)
                ->whereHas('pengajuan', fn ($q) => $q
                    ->where('status', 'approved')
                    ->when($sekolahId !== null, fn ($w) => $w->where('sekolah_id', $sekolahId))
                    ->efektifSampai($sampai))
                ->groupBy('barang_id')
                ->selectRaw('barang_id, sum(jumlah_disetujui) as total')
                ->pluck('total', 'barang_id');

            $hasil = [];

            foreach ($barangIds as $barangId) {
                $sisa = $this->potong(
                    $this->rapikan($layer->get($barangId, collect())),
                    (int) ($keluar[$barangId] ?? 0),
                );

                $hasil[(string) $barangId] = array_sum(array_map(
                    fn (array $l): int => $l['jumlah'] * $l['harga'],
                    $sisa,
                ));
            }

            return $hasil;
        });
    }

    /** Kolom penerimaan yang dibutuhkan untuk menentukan tanggal efektif. */
    private const KOLOM_PENERIMAAN = 'penerimaan:id,tanggal_bast,tanggal_titimangsa,created_at,is_saldo_awal,periode_tahun';

    /**
     * Layer masuk satu barang yang sudah terurut FIFO.
     *
     * @return list<array{jumlah:int,harga:int}>
     */
    public function layer(Barang $barang, ?string $sekolahId = null): array
    {
        return $this->layerSampai($barang, $sekolahId, now()->toDateString());
    }

    /**
     * Layer masuk yang tanggal efektifnya paling lambat $sampai (Y-m-d).
     * Penilaian pengeluaran memakai tanggal pengajuan, bukan hari ini, agar
     * pengajuan backdated tidak dinilai dari penerimaan setelah tanggalnya.
     *
     * @return list<array{jumlah:int,harga:int}>
     */
    private function layerSampai(Barang $barang, ?string $sekolahId, string $sampai): array
    {
        return SumberDana::dengan($barang->sumber_dana, fn (): array => $this->rapikan(
            PenerimaanDetail::query()
                ->with(self::KOLOM_PENERIMAAN)
                ->where('barang_id', $barang->id)
                ->whereHas('penerimaan', fn ($q) => $q
                    ->when($sekolahId !== null, fn ($w) => $w->where('sekolah_id', $sekolahId))
                    ->efektifSampai($sampai))
                ->get(),
        ));
    }

    /**
     * @param  Collection<int,PenerimaanDetail>  $rows
     * @return list<array{jumlah:int,harga:int}>
     */
    private function rapikan(Collection $rows): array
    {
        return $rows
            ->sortBy(function (PenerimaanDetail $d): string {
                $tanggal = $d->penerimaan?->tanggalEfektif();
                $input = $d->created_at;

                return sprintf(
                    '%011d.%011d.%s',
                    $tanggal === null ? 0 : $tanggal->timestamp,
                    $input === null ? 0 : $input->timestamp,
                    (string) $d->id,
                );
            })
            ->map(fn (PenerimaanDetail $d): array => [
                'jumlah' => (int) $d->jumlah,
                'harga' => $this->hargaUnit($d),
            ])
            ->filter(fn (array $l): bool => $l['jumlah'] > 0)
            ->values()
            ->all();
    }

    /**
     * Harga per unit satu baris penerimaan: nilai_total/jumlah bila ada,
     * selain itu harga_satuan yang diisi operator.
     */
    private function hargaUnit(PenerimaanDetail $detail): int
    {
        $jumlah = (int) $detail->jumlah;

        if ($jumlah > 0 && $detail->nilai_total !== null) {
            return (int) round(((int) $detail->nilai_total) / $jumlah);
        }

        return (int) ($detail->harga_satuan ?? 0);
    }

    /**
     * Unit yang sudah keluar (approved) sebelum tanggal pengajuan ini.
     *
     * $sebelumTanggal null = seluruh pemakaian yang sudah approved.
     */
    private function keluar(Barang $barang, ?string $sekolahId, ?string $sampai, ?CarbonImmutable $sebelumTanggal, ?string $kecualiPengajuanId): int
    {
        return SumberDana::dengan($barang->sumber_dana, fn (): int => (int) PengajuanDetail::query()
            ->where('barang_id', $barang->id)
            ->when($kecualiPengajuanId !== null, fn ($q) => $q->where('bhp_pengajuan_id', '!=', $kecualiPengajuanId))
            ->whereHas('pengajuan', fn ($q) => $q
                ->where('status', 'approved')
                ->when($sekolahId !== null, fn ($w) => $w->where('sekolah_id', $sekolahId))
                ->when($sampai !== null, fn ($w) => $w->efektifSampai($sampai))
                ->when($sebelumTanggal !== null, fn ($w) => $w->where(fn ($x) => $x
                    ->whereDate('tanggal', '<', $sebelumTanggal->toDateString())
                    ->orWhere(fn ($y) => $y
                        ->whereNull('tanggal')
                        ->whereDate('created_at', '<', $sebelumTanggal->toDateString())))))
            ->sum('jumlah_disetujui'));
    }

    /**
     * Buang $qty unit terbanyak dari layer tertua.
     *
     * @param  list<array{jumlah:int,harga:int}>  $layer
     * @return list<array{jumlah:int,harga:int}>
     */
    private function potong(array $layer, int $qty): array
    {
        $buang = max(0, $qty);
        $sisa = [];

        foreach ($layer as $l) {
            if ($buang >= $l['jumlah']) {
                $buang -= $l['jumlah'];

                continue;
            }

            $sisa[] = ['jumlah' => $l['jumlah'] - $buang, 'harga' => $l['harga']];
            $buang = 0;
        }

        return $sisa;
    }

    /**
     * Ambil $qty unit dari layer tertua; layer termutasi.
     *
     * @param  list<array{jumlah:int,harga:int}>  $layer
     */
    private function ambil(array &$layer, int $qty, int $hargaCadangan): int
    {
        $nilai = 0;
        $butuh = max(0, $qty);

        while ($butuh > 0 && $layer !== []) {
            $pakai = min($butuh, $layer[0]['jumlah']);
            $nilai += $pakai * $layer[0]['harga'];
            $layer[0]['jumlah'] -= $pakai;
            $butuh -= $pakai;

            if ($layer[0]['jumlah'] === 0) {
                array_shift($layer);
            }
        }

        // Stok lebih sedikit dari kuantitas hanya mungkin pada data lama tanpa
        // layer bernilai; sisa dinilai dengan harga terakhir yang diketahui.
        if ($butuh > 0) {
            $nilai += $butuh * $hargaCadangan;
        }

        return $nilai;
    }

    /**
     * @param  list<array{jumlah:int,harga:int}>  $layer
     */
    private function hargaCadangan(Barang $barang, array $layer): int
    {
        if ($layer !== []) {
            return $layer[count($layer) - 1]['harga'];
        }

        return $barang->hargaSatuanTerakhir();
    }
}
