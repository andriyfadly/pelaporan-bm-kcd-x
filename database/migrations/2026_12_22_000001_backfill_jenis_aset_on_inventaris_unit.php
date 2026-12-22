<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Backfill `inventaris_unit.jenis_aset` dari katalog kode barang.
 *
 * Kolomnya sudah ada di skema, tetapi baris lama (impor langsung dan
 * sinkronisasi periode sebelum kolom ini terisi) tersimpan tanpa nilai sehingga
 * modal Edit dan label cetak menampilkan field kosong meski kodenya dikenal
 * katalog.
 *
 * Idempoten: hanya baris NULL/'' disentuh, dan hanya kode yang punya
 * `jenis_aset` di `master_data_kode_barang`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $kodeTanpaJenis = DB::table('inventaris_unit')
            ->where(fn ($query) => $query->whereNull('jenis_aset')->orWhere('jenis_aset', ''))
            ->distinct()
            ->pluck('kode_barang');

        foreach ($kodeTanpaJenis as $kode) {
            $jenisAset = DB::table('master_data_kode_barang')
                ->where('kode_barang', $kode)
                ->value('jenis_aset');

            if (blank($jenisAset)) {
                continue;
            }

            DB::table('inventaris_unit')
                ->where('kode_barang', $kode)
                ->where(fn ($query) => $query->whereNull('jenis_aset')->orWhere('jenis_aset', ''))
                ->update(['jenis_aset' => $jenisAset]);
        }
    }

    public function down(): void
    {
        // Nilai hasil derivasi katalog; membiarkannya terisi aman.
    }
};
