<?php

namespace App\Http\Controllers\PencatatanBm;

use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Concerns\SearchesText;
use App\Http\Controllers\Concerns\TenantScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\PencatatanBm\UpdateInventarisRequest;
use App\Http\Requests\PencatatanBm\UpdateKondisiRequest;
use App\Models\Master\KodeBarang;
use App\Models\Master\Pegawai;
use App\Models\Master\Ruang;
use App\Models\Master\Sekolah;
use App\Models\PencatatanBm\InventarisRegisterSequence;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\PencatatanBm\Mutasi;
use App\Services\PencatatanBm\MutasiInventarisService;
use App\Services\PencatatanBm\RegisterKronologisService;
use App\Support\PencatatanBm\KelompokPengadaan;
use App\Support\RentangRegister;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class InventarisController extends Controller
{
    use ResolvesSekolah, SearchesText, TenantScope;

    public function __construct(
        private readonly MutasiInventarisService $mutasi,
        private readonly RegisterKronologisService $register,
    ) {}

    public function index(Request $request): Response
    {
        $sekolahId = $this->resolveSekolahId($request);

        // Paritas acuan: nomor disusun ulang setiap halaman daftar dibuka
        // (`import_barang.php:61-70`). Service punya fast path tanpa tulis.
        if ($sekolahId !== null) {
            $this->register->susunUlang($sekolahId);
        }

        $search = trim((string) $request->input('search', ''));
        $tahun = (string) $request->input('tahun', '');
        $asal = (string) $request->input('asal', '');

        $semuaUnit = InventarisUnit::query()
            ->with(['ruang:id,nama_ruang', 'pegawai:id,nama_lengkap', 'fotoTerbaru:id,inventaris_unit_id'])
            ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
            ->whereIn('status', $this->statusTampil())
            ->when($search, fn (Builder $q) => $this->whereAnyLike(
                $q,
                ['nama_barang', 'kode_barang', 'merk_tipe'],
                $search,
            ))
            ->when($tahun !== '', fn (Builder $q) => $q->where('tahun_perolehan', (int) $tahun))
            ->when($asal !== '', fn (Builder $q) => $q->whereRaw('LOWER(asal_perolehan) = ?', [mb_strtolower($asal)]))
            ->orderBy('tahun_perolehan')
            ->orderBy('bulan_perolehan')
            ->orderBy('tanggal_perolehan')
            ->orderBy('id')
            ->get();

        // Acuan merender seluruh baris sekaligus di dalam wadah bergulir
        // (`import_barang.php:437,543-630`), tanpa paginasi.
        $units = $this->susunKelompokRentang($semuaUnit);

        return Inertia::render('PencatatanBm/Inventaris/Index', [
            'units' => $units,
            'filter' => ['search' => $search, 'tahun' => $tahun, 'asal' => $asal],
            'tahunList' => InventarisUnit::query()
                ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
                ->whereIn('status', $this->statusTampil())
                ->whereNotNull('tahun_perolehan')
                ->where('tahun_perolehan', '!=', 0)
                ->distinct()
                ->orderByDesc('tahun_perolehan')
                ->pluck('tahun_perolehan'),
            'asalList' => InventarisUnit::query()
                ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
                ->whereIn('status', $this->statusTampil())
                ->whereNotNull('asal_perolehan')
                ->where('asal_perolehan', '!=', '')
                ->distinct()
                ->orderBy('asal_perolehan')
                ->pluck('asal_perolehan'),
            'kondisiList' => InventarisUnit::KONDISI_FORM,
            'canKelola' => $request->user()->can('kelola-inventaris-bm'),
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
            'kondisiList' => InventarisUnit::KONDISI_FORM,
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
                Sekolah::whereKey($targets->first()->sekolah_id)->lockForUpdate()->firstOrFail();
                $targets = InventarisUnit::whereIn('id', $targets->pluck('id'))->orderBy('id')->lockForUpdate()->get();
                foreach ($targets as $target) {
                    $this->pastikanSekolahSendiri($request, $target->sekolah_id);
                    Gate::authorize('update', $target);
                    $this->pastikanBisaDiubah($target);

                    /** @var array<string, mixed> $item */
                    $item = $itemMap->get($target->id);

                    // Modal edit kondisi hanya mengirim `id`+`kondisi`: penempatan
                    // yang sudah ada tidak boleh ikut terhapus (acuan:
                    // `edit_kondisi_unit.php:87-103` hanya menulis rincian kondisi).
                    $ruangBaru = array_key_exists('ruang_id', $item) ? $item['ruang_id'] : $target->ruang_id;
                    $pegawaiBaru = array_key_exists('pegawai_id', $item) ? $item['pegawai_id'] : $target->pegawai_id;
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
     * Edit data barang satu unit atau satu rentang register. Nomor register yang
     * sudah terbit tidak bergeser; perubahan volume menambah unit baru dengan
     * nomor berikutnya atau menghapus unit bernomor terbesar, seperti acuan.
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

        $volumeBaru = isset($validated['volume']) ? (int) $validated['volume'] : null;

        unset($validated['kondisi'], $validated['foto'], $validated['unit_ids'], $validated['volume']);

        $atribut = $validated + [
            'tahun_perolehan' => $tanggal->year,
            'bulan_perolehan' => $tanggal->month,
            'harga_satuan' => (float) ($validated['harga_satuan'] ?? 0),
            'nilai_perolehan_unit' => (float) ($validated['nilai_perolehan_unit'] ?? $validated['harga_satuan'] ?? 0),
        ];

        // `jenis_aset` selalu diturunkan dari katalog, bukan dari input klien.
        // Kode berganti = ikuti katalog apa adanya (termasuk NULL bila kode di
        // luar katalog, supaya nilai lama tidak tertinggal). Kode sama tapi unit
        // lama kosong = isi dari katalog agar baris hasil impor/sinkronisasi ikut
        // lengkap saat diedit.
        if ($validated['kode_barang'] !== $unit->kode_barang) {
            $atribut['jenis_aset'] = KodeBarang::where('kode_barang', $validated['kode_barang'])->value('jenis_aset');
        } elseif (blank($unit->jenis_aset)) {
            $jenisAsetKatalog = KodeBarang::where('kode_barang', $validated['kode_barang'])->value('jenis_aset');

            if (filled($jenisAsetKatalog)) {
                $atribut['jenis_aset'] = $jenisAsetKatalog;
            }
        }

        DB::transaction(function () use ($unit, $targetIds, $atribut, $kondisiBaru, $validated, $tanggal, $volumeBaru, $request): void {
            Sekolah::whereKey($unit->sekolah_id)->lockForUpdate()->firstOrFail();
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

            if ($volumeBaru !== null && $volumeBaru !== $terkunciList->count()) {
                $this->sesuaikanVolume($terkunciList, $volumeBaru, (int) $tanggal->year, (string) $request->user()->id);
            }
        });

        // Penyusunan ulang butuh lock `Sekolah` lebih dulu; memanggilnya di dalam
        // transaksi di atas (yang sudah mengunci unit) membalik urutan lock.
        if ($volumeBaru !== null && $volumeBaru !== count($targetIds)) {
            $this->register->susunUlang($unit->sekolah_id);
        }

        if ($request->hasFile('foto')) {
            app(UnitInventarisController::class)->storeFoto($request, $unit->fresh());
        }

        return back()->with('success', 'Data Berhasil Diperbarui!');
    }

    /**
     * Volume yang diubah di modal edit: seluruh unit sisa di-reset ke kondisi
     * `B` lalu kelebihan ditandai `dihapus_manual` / kekurangan ditambah, dan
     * nomor disusun ulang sampai rapat. Sama seperti acuan
     * (`import_barang.php:266-299`).
     *
     * @param  Collection<int, InventarisUnit>  $units
     */
    private function sesuaikanVolume(Collection $units, int $volumeBaru, int $tahun, string $penggunaId): void
    {
        $selisih = $volumeBaru - $units->count();

        if ($selisih === 0) {
            return;
        }

        InventarisUnit::whereIn('id', $units->pluck('id')->all())->update(['kondisi' => 'B']);

        if ($selisih > 0) {
            $contoh = $units->last();

            for ($i = 0; $i < $selisih; $i++) {
                InventarisUnit::create([
                    'sekolah_id' => $contoh->sekolah_id,
                    'realisasi_id' => null,
                    'pembelian_id' => $contoh->pembelian_id,
                    'unit_index' => null,
                    'kode_barang' => $contoh->kode_barang,
                    'nomor_register' => InventarisRegisterSequence::alokasi($contoh->sekolah_id, $contoh->kode_barang, $tahun),
                    'nama_barang' => $contoh->nama_barang,
                    'jenis_aset' => $contoh->jenis_aset,
                    'merk_tipe' => $contoh->merk_tipe,
                    'bahan' => $contoh->bahan,
                    'no_sertifikat' => $contoh->no_sertifikat,
                    'ukuran_bangunan' => $contoh->ukuran_bangunan,
                    'satuan' => $contoh->satuan,
                    'tanggal_perolehan' => $contoh->tanggal_perolehan,
                    'bulan_perolehan' => $contoh->bulan_perolehan,
                    'tahun_perolehan' => $contoh->tahun_perolehan,
                    'harga_satuan' => $contoh->harga_satuan,
                    'nilai_perolehan_unit' => $contoh->nilai_perolehan_unit,
                    'asal_perolehan' => $contoh->asal_perolehan,
                    'kondisi' => $contoh->kondisi,
                    'keadaan_perolehan' => $contoh->keadaan_perolehan,
                    'keterangan' => $contoh->keterangan,
                ]);
            }

            return;
        }

        foreach ($units->slice($volumeBaru) as $kelebihan) {
            $kelebihan->update([
                'status' => InventarisUnit::STATUS_DIHAPUS_MANUAL,
                'ruang_id' => null,
                'pegawai_id' => null,
            ]);
        }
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
            Sekolah::whereKey($unit->sekolah_id)->lockForUpdate()->firstOrFail();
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

        // Acuan menghapus baris lalu menomori ulang (`import_barang.php:316-327`);
        // di sini baris tetap ada untuk histori, tetapi nomornya rapat lagi.
        $this->register->susunUlang($unit->sekolah_id);

        return back()->with('success', 'Data barang berhasil dihapus.');
    }

    /**
     * Pratinjau nomor register untuk satu baris baru (tidak menaikkan sequence).
     *
     * Acuan (`import_barang.php:176-215`) tidak memakai "nomor terakhir + 1":
     * ia menyusun ulang seluruh baris tahun itu secara kronologis, menyisipkan
     * baris baru pada posisinya, lalu membaca rentang register baris itu. Jadi
     * menambah barang bertanggal lama menghasilkan nomor kecil, dan volume > 1
     * menghasilkan rentang (`004-006`).
     */
    public function nextRegister(Request $request): JsonResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        $validated = $request->validate([
            'kode_barang' => ['required', 'string', 'max:100'],
            'tahun' => ['nullable', 'integer', 'min:1900', 'max:2200'],
            'volume' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'tanggal_perolehan' => ['nullable', 'date'],
            'bulan_perolehan' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        $tahun = (int) ($validated['tahun'] ?? now()->year);
        $volume = max(1, (int) ($validated['volume'] ?? 1));
        $tanggal = $validated['tanggal_perolehan'] ?? null;
        $bulan = (int) ($validated['bulan_perolehan'] ?? ($tanggal ? (int) substr($tanggal, 5, 2) : 0));
        $hari = $tanggal ? (int) substr($tanggal, 8, 2) : 0;

        // Urutan acuan: tahun, bulan, tanggal, id.
        $baris = InventarisUnit::query()
            ->where('sekolah_id', $sekolahId)
            ->where('kode_barang', $validated['kode_barang'])
            ->where('tahun_perolehan', $tahun)
            ->whereNotIn('status', [
                InventarisUnit::STATUS_DIHAPUS_MANUAL,
                InventarisUnit::STATUS_DIHAPUS_KOREKSI,
            ])
            ->orderBy('bulan_perolehan')
            ->orderBy('tanggal_perolehan')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['bulan_perolehan', 'tanggal_perolehan'])
            ->map(fn (InventarisUnit $unit): array => [
                (int) $unit->bulan_perolehan,
                $unit->tanggal_perolehan === null ? 0 : (int) $unit->tanggal_perolehan->day,
                false,
            ])
            ->all();

        // Baris baru disisipkan sebelum baris pertama yang tanggalnya >= dirinya
        // (`import_barang.php:197-205`).
        $posisi = count($baris);
        foreach ($baris as $i => [$bulanLama, $tanggalLama]) {
            if ($bulan < $bulanLama
                || ($bulan === $bulanLama && $hari <= $tanggalLama)) {
                $posisi = $i;
                break;
            }
        }

        array_splice($baris, $posisi, 0, [[$bulan, $hari, true]]);

        $mulai = 1;
        foreach ($baris as $item) {
            if (! $item[2]) {
                $mulai++;

                continue;
            }

            $akhir = $mulai + $volume - 1;

            return response()->json([
                'register' => $volume > 1
                    ? str_pad((string) $mulai, 3, '0', STR_PAD_LEFT).'-'.str_pad((string) $akhir, 3, '0', STR_PAD_LEFT)
                    : str_pad((string) $mulai, 3, '0', STR_PAD_LEFT),
            ]);
        }

        return response()->json(['register' => '001']);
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
            // Acuan hanya membuang kode induk berpola titik ganda dan kode
            // berakhiran titik (`import_barang.php:139-155`), tanpa filter anak.
            ->where('kode_barang', 'not like', '%..%')
            ->where('kode_barang', 'not like', '%.')
            ->orderBy('kode_barang')
            ->limit(100)
            ->get(['kode_barang', 'uraian', 'jenis_aset', 'satuan']);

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

    /**
     * Ambil seluruh unit dalam rentang register berurutan yang sama dengan `$unit`.
     *
     * @return Collection<int, InventarisUnit>
     */
    private function ambilRentangUnit(InventarisUnit $unit): Collection
    {
        $kandidat = InventarisUnit::query()
            ->where('sekolah_id', $unit->sekolah_id)
            ->where('kode_barang', $unit->kode_barang)
            ->where('tahun_perolehan', $unit->tahun_perolehan)
            ->where('pembelian_id', $unit->pembelian_id)
            ->whereIn('status', $this->statusTampil())
            ->with(['ruang:id,nama_ruang', 'pegawai:id,nama_lengkap'])
            ->orderBy('nomor_register')
            ->get();

        foreach (RentangRegister::potongRun($kandidat) as $run) {
            if ($run->contains('id', $unit->id)) {
                return $run->values();
            }
        }

        return collect([$unit]);
    }

    /**
     * Kelompokkan unit dalam satu pembelian menjadi baris rentang nomor
     * register berurutan (mengikuti `import_barang.php` acuan: satu baris
     * `data_barang` = satu baris daftar).
     *
     * @param  Collection<int, InventarisUnit>  $units
     * @return Collection<int, array<string, mixed>>
     */
    private function susunKelompokRentang(Collection $units): Collection
    {
        $baris = [];

        foreach ($units->groupBy(fn (InventarisUnit $unit): string => KelompokPengadaan::kunci($unit)) as $kelompok) {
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

        // Unit impor tanpa rincian kondisi dihitung Baik, sama dengan dashboard.
        $kondisiCounts = [
            'B' => $run->where('kondisi', 'B')->count(),
            'RR' => $run->where('kondisi', 'RR')->count(),
            'RB' => $run->where('kondisi', 'RB')->count(),
        ];

        $kondisiCounts['B'] += $run->where('kondisi', InventarisUnit::KONDISI_BELUM_DISET)->count();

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
            'jenis_aset' => $pertama->jenis_aset,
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
            'keadaan_perolehan' => $pertama->keadaan_perolehan,
            'kondisi_counts' => $kondisiCounts,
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
}
