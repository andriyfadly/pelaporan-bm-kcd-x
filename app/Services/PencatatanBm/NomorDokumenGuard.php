<?php

namespace App\Services\PencatatanBm;

use App\Models\PencatatanBm\Dokumen;
use Illuminate\Validation\ValidationException;

/**
 * Penjaga nomor dokumen inventaris. Acuan hanya menolak serial yang masih
 * menempel pada dokumen lain (`rekapan_ba.php:19-26`); serial yang nomornya
 * sudah dikosongkan boleh dipakai lagi (`:39-47`).
 *
 * Pemanggil wajib berada di dalam transaksi dan sudah mengunci baris sekolah
 * sebagai mutex, supaya dua request bersamaan tidak lolos bersamaan.
 */
class NomorDokumenGuard
{
    public function pastikanTersedia(string $sekolahId, string $jenis, string $nomor, ?string $excludeId = null): void
    {
        $nomor = trim($nomor);

        if ($nomor === '') {
            return;
        }

        $serial = explode('/', $nomor)[0];

        $nomorAktif = Dokumen::query()
            ->where('sekolah_id', $sekolahId)
            ->where('jenis', $jenis)
            ->whereNotNull('nomor')
            ->when($excludeId !== null, fn ($q) => $q->whereKeyNot($excludeId))
            ->pluck('nomor');

        // Bandingkan di PHP: `split_part` khusus PostgreSQL dan suite test
        // berjalan di SQLite.
        $bentrok = $nomorAktif->contains(
            fn (string $aktif): bool => explode('/', trim($aktif))[0] === $serial,
        );

        if ($bentrok) {
            throw ValidationException::withMessages([
                'nomor' => "Peringatan: Nomor urut {$serial} sudah pernah di-inputkan sebelumnya pada dokumen lain!",
            ]);
        }
    }
}
