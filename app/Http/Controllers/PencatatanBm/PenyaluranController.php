<?php

namespace App\Http\Controllers\PencatatanBm;

use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Concerns\SearchesText;
use App\Http\Controllers\Concerns\TenantScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\PencatatanBm\PenyaluranAksiMassalRequest;
use App\Http\Requests\PencatatanBm\PenyaluranMassalRequest;
use App\Models\Master\Pegawai;
use App\Models\Master\Ruang;
use App\Models\PencatatanBm\Dokumen;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\PencatatanBm\Mutasi;
use App\Services\PencatatanBm\MutasiInventarisService;
use App\Services\PencatatanBm\NomorDokumenInventarisService;
use App\Support\PencatatanBm\KelompokPengadaan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Buku Penyaluran: daftar barang sekolah dikelompokkan per rentang register
 * (seperti grid `buku_salur.php` acuan), dengan aksi simpan massal, restart
 * penyaluran, edit penerima, dan cetak BAST/Pakta Integritas per baris.
 */
class PenyaluranController extends Controller
{
    use ResolvesSekolah, SearchesText, TenantScope;

    public function __construct(private readonly MutasiInventarisService $service) {}

    public function index(Request $request): Response
    {
        $sekolahId = $this->resolveSekolahId($request);
        $search = trim((string) $request->input('search', ''));
        $bulan = (string) $request->input('bulan', '');
        $tahun = (string) $request->input('tahun', '');

        $units = InventarisUnit::query()
            ->with(['ruang:id,nama_ruang', 'pegawai:id,nama_lengkap'])
            ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
            ->whereIn('status', [InventarisUnit::STATUS_AKTIF, InventarisUnit::STATUS_DIKEMBALIKAN])
            // Acuan hanya mencocokkan nama jenis barang dan merek/tipe
            // (`buku_salur.php:906-909`); kode barang dan nomor register tidak
            // ikut dicari supaya hasil query sama dengan acuan.
            ->when($search, fn (Builder $q) => $this->whereAnyLike(
                $q,
                ['nama_barang', 'merk_tipe'],
                $search,
            ))
            ->when($bulan !== '', fn (Builder $q) => $q->where('bulan_perolehan', (int) $bulan))
            ->when($tahun !== '', fn (Builder $q) => $q->where('tahun_perolehan', (int) $tahun))
            ->orderByDesc('tahun_perolehan')
            ->orderByDesc('bulan_perolehan')
            // Acuan mengurutkan register dengan `CAST(reg AS UNSIGNED)`
            // (`buku_salur.php:910-913`); urutan teks menaruh `1000` sebelum `999`.
            ->orderByRaw('CAST(nomor_register AS INTEGER)')
            ->orderBy('nomor_register')
            ->get();

        return Inertia::render('PencatatanBm/Penyaluran/Index', [
            'baris' => $this->susunBaris($units, $this->keteranganPenyaluran($units)),
            'ruangList' => Ruang::query()
                ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
                ->whereNull('deleted_at')
                ->orderBy('nama_ruang')
                ->get(['id', 'nama_ruang']),
            'pegawaiList' => Pegawai::query()
                ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
                ->whereNull('deleted_at')
                ->orderBy('nama_lengkap')
                ->get(['id', 'nama_lengkap']),
            // Acuan (`buku_salur.php:515-531`) mengisi dropdown bulan dari nilai
            // bulan yang benar-benar ada di data sekolah, bukan 12 bulan tetap.
            'bulanList' => InventarisUnit::query()
                ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
                ->whereNotNull('bulan_perolehan')
                ->distinct()
                ->orderBy('bulan_perolehan')
                ->pluck('bulan_perolehan')
                ->map(fn ($b): int => (int) $b)
                ->values()
                ->all(),
            'tahunList' => InventarisUnit::query()
                ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
                ->whereNotNull('tahun_perolehan')
                ->where('tahun_perolehan', '>', 0)
                ->distinct()
                ->orderByDesc('tahun_perolehan')
                ->pluck('tahun_perolehan')
                ->map(fn ($t): int => (int) $t)
                ->values()
                ->all(),
            'filter' => ['search' => $search, 'bulan' => $bulan, 'tahun' => $tahun],
            'asalList' => InventarisUnit::query()
                ->when($sekolahId, fn (Builder $q) => $q->where('sekolah_id', $sekolahId))
                ->whereNotNull('asal_perolehan')
                ->distinct()
                ->orderBy('asal_perolehan')
                ->pluck('asal_perolehan'),
            'canMutasi' => $request->user()->can('mutasi-inventaris-bm'),
            'canCetak' => $request->user()->can('cetak-inventaris-bm'),
            'nomorBastBerikutnya' => $sekolahId
                ? app(NomorDokumenInventarisService::class)->pratinjau($sekolahId, 'bast')
                : null,
            // Acuan mengisi nomor Pakta di modal (`buku_salur.php:1730-1745`);
            // pratinjau server menggantikannya, sama seperti BAST (§2 paritas).
            'nomorFaktaBerikutnya' => $sekolahId
                ? app(NomorDokumenInventarisService::class)->pratinjau($sekolahId, 'fakta_integritas')
                : null,
        ]);
    }

