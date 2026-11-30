<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Concerns\SearchesText;
use App\Http\Controllers\Controller;
use App\Models\Master\Sekolah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Daftar kode sekolah (sub pengguna barang), paritas `kode_sekolah.php`.
 * Halaman lintas sekolah dan hanya-baca: data diisi lewat seeder/impor, bukan
 * dari UI, sehingga tidak ada aksi tulis di sini.
 */
class KodeSekolahController extends Controller
{
    use SearchesText;

    public function index(Request $request): Response
    {
        $cari = trim((string) $request->input('search', ''));

        $sekolah = Sekolah::query()
            ->when($cari !== '', fn (Builder $q) => $this->whereAnyLike(
                $q,
                ['nama_sekolah', 'kode_sub_pengguna'],
                $cari,
            ))
            ->orderBy('nama_sekolah')
            ->get(['id', 'nama_sekolah', 'kota_kab', 'kode_sub_pengguna', 'kode_wilayah']);

        return Inertia::render('MasterData/KodeSekolah/Index', [
            'sekolah' => $sekolah->map(fn (Sekolah $s, int $index): array => [
                'id' => $s->id,
                'no' => $index + 1,
                'nama_sekolah' => $s->nama_sekolah,
                'kota_kab' => $s->kota_kab,
                'kode_sub_pengguna' => $s->kode_sub_pengguna,
                'kode_wilayah' => $s->kode_wilayah,
            ])->values()->all(),
            'ringkasan' => [
                'total' => Sekolah::count(),
                'ditampilkan' => $sekolah->count(),
                'kota' => Sekolah::query()->distinct()->count('kota_kab'),
            ],
            'filter' => ['search' => $cari],
        ]);
    }
}
