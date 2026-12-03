<?php

namespace App\Support\PencatatanBm;

use App\Models\PencatatanBm\InventarisUnit;

/**
 * Kunci batch pengadaan: unit inventaris yang berasal dari satu baris pembelian
 * berbagi `pembelian_id`, sehingga `volume_pengadaan` = jumlah unit dalam
 * kelompoknya (acuan menyimpannya di `data_barang.volume`). Dipakai daftar
 * inventaris, grid Buku Penyaluran dan Rekap Penyaluran PDF supaya semuanya
 * menghitung batch dengan aturan yang sama.
 *
 * Unit lama di-backfill migrasi dengan id-nya sendiri, jadi null hanya muncul
 * untuk baris yang dibuat sebelum migrasi sempat berjalan.
 */
final class KelompokPengadaan
{
    public static function kunci(InventarisUnit $unit): string
    {
        return $unit->pembelian_id !== null && $unit->pembelian_id !== ''
            ? (string) $unit->pembelian_id
            : 'legacy-'.$unit->id;
    }
}
