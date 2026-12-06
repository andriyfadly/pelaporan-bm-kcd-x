<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nilai pengeluaran FIFO disimpan eksak per baris pengajuan.
 *
 * `harga_satuan` saja tidak cukup: satu baris bisa memakan lebih dari satu
 * layer penerimaan dengan harga berbeda, sehingga nilai sebenarnya bukan
 * kuantitas x satu harga. `nilai_total` menyimpan hasil FIFO apa adanya,
 * `harga_satuan` menjadi rata-rata per unit untuk ditampilkan.
 *
 * Nullable: baris lama (sebelum FIFO) tetap memakai `jumlah x harga_satuan`.
 */
return new class extends Migration
{
    /** @var list<string> Nama tabel fisik memakai sumber dana huruf kecil. */
    private array $dana = ['bos', 'bopd'];

    public function up(): void
    {
        foreach ($this->dana as $dana) {
            Schema::table("bhp_{$dana}_pengajuan_detail", function (Blueprint $table): void {
                $table->unsignedBigInteger('nilai_total')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->dana as $dana) {
            Schema::table("bhp_{$dana}_pengajuan_detail", function (Blueprint $table): void {
                $table->dropColumn('nilai_total');
            });
        }
    }
};
