<?php

namespace App\Http\Controllers\DistribusiBhp;

use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Controller;
use App\Models\DistribusiBhp\Penyedia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PenyediaController extends Controller
{
    use ResolvesSekolah;

    public function index(Request $request): Response
    {
        $sekolahId = $this->sekolahDipilih($request, $this->resolveSekolahId($request));

        return Inertia::render('DistribusiBhp/Master/Penyedia/Index', [
            'items' => Penyedia::milik($sekolahId)->orderBy('nama')->paginate(50)->withQueryString(),
            'sekolahId' => $sekolahId,
            'sekolahOptions' => $this->isSekolahUser($request->user()) ? [] : $this->sekolahOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        $validated = $request->validate([
            'nama' => [
                'required', 'string', 'max:255',
                Rule::unique('bhp_penyedia', 'nama')->where('sekolah_id', $sekolahId),
            ],
            'alamat' => ['nullable', 'string', 'max:255'],
            'telepon' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        Penyedia::create([...$validated, 'sekolah_id' => $sekolahId]);

        return back()->with('success', 'Penyedia berhasil ditambahkan.');
    }

    public function update(Request $request, Penyedia $penyedia): RedirectResponse
    {
        $this->pastikanMilik($request, $penyedia->sekolah_id);

        $validated = $request->validate([
            'nama' => [
                'required', 'string', 'max:255',
                Rule::unique('bhp_penyedia', 'nama')
                    ->where('sekolah_id', $penyedia->sekolah_id)
                    ->ignore($penyedia->id),
            ],
            'alamat' => ['nullable', 'string', 'max:255'],
            'telepon' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $penyedia->update($validated);

        return back()->with('success', 'Penyedia berhasil diperbarui.');
    }

    public function destroy(Request $request, Penyedia $penyedia): RedirectResponse
    {
        $this->pastikanMilik($request, $penyedia->sekolah_id);

        if ($penyedia->penerimaan()->exists()) {
            return back()->with('error', 'Penyedia tidak dapat dihapus karena masih dipakai pada penerimaan.');
        }

        $penyedia->delete();

        return back()->with('success', 'Penyedia berhasil dihapus.');
    }

    /** Sekolah lain diperlakukan tidak ada (404). */
    private function pastikanMilik(Request $request, ?string $sekolahPemilik): void
    {
        $sekolahId = $this->resolveSekolahId($request);

        if ($sekolahId !== null && (string) $sekolahId !== (string) $sekolahPemilik) {
            abort(404);
        }
    }
}