    /**
     * Simpan penyaluran untuk banyak unit sekaligus, satu baris = satu rentang
     * register. Semua baris dalam satu transaksi: satu unit yang ditolak
     * membatalkan seluruh penyimpanan supaya tabel tidak setengah tersimpan.
     */
    public function storeMassal(PenyaluranMassalRequest $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);
        $jumlah = 0;

        DB::transaction(function () use ($request, $sekolahId, &$jumlah): void {
            foreach ($request->validated()['baris'] as $baris) {
                $units = InventarisUnit::query()
                    ->where('sekolah_id', $sekolahId)
                    ->whereIn('id', $baris['unit_ids'])
                    ->orderBy('nomor_register')
                    ->get();

                if ($units->count() !== count($baris['unit_ids'])) {
                    abort(404);
                }

                // Acuan membolehkan menyalurkan sebagian isi baris (`vol`); unit
                // yang sudah ditempatkan tidak boleh disalurkan ulang.
                $sisa = $units->filter(
                    fn (InventarisUnit $unit): bool => $unit->ruang_id === null && $unit->pegawai_id === null,
                )->values();

                if ($sisa->isEmpty()) {
                    throw ValidationException::withMessages([
                        'unit' => 'Unit sudah disalurkan. Gunakan mutasi untuk memindahkannya.',
                    ]);
                }

                $vol = (int) ($baris['vol'] ?? $sisa->count());

                if ($vol > $sisa->count()) {
                    throw ValidationException::withMessages([
                        'baris' => 'Jumlah yang disalurkan melebihi sisa unit pada baris ini.',
                    ]);
                }

                $units = $sisa->take($vol);

                foreach ($units as $unit) {
                    Gate::authorize('mutasi', $unit);

                    $this->service->salurkan($unit, [
                        'ruang_id' => $baris['ruang_id'],
                        'pegawai_id' => $baris['pegawai_id'] ?? null,
                        'tanggal' => $baris['tanggal'],
                        'keterangan' => $baris['keterangan'] ?? null,
                    ], (string) $request->user()->id);

                    $jumlah++;
                }
            }
        });

