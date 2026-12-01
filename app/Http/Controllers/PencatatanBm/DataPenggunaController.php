<?php

namespace App\Http\Controllers\PencatatanBm;

use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Controller;
use App\Models\PencatatanBm\Dokumen;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\PencatatanBm\Mutasi;
use App\Support\PencatatanBm\KelompokPengadaan;
use App\Support\RentangRegister;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Data pengguna barang: daftar aset per pegawai pemegang (acuan:
 * `data_pengguna.php`), termasuk tombol permohonan pengembalian per pegawai.
 *
 * Satu baris = satu transaksi penyaluran, seperti acuan (`penyaluran` satu baris
 * dengan `vol_penyaluran` dan `no_reg` rentang), bukan satu unit.
 */
class DataPenggunaController extends Controller
{
    use ResolvesSekolah;

    public function index(Request $request): Response
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);
        $search = trim((string) $request->input('search', ''));

        $units = InventarisUnit::query()
            ->with(['pegawai:id,nama_lengkap,nip', 'ruang:id,nama_ruang'])
            ->where('sekolah_id', $sekolahId)
            ->whereIn('status', [InventarisUnit::STATUS_AKTIF, InventarisUnit::STATUS_DIKEMBALIKAN])
            ->whereNotNull('pegawai_id')
            ->orderBy('nomor_register')
            ->get();

        $unitIds = $units->pluck('id')->all();

        // Acuan menampilkan `penyaluran.keterangan` dan `history_bast.tanggal`
        // per baris (`data_pengguna.php:33-49,203,218`).
        $penyaluran = Mutasi::query()
            ->where('sekolah_id', $sekolahId)
            ->where('jenis', 'penyaluran')
            ->whereIn('inventaris_unit_id', $unitIds)
            ->orderBy('tanggal')
            ->orderBy('created_at')
            ->get(['inventaris_unit_id', 'tanggal', 'created_at', 'keterangan'])
            ->keyBy('inventaris_unit_id');

        $tanggalBast = $this->tanggalBast($sekolahId, $units, $penyaluran);

        $kelompok = $units
            ->filter(fn (InventarisUnit $unit): bool => $search === '' || $this->cocok($unit, $search))
            ->groupBy(fn (InventarisUnit $unit): string => (string) $unit->pegawai_id)
            ->map(function ($daftar, string $pegawaiId) use ($penyaluran, $tanggalBast): array {
                $pertama = $daftar->first();

                // Satu baris per transaksi penyaluran: kunci batch pengadaan +
                // custody + tanggal + keterangan mutasi.
                $baris = $daftar
                    ->groupBy(function (InventarisUnit $unit) use ($penyaluran, $tanggalBast): string {
                        $mutasi = $penyaluran->get($unit->id);

                        return implode('|', [
                            KelompokPengadaan::kunci($unit),
                            (string) $unit->ruang_id,
                            (string) $mutasi?->tanggal?->format('Y-m-d'),
                            (string) $mutasi?->created_at?->format('Y-m-d H:i:s'),
                            (string) ($mutasi->keterangan ?? $unit->keterangan),
                            $tanggalBast[$unit->id] ?? '',
                        ]);
                    })
                    ->map(function ($grup) use ($penyaluran, $tanggalBast): array {
                        $unit = $grup->first();
                        $mutasi = $penyaluran->get($unit->id);

                        return [
                            'id' => $unit->id,
                            'nomor_register' => RentangRegister::dari($grup->pluck('nomor_register')->all()),
                            'kode_barang' => $unit->kode_barang,
                            'nama_barang' => $unit->nama_barang,
                            'merk_tipe' => $unit->merk_tipe,
                            'ruang' => $unit->ruang?->nama_ruang,
                            'tahun_perolehan' => $unit->tahun_perolehan,
                            'tanggal_perolehan' => $unit->tanggal_perolehan?->format('Y-m-d'),
                            // Acuan mencetak `vol_penyaluran` = jumlah unit dalam
                            // baris penyaluran itu (`data_pengguna.php:200-203`).
                            'volume' => $grup->count(),
                            'satuan' => $unit->satuan,
                            'tanggal_bast' => $tanggalBast[$unit->id] ?? null,
                            'keterangan' => $mutasi->keterangan ?? $unit->keterangan,
                            'urut_salur' => (string) $mutasi?->tanggal?->format('Y-m-d'),
                        ];
                    })
                    ->sortBy([
                        ['urut_salur', 'desc'],
                        ['nomor_register', 'asc'],
                    ])
                    ->map(function (array $item): array {
                        unset($item['urut_salur']);

                        return $item;
                    })
                    ->values()
                    ->all();

                return [
                    'pegawai' => [
                        'id' => $pegawaiId,
                        'nama' => $pertama->pegawai?->nama_lengkap,
                        'nip' => $pertama->pegawai?->nip,
                    ],
                    'ruang_dominan' => $daftar->map(fn (InventarisUnit $unit) => $unit->ruang?->nama_ruang)->filter()->countBy()->sortDesc()->keys()->first(),
                    'jumlah_unit' => $daftar->count(),
                    'items' => $baris,
                ];
            })
            // Acuan: `ORDER BY nama_penerima ASC` (peka huruf besar/kecil di
            // MySQL utf8mb4_unicode_ci = tidak peka).
            ->sortBy(fn (array $item): string => mb_strtolower((string) $item['pegawai']['nama']))
            ->values()
            ->all();

        return Inertia::render('PencatatanBm/Pengguna/Index', [
            'kelompok' => $kelompok,
            'filter' => ['search' => $search],
            'canCetak' => $request->user()->can('cetak-inventaris-bm'),
        ]);
    }

    /**
     * Tanggal BAST terbaru per unit. BAST menyimpan seluruh unit rentang di
     * payload, jadi tanggalnya berlaku untuk semua unit di dokumen itu.
     *
     * @param  Collection<int, InventarisUnit>  $units
     * @param  Collection<string, Mutasi>  $penyaluran
     * @return array<string, string>
     */
    private function tanggalBast(string $sekolahId, $units, $penyaluran): array
    {
        $pegawaiIds = $units->pluck('pegawai_id')->unique()->filter()->values()->all();

        $dokumen = Dokumen::query()
            ->where('sekolah_id', $sekolahId)
            ->where('jenis', 'bast')
            ->where(fn (Builder $q) => $q
                ->whereIn('inventaris_unit_id', $units->pluck('id')->all())
                ->orWhereIn('inventaris_pegawai_id', $pegawaiIds))
            ->orderBy('tanggal')
            ->orderBy('created_at')
            ->get(['inventaris_unit_id', 'inventaris_pegawai_id', 'tanggal', 'payload']);

        $tanggal = [];

        foreach ($dokumen as $bast) {
            $ids = [$bast->inventaris_unit_id];

            foreach (($bast->payload['units'] ?? []) as $snapshot) {
                if (is_array($snapshot) && is_string($snapshot['id'] ?? null)) {
                    $ids[] = $snapshot['id'];
                }
            }

            foreach (array_filter($ids) as $id) {
                $tanggal[$id] = $bast->tanggal?->format('Y-m-d');
            }
        }

        // BAST lama tanpa snapshot unit: pakai penyaluran terakhir pegawai itu.
        foreach ($units as $unit) {
            $tanggal[$unit->id] ??= $penyaluran->get($unit->id)?->tanggal?->format('Y-m-d');
        }

        return array_filter($tanggal);
    }

    private function cocok(InventarisUnit $unit, string $search): bool
    {
        $kunci = mb_strtolower(implode(' ', array_filter([
            $unit->pegawai?->nama_lengkap,
            $unit->nama_barang,
            $unit->merk_tipe,
            $unit->nomor_register,
        ])));

        return str_contains($kunci, mb_strtolower($search));
    }
}
