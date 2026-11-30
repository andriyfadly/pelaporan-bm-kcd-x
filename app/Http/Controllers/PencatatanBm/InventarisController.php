<?php

namespace App\Http\Controllers\PencatatanBm;

use App\Exports\InventarisExport;
use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Concerns\SearchesText;
use App\Http\Controllers\Concerns\TenantScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\PencatatanBm\UpdateInventarisRequest;
use App\Http\Requests\PencatatanBm\UpdateKondisiRequest;
use App\Models\Master\KodeBarang;
use App\Models\Master\Pegawai;
use App\Models\Master\Ruang;
use App\Models\PencatatanBm\InventarisRegisterSequence;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\PencatatanBm\Mutasi;
use App\Services\PencatatanBm\MutasiInventarisService;
use App\Support\RentangRegister;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InventarisController extends Controller
{
    use ResolvesSekolah, SearchesText, TenantScope;

    public function __construct(private readonly MutasiInventarisService $mutasi) {}

    public function index(Request $request): Response
    {
        $sekolahId = $this->resolveSekolahId($request);
        $search = trim((string) $request->input('search', ''));
        $tahun = (string) $request->input('tahun', '');
        $asal = (string) $request->input('asal', '');

        $semuaUnit = InventarisUnit::query()
            ->with(['ruang:id,nama_ruang', 'pegawai:id,nama_lengkap', 'fotoTerbaru:id,inventaris_unit_id'])
            ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
            ->whereIn('status', $this->statusTampil())
            ->when($search, fn (Builder $q) => $this->whereAnyLike(
                $q,
                ['nama_barang', 'kode_barang', 'nomor_register', 'merk_tipe'],
                $search,
            ))
            ->when($tahun !== '', fn (Builder $q) => $q->where('tahun_perolehan', (int) $tahun))
            ->when($asal !== '', fn (Builder $q) => $q->where('asal_perolehan', $asal))
            ->orderBy('tahun_perolehan')
            ->orderBy('bulan_perolehan')
            ->orderBy('tanggal_perolehan')
            ->orderBy('nomor_register')
            ->get();

        $kelompok = $this->susunKelompokRentang($semuaUnit);
        $perHalaman = 25;
        $halaman = max(1, $request->integer('page', 1));
        $units = new LengthAwarePaginator(
            $kelompok->forPage($halaman, $perHalaman)->values(),
            $kelompok->count(),
            $perHalaman,
            $halaman,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return Inertia::render('PencatatanBm/Inventaris/Index', [
            'units' => $units,
            'filter' => ['search' => $search, 'tahun' => $tahun, 'asal' => $asal],
            'tahunList' => InventarisUnit::query()
                ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
                ->whereIn('status', $this->statusTampil())
                ->distinct()
                ->orderByDesc('tahun_perolehan')
                ->pluck('tahun_perolehan'),
            'asalList' => InventarisUnit::query()
                ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
                ->whereIn('status', $this->statusTampil())
                ->whereNotNull('asal_perolehan')
                ->distinct()
                ->orderBy('asal_perolehan')
                ->pluck('asal_perolehan'),
            'kondisiList' => InventarisUnit::KONDISI,
            'canKelola' => $request->user()->can('kelola-inventaris-bm'),
            'canCetak' => $request->user()->can('cetak-inventaris-bm'),
        ]);
    }

    public function show(Request $request, InventarisUnit $unit): Response
    {
        $this->pastikanSekolahSendiri($request, $unit->sekolah_id);
        Gate::authorize('view', $unit);

        $unit->load([
            'realisasi:id,no_spk,ba_no,ba_tgl,sumber_perolehan',
            'ruang:id,nama_ruang',
            'pegawai:id,nama_lengkap,nip',
            'fotoTerbaru:id,inventaris_unit_id',
        ]);

        $rentangUnits = $this->ambilRentangUnit($unit);

        $mutasi = Mutasi::whereIn('inventaris_unit_id', $rentangUnits->pluck('id')->all())
            ->with([
                'unit:id,nomor_register',
                'asalRuang:id,nama_ruang', 'tujuanRuang:id,nama_ruang',
                'asalPegawai:id,nama_lengkap', 'tujuanPegawai:id,nama_lengkap',
                'user:id,name',
            ])
            ->latest('tanggal')
            ->latest('created_at')
            ->get();

        return Inertia::render('PencatatanBm/Inventaris/Show', [
            'unit' => $unit,
            'rentangRegister' => RentangRegister::dari($rentangUnits->pluck('nomor_register')->all()),
            'unitRentang' => $rentangUnits->map(fn (InventarisUnit $u): array => [
                'id' => $u->id,
                'nomor_register' => $u->nomor_register,
                'kondisi' => $u->kondisi,
                'ruang_id' => $u->ruang_id,
                'pegawai_id' => $u->pegawai_id,
                'keterangan' => $u->keterangan,
                'status' => $u->status,
                'ruang' => $u->ruang ? ['id' => $u->ruang->id, 'nama_ruang' => $u->ruang->nama_ruang] : null,
                'pegawai' => $u->pegawai ? ['id' => $u->pegawai->id, 'nama_lengkap' => $u->pegawai->nama_lengkap] : null,
            ])->values()->all(),
            'mutasi' => $mutasi,
            'ruangList' => Ruang::where('sekolah_id', $unit->sekolah_id)->orderBy('nama_ruang')->get(['id', 'nama_ruang']),
            'pegawaiList' => Pegawai::where('sekolah_id', $unit->sekolah_id)->orderBy('nama_lengkap')->get(['id', 'nama_lengkap']),
            'kondisiList' => InventarisUnit::KONDISI,
        ]);
    }

    /** Kartu barang hasil pindai QR: halaman cetak identitas + foto aset. */
    public function kartu(Request $request, InventarisUnit $unit): \Symfony\Component\HttpFoundation\Response
    {
        $this->pastikanSekolahSendiri($request, $unit->sekolah_id);

        $unit->load(['sekolah', 'katalog']);

        $pdf = Pdf::loadView('pencatatan-bm.kartu-barang', [
            'judul' => 'Kartu Barang',
            'unit' => $unit,
        ])->setPaper('a4', 'portrait');

        return $pdf->download('Kartu-Barang-'.$unit->nomor_register.'.pdf');
    }

    /** Halaman kartu barang publik hasil pindai QR label (tanpa login). */
    public function kartuPublik(InventarisUnit $unit): View
    {
        if (in_array($unit->status, [
            InventarisUnit::STATUS_DIHAPUS_MANUAL,
            InventarisUnit::STATUS_DIHAPUS_KOREKSI,
        ], true)) {
            abort(404);
        }

        $unit->load(['sekolah', 'katalog', 'ruang:id,nama_ruang']);

        return view('pencatatan-bm.kartu-publik', [
            'unit' => $unit,
            'kondisiList' => InventarisUnit::KONDISI,
        ]);
    }

    public function updateKondisi(UpdateKondisiRequest $request, InventarisUnit $unit): RedirectResponse
    {
        $this->pastikanSekolahSendiri($request, $unit->sekolah_id);
        Gate::authorize('update', $unit);

        $validated = $request->validated();

        if (isset($validated['items']) && is_array($validated['items'])) {
            $itemMap = collect($validated['items'])->keyBy('id');
            $targetIds = $itemMap->keys()->all();

            $targets = InventarisUnit::query()
                ->where('sekolah_id', $unit->sekolah_id)
                ->whereIn('id', $targetIds)
                ->orderBy('nomor_register')
                ->get();

            if ($targets->count() !== count($targetIds)) {
                abort(404);
            }

            $diubah = 0;

            DB::transaction(function () use ($targets, $itemMap, $request, &$diubah): void {
                foreach ($targets as $target) {
                    $this->pastikanSekolahSendiri($request, $target->sekolah_id);
                    Gate::authorize('update', $target);
                    $this->pastikanBisaDiubah($target);

                    /** @var array<string, mixed> $item */
                    $item = $itemMap->get($target->id);
                    $belumDisalurkan = $target->ruang_id === null && $target->pegawai_id === null;

                    $ruangBaru = $belumDisalurkan ? null : ($item['ruang_id'] ?? null);
                    $pegawaiBaru = $belumDisalurkan ? null : ($item['pegawai_id'] ?? null);
                    $kondisiBaru = $item['kondisi'];
                    $keteranganBaru = array_key_exists('keterangan', $item) ? $item['keterangan'] : $target->keterangan;

                    $berubah = $kondisiBaru !== $target->kondisi
                        || $ruangBaru !== $target->ruang_id
                        || $pegawaiBaru !== $target->pegawai_id
                        || $keteranganBaru !== $target->keterangan;

                    if (! $berubah) {
                        continue;
                    }

                    $this->mutasi->koreksi(
                        $target,
                        [
                            'kondisi' => $kondisiBaru,
                            'ruang_id' => $ruangBaru,
                            'pegawai_id' => $pegawaiBaru,
                            'keterangan' => $keteranganBaru,
                            'tanggal' => now()->toDateString(),
                        ],
                        (string) $request->user()->id,
                    );

                    if (array_key_exists('keterangan', $item)) {
                        $target->update(['keterangan' => $keteranganBaru]);
                    }

                    $diubah++;
                }
            });

            return back()->with(
                'success',
                $diubah > 0
                    ? "Kondisi / penempatan {$diubah} unit diperbarui."
                    : 'Tidak ada perubahan pada unit yang dipilih.',
            );
        }

        $this->pastikanBisaDiubah($unit);

        // Lewat service supaya koreksi kondisi/penempatan juga meninggalkan
        // histori; jenisnya (koreksi/penyaluran/mutasi) ditentukan dari state unit.
        $this->mutasi->koreksi(
            $unit,
            $validated + ['tanggal' => now()->toDateString()],
            (string) $request->user()->id,
        );

        if ($request->has('keterangan')) {
            $unit->update(['keterangan' => $validated['keterangan']]);
        }

        return back()->with('success', "Kondisi unit {$unit->nomor_register} diperbarui.");
    }

    /**
     * `Ubah Semua Sekaligus` dari acuan: pilih banyak unit, satu kondisi untuk
     * semua, tetap tercatat sebagai koreksi per unit.
     */
    public function updateKondisiMassal(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'unit_ids' => ['required', 'array', 'min:1', 'max:200'],
            'unit_ids.*' => ['required', 'uuid', 'exists:inventaris_unit,id'],
            'kondisi' => ['required', 'array'],
            'kondisi.*' => [Rule::in(array_keys(InventarisUnit::KONDISI))],
        ]);

        $sekolahId = $this->resolveSekolahIdWajib($request);

        $units = InventarisUnit::query()
            ->where('sekolah_id', $sekolahId)
            ->whereIn('id', $validated['unit_ids'])
            ->get();

        if ($units->count() !== count($validated['unit_ids'])) {
            abort(404);
        }

        $tanpaKondisi = array_diff($validated['unit_ids'], array_keys($validated['kondisi']));

        if ($tanpaKondisi !== []) {
            throw ValidationException::withMessages([
                'kondisi' => 'Setiap unit yang dipilih harus punya nilai kondisi.',
            ]);
        }

        DB::transaction(function () use ($units, $validated, $request): void {
            foreach ($units as $unit) {
                $this->pastikanSekolahSendiri($request, $unit->sekolah_id);
                Gate::authorize('update', $unit);
                $this->pastikanBisaDiubah($unit);

                $kondisi = $validated['kondisi'][$unit->id];

                if ($kondisi === $unit->kondisi) {
                    continue;
                }

                $this->mutasi->koreksi(
                    $unit,
                    ['kondisi' => $kondisi, 'tanggal' => now()->toDateString()],
                    (string) $request->user()->id,
                );
            }
        });

        return back()->with('success', 'Kondisi detail seluruh unit berhasil disimpan!');
    }

    /**
     * Edit data barang satu unit atau satu rentang register. Register dan volume
     * tidak berubah: nomor yang sudah terbit tidak boleh bergeser karena koreksi data.
     */
    public function update(UpdateInventarisRequest $request, InventarisUnit $unit): RedirectResponse
    {
        $this->pastikanSekolahSendiri($request, $unit->sekolah_id);
        Gate::authorize('update', $unit);

        $validated = $request->validated();
        $tanggal = Carbon::parse($validated['tanggal_perolehan']);

        $kondisiBaru = $validated['kondisi'] ?? null;
        $targetIds = isset($validated['unit_ids']) && is_array($validated['unit_ids']) && $validated['unit_ids'] !== []
            ? array_values(array_unique($validated['unit_ids']))
            : [$unit->id];

        unset($validated['kondisi'], $validated['foto'], $validated['unit_ids']);

        $atribut = $validated + [
            'tahun_perolehan' => $tanggal->year,
            'bulan_perolehan' => $tanggal->month,
            'harga_satuan' => (float) ($validated['harga_satuan'] ?? 0),
            'nilai_perolehan_unit' => (float) ($validated['nilai_perolehan_unit'] ?? $validated['harga_satuan'] ?? 0),
        ];

        DB::transaction(function () use ($unit, $targetIds, $atribut, $kondisiBaru, $validated, $tanggal, $request): void {
            $terkunciList = InventarisUnit::query()
                ->where('sekolah_id', $unit->sekolah_id)
                ->whereIn('id', $targetIds)
                ->lockForUpdate()
                ->get();

            if ($terkunciList->count() !== count($targetIds)) {
                abort(404);
            }

            foreach ($terkunciList as $terkunci) {
                $this->pastikanSekolahSendiri($request, $terkunci->sekolah_id);
                Gate::authorize('update', $terkunci);
                $this->pastikanBisaDiubah($terkunci);
                $this->pastikanRegisterTersedia(
                    $terkunci,
                    $validated['kode_barang'],
                    (int) $tanggal->year,
                );

                $kondisiLama = $terkunci->kondisi;
                $terkunci->update($atribut);

                if ($kondisiBaru !== null && $kondisiBaru !== $kondisiLama) {
                    $this->mutasi->koreksi(
                        $terkunci,
                        ['kondisi' => $kondisiBaru, 'tanggal' => now()->toDateString()],
                        (string) $request->user()->id,
                    );
                }
            }
        });

        if ($request->hasFile('foto')) {
            app(UnitInventarisController::class)->storeFoto($request, $unit->fresh());
        }

        return back()->with('success', 'Data barang berhasil diperbarui.');
    }

    /** Hapus satu unit atau rentang unit dari daftar: histori tetap, unit ditandai `dihapus_manual`. */
    public function destroy(Request $request, InventarisUnit $unit): RedirectResponse
    {
        $this->pastikanSekolahSendiri($request, $unit->sekolah_id);
        Gate::authorize('update', $unit);

        $validated = $request->validate([
            'unit_ids' => ['nullable', 'array', 'max:500'],
            'unit_ids.*' => ['required', 'uuid'],
        ]);

        $targetIds = isset($validated['unit_ids']) && $validated['unit_ids'] !== []
            ? array_values(array_unique($validated['unit_ids']))
            : [$unit->id];

        DB::transaction(function () use ($unit, $targetIds, $request): void {
            $units = InventarisUnit::query()
                ->where('sekolah_id', $unit->sekolah_id)
                ->whereIn('id', $targetIds)
                ->lockForUpdate()
                ->get();

            if ($units->count() !== count($targetIds)) {
                abort(404);
            }

            foreach ($units as $target) {
                $this->pastikanSekolahSendiri($request, $target->sekolah_id);
                Gate::authorize('update', $target);
                $this->pastikanBisaDiubah($target);

                if ($target->mutasi()->exists()) {
                    $this->mutasi->koreksi(
                        $target,
                        ['keterangan' => 'Barang dihapus dari daftar inventaris', 'tanggal' => now()->toDateString()],
                        (string) $request->user()->id,
                    );
                }

                $target->update([
                    'status' => InventarisUnit::STATUS_DIHAPUS_MANUAL,
                    'ruang_id' => null,
                    'pegawai_id' => null,
                ]);
            }
        });

        return back()->with('success', 'Data barang berhasil dihapus.');
    }

    public function destroySemua(Request $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        $request->validate([
            'konfirmasi' => ['required', Rule::in(['HAPUS SEMUA'])],
        ]);

        $jumlah = DB::transaction(fn (): int => InventarisUnit::query()
            ->where('sekolah_id', $sekolahId)
            ->whereIn('status', $this->statusTampil())
            ->update([
                'status' => InventarisUnit::STATUS_DIHAPUS_MANUAL,
                'ruang_id' => null,
                'pegawai_id' => null,
                'updated_at' => now(),
            ]));

        return back()->with(
            'success',
            $jumlah > 0 ? 'Seluruh data barang berhasil dihapus.' : 'Tidak ada data barang yang bisa dihapus.',
        );
    }

    /** Pratinjau nomor register berikutnya (tidak menaikkan sequence). */
    public function nextRegister(Request $request): JsonResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        $validated = $request->validate([
            'kode_barang' => ['required', 'string', 'max:100'],
            'tahun' => ['nullable', 'integer', 'min:1900', 'max:2200'],
        ]);

        $tahun = (int) ($validated['tahun'] ?? now()->year);

        $berikutnya = InventarisRegisterSequence::query()
            ->where('sekolah_id', $sekolahId)
            ->where('kode_barang', $validated['kode_barang'])
            ->where('tahun', $tahun)
            ->value('next_number') ?? 1;

        return response()->json([
            'register' => str_pad((string) $berikutnya, 3, '0', STR_PAD_LEFT),
        ]);
    }

    /** Pencarian referensi kode & uraian barang untuk autocomplete input/edit inventaris. */
    public function cariKodeBarang(Request $request): JsonResponse
    {
        $term = trim((string) $request->input('q', ''));
        if ($term === '') {
            return response()->json([]);
        }

        $results = KodeBarang::query()
            ->where(function (Builder $query) use ($term): void {
                $this->whereAnyLike($query, ['kode_barang', 'uraian'], $term);
            })
            ->where('kode_barang', 'not like', '%..%')
            ->where('kode_barang', 'not like', '%.')
            ->whereNotExists(function ($sub): void {
                $sub->selectRaw(1)
                    ->from('master_data_kode_barang as k2')
                    ->whereColumn('k2.kode_barang', 'like', DB::raw("master_data_kode_barang.kode_barang || '%'"))
                    ->whereColumn('k2.kode_barang', '!=', 'master_data_kode_barang.kode_barang');
            })
            ->orderBy('kode_barang')
            ->limit(100)
            ->get(['kode_barang', 'uraian', 'satuan']);

        return response()->json($results);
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

    /**
     * Register tidak boleh bertabrakan saat kode barang atau tahun perolehan
     * diubah — unique index-nya (sekolah, kode, tahun, register).
     */
    private function pastikanRegisterTersedia(InventarisUnit $unit, string $kodeBaru, int $tahunBaru): void
    {
        if ($kodeBaru === $unit->kode_barang && $tahunBaru === (int) $unit->tahun_perolehan) {
            return;
        }

        $rentangTahun = [$unit->tahun_perolehan, $tahunBaru];
        sort($rentangTahun, SORT_NUMERIC);

        $rentangRegister = range($unit->nomor_register, $unit->nomor_register);

        $kandidat = InventarisUnit::query()
            ->where('sekolah_id', $unit->sekolah_id)
            ->whereIn('kode_barang', [$unit->kode_barang, $kodeBaru])
            ->whereBetween('tahun_perolehan', $rentangTahun)
            ->where('nomor_register', $unit->nomor_register)
            ->whereKeyNot($unit->id)
            ->lockForUpdate()
            ->get();

        $bentrok = $kandidat->contains(function (InventarisUnit $lain) use ($kodeBaru, $tahunBaru): bool {
            return $lain->kode_barang === $kodeBaru && (int) $lain->tahun_perolehan === $tahunBaru;
        });

        if ($bentrok) {
            throw ValidationException::withMessages([
                'kode_barang' => "Nomor register {$unit->nomor_register} sudah dipakai untuk kode barang ini pada tahun {$tahunBaru}.",
            ]);
        }
    }

    private function kunciKelompok(InventarisUnit $unit): string
    {
        return implode('|', [
            $unit->sekolah_id,
            $unit->kode_barang,
            $unit->tahun_perolehan,
            $unit->bulan_perolehan,
            $unit->tanggal_perolehan?->format('Y-m-d'),
            $unit->harga_satuan,
            $unit->nama_barang,
            $unit->merk_tipe,
            $unit->bahan,
            $unit->satuan,
            $unit->asal_perolehan,
            $unit->no_sertifikat,
        ]);
    }

    /**
     * Ambil seluruh unit dalam rentang register berurutan yang sama dengan `$unit`.
     *
     * @return Collection<int, InventarisUnit>
     */
    private function ambilRentangUnit(InventarisUnit $unit): Collection
    {
        $kunci = $this->kunciKelompok($unit);

        $kandidat = InventarisUnit::query()
            ->where('sekolah_id', $unit->sekolah_id)
            ->where('kode_barang', $unit->kode_barang)
            ->where('tahun_perolehan', $unit->tahun_perolehan)
            ->whereIn('status', $this->statusTampil())
            ->with(['ruang:id,nama_ruang', 'pegawai:id,nama_lengkap'])
            ->orderBy('nomor_register')
            ->get()
            ->filter(fn (InventarisUnit $u): bool => $this->kunciKelompok($u) === $kunci)
            ->values();

        foreach (RentangRegister::potongRun($kandidat) as $run) {
            if ($run->contains('id', $unit->id)) {
                return $run->values();
            }
        }

        return collect([$unit]);
    }

    /**
     * Kelompokkan unit dengan atribut barang yang sama menjadi satu baris
     * rentang nomor register berurutan (mengikuti `import_barang.php` acuan).
     *
     * @param  Collection<int, InventarisUnit>  $units
     * @return Collection<int, array<string, mixed>>
     */
    private function susunKelompokRentang(Collection $units): Collection
    {
        $baris = [];

        foreach ($units->groupBy(fn (InventarisUnit $unit): string => $this->kunciKelompok($unit)) as $kelompok) {
            foreach (RentangRegister::potongRun($kelompok->sortBy('nomor_register')->values()) as $run) {
                $baris[] = $this->barisRentang($run);
            }
        }

        return collect($baris);
    }

    /**
     * Satu baris rentang: foto diambil dari unit pertama yang punya foto
     * terbaru, fallback ke foto unit pertama.
     *
     * @param  Collection<int, InventarisUnit>  $run
     * @return array<string, mixed>
     */
    private function barisRentang(Collection $run): array
    {
        $pertama = $run->first();
        $fotoPath = $pertama->foto_path;
        $fotoTerbaruId = null;

        foreach ($run as $unit) {
            if ($unit->fotoTerbaru !== null) {
                $fotoPath = $unit->foto_path;
                $fotoTerbaruId = $unit->fotoTerbaru->id;
                break;
            }
        }

        return [
            'id' => $pertama->id,
            'sekolah_id' => $pertama->sekolah_id,
            'unit_ids' => $run->pluck('id')->all(),
            'unit_detail' => $run->map(fn (InventarisUnit $u): array => [
                'id' => $u->id,
                'nomor_register' => $u->nomor_register,
                'kondisi' => $u->kondisi,
            ])->values()->all(),
            'nomor_register' => RentangRegister::dari($run->pluck('nomor_register')->all()),
            'volume' => $run->count(),
            'kode_barang' => $pertama->kode_barang,
            'nama_barang' => $pertama->nama_barang,
            'merk_tipe' => $pertama->merk_tipe,
            'bahan' => $pertama->bahan,
            'foto_path' => $fotoPath,
            'satuan' => $pertama->satuan,
            'tanggal_perolehan' => $pertama->tanggal_perolehan?->format('Y-m-d'),
            'tahun_perolehan' => $pertama->tahun_perolehan,
            'asal_perolehan' => $pertama->asal_perolehan,
            'harga_satuan' => (string) $pertama->harga_satuan,
            'nilai_perolehan_unit' => (string) $pertama->nilai_perolehan_unit,
            'no_sertifikat' => $pertama->no_sertifikat,
            'keterangan' => $pertama->keterangan,
            'kondisi' => $pertama->kondisi,
            'status' => $pertama->status,
            'ruang' => $pertama->ruang ? ['id' => $pertama->ruang->id, 'nama_ruang' => $pertama->ruang->nama_ruang] : null,
            'pegawai' => $pertama->pegawai ? ['id' => $pertama->pegawai->id, 'nama_lengkap' => $pertama->pegawai->nama_lengkap] : null,
            'foto_terbaru' => $fotoTerbaruId === null ? null : ['id' => $fotoTerbaruId],
        ];
    }

    /** @return array<int, string> */
    private function statusTampil(): array
    {
        return [InventarisUnit::STATUS_AKTIF, InventarisUnit::STATUS_DIKEMBALIKAN];
    }

    public function export(Request $request): BinaryFileResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);
        $kondisi = (string) $request->input('kondisi', '');

        $query = InventarisUnit::query()
            ->where('sekolah_id', $sekolahId)
            ->whereIn('status', $this->statusTampil())
            ->when(in_array($kondisi, array_keys(InventarisUnit::KONDISI), true),
                fn (Builder $q) => $q->where('kondisi', $kondisi))
            ->orderBy('kode_barang')
            ->orderBy('tahun_perolehan')
            ->orderBy('nomor_register');

        return Excel::download(
            new InventarisExport($query),
            'inventaris-'.now()->format('Ymd-His').'.xlsx',
        );
    }
}
