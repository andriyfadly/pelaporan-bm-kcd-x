<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Master\Sekolah;
use App\Models\User;
use Illuminate\Http\Request;

trait ResolvesSekolah
{
    /**
     * Tenant scoping ketat: user sekolah selalu dipaksa ke sekolahnya sendiri,
     * input sekolah_id dari request diabaikan. Hanya admin (tanpa sekolah_id)
     * yang boleh memilih sekolah via parameter.
     */
    protected function resolveSekolahId(Request $request): ?string
    {
        $user = $request->user();

        if ($this->isSekolahUser($user)) {
            if ($user->sekolah_id) {
                return $user->sekolah_id;
            }

            abort(403, 'Akun Anda belum terhubung ke sekolah mana pun.');
        }

        if ($user->sekolah_id) {
            return $user->sekolah_id;
        }

        return $request->input('sekolah_id') ?: null;
    }

    /**
     * Sama seperti resolveSekolahId(), tetapi WAJIB menghasilkan sekolah.
     * Dipakai domain yang tidak mengenal pool pusat (stok/saldo awal BHP):
     * pemakaian data lintas sekolah tanpa konteks sekolah harus ditolak.
     */
    protected function resolveSekolahIdWajib(Request $request): string
    {
        $sekolahId = $this->resolveSekolahId($request);

        if ($sekolahId === null || trim((string) $sekolahId) === '') {
            abort(422, 'Operasi ini memerlukan konteks sekolah. Pilih sekolah terlebih dahulu.');
        }

        return (string) $sekolahId;
    }

    protected function isSekolahUser(User $user): bool
    {
        return $user->hasRole(['operator_sekolah', 'bendahara_sekolah', 'operator_divisi']) || (bool) $user->sekolah_id;
    }

    /**
     * Konteks sekolah halaman master:
     * - user sekolah terkunci ke sekolahnya sendiri (query string diabaikan),
     * - admin KCD boleh memilih sekolah lewat `sekolah_id`; tanpa pilihan ia
     *   melihat seluruh sekolah tetapi tidak bisa menulis.
     */
    protected function sekolahDipilih(Request $request, ?string $sekolahId): ?string
    {
        return $this->isSekolahUser($request->user())
            ? $sekolahId
            : ($request->input('sekolah_id') ?: null);
    }

    /** @return list<array{id:string,nama_sekolah:string,npsn:string|null}> */
    protected function sekolahOptions(): array
    {
        return Sekolah::orderBy('nama_sekolah')
            ->get(['id', 'nama_sekolah', 'npsn'])
            ->map(fn (Sekolah $s): array => [
                'id' => $s->id,
                'nama_sekolah' => $s->nama_sekolah,
                'npsn' => $s->npsn,
            ])
            ->all();
    }
}
