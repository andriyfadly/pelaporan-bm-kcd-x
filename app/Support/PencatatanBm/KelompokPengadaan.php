<?php

namespace App\Support\PencatatanBm;

use App\Models\PencatatanBm\InventarisUnit;

/**
 * Kunci batch pengadaan: unit inventaris yang berasal dari satu baris pembelian
 * berbagi atribut ini, sehingga `volume_pengadaan` = jumlah unit dalam
 * kelompoknya (acuan menyimpannya di `data_barang.volume`). Dipakai grid Buku
 * Penyaluran dan Rekap Penyaluran PDF supaya keduanya menghitung batch dengan
 * aturan yang sama.
 */
final class KelompokPengadaan
{
    public static function kunci(InventarisUnit $unit): string
    {
        return implode('|', [
            $unit->kode_barang,
            $unit->tahun_perolehan,
            $unit->bulan_perolehan,
            $unit->tanggal_perolehan?->format('Y-m-d'),
            $unit->harga_satuan,
            $unit->nama_barang,
            $unit->merk_tipe,
            $unit->asal_perolehan,
        ]);
    }
}
