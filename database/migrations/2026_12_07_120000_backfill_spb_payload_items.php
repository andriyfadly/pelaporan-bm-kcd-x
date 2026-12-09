<?php

use App\Models\DistribusiBhp\Dokumen;
use App\Services\DistribusiBhp\DokumenService;
use App\Support\DistribusiBhp\SumberDana;
use Illuminate\Database\Migrations\Migration;

/**
 * Backfill snapshot `payload['items']` dokumen lama.
 *
 * Sebelum snapshot diperkenalkan, Surat Permintaan dan Buku Pengeluaran/
 * Penyaluran tidak menyimpan baris cetak. Reprint-nya menghitung ulang dari
 * data live, sehingga angka dokumen bertanggal lama bisa berubah setelah ada
 * pengeluaran/penerimaan lain (termasuk yang bertanggal mundur).
 *
 * Migrasi ini membekukan angkanya sekali. Idempoten: dokumen yang sudah punya
 * items dilewati, dan kegagalan per dokumen hanya dicatat tanpa membatalkan
 * seluruh migrasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (SumberDana::SEMUA as $dana) {
            SumberDana::dengan($dana, function (): void {
                $service = app(DokumenService::class);

                Dokumen::query()
                    ->whereIn('jenis', ['surat_permintaan', 'buku_pengeluaran', 'buku_penyaluran'])
                    ->with('pengajuan.details.barang')
                    ->get()
                    ->each(function (Dokumen $dokumen) use ($service): void {
                        try {
                            if ($dokumen->jenis === 'surat_permintaan') {
                                $service->backfillSuratPermintaan($dokumen);
                            } else {
                                $service->backfillItemsBuku($dokumen);
                            }
                        } catch (Throwable $e) {
                            // Data lama bisa kehilangan relasi; lewati dokumen
                            // itu, jangan gagalkan seluruh migrasi.
                            report($e);
                        }
                    });
            });
        }
    }

    public function down(): void
    {
        // Backfill data tidak dibalik: snapshot lama tidak pernah tersimpan,
        // dan menghapus items hanya mengembalikan masalah reprint berubah.
    }
};
