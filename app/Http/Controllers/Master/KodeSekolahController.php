<?php

namespace App\Http\Controllers\Master;

use App\Exports\TemplateExport;
use App\Http\Controllers\Concerns\ImportsBaris;
use App\Http\Controllers\Concerns\SearchesText;
use App\Http\Controllers\Controller;
use App\Models\Master\Sekolah;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Daftar kode sekolah (sub pengguna barang), paritas `kode_sekolah.php`:
 * ringkasan empat kartu, unduh template, impor Excel, pencarian, dan Reset.
 */
class KodeSekolahController extends Controller
{
    use ImportsBaris, SearchesText;

    public function index(Request $request): Response
    {
        $cari = trim((string) $request->input('search', ''));

        $sekolah = Sekolah::query()
            ->when($cari !== '', fn (Builder $q) => $this->whereAnyLike(
                $q,
                ['nama_sekolah', 'kode_sub_pengguna'],
                $cari,
            ))
            // Acuan mengurut `kode_sub_pengguna ASC` (`kode_sekolah.php:30-36`).
            ->orderBy('kode_sub_pengguna')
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
                // Kartu acuan keempat (`kode_sekolah.php:11-28`).
                'terakhir' => Sekolah::query()->latest('created_at')->latest('id')->value('nama_sekolah'),
            ],
            'filter' => ['search' => $cari],
        ]);
    }

    /** Template impor dengan header yang dibaca `import()`. */
    public function template(): BinaryFileResponse
    {
        return Excel::download(
            new TemplateExport(
                // Header persis `template_kode_sekolah.xlsx` acuan.
                ['NO', 'NAMA SEKOLAH', 'KOTA / KAB', 'KODE SUB PENGGUNA BARANG (SEKOLAH)'],
                collect([[1, 'SMKN 1 Contoh', 'Kota Bandung', '02010101']]),
            ),
            'template_kode_sekolah.xlsx',
        );
    }

    /** Impor baris `no_urut, nama_sekolah, kota_kab, kode_sub_pengguna`. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
        ]);

        $rows = $this->barisImpor($request->file('file'));

        if ($rows->count() > 1000) {
            return back()->with('error', 'Berkas terlalu besar: maksimal 1000 baris data per impor.');
        }

        $jumlah = DB::transaction(function () use ($rows): int {
            $jumlah = 0;

            foreach ($rows as $row) {
                $nama = trim((string) ($row[1] ?? ''));

                if ($nama === '') {
                    continue;
                }

                Sekolah::create([
                    'no_urut' => is_numeric($row[0] ?? null) ? (int) $row[0] : null,
                    'nama_sekolah' => $nama,
                    'kota_kab' => trim((string) ($row[2] ?? '')) ?: null,
                    'kode_sub_pengguna' => trim((string) ($row[3] ?? '')) ?: null,
                ]);
                $jumlah++;
            }

            return $jumlah;
        });

        return back()->with('success', "Import berhasil: {$jumlah} sekolah ditambahkan.");
    }
}
