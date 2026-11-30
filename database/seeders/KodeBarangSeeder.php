<?php

namespace Database\Seeders;

use App\Models\Master\KodeBarang;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Katalog kode barang standar (12.942 baris, sumber `storage/db_inventaris.sql`
 * legacy yang di-commit sebagai `database/data/kode_barang.sql.gz`).
 *
 * Autocomplete inventaris mencari kode leaf di tabel ini. Tanpa seeder ini
 * database baru (termasuk staging) kosong, sehingga pencarian kode seperti
 * "1.3" tidak pernah menemukan apa pun walau kodenya ada di katalog legacy.
 *
 * Format dump sama dengan `app:migrasi-data-lama`, hanya sumbernya file bundle.
 */
class KodeBarangSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/kode_barang.sql.gz');
        $sql = $this->baca($path);

        // Kode barang di-dump dalam 27 batch INSERT terpisah; parse semuanya.
        preg_match_all("/INSERT INTO `kode_barang`[^V]+VALUES\s*(.*?);\s*(?:\n|$)/s", $sql, $blok);
        if (empty($blok[1])) {
            throw new RuntimeException("Katalog kode barang tidak ditemukan di {$path}.");
        }

        $payload = [];
        $dilihat = [];
        foreach ($blok[1] as $blokSql) {
            preg_match_all("/\((\d+),\s*'([^']*)',\s*'((?:[^'\\\\]|\\\\.)*)',\s*'([^']*)',\s*'([^']*)',\s*(\d+)\)/", $blokSql, $rows, PREG_SET_ORDER);

            foreach ($rows as $row) {
                $kode = trim($row[2]);
                if ($kode === '' || str_starts_with($kode, '#') || isset($dilihat[$kode])) {
                    continue;
                }
                $dilihat[$kode] = true;

                $payload[] = [
                    'kode_barang' => $kode,
                    'uraian' => trim($row[3]) !== '' ? trim($row[3]) : '-',
                    'kodering_aset' => trim($row[4]) !== '' ? trim($row[4]) : null,
                    'jenis_aset' => trim($row[5]) !== '' ? trim($row[5]) : null,
                    'umur_ekonomis' => (int) $row[6],
                    'satuan' => null,
                ];
            }
        }

        foreach (array_chunk($payload, 500) as $chunk) {
            KodeBarang::upsert(
                $chunk,
                ['kode_barang'],
                ['uraian', 'kodering_aset', 'jenis_aset', 'umur_ekonomis', 'satuan']
            );
        }

        $this->command?->info('Katalog kode barang: '.count($payload).' baris (total '.KodeBarang::count().').');
    }

    private function baca(string $path): string
    {
        if (! is_file($path)) {
            throw new RuntimeException("File katalog {$path} tidak ditemukan.");
        }

        $sql = gzdecode((string) file_get_contents($path));
        if ($sql === false) {
            throw new RuntimeException("File katalog {$path} bukan gzip yang valid.");
        }

        return $sql;
    }
}
