<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['bos', 'bopd'] as $dana) {
            Schema::table("bhp_{$dana}_dokumen", function (Blueprint $table): void {
                $table->uuid('bhp_pengajuan_id')->nullable()->change();
                $table->foreignUuid('sekolah_id')->nullable()->constrained('master_data_sekolah')->restrictOnDelete();
                $table->index(['sekolah_id', 'jenis', 'tanggal_titimangsa']);
            });
        }
    }

    public function down(): void
    {
        foreach (['bos', 'bopd'] as $dana) {
            if (DB::table("bhp_{$dana}_dokumen")->whereNull('bhp_pengajuan_id')->exists()) {
                throw new RuntimeException('Rollback ditolak: dokumen Stok Opname mandiri masih tersimpan.');
            }
        }

        foreach (['bos', 'bopd'] as $dana) {
            Schema::table("bhp_{$dana}_dokumen", function (Blueprint $table): void {
                $table->dropIndex(['sekolah_id', 'jenis', 'tanggal_titimangsa']);
                $table->dropConstrainedForeignId('sekolah_id');
                $table->uuid('bhp_pengajuan_id')->nullable(false)->change();
            });
        }
    }
};
