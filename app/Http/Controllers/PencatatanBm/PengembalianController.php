<?php

namespace App\Http\Controllers\PencatatanBm;

use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Concerns\TenantScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\PencatatanBm\PengembalianRequest;
use App\Models\PencatatanBm\Dokumen;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\PencatatanBm\Mutasi;
use App\Services\PencatatanBm\DokumenInventarisService;
use App\Services\PencatatanBm\MutasiInventarisService;
use App\Services\PencatatanBm\NomorDokumenInventarisService;
use App\Support\PencatatanBm\KelompokPengadaan;
use App\Support\RentangRegister;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pengembalian barang dari penerima, satu baris Buku Penyaluran (barang +
 * penerima + rentang register) per Berita Acara seperti acuan.
 */
class PengembalianController extends Controller
{
    use ResolvesSekolah, TenantScope;

    public function __construct(
        private readonly MutasiInventarisService $service,
        private readonly DokumenInventarisService $dokumen,
    ) {}

    public function index(Request $request): Response
    {
        $sekolahId = $this->resolveSekolahId($request);

        $petaBast = $this->dokumen->petaBastAktif((string) $sekolahId);

        $units = InventarisUnit::query()
            ->with(['ruang:id,nama_ruang', 'pegawai:id,nama_lengkap'])
            ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
            ->where('status', InventarisUnit::STATUS_AKTIF)
            ->where(fn (Builder $q) => $q->whereNotNull('ruang_id')->orWhereNotNull('pegawai_id'))
            // Acuan mengurutkan daftar dari penyaluran terbaru
            // (`pengembalian.php:66`); padanannya waktu baris penyaluran dibuat.
            ->orderByDesc(
                Mutasi::select('created_at')
                    ->whereColumn('inventaris_unit_id', 'inventaris_unit.id')
                    ->where('jenis', 'penyaluran')
                    ->latest('created_at')
                    ->limit(1)
            )
            ->orderBy('nomor_register')
            ->get()
            // Acuan hanya menampilkan penyaluran yang sudah punya BAST aktif.
            ->filter(fn (InventarisUnit $unit): bool => isset($petaBast[$unit->id]))
            ->values();

        $penyaluran = Mutasi::query()
            ->where('sekolah_id', $sekolahId ?? '')
            ->where('jenis', 'penyaluran')
            ->whereIn('inventaris_unit_id', $units->pluck('id'))
            ->orderBy('tanggal')
            ->orderBy('created_at')
            ->get(['inventaris_unit_id', 'tanggal'])
            ->keyBy('inventaris_unit_id');

        $request->validate(['unit_id' => ['nullable', 'uuid']]);
        $unitRiwayat = $request->input('unit_id');
        if ($unitRiwayat !== null) {
            InventarisUnit::query()->where('sekolah_id', $sekolahId ?? '')->findOrFail($unitRiwayat);
        }

        $riwayat = Mutasi::query()
            ->with(['unit:id,kode_barang,pembelian_id,nomor_register,nama_barang,merk_tipe,tahun_perolehan', 'asalRuang:id,nama_ruang', 'asalPegawai:id,nama_lengkap'])
            ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
            ->when($unitRiwayat, fn (Builder $q) => $q->where('inventaris_unit_id', $unitRiwayat))
            ->where('jenis', 'pengembalian')
            ->latest('tanggal')
            ->latest('created_at')
            ->get();

        $dokumenPengembalian = Dokumen::query()
            ->where('sekolah_id', $sekolahId ?? '')
            ->where('jenis', 'pengembalian')
            ->latest('created_at')
            ->get(['id', 'nomor', 'tanggal', 'payload']);

        $petaMutasi = [];
        foreach ($dokumenPengembalian as $dokumen) {
            $snapshot = collect($dokumen->payload['units'] ?? [])->keyBy('id')->all();
            foreach (($dokumen->payload['mutasi_ids'] ?? []) as $mutasiId) {
                $petaMutasi[$mutasiId] ??= ['dokumen' => $dokumen, 'units' => $snapshot];
            }
        }

        $riwayatBaris = $riwayat->map(fn (Mutasi $mutasi): array => $this->barisRiwayat(
            $mutasi,
            $petaMutasi[$mutasi->id]['dokumen'] ?? null,
            $petaMutasi[$mutasi->id]['units'][$mutasi->inventaris_unit_id] ?? [],
        ));

        $nomor = ['bast' => null, 'fakta_integritas' => null];
        $nomorError = [];
        if ($sekolahId !== null) {
            foreach (array_keys($nomor) as $jenis) {
                try {
                    $nomor[$jenis] = app(NomorDokumenInventarisService::class)->pratinjau($sekolahId, $jenis);
                } catch (ValidationException $exception) {
                    $nomorError[$jenis] = $exception->errors()['nomor'][0];
                }
            }
        }

        $nomorPengembalian = null;
        $nomorPengembalianError = null;
        if ($sekolahId !== null) {
            try {
                $nomorPengembalian = app(NomorDokumenInventarisService::class)->pratinjau($sekolahId, 'pengembalian');
            } catch (ValidationException $exception) {
                // Pesan wajib sampai ke UI: tanpa ini modal hanya menampilkan
                // placeholder `.......` tanpa alasan, dan pengguna mengira
                // tombolnya rusak (paritas `PenyaluranController::index`).
                $nomorPengembalianError = $exception->errors()['nomor'][0] ?? null;
            }
        }

        return Inertia::render('PencatatanBm/Pengembalian/Index', [
            'baris' => $this->susunBaris($units, $petaBast, $penyaluran),
            'riwayatRingkas' => $riwayatBaris->take(5)->values()->all(),
            'riwayat' => $riwayatBaris->all(),
            'kondisiList' => InventarisUnit::KONDISI_FORM,
            'nomorPengembalianBerikutnya' => $nomorPengembalian,
            'nomorPengembalianError' => $nomorPengembalianError,
            'canProsesPengembalian' => $request->user()->can('proses-pengembalian-bm'),
        ]);
    }

