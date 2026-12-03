<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Koordinator divisi mengikuti acuan `sistem-manajemen-aset`: penugasan
     * (`position_holder`) punya `divisi_id` dan satu `position_type`
     * koordinator per divisi. Di sini penugasan tetap di
     * `master_data_penugasan_pegawai` (riwayat periode, PLT/PLH), cukup
     * ditambah `divisi_id`.
     *
     * Unique "satu pemegang efektif" harus dipecah. Index lama
     * `(sekolah_id, jabatan_id) WHERE selesai_menjabat IS NULL` membuat satu
     * sekolah hanya bisa punya SATU koordinator padahal tiap divisi punya
     * sendiri. Versi baru menambah `COALESCE(divisi_id, '…0')` karena
     * PostgreSQL dan SQLite menganggap NULL berbeda di unique index — tanpa
     * COALESCE, sekolah bisa punya dua kepala sekolah aktif.
     *
     * Catatan driver: di PostgreSQL index `…_mulai_menjabat_unique` lahir dari
     * `$table->unique([...])` sehingga dimiliki sebuah CONSTRAINT; `DROP INDEX`
     * ditolak (`2BP01: dependent objects still exist`) dan constraint-nya yang
     * harus di-drop. SQLite menyimpannya sebagai index biasa (tanpa constraint
     * bernama), jadi drop per-driver. Down mengembalikan bentuk semula.
     */
    public function up(): void
    {
        Schema::table('master_data_penugasan_pegawai', function (Blueprint $table) {
            $table->foreignUuid('divisi_id')->nullable()->index();
            $table->foreign('divisi_id', 'master_data_penugasan_divisi_fk')
                ->references('id')
                ->on('bhp_divisi')
                // Divisi dihapus = penugasan koordinatornya ikut hilang; jabatan
                // lain tidak pernah punya divisi_id sehingga tidak tersentuh.
                ->cascadeOnDelete();
        });

        // Dua unique index lama menganggap divisi tidak ada:
        // 1. `(sekolah_id, jabatan_id) WHERE selesai_menjabat IS NULL` —
        //    satu pemegang per jabatan per sekolah.
        // 2. `(sekolah_id, jabatan_id, mulai_menjabat)` — menolak dua
        //    koordinator berbeda divisi yang mulai pada hari yang sama.
        // Keduanya dipecah dengan COALESCE(divisi_id, sentinel): NULL unik di
        // PostgreSQL/SQLite, jadi sentinel dipakai agar jabatan tanpa divisi
        // tetap satu pemegang.
        // `…_satu_aktif` selalu dibuat lewat CREATE UNIQUE INDEX mentah → index
        // biasa di kedua driver. Pasangannya lahir dari Blueprint::unique sehingga
        // di PostgreSQL harus lewat DROP CONSTRAINT.
        DB::statement('DROP INDEX IF EXISTS master_data_penugasan_satu_aktif');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE master_data_penugasan_pegawai DROP CONSTRAINT IF EXISTS master_data_penugasan_pegawai_sekolah_id_jabatan_id_mulai_menja');
        } else {
            DB::statement('DROP INDEX IF EXISTS master_data_penugasan_pegawai_sekolah_id_jabatan_id_mulai_menjabat_unique');
        }

        DB::statement(
            'CREATE UNIQUE INDEX master_data_penugasan_satu_aktif '
            .'ON master_data_penugasan_pegawai '
            ."(sekolah_id, jabatan_id, COALESCE(divisi_id, '00000000-0000-0000-0000-000000000000')) "
            .'WHERE selesai_menjabat IS NULL'
        );

        DB::statement(
            'CREATE UNIQUE INDEX master_data_penugasan_periode_unik '
            .'ON master_data_penugasan_pegawai '
            ."(sekolah_id, jabatan_id, COALESCE(divisi_id, '00000000-0000-0000-0000-000000000000'), mulai_menjabat)"
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS master_data_penugasan_periode_unik');
        DB::statement('DROP INDEX IF EXISTS master_data_penugasan_satu_aktif');

        DB::statement(
            'CREATE UNIQUE INDEX master_data_penugasan_satu_aktif '
            .'ON master_data_penugasan_pegawai (sekolah_id, jabatan_id) '
            .'WHERE selesai_menjabat IS NULL'
        );

        // Kembalikan ke bentuk semula per driver: PostgreSQL memakai UNIQUE
        // constraint (bukan index telanjang) agar `down` idempoten balik ke atas.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE master_data_penugasan_pegawai '
                .'ADD CONSTRAINT master_data_penugasan_pegawai_sekolah_id_jabatan_id_mulai_menja '
                .'UNIQUE (sekolah_id, jabatan_id, mulai_menjabat)'
            );
        } else {
            DB::statement(
                'CREATE UNIQUE INDEX master_data_penugasan_pegawai_sekolah_id_jabatan_id_mulai_menjabat_unique '
                .'ON master_data_penugasan_pegawai (sekolah_id, jabatan_id, mulai_menjabat)'
            );
        }

        Schema::table('master_data_penugasan_pegawai', function (Blueprint $table) {
            $table->dropForeign('master_data_penugasan_divisi_fk');
            $table->dropColumn('divisi_id');
        });
    }
};
