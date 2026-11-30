<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Logo sekolah untuk kop dokumen. Acuan (`data_kop.php`) menyimpan file logo
     * yang diunggah operator; di sini yang disimpan hanya path di disk `public`.
     */
    public function up(): void
    {
        Schema::table('master_data_sekolah', function (Blueprint $table) {
            $table->string('logo_path')->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('master_data_sekolah', function (Blueprint $table) {
            $table->dropColumn('logo_path');
        });
    }
};