    /**
     * Satu baris per unit fisik. Nomor register dan penitipan dibaca dari
     * snapshot BA, sehingga renumber dan suntingan master tidak mengubahnya.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function barisRiwayat(Mutasi $mutasi, ?Dokumen $dokumen, array $snapshot): array
    {
        return [
            'id' => $mutasi->id,
            'unit_id' => $mutasi->inventaris_unit_id,
            'pembelian_id' => $snapshot['pembelian_id'] ?? $mutasi->unit->pembelian_id ?? $mutasi->inventaris_unit_id,
            'tanggal' => ($dokumen->tanggal ?? $mutasi->tanggal)->format('Y-m-d'),
            'tanggal_salur' => $snapshot['tanggal_salur'] ?? null,
            'waktu' => $mutasi->created_at?->toIso8601String(),
            'kode_barang' => $snapshot !== [] ? ($snapshot['kode_barang'] ?? null) : $mutasi->unit?->kode_barang,
            'nomor_register' => $snapshot !== [] ? ($snapshot['nomor_register'] ?? null) : $mutasi->unit?->nomor_register,
            'nama_barang' => $snapshot !== [] ? ($snapshot['nama_barang'] ?? null) : $mutasi->unit?->nama_barang,
            'merk_tipe' => $snapshot !== [] ? ($snapshot['merk_tipe'] ?? null) : $mutasi->unit?->merk_tipe,
            'tahun_perolehan' => $snapshot !== [] ? ($snapshot['tahun_perolehan'] ?? null) : $mutasi->unit?->tahun_perolehan,
            'asal_pegawai' => $snapshot !== [] ? ($snapshot['asal_pegawai'] ?? $snapshot['pegawai'] ?? null) : $mutasi->asalPegawai?->nama_lengkap,
            'asal_ruang' => $snapshot !== [] ? ($snapshot['asal_ruang'] ?? $snapshot['ruang'] ?? null) : $mutasi->asalRuang?->nama_ruang,
            'volume' => 1,
            'kondisi_akhir' => $snapshot['kondisi'] ?? $mutasi->tujuan_kondisi,
            'keterangan' => $snapshot['keterangan'] ?? $mutasi->keterangan,
            'dokumen_id' => $dokumen?->id,
            'nomor' => $dokumen?->nomor,
        ];
    }

    public function store(PengembalianRequest $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);
        $validated = $request->validated();

        $units = InventarisUnit::query()
            ->with(['sekolah', 'pegawai', 'ruang'])
            ->where('sekolah_id', $sekolahId)
            ->whereIn('id', $validated['unit_ids'])
            ->orderBy('nomor_register')
            ->get();

        if ($units->count() !== count($validated['unit_ids'])) {
            abort(404);
        }

        if (isset($validated['unit_reg'])) {
            $nomor = ltrim($validated['unit_reg'], '0');
            $units = $units
                ->filter(fn (InventarisUnit $unit): bool => ltrim($unit->nomor_register, '0') === $nomor)
                ->values();

            if ($units->isEmpty()) {
                throw ValidationException::withMessages([
                    'unit_reg' => 'Nomor unit tidak ada pada baris penyaluran ini.',
                ]);
            }
        }

        foreach ($units as $unit) {
            Gate::authorize('kembalikan', $unit);
        }

        $hasil = $this->service->kembalikanBanyak($units, [
            'kondisi' => $validated['kondisi'],
            'tanggal' => $validated['tanggal'] ?? now()->toDateString(),
            'keterangan' => $validated['keterangan'] ?? null,
        ], (string) $request->user()->id, fn (Collection $terkunci): array => $this->dokumen->petaBastAktif(
            $sekolahId,
            $terkunci->pluck('id')->all(),
        ));

        $rentang = RentangRegister::dari($units->pluck('nomor_register')->all());

        return back()->with(
            'success',
            "Unit {$rentang} dikembalikan. Berita Acara Pengembalian {$hasil['dokumen']->nomor} dibuat.",
        )->with('dokumen_id', $hasil['dokumen']->id);
    }

    /**
     * Kelompokkan unit menjadi baris pengembalian: kunci barang + penerima,
     * dipotong per run nomor register (sama seperti Buku Penyaluran).
     *
     * @param  Collection<int, InventarisUnit>  $units
     * @param  array<string, string>  $nomorBast
     * @return array<int, array<string, mixed>>
     */
    private function susunBaris(Collection $units, array $nomorBast, Collection $penyaluran): array
    {
        $baris = [];

        // Acuan memisahkan baris per pembelian + penitipan; memakai kunci
        // atribut saja melebur dua pembelian barang identik.
        foreach ($units->groupBy(fn (InventarisUnit $unit): string => implode('|', [
            KelompokPengadaan::kunci($unit),
            (string) $unit->tahun_perolehan,
            (string) $unit->pegawai_id,
            (string) $unit->ruang_id,
            $penyaluran->get($unit->id)?->tanggal->toDateString() ?? '',
        ])) as $kelompok) {
            foreach (RentangRegister::potongRun($kelompok->sortBy(fn (InventarisUnit $unit): int => (int) $unit->nomor_register)->values()) as $runLengkap) {
                foreach ($runLengkap->chunk(500) as $run) {
                    $pertama = $run->first();
                    $nomorRun = $run
                        ->map(fn (InventarisUnit $unit): ?string => $nomorBast[$unit->id] ?? null)
                        ->unique();

                    $baris[] = [
                        'pembelian_id' => $pertama->pembelian_id ?? $pertama->id,
                        'tanggal_salur' => $penyaluran->get($pertama->id)?->tanggal->toDateString(),
                        'unit_ids' => $run->pluck('id')->all(),
                        'unit_registers' => $run->map(fn (InventarisUnit $unit): array => [
                            'id' => $unit->id,
                            'nomor_register' => $unit->nomor_register,
                        ])->values()->all(),
                        'kode_barang' => $pertama->kode_barang,
                        'nama_barang' => $pertama->nama_barang,
                        'merk_tipe' => $pertama->merk_tipe,
                        'tahun_perolehan' => $pertama->tahun_perolehan,
                        'nomor_register' => RentangRegister::dari($run->pluck('nomor_register')->all()),
                        'volume' => $run->count(),
                        'satuan' => $pertama->satuan,
                        'harga_satuan' => (float) $pertama->harga_satuan,
                        'ruang' => $pertama->ruang?->nama_ruang,
                        'pegawai' => $pertama->pegawai?->nama_lengkap,
                        'pegawai_id' => $pertama->pegawai_id,
                        'nomor_bast_terakhir' => $nomorRun->count() === 1 ? $nomorRun->first() : null,
                    ];
                }
            }
        }

        return $baris;
    }
}
