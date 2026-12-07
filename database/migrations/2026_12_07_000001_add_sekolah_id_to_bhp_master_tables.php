<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Master BHP dimiliki per sekolah.
 *
 * Sebelumnya `bhp_{dana}_barang`, `bhp_{dana}_kode_rekening`, `bhp_penyedia`,
 * dan `bhp_{dana}_settings` dipakai bersama semua sekolah, sehingga operator
 * sekolah mana pun bisa mengubah/menghapus master sekolah lain. Migrasi ini:
 *
 * 1. menambah `sekolah_id` (nullable dulu agar data lama bisa diisi),
 * 2. menetapkan data lama ke satu sekolah pemilik data historis (NPSN anchor),
 * 3. memindahkan unique global (`kode`, `nama`, singleton settings) menjadi
 *    unique per sekolah, dan
 * 4. di PostgreSQL menjadikan `sekolah_id` NOT NULL + FK; SQLite (test) hanya
 *    mendapat kolom, index, dan unique per sekolah karena ALTER COLUMN/FK
 *    tidak didukung in place.
 */
return new class extends Migration
{
    /** NPSN sekolah pemilik data master historis. */
    private const NPSN_PEMILIK = '20246369';

    public function up(): void
    {
        foreach (['bos', 'bopd'] as $dana) {
            $this->tambahSekolah("bhp_{$dana}_kode_rekening", ['kode']);
            $this->tambahSekolah("bhp_{$dana}_barang");
        }

        $this->tambahSekolah('bhp_penyedia', ['nama']);

        foreach (['bos', 'bopd'] as $dana) {
            $this->tambahSekolah("bhp_{$dana}_settings", null, 'is_singleton');
        }
    }

    public function down(): void
    {
        foreach (['bos', 'bopd'] as $dana) {
            $this->hapusSekolah("bhp_{$dana}_settings");
            $this->hapusSekolah("bhp_{$dana}_barang");
            $this->hapusSekolah("bhp_{$dana}_kode_rekening");
        }

        $this->hapusSekolah('bhp_penyedia');
    }

    /**
     * Sekolah pemilik data master yang sudah ada. Instalasi baru menjalankan
     * migrasi sebelum seeder sekolah, jadi tabel master yang masih kosong tidak
     * butuh backfill; hanya data yang benar-benar ada yang menuntut pemilik.
     */
    private function sekolahPemilik(): string
    {
        $sekolahId = DB::table('master_data_sekolah')->where('npsn', self::NPSN_PEMILIK)->value('id');

        if (is_string($sekolahId) && $sekolahId !== '') {
            return $sekolahId;
        }

        $pertama = DB::table('master_data_sekolah')->orderBy('created_at')->orderBy('id')->value('id');

        if (! is_string($pertama) || $pertama === '') {
            throw new RuntimeException('Data master BHP sudah berisi tetapi tabel sekolah kosong. Jalankan KodeSekolahSeeder sebelum migrasi ini.');
        }

        return $pertama;
    }

    /**
     * @param  list<string>|null  $uniqueLama  Kolom unique global yang dipindah menjadi unique per sekolah.
     * @param  string|null  $uniqueParsial  Kolom unique parsial (settings singleton).
     */
    private function tambahSekolah(string $tabel, ?array $uniqueLama = null, ?string $uniqueParsial = null): void
    {
        if (! Schema::hasColumn($tabel, 'sekolah_id')) {
            Schema::table($tabel, fn (Blueprint $table) => $table->foreignUuid('sekolah_id')->nullable()->index());
        }

        if (DB::table($tabel)->whereNull('sekolah_id')->exists()) {
            DB::table($tabel)->whereNull('sekolah_id')->update(['sekolah_id' => $this->sekolahPemilik()]);
        }

        if ($uniqueLama !== null) {
            $this->dropUnique($tabel, $uniqueLama);
            Schema::table($tabel, fn (Blueprint $table) => $table->unique(['sekolah_id', ...$uniqueLama]));
        }

        if ($uniqueParsial !== null) {
            $this->dropUnique($tabel, [$uniqueParsial], parsial: true);
            DB::statement("CREATE UNIQUE INDEX {$tabel}_sekolah_singleton_unique ON {$tabel} (sekolah_id) WHERE {$uniqueParsial}");
        }

        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table($tabel, function (Blueprint $table): void {
            $table->uuid('sekolah_id')->nullable(false)->change();
            $table->foreign('sekolah_id')->references('id')->on('master_data_sekolah')->cascadeOnDelete();
        });
    }

    private function hapusSekolah(string $tabel): void
    {
        if (! Schema::hasColumn($tabel, 'sekolah_id')) {
            return;
        }

        if (DB::connection()->getDriverName() !== 'sqlite') {
            // CASCADE melepas FK dan semua index unique yang memakai kolom ini.
            DB::statement("ALTER TABLE {$tabel} DROP COLUMN sekolah_id CASCADE");

            return;
        }

        $index = DB::table('sqlite_master')
            ->where('type', 'index')
            ->where('tbl_name', $tabel)
            ->whereNotNull('sql')
            ->where('sql', 'like', '%sekolah_id%')
            ->pluck('name');

        foreach ($index as $nama) {
            DB::statement('DROP INDEX IF EXISTS "'.$nama.'"');
        }

        Schema::table($tabel, fn (Blueprint $table) => $table->dropColumn('sekolah_id'));
    }

    /**
     * @param  list<string>  $kolom
     */
    private function dropUnique(string $tabel, array $kolom, bool $parsial = false): void
    {
        $nama = $this->namaUnique($tabel, $kolom);

        if ($nama === null) {
            return;
        }

        if ($parsial || DB::connection()->getDriverName() === 'sqlite') {
            DB::statement("DROP INDEX IF EXISTS {$nama}");

            return;
        }

        Schema::table($tabel, fn (Blueprint $table) => $table->dropUnique($nama));
    }

    /**
     * Nama index unique aktual dari katalog database, bukan tebakan konvensi:
     * sebagian tabel hasil rename masih memakai nama lama (mis. bhp_settings_*).
     *
     * @param  list<string>  $kolom
     */
    private function namaUnique(string $tabel, array $kolom): ?string
    {
        $definisi = DB::connection()->getDriverName() === 'sqlite'
            ? DB::table('sqlite_master')
                ->where('type', 'index')
                ->where('tbl_name', $tabel)
                ->whereNotNull('sql')
                ->get(['name as indexname', 'sql as indexdef'])
            : DB::table('pg_indexes')
                ->where('schemaname', 'public')
                ->where('tablename', $tabel)
                ->get(['indexname', 'indexdef']);

        foreach ($definisi as $row) {
            $def = (string) $row->indexdef;

            if (! str_contains(strtoupper($def), 'UNIQUE')) {
                continue;
            }

            $cocok = true;
            foreach ($kolom as $k) {
                if (! preg_match('/(\(|, |\b)'.preg_quote($k, '/').'\b/', $def)) {
                    $cocok = false;
                    break;
                }
            }

            if ($cocok) {
                return (string) $row->indexname;
            }
        }

        return null;
    }
};
