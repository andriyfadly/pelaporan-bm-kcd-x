<?php

namespace App\Services\DistribusiBhp;

use App\Models\DistribusiBhp\Barang;
use App\Models\DistribusiBhp\HargaBarang;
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
 * Pemakaian mencakup pengajuan yang sudah approved sampai tanggal bisnisnya,
 * termasuk tanggal yang sama. Approval diserialkan oleh kunci barang.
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

        $sisa = $this->sisaSetelahPemakaian($barang, $sekolahId, $sebelumTanggal, $kecualiPengajuanId);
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
     * Nilai persediaan sisa untuk banyak barang, scoped sekolah.
     *
     * Memakai identitas akuntansi: nilai sisa = nilai penerimaan sampai tanggal
     * − HPP pengeluaran tersimpan sampai tanggal. Dengan begitu penambahan
     * penerimaan bertanggal mundur setelah approval tidak lagi memutus
     * rekonsiliasi (nilai sisa selalu sama dengan masuk − keluar). Pada alur
     * normal hasilnya identik dengan sisa layer FIFO karena HPP juga FIFO.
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
            $masuk = PenerimaanDetail::query()
                ->whereIn('barang_id', $barangIds)
                ->whereHas('penerimaan', fn ($q) => $q
                    ->when($sekolahId !== null, fn ($w) => $w->where('sekolah_id', $sekolahId))
                    ->efektifSampai($sampai))
                ->groupBy('barang_id')
                ->selectRaw('barang_id, sum(coalesce(nilai_total, jumlah * coalesce(harga_satuan, 0))) as total')
                ->pluck('total', 'barang_id');

            $keluar = PengajuanDetail::query()
                ->whereIn('barang_id', $barangIds)
                ->whereHas('pengajuan', fn ($q) => $q
                    ->where('status', 'approved')
                    ->when($sekolahId !== null, fn ($w) => $w->where('sekolah_id', $sekolahId))
                    ->efektifSampai($sampai))
                ->where('jumlah_disetujui', '>', 0)
                ->groupBy('barang_id')
                ->selectRaw('barang_id, sum(coalesce(nilai_total, jumlah_disetujui * coalesce(harga_satuan, 0))) as total')
                ->pluck('total', 'barang_id');

            // Baris pengeluaran lama tanpa snapshot harga maupun nilai dinilai
            // dengan harga master terakhir, sama seperti buku pengeluaran.
            $tanpaHarga = PengajuanDetail::query()
                ->whereIn('barang_id', $barangIds)
                ->whereNull('nilai_total')
                ->whereNull('harga_satuan')
                ->whereHas('pengajuan', fn ($q) => $q
                    ->where('status', 'approved')
                    ->when($sekolahId !== null, fn ($w) => $w->where('sekolah_id', $sekolahId))
                    ->efektifSampai($sampai))
                ->where('jumlah_disetujui', '>', 0)
                ->groupBy('barang_id')
                ->selectRaw('barang_id, sum(jumlah_disetujui) as total')
                ->pluck('total', 'barang_id');

            $master = $this->hargaMasterTerakhir($tanpaHarga->keys()->all());

            $hasil = [];

            foreach ($barangIds as $barangId) {
                $id = (string) $barangId;
                $nilaiKeluar = (int) ($keluar[$barangId] ?? 0)
                    + (int) ($tanpaHarga[$barangId] ?? 0) * (int) ($master[$id] ?? 0);

                $hasil[$id] = (int) ($masuk[$barangId] ?? 0) - $nilaiKeluar;
            }

            return $hasil;
        });
    }

    /**
     * Harga master terakhir per barang (satu query).
     *
     * @param  list<string>  $barangIds
     * @return array<string,int>
     */
    private function hargaMasterTerakhir(array $barangIds): array
    {
        if ($barangIds === []) {
            return [];
        }

        return HargaBarang::query()
            ->whereIn('barang_id', $barangIds)
            ->orderBy('created_at')
            ->get(['barang_id', 'harga_satuan'])
            ->groupBy('barang_id')
            ->map(fn ($rows): int => (int) $rows->last()->harga_satuan)
            ->all();
    }

    /** Kolom penerimaan yang dibutuhkan untuk menentukan tanggal efektif. */
    private const KOLOM_PENERIMAAN = 'penerimaan:id,tanggal_bast,tanggal_titimangsa,created_at,is_saldo_awal,periode_tahun';

    /**
     * Layer masuk satu barang yang sudah terurut FIFO.
     *
     * @return list<array{jumlah:int,harga:int,efektif:string,dibuat:string}>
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
     * @return list<array{jumlah:int,harga:int,efektif:string,dibuat:string}>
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
     * @return list<array{jumlah:int,harga:int,efektif:string,dibuat:string}>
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
                'efektif' => $d->penerimaan?->tanggalEfektif()?->toDateString() ?? '',
                'dibuat' => $d->created_at?->format('Y-m-d H:i:s.u') ?? '',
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
     * Sisa layer setelah seluruh pemakaian approved sebelum tanggal ini.
     *
     * Setiap pemakaian di-replay memakai layer yang SUDAH ADA saat approval-nya
     * (created_at detail <= reviewed_at pengajuan). Penerimaan bertanggal mundur
     * yang diinput belakangan karena itu tidak mengubah layer yang sudah
     * terpakai oleh approval lama, sehingga HPP berikutnya tetap berimbang
     * dengan nilai persediaan.
     *
     * @return list<array{jumlah:int,harga:int,efektif:string,dibuat:string}>
     */
    private function sisaSetelahPemakaian(
        Barang $barang,
        ?string $sekolahId,
        ?CarbonImmutable $sebelumTanggal,
        ?string $kecualiPengajuanId,
    ): array {
        $sampai = ($sebelumTanggal ?? CarbonImmutable::now())->toDateString();

        $layers = $this->layerSampai($barang, $sekolahId, $sampai);

        $pemakaian = SumberDana::dengan($barang->sumber_dana, fn (): Collection => PengajuanDetail::query()
            ->with('pengajuan:id,tanggal,created_at,reviewed_at,status,sekolah_id')
            ->where('barang_id', $barang->id)
            ->where('jumlah_disetujui', '>', 0)
            ->when($kecualiPengajuanId !== null, fn ($q) => $q->where('bhp_pengajuan_id', '!=', $kecualiPengajuanId))
            ->whereHas('pengajuan', fn ($q) => $q
                ->where('status', 'approved')
                ->when($sekolahId !== null, fn ($w) => $w->where('sekolah_id', $sekolahId))
                ->when($sebelumTanggal !== null, fn ($w) => $w->efektifSampai($sampai)))
            ->get());

        $urut = $pemakaian
            ->map(function (PengajuanDetail $detail): ?array {
                $pengajuan = $detail->pengajuan;
                $tanggal = $pengajuan?->tanggalEfektif()?->toDateString();

                if ($pengajuan === null || $tanggal === null) {
                    return null;
                }

                $waktu = $pengajuan->reviewed_at ?? $pengajuan->created_at;

                return [
                    'qty' => (int) $detail->jumlah_disetujui,
                    'tanggal' => $tanggal,
                    'waktu' => $waktu?->format('Y-m-d H:i:s.u') ?? '',
                    '_sort' => sprintf('%s.%s.%s', $tanggal, $waktu?->format('Y-m-d H:i:s.u') ?? '', (string) $detail->id),
                ];
            })
            ->filter(fn (?array $baris): bool => $baris !== null && $baris['qty'] > 0)
            ->sortBy('_sort')
            ->values();

        foreach ($urut as $pakai) {
            $layers = $this->potongTersedia($layers, $pakai['qty'], $pakai['tanggal'], $pakai['waktu']);
        }

        return $layers;
    }

    /**
     * Buang kuantitas pemakaian dari layer yang tersedia pada saat approval
     * tersebut, bukan dari semua layer yang kini bertanggal lebih tua.
     *
     * @param  list<array{jumlah:int,harga:int,efektif:string,dibuat:string}>  $layer
     * @return list<array{jumlah:int,harga:int,efektif:string,dibuat:string}>
     */
    private function potongTersedia(array $layer, int $qty, string $tanggal, string $waktu): array
    {
        $butuh = max(0, $qty);
        $sisa = [];

        foreach ($layer as $l) {
            $tersedia = $l['efektif'] <= $tanggal && $l['dibuat'] <= $waktu;

            if ($butuh > 0 && $tersedia) {
                if ($butuh >= $l['jumlah']) {
                    $butuh -= $l['jumlah'];

                    continue;
                }

                $l['jumlah'] -= $butuh;
                $butuh = 0;
            }

            $sisa[] = $l;
        }

        return $sisa;
    }

    /**
     * Ambil $qty unit dari layer tertua; layer termutasi.
     *
     * @param  list<array{jumlah:int,harga:int,efektif:string,dibuat:string}>  $layer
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
     * @param  list<array{jumlah:int,harga:int,efektif:string,dibuat:string}>  $layer
     */
    private function hargaCadangan(Barang $barang, array $layer): int
    {
        if ($layer !== []) {
            return $layer[count($layer) - 1]['harga'];
        }

        return $barang->hargaSatuanTerakhir();
    }
}
