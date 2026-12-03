<?php

namespace App\Http\Controllers\PencatatanBm;

use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Concerns\SearchesText;
use App\Http\Controllers\Concerns\TenantScope;
use App\Http\Controllers\Controller;
use App\Models\Master\Sekolah;
use App\Models\PencatatanBm\Foto;
use App\Models\PencatatanBm\InventarisUnit;
use App\Services\PencatatanBm\DokumenInventarisService;
use App\Services\PencatatanBm\QrLabelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UnitInventarisController extends Controller
{
    use ResolvesSekolah, SearchesText, TenantScope;

    public function __construct(
        private readonly DokumenInventarisService $dokumen,
        private readonly QrLabelService $qr,
    ) {}

    public function storeFoto(Request $request, InventarisUnit $unit): RedirectResponse
    {
        $this->pastikanSekolahSendiri($request, $unit->sekolah_id);
        Gate::authorize('update', $unit);

        $request->validate([
            'foto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $berkas = $request->file('foto');
        $path = $berkas->store("inventaris/foto/{$unit->sekolah_id}", 'public');

        // Acuan menyimpan satu foto per baris barang (`data_barang.foto`):
        // unggahan baru menggantikan yang lama, bukan menambah riwayat.
        $lama = DB::transaction(function () use ($unit, $berkas, $path, $request): Collection {
            $lama = Foto::where('inventaris_unit_id', $unit->id)->get();

            Foto::where('inventaris_unit_id', $unit->id)->delete();

            $foto = Foto::create([
                'sekolah_id' => $unit->sekolah_id,
                'inventaris_unit_id' => $unit->id,
                'path' => (string) $path,
                'mime' => (string) $berkas->getMimeType(),
                'size' => (int) $berkas->getSize(),
                'checksum' => hash_file('sha256', $berkas->getRealPath()) ?: '',
                'uploaded_by' => $request->user()->id,
            ]);

            $unit->update(['foto_path' => $foto->path]);

            return $lama;
        });

        foreach ($lama as $berkasLama) {
            Storage::disk('public')->delete($berkasLama->path);
        }

        return back()->with('success', 'Foto berhasil diupload!');
    }

    public function foto(Foto $foto): StreamedResponse
    {
        $this->pastikanSekolahSendiri(request(), $foto->sekolah_id);
        Gate::authorize('view', $foto->unit);

        return $this->dokumen->unduhFoto($foto);
    }

    public function qr(InventarisUnit $unit): Response
    {
        $this->pastikanSekolahSendiri(request(), $unit->sekolah_id);

        return response($this->qr->svg($unit), 200, ['Content-Type' => 'image/svg+xml']);
    }

    public function label(InventarisUnit $unit): Response
    {
        $this->pastikanSekolahSendiri(request(), $unit->sekolah_id);

        return $this->dokumen->labelUnit($unit);
    }

    /**
     * Halaman labeling (acuan: cetak_label.php): daftar unit dengan checkbox,
     * cari, dan filter tahun — label dicetak hanya untuk yang dipilih.
     */
    public function halaman(Request $request): InertiaResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);
        $search = trim((string) $request->input('search', ''));
        $tahun = (int) ($request->input('tahun') ?: 0);

        // Acuan mencari `kode_barang.uraian` (join katalog), tanpa batas baris,
        // dan mengurutkan uraian → kode → register (`cetak_label.php:23-29`).
        $units = InventarisUnit::query()
            ->with(['ruang:id,nama_ruang', 'katalog:id,kode_barang,uraian'])
            ->where('sekolah_id', $sekolahId)
            ->whereIn('status', [InventarisUnit::STATUS_AKTIF, InventarisUnit::STATUS_DIKEMBALIKAN])
            ->when($tahun > 0, fn ($q) => $q->where('tahun_perolehan', $tahun))
            ->when($search !== '', fn ($q) => $q->where(fn ($match) => $match
                ->whereLike('merk_tipe', $this->likePattern($search))
                ->orWhereLike('nama_barang', $this->likePattern($search))
                ->orWhereLike('kode_barang', $this->likePattern($search))
                ->orWhereHas('katalog', fn ($catalog) => $catalog->whereLike('uraian', $this->likePattern($search)))))
            ->get()
            ->sortBy(fn (InventarisUnit $unit): array => $this->urutanLabel($unit))
            ->values();

        return Inertia::render('PencatatanBm/Label/Index', [
            'units' => $units->map(fn (InventarisUnit $unit): array => [
                'id' => $unit->id,
                'kode_barang' => $unit->kode_barang,
                'nama_barang' => $unit->nama_barang,
                'uraian' => $unit->katalog?->uraian,
                'merk_tipe' => $unit->merk_tipe,
                'nomor_register' => $unit->nomor_register,
                'tahun_perolehan' => $unit->tahun_perolehan,
                'ruang' => $unit->ruang?->nama_ruang,
                'qr_url' => route('pencatatan-bm.label.qr', $unit),
            ])->all(),
            'sekolah' => $this->sekolah($sekolahId)->only(['kode_wilayah', 'kode_sub_pengguna', 'logo_path']),
            'tahunList' => InventarisUnit::query()
                ->where('sekolah_id', $sekolahId)
                ->distinct()
                ->orderByDesc('tahun_perolehan')
                ->pluck('tahun_perolehan'),
            'filter' => ['search' => $search, 'tahun' => (string) ($tahun ?: '')],
            'canCetak' => $request->user()->can('cetak-inventaris-bm'),
        ]);
    }

    /**
     * Cetak label untuk unit yang dipilih di halaman labeling.
     */
    public function cetakMassal(Request $request): Response
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        $validated = $request->validate([
            'unit_ids' => ['array'],
            'unit_ids.*' => ['uuid', 'distinct', 'exists:inventaris_unit,id'],
        ]);

        $unitIds = $validated['unit_ids'] ?? [];

        if ($unitIds === []) {
            return back()->with('error', 'Silakan pilih minimal satu barang untuk dicetak!');
        }

        $units = InventarisUnit::query()
            ->with('katalog')
            ->where('sekolah_id', $sekolahId)
            ->whereIn('id', $unitIds)
            ->whereIn('status', [InventarisUnit::STATUS_AKTIF, InventarisUnit::STATUS_DIKEMBALIKAN])
            ->get()
            ->sortBy(fn (InventarisUnit $unit): array => $this->urutanLabel($unit))
            ->values();

        if ($units->count() !== count($unitIds)) {
            abort(404);
        }

        return $this->dokumen->labelMassal($this->sekolah($sekolahId), $units);
    }

    /** @return array{string, string, int} */
    private function urutanLabel(InventarisUnit $unit): array
    {
        return [
            mb_strtolower((string) ($unit->katalog->uraian ?? $unit->nama_barang ?? '')),
            (string) $unit->kode_barang,
            (int) $unit->nomor_register,
        ];
    }

    private function sekolah(string $sekolahId): Sekolah
    {
        return Sekolah::findOrFail($sekolahId);
    }
}
