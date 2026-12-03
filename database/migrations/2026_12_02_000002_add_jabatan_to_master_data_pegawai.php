<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Acuan menyimpan `pegawai.jabatan` sebagai teks bebas per orang
     * (`data_pegawai.php:102-119,176-180`). Penugasan struktural tetap ada di
     * tabelnya sendiri; kolom ini hanya untuk paritas kolom JABATAN.
     */
    public function up(): void
    {
        Schema::table('master_data_pegawai', function (Blueprint $table) {
            $table->string('jabatan', 100)->nullable()->after('pangkat_golongan');
        });
    }

    public function down(): void
    {
        Schema::table('master_data_pegawai', function (Blueprint $table) {
            $table->dropColumn('jabatan');
        });
    }
};
