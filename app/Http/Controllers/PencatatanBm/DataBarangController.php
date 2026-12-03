<?php

namespace App\Http\Controllers\PencatatanBm;

use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Concerns\TenantScope;
use App\Http\Controllers\Controller;
use App\Models\PencatatanBm\InventarisUnit;
use App\Support\PencatatanBm\KelompokPengadaan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman console `data_barang.php` acuan: daftar seluruh pembelian (bukan
 * daftar rincian unit) dengan badan edit terbatas pada keadaan barang, harga
 * satuan, dan keterangan — identitas barang sengaja read-only di acuan.
 */
class DataBarangController extends Controller
{
    use ResolvesSekolah, TenantScope;

    /** Pilihan keadaan barang pada modal edit acuan (`data_barang.php:187-191`). */
    public const KEADAAN_FORM = ['B' => 'Baik', 'KB' => 'Kurang Baik', 'RB' => 'Rusak Berat'];

    public function index(Request $request): Response
    {
        $sekolahId = $this->resolveSekolahId($request);

        $units = InventarisUnit::query()
            ->with(['fotoTerbaru:id,inventaris_unit_id,foto_path'])
            ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
            ->whereIn('status', [InventarisUnit::STATUS_AKTIF, InventarisUnit::STATUS_DIKEMBALIKAN])
            ->orderByDesc('created_at')
            ->orderByDesc('nomor_register')
            ->get();

        $baris = $units
            ->groupBy(fn (InventarisUnit $unit): string => KelompokPengadaan::kunci($unit))
            ->map(function ($kelompok): array {
                /** @var InventarisUnit $pertama */
                $pertama = $kelompok->first();
                $berfoto = $kelompok->first(fn (InventarisUnit $unit): bool => $unit->fotoTerbaru !== null);

                return [
                    'id' => $pertama->id,
                    'unit_ids' => $kelompok->pluck('id')->all(),
                    'nama_barang' => $pertama->nama_barang,
                    'kode_barang' => $pertama->kode_barang,
                    'merk_tipe' => $pertama->merk_tipe,
                    'volume' => $kelompok->count(),
                    'satuan' => $pertama->satuan,
                    'harga_satuan' => (string) $pertama->harga_satuan,
                    'keadaan_perolehan' => $pertama->keadaan_perolehan,
                    'keterangan' => $pertama->keterangan,
                    'foto_terbaru' => $berfoto === null ? null : ['id' => $berfoto->fotoTerbaru->id],
                ];
            })
            ->values();

        return Inertia::render('PencatatanBm/DataBarang/Index', [
            'baris' => $baris,
            'keadaanList' => self::KEADAAN_FORM,
            'canKelola' => $request->user()->can('kelola-inventaris-bm'),
        ]);
    }

    /** Modal edit acuan hanya menulis tiga kolom (`data_barang.php:28-50`). */
    public function update(Request $request, InventarisUnit $unit): RedirectResponse
    {
        $this->pastikanSekolahSendiri($request, $unit->sekolah_id);
        Gate::authorize('update', $unit);

        $validated = $request->validate([
            'unit_ids' => ['nullable', 'array', 'max:500'],
            'unit_ids.*' => ['required', 'uuid'],
            'keadaan_perolehan' => ['required', Rule::in(array_keys(self::KEADAAN_FORM))],
            'harga_satuan' => ['required', 'numeric', 'min:0'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $targetIds = isset($validated['unit_ids']) && $validated['unit_ids'] !== []
            ? array_values(array_unique($validated['unit_ids']))
            : [$unit->id];

        $harga = (float) $validated['harga_satuan'];

        DB::transaction(function () use ($unit, $targetIds, $validated, $harga, $request): void {
            $units = InventarisUnit::query()
                ->where('sekolah_id', $unit->sekolah_id)
                ->whereIn('id', $targetIds)
                ->lockForUpdate()
                ->get();

            if ($units->count() !== count($targetIds)) {
                throw ValidationException::withMessages([
                    'unit' => 'Sebagian unit pada pembelian ini tidak ditemukan.',
                ]);
            }

            foreach ($units as $target) {
                $this->pastikanSekolahSendiri($request, $target->sekolah_id);
                Gate::authorize('update', $target);
                $this->pastikanBisaDiubah($target);

                $target->update([
                    'keadaan_perolehan' => $validated['keadaan_perolehan'],
                    'harga_satuan' => $harga,
                    'nilai_perolehan_unit' => $harga,
                    'keterangan' => $validated['keterangan'] ?? null,
                ]);
            }
        });

        return back()->with('success', 'Keadaan barang berhasil diperbarui.');
    }

    private function pastikanBisaDiubah(InventarisUnit $unit): void
    {
        if (in_array($unit->status, [
            InventarisUnit::STATUS_DIHAPUS_MANUAL,
            InventarisUnit::STATUS_DIHAPUS_KOREKSI,
        ], true)) {
            throw ValidationException::withMessages([
                'unit' => 'Unit yang sudah dihapus tidak bisa diubah.',
            ]);
        }
    }
}
