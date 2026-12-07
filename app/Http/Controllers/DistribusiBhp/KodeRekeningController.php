<?php

namespace App\Http\Controllers\DistribusiBhp;

use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Controller;
use App\Models\DistribusiBhp\KodeRekening;
use App\Support\DistribusiBhp\KodeBarang;
use App\Support\DistribusiBhp\SumberDana;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class KodeRekeningController extends Controller
{
    use ResolvesSekolah;

    public function index(Request $request): Response
    {
        $sekolahId = $this->sekolahDipilih($request, $this->resolveSekolahId($request));
        $sumberDana = SumberDana::pilih(
            $request->validate([
                'sumber_dana' => ['nullable', Rule::in(SumberDana::SEMUA)],
            ])['sumber_dana'] ?? null,
        );

        return SumberDana::dengan($sumberDana, function () use ($sumberDana, $sekolahId, $request): Response {
            $items = KodeRekening::milik($sekolahId)
                ->orderBy('kode')
                ->paginate(50)
                ->withQueryString();

            return Inertia::render('DistribusiBhp/Master/KodeRekening/Index', [
                'items' => $items,
                'sumberDana' => $sumberDana,
                'sekolahId' => $sekolahId,
                'sekolahOptions' => $this->isSekolahUser($request->user()) ? [] : $this->sekolahOptions(),
                'kodeBarangOptions' => KodeBarang::OPSI,
            ]);
        });
    }

    public function store(Request $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:100'],
            'nama' => ['required', 'string', 'max:255'],
            'kode_barang' => ['nullable', 'string', Rule::in(KodeBarang::kode())],
            'uraian_kode_barang' => ['nullable', 'string', 'max:255'],
            'sumber_dana' => ['required', Rule::in(SumberDana::SEMUA)],
        ]);

        $sumberDana = SumberDana::normalisasi($validated['sumber_dana']);

        return SumberDana::dengan($sumberDana, function () use ($validated, $sumberDana, $sekolahId): RedirectResponse {
            if (KodeRekening::milik($sekolahId)->where('kode', $validated['kode'])->exists()) {
                return back()->withErrors([
                    'kode' => 'Kode rekening sudah ada untuk sumber dana '.$sumberDana.'.',
                ])->withInput();
            }

            KodeRekening::create([
                'sekolah_id' => $sekolahId,
                'kode' => $validated['kode'],
                'nama' => $validated['nama'],
                'kode_barang' => $validated['kode_barang'] ?? null,
                'uraian_kode_barang' => $validated['uraian_kode_barang'] ?? null,
            ]);

            return back()->with('success', 'Kode rekening berhasil ditambahkan.');
        });
    }

    public function batchAssign(Request $request): RedirectResponse
    {
        // Tabel kode rekening dipisah per sumber dana, jadi `exists` harus
        // menunjuk tabel yang benar SEBELUM validasi. Tanpa ini, halaman BOPD
        // yang memposting ke route flat (default BOS) selalu menolak id BOPD
        // dengan "selected id is invalid".
        $sekolahId = $this->resolveSekolahIdWajib($request);
        $sumberDana = SumberDana::pilih($request->input('sumber_dana'));

        $validated = $request->validate([
            'sumber_dana' => ['nullable', Rule::in(SumberDana::SEMUA)],
            'assignments' => ['required', 'array', 'min:1'],
            'assignments.*.id' => [
                'required', 'uuid',
                Rule::exists(SumberDana::tabel('kode_rekening', $sumberDana), 'id')
                    ->where('sekolah_id', $sekolahId),
            ],
            'assignments.*.kode_barang' => ['nullable', 'string', Rule::in(KodeBarang::kode())],
            'assignments.*.uraian_kode_barang' => ['nullable', 'string', 'max:255'],
        ]);

        $count = SumberDana::dengan($sumberDana, function () use ($validated, $sekolahId): int {
            $count = 0;
            foreach ($validated['assignments'] as $assignment) {
                $count += KodeRekening::milik($sekolahId)->whereKey($assignment['id'])->update([
                    'kode_barang' => $assignment['kode_barang'] ?? null,
                    'uraian_kode_barang' => $assignment['uraian_kode_barang'] ?? null,
                ]);
            }

            return $count;
        });

        return back()->with('success', "{$count} kode rekening berhasil di-assign kode barang.");
    }
}
