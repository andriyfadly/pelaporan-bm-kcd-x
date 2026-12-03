<?php

namespace App\Http\Controllers\PencatatanBm;

use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Controller;
use App\Models\PencatatanBm\InventarisUnit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dashboard inventaris: lima kartu seperti `index.php` acuan (total, tiga
 * kondisi, dan barang hilang). Rincian barang per kondisi dimuat saat kartu
 * diklik supaya muat awal tetap ringan.
 */
class DashboardController extends Controller
{
    use ResolvesSekolah;

    public function index(Request $request): Response
    {
        return Inertia::render('PencatatanBm/Dashboard', [
            'ringkasan' => $this->ringkasan($this->resolveSekolahId($request)),
        ]);
    }

    /**
     * Statistik untuk polling dashboard (acuan: `index.php?ajax_stats=1`).
     */
    public function statistik(Request $request): JsonResponse
    {
        return response()->json([
            'ringkasan' => $this->ringkasan($this->resolveSekolahId($request)),
        ]);
    }

    /**
     * Angka dashboard mengikuti `index.php:28-58` acuan:
     *
     * - `totalUnit` = jumlah seluruh unit pada status tampil (padanan `SUM(volume)`).
     * - `H` = unit yang `keadaan_perolehan`-nya `H`; dihitung terpisah dan boleh
     *   tumpang tindih dengan kondisi lain, persis seperti acuan.
     * - `B` = rincian `B` ditambah sisa unit yang belum punya rincian kondisi
     *   (`$sisaVolume` di acuan). Sentinel `-` hasil impor masuk keranjang sisa ini.
     * - `RR`/`RB` = jumlah unit dengan rincian kondisi tersebut.
     *
     * @return array{totalUnit: int, kondisi: array<string, int>}
     */
    private function ringkasan(?string $sekolahId): array
    {
        $perKondisi = InventarisUnit::query()
            ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
            ->whereIn('status', [InventarisUnit::STATUS_AKTIF, InventarisUnit::STATUS_DIKEMBALIKAN])
            ->toBase()
            ->selectRaw('kondisi, COUNT(*) as jumlah')
            ->groupBy('kondisi')
            ->pluck('jumlah', 'kondisi');

        $total = (int) $perKondisi->sum();
        $rincian = 0;

        foreach (['B', 'RR', 'RB'] as $kode) {
            $rincian += (int) ($perKondisi[$kode] ?? 0);
        }

        $hilang = InventarisUnit::query()
            ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
            ->whereIn('status', [InventarisUnit::STATUS_AKTIF, InventarisUnit::STATUS_DIKEMBALIKAN])
            ->where('keadaan_perolehan', 'H')
            ->count();

        return [
            'totalUnit' => $total,
            'kondisi' => [
                'B' => (int) ($perKondisi['B'] ?? 0) + max($total - $rincian, 0),
                'RR' => (int) ($perKondisi['RR'] ?? 0),
                'RB' => (int) ($perKondisi['RB'] ?? 0),
                'H' => $hilang,
            ],
        ];
    }

    /**
     * Rincian barang untuk satu kondisi, dipakai modal dashboard.
     *
     * @return JsonResponse
     */
    public function rincian(Request $request, string $kode)
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        $baris = InventarisUnit::query()
            ->with(['ruang:id,nama_ruang', 'pegawai:id,nama_lengkap'])
            ->where('sekolah_id', $sekolahId)
            ->whereIn('status', [InventarisUnit::STATUS_AKTIF, InventarisUnit::STATUS_DIKEMBALIKAN])
            ->where('kondisi', $kode)
            ->orderBy('nama_barang')
            ->orderBy('nomor_register')
            ->get()
            ->map(fn (InventarisUnit $unit): array => [
                'nama_barang' => $unit->nama_barang,
                'merk_tipe' => $unit->merk_tipe,
                'nomor_register' => $unit->nomor_register,
                'ruang' => $unit->ruang?->nama_ruang,
                'pegawai' => $unit->pegawai?->nama_lengkap,
            ]);

        return response()->json($baris);
    }
}