        return back()->with('success', "{$jumlah} unit disalurkan.");
    }

    /** Restart penyaluran satu baris: seluruh unit kembali ke gudang. */
    public function resetMassal(PenyaluranAksiMassalRequest $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);
        $unitIds = $request->validated()['unit_ids'];
        $jumlah = 0;

        DB::transaction(function () use ($request, $sekolahId, $unitIds, &$jumlah): void {
            $units = $this->kunciUnits($sekolahId, $unitIds);

            foreach ($units as $unit) {
                Gate::authorize('mutasi', $unit);

                if ($unit->status === InventarisUnit::STATUS_DIKEMBALIKAN) {
                    throw ValidationException::withMessages([
                        'unit' => "Unit {$unit->nomor_register} sudah dikembalikan, penyaluran tidak bisa direstart.",
                    ]);
                }

                // Unit yang belum ditempatkan memang sudah di gudang.
                if ($unit->ruang_id === null && $unit->pegawai_id === null) {
                    continue;
                }

                $this->service->koreksi(
                    $unit,
                    ['keterangan' => 'Penyaluran direset', 'tanggal' => now()->toDateString()],
                    (string) $request->user()->id,
                );

                $unit->update([
                    'ruang_id' => null,
                    'pegawai_id' => null,
                    'status' => InventarisUnit::STATUS_AKTIF,
                ]);

                $jumlah++;
            }
        });

        return back()->with(
            'success',
            $jumlah > 0 ? "{$jumlah} unit penyalurannya direstart." : 'Tidak ada unit yang perlu direstart.',
        );
    }

    /** Edit penerima/lokasi satu baris setelah barang disalurkan. */
    public function ubahPenerimaMassal(PenyaluranAksiMassalRequest $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);
        $data = $request->validated();
        $jumlah = 0;

        DB::transaction(function () use ($request, $sekolahId, $data, &$jumlah): void {
            $units = $this->kunciUnits($sekolahId, $data['unit_ids']);

            foreach ($units as $unit) {
                Gate::authorize('mutasi', $unit);

                $this->service->mutasikan($unit, [
                    'ruang_id' => $data['ruang_id'] ?? null,
                    'pegawai_id' => $data['pegawai_id'] ?? null,
                    'tanggal' => now()->toDateString(),
                ], (string) $request->user()->id);

                $jumlah++;
            }
        });

        return back()->with('success', "{$jumlah} unit penerimanya diperbarui.");
    }

    /**
     * Riwayat BAST/Pakta Integritas untuk satu baris Buku Penyaluran, padanan
     * panel history modal acuan (`buku_salur.php:2199-2284`). Baris selalu satu
     * unit: BAST dicari lewat `inventaris_unit_id`, Pakta Integritas lewat
     * penerima baris tersebut (dokumennya diterbitkan per pegawai).
     *
     * @return array<int, array<string, mixed>>
     */
    public function riwayat(Request $request): array
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);
        $validated = $request->validate([
            'unit_ids' => ['required', 'array', 'min:1', 'max:500'],
            'unit_ids.*' => ['required', 'uuid'],
            'jenis' => ['required', 'string', Rule::in(['bast', 'fakta_integritas'])],
        ]);

        $units = InventarisUnit::query()
            ->with('pegawai:id,nama_lengkap')
            ->where('sekolah_id', $sekolahId)
            ->whereIn('id', array_values(array_unique($validated['unit_ids'])))
            ->get(['id', 'pegawai_id']);

        $query = Dokumen::query()
            ->where('sekolah_id', $sekolahId)
            ->where('jenis', $validated['jenis'])
            ->latest('created_at');

        if ($validated['jenis'] === 'bast') {
            $query->whereIn('inventaris_unit_id', $units->pluck('id')->all());
        } else {
            $query->whereIn('inventaris_pegawai_id', $units->pluck('pegawai_id')->filter()->unique()->all());
        }

        return $query
            ->get(['id', 'nomor', 'tanggal', 'created_at', 'inventaris_pegawai_id', 'payload'])
            ->map(fn (Dokumen $dokumen): array => [
                'id' => $dokumen->id,
                'nomor' => $dokumen->nomor,
                'tanggal' => $dokumen->tanggal?->format('Y-m-d'),
                'dibuat' => $dokumen->created_at?->toIso8601String(),
                // Acuan menampilkan `Nama Penerima` pada kartu history
                // (`buku_salur.php:1620-1650`); snapshot dokumen sudah menyimpannya.
                'nama_penerima' => $dokumen->payload['penerima']['nama'] ?? null,
            ])
            ->values()
            ->all();
    }

    /**
     * Keterangan penyaluran terakhir per unit, sumber kolom `KET` grid acuan
     * (`buku_salur.php:1019,1087` membaca `penyaluran.keterangan`, padanannya
     * `inventaris_mutasi.keterangan` ber-jenis `penyaluran`). Kolom
     * `inventaris_unit.keterangan` bukan sumbernya: itu keterangan aset dari
     * form inventaris.
     *
     * @param  Collection<int, InventarisUnit>  $units
     * @return array<string, string|null>
     */
    private function keteranganPenyaluran(Collection $units): array
    {
        return Mutasi::query()
            ->whereIn('inventaris_unit_id', $units->pluck('id')->all())
            ->where('jenis', 'penyaluran')
            ->orderBy('tanggal')
            ->orderBy('created_at')
            ->get(['inventaris_unit_id', 'keterangan'])
            ->reduce(function (array $peta, Mutasi $mutasi): array {
                $keterangan = trim((string) $mutasi->keterangan);

                if ($keterangan !== '') {
                    $peta[$mutasi->inventaris_unit_id] = $keterangan;
                }

                return $peta;
            }, []);
    }

    /**
     * Kunci unit yang diminta dan pastikan himpunannya tepat sama dengan
     * permintaan (bukan hanya jumlahnya).
     *
     * @param  array<int, string>  $unitIds
     * @return Collection<int, InventarisUnit>
     */
    private function kunciUnits(string $sekolahId, array $unitIds): Collection
    {
        $units = InventarisUnit::query()
            ->where('sekolah_id', $sekolahId)
            ->whereIn('id', $unitIds)
            ->orderBy('nomor_register')
            ->lockForUpdate()
            ->get();

        $diminta = collect($unitIds)->unique()->sort()->values()->all();
        $ditemukan = $units->pluck('id')->sort()->values()->all();

        if ($diminta !== $ditemukan) {
            abort(404);
        }

        return $units;
    }

    /**
     * Susun baris Buku Penyaluran: satu unit = satu baris, mengikuti loop
     * pemecahan register di `buku_salur.php` acuan. Kolom VOL pengadaan berisi
     * total unit satu batch pembelian, kolom VOL penyaluran berisi 1 (atau
     * jumlah unit paket yang sudah disalurkan sekaligus). `pemisah_tahun`
     * menandai barang yang sama dengan baris sebelumnya tetapi tahun perolehan
     * berbeda; `pembatas_barang` menandai barang yang berganti — acuan
     * menyisipkan garis hijau pada keduanya (`buku_salur.php:1319-1340`).
     *
     * @param  Collection<int, InventarisUnit>  $units
     * @param  array<string, string|null>  $keteranganPenyaluran
     * @return array<int, array<string, mixed>>
     */
    private function susunBaris(Collection $units, array $keteranganPenyaluran = []): array
    {
        // Hitung volume batch tanpa `groupBy`: pengelompokan memindahkan baris
        // antar batch yang nomor registernya berselang-seling, sedangkan acuan
        // menampilkan baris murni urut tahun/bulan/register (`buku_salur.php:910`).
        $volumePengadaan = $units
            ->countBy(fn (InventarisUnit $unit): string => KelompokPengadaan::kunci($unit));

        $baris = [];
        $sebelumnya = null;

        foreach ($units as $unit) {
            $sudahTersalur = $unit->ruang_id !== null || $unit->pegawai_id !== null;

            $kunciBarang = [
                $unit->nama_barang,
                $unit->merk_tipe,
                $unit->kode_barang,
                (string) $unit->harga_satuan,
            ];

            // `setGarisHijau` acuan membentuk kunci dari nama|merk|harga saja
            // (`buku_salur.php:1322-1326`), tanpa kode barang.
            $kunciPembatas = [$unit->nama_barang, $unit->merk_tipe, (string) $unit->harga_satuan];

            $baris[] = [
                'id' => $unit->id,
                'unit_ids' => [$unit->id],
                'sisa_unit_ids' => $sudahTersalur ? [] : [$unit->id],
                'kode_barang' => $unit->kode_barang,
                'nama_barang' => $unit->nama_barang,
                'merk_tipe' => $unit->merk_tipe,
                // Acuan mencetak kolom TGL sebagai nomor hari, bukan tanggal
                // lengkap (`buku_salur.php:1040`).
                'hari_perolehan' => $unit->tanggal_perolehan?->day,
                'tanggal_perolehan' => $unit->tanggal_perolehan?->format('d/m/Y'),
                'bulan_perolehan' => $unit->bulan_perolehan,
                'tahun_perolehan' => $unit->tahun_perolehan,
                'volume' => 1,
                'volume_pengadaan' => $volumePengadaan[KelompokPengadaan::kunci($unit)] ?? 1,
                'satuan' => $unit->satuan,
                'harga_satuan' => (float) $unit->harga_satuan,
                'nomor_register' => $unit->nomor_register,
                'ruang_id' => $unit->ruang_id,
                'pegawai_id' => $unit->pegawai_id,
                // Acuan menghapus baris `penyaluran` saat restart, jadi KET
                // ikut kosong; histori di sini tidak dihapus, maka nilainya
                // hanya dipakai selama unit benar-benar masih ditempatkan.
                'keterangan' => $sudahTersalur ? ($keteranganPenyaluran[$unit->id] ?? null) : null,
                'sudah_disalurkan' => $sudahTersalur,
                'sisa' => $sudahTersalur ? 0 : 1,
                'pemisah_tahun' => $sebelumnya !== null
                    && $sebelumnya['barang'] === $kunciBarang
                    && $sebelumnya['tahun'] !== $unit->tahun_perolehan,
                // Acuan memberi garis hijau di atas baris pertama barang yang
                // berbeda dari baris sebelumnya (`buku_salur.php:1319-1340`).
                'pembatas_barang' => $sebelumnya !== null && $sebelumnya['pembatas'] !== $kunciPembatas,
            ];

            $sebelumnya = [
                'barang' => $kunciBarang,
                'pembatas' => $kunciPembatas,
                'tahun' => $unit->tahun_perolehan,
            ];
        }

        return $baris;
    }
}
