<?php

namespace App\Support\PencatatanBm;

use Illuminate\Support\Collection;

/**
 * Pecah baris laporan lebar menjadi beberapa `<table>` untuk DomPDF.
 *
 * DomPDF menaikkan memori hampir linear terhadap jumlah sel **dalam satu
 * tabel**: 559 baris × 18 kolom = 352 MB, sedangkan 3.000 baris butuh
 * 3.995 MB (diukur 2026-12-22). Memecah tabel tiap 100 baris menurunkan angka
 * itu ~4× (3.000 baris: 984 MB) tanpa mengubah satu sel pun.
 *
 * Syarat visual: setiap tabel setelah yang pertama wajib memakai
 * `page-break-before: always`. Tanpa itu DomPDF mengulang `<thead>` di tengah
 * halaman saat tabel berikutnya kebetulan muat di halaman yang sama (terukur
 * 11 header untuk 9 halaman). Dengan pemisah halaman hasilnya tetap satu
 * header per halaman persis seperti tabel tunggal.
 */
final class PecahBarisPdf
{
    /** Jumlah baris per tabel. Diukur: 100 lebih hemat dari 50/200/500. */
    public const PER_TABEL = 100;

    /**
     * @template T
     *
     * @param  Collection<int, T>|array<int, T>  $baris
     * @return array<int, array<int, T>>
     */
    public static function kelompok(Collection|array $baris, int $perTabel = self::PER_TABEL): array
    {
        $baris = $baris instanceof Collection ? $baris->values()->all() : array_values($baris);

        if ($baris === []) {
            return [];
        }

        return array_chunk($baris, max(1, $perTabel));
    }

    /**
     * Apakah tabel ini bukan yang pertama (butuh pemisah halaman).
     */
    public static function butuhPemisahHalaman(int $indeks): bool
    {
        return $indeks > 0;
    }

    /**
     * Pecah daftar grup ber-`rowspan` (mis. Sensus per pegawai) menjadi
     * potongan tabel. Grup tidak dipecah kecuali ukurannya sendiri melebihi
     * `$perTabel`; dalam kasus itu grup dipotong dan nama grupnya diulang pada
     * potongan berikutnya supaya `rowspan` tetap menutup baris yang benar.
     *
     * Semua kunci lain pada grup (mis. `nomor`) ikut disalin apa adanya.
     *
     * @param  array<int, array<string, mixed>>  $grup  setiap grup wajib punya kunci `rows`
     * @return array<int, array<int, array<string, mixed>>>
     */
    public static function kelompokkanGrup(array $grup, int $perTabel = self::PER_TABEL): array
    {
        $perTabel = max(1, $perTabel);
        $potongan = [];
        $sekarang = [];
        $terisi = 0;

        foreach ($grup as $satu) {
            $sisa = $satu['rows'];
            $atribut = $satu;
            unset($atribut['rows']);

            while ($sisa !== []) {
                $muat = $perTabel - $terisi;

                // Grup muat utuh di sisa ruang tabel sekarang: masukkan apa
                // adanya supaya `rowspan` tidak terbelah ke tabel berikutnya.
                if (count($sisa) <= $muat) {
                    $sekarang[] = $atribut + ['rows' => $sisa];
                    $terisi += count($sisa);
                    $sisa = [];

                    break;
                }

                // Tidak muat utuh: tutup tabel dengan sisa ruang (bila ada),
                // lalu lanjutkan grup yang sama di tabel berikutnya.
                if ($muat > 0) {
                    $potong = array_splice($sisa, 0, $muat);
                    $sekarang[] = $atribut + ['rows' => $potong];
                }

                $potongan[] = $sekarang;
                $sekarang = [];
                $terisi = 0;
            }
        }

        if ($sekarang !== []) {
            $potongan[] = $sekarang;
        }

        return $potongan;
    }
}
