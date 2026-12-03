<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dua kolom yang dibutuhkan paritas literal dengan `data_barang` acuan:
     *
     * - `pembelian_id` — identitas satu baris pembelian. Acuan punya satu baris
     *   `data_barang` per pembelian dengan `volume` N; target menyimpan N unit,
     *   jadi batch-nya perlu kunci stabil. Unit lama di-backfill dengan id-nya
     *   sendiri (satu unit = satu pembelian) supaya tidak ada data yatim.
     * - `keadaan_perolehan` — `data_barang.keadaan_barang`, keadaan barang saat
     *   dibeli. Terpisah dari `kondisi` yang merupakan rincian per unit
     *   (`kondisi_barang_detail.kondisi`).
     *
     * `pembelian_id` sengaja string(64), bukan uuid: unit hasil sinkronisasi
     * memakai `sync-<realisasi_id>` dan nilai itu tidak boleh gagal simpan.
     */
    public function up(): void
    {
        Schema::table('inventaris_unit', function (Blueprint $table) {
            $table->string('pembelian_id', 64)->nullable()->after('realisasi_id');
            $table->string('keadaan_perolehan', 3)->nullable()->after('kondisi');
            $table->index(['sekolah_id', 'pembelian_id'], 'inventaris_unit_sekolah_pembelian_index');
        });

        DB::table('inventaris_unit')
            ->whereNull('pembelian_id')
            ->update(['pembelian_id' => DB::raw('id')]);
    }

    public function down(): void
    {
        Schema::table('inventaris_unit', function (Blueprint $table) {
            $table->dropIndex('inventaris_unit_sekolah_pembelian_index');
            $table->dropColumn(['pembelian_id', 'keadaan_perolehan']);
        });
    }
};
