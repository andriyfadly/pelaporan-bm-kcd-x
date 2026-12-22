<?php

namespace App\Support;

use Illuminate\Http\Response;

/**
 * Batas memori untuk permintaan yang merender PDF lewat DomPDF.
 *
 * Kenapa perlu: PHP-FPM memasang `memory_limit = 128M` (nilai produksi
 * `php.ini`), sedangkan DomPDF memakai memori hampir linear terhadap jumlah
 * sel dalam satu tabel. Diukur pada 2026-12-22 (18 kolom, F4 landscape):
 *
 * | Baris | Memori | Waktu  |
 * |-------|--------|--------|
 * | 100   | 100 MB | 0,8 s  |
 * | 300   | 190 MB | 2,7 s  |
 * | 559   | 250 MB | 5,0 s  |
 * | 1.500 | 580 MB | 18 s   |
 * | 3.000 | 1,1 GB | 107 s  |
 *
 * Tanpa batas khusus, laporan 559 baris saja sudah gagal di staging dengan
 * "Allowed memory size of 134217728 bytes exhausted" di `Cellmap::add_frame`.
 * Batas dinaikkan hanya di dalam cakupan ini lalu dikembalikan, sehingga
 * request biasa tetap terlindungi dari kebocoran memori.
 */
final class BatasMemoriPdf
{
    /**
     * Dipakai untuk laporan tabel lebar (Buku Inventaris, Sensus, Rekap
     * Penyaluran). 1.024 MB menutup ±3.000 baris dengan margin ~2×.
     */
    public const LAPORAN_BESAR = '1024M';

    /** Dokumen per unit (BAST, Kartu Barang, Label): puluhan baris saja. */
    public const DOKUMEN = '512M';

    /**
     * Jalankan `$kerja` dengan `memory_limit` yang cukup untuk DomPDF.
     *
     * Nilai lama selalu dikembalikan walau `$kerja` melempar exception, sebab
     * FPM memakai ulang proses untuk request berikutnya.
     *
     * @template T
     *
     * @param  callable(): T  $kerja
     * @return T
     */
    public static function dengan(string $batas, callable $kerja): mixed
    {
        $semula = ini_get('memory_limit');

        // Jangan pernah menurunkan batas yang sudah lebih longgar (mis. CLI
        // `-1` atau `php artisan` dengan 2G): DomPDF hanya butuh naik.
        if (self::lebihLonggar($semula, $batas)) {
            return $kerja();
        }

        ini_set('memory_limit', $batas);

        try {
            return $kerja();
        } finally {
            if (trim($semula) !== '') {
                ini_set('memory_limit', $semula);
            }
        }
    }

    /**
     * Bungkus respons PDF: render terjadi saat `getContent()`/stream, jadi
     * batas harus aktif selama respons dipakai.
     */
    public static function respons(string $batas, callable $kerja): Response
    {
        return self::dengan($batas, $kerja);
    }

    /**
     * `true` bila `$sekarang` sudah memberi ruang lebih besar dari `$usul`.
     * `-1` berarti tanpa batas.
     */
    private static function lebihLonggar(string|false $sekarang, string $usul): bool
    {
        if ($sekarang === false || trim((string) $sekarang) === '-1') {
            return true;
        }

        $nilaiSekarang = self::keByte((string) $sekarang);
        $nilaiUsul = self::keByte($usul);

        return $nilaiSekarang !== null && $nilaiUsul !== null && $nilaiSekarang >= $nilaiUsul;
    }

    private static function keByte(string $nilai): ?int
    {
        $nilai = trim($nilai);

        if ($nilai === '') {
            return null;
        }

        $satuan = strtolower(substr($nilai, -1));
        $angka = (int) $nilai;

        return match ($satuan) {
            'g' => $angka * 1024 ** 3,
            'm' => $angka * 1024 ** 2,
            'k' => $angka * 1024,
            default => $angka,
        };
    }
}
