<?php

namespace App\Http\Controllers\DistribusiBhp;

use App\Exports\DistribusiBhp\BhpBarangTemplateExport;
use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Controller;
use App\Models\DistribusiBhp\Barang;
use App\Models\DistribusiBhp\HargaBarang;
use App\Models\DistribusiBhp\KodeRekening;
use App\Models\DistribusiBhp\PenerimaanDetail;
use App\Models\DistribusiBhp\PengajuanDetail;
use App\Models\Master\Sekolah;
use App\Services\DistribusiBhp\NuspService;
use App\Support\DistribusiBhp\KodeBarang;
use App\Support\DistribusiBhp\SumberDana;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class BarangController extends Controller
{
    use ResolvesSekolah;

    public function __construct(private readonly NuspService $nusp) {}

    public function index(Request $request): Response
    {
        $sekolahId = $this->resolveSekolahId($request);
        $sumberDana = SumberDana::pilih(
            $request->validate([
                'sumber_dana' => ['nullable', Rule::in(SumberDana::SEMUA)],
                'sekolah_id' => ['nullable', 'uuid'],
            ])['sumber_dana'] ?? null,
        );
        $sekolahId = $this->sekolahDipilih($request, $sekolahId);

        return SumberDana::dengan($sumberDana, function () use ($sekolahId, $sumberDana, $request): Response {
            $items = Barang::with(['kodeRekening', 'harga'])
                ->milik($sekolahId)
                ->orderBy('nama_barang')
                ->get();

            $stats = [
                'total' => $items->count(),
                'stok_terpakai' => $items->filter(fn (Barang $b) => $b->harga->isNotEmpty())->count(),
                'bulan_ini' => Barang::milik($sekolahId)->where('created_at', '>=', now()->startOfMonth())->count(),
            ];

            return Inertia::render('DistribusiBhp/Master/Barang/Index', [
                'items' => $items,
                'sumberDana' => $sumberDana,
                'sekolahId' => $sekolahId,
                'sekolahOptions' => $this->isSekolahUser($request->user()) ? [] : $this->sekolahOptions(),
                'stats' => $stats,
                'kodeBarangOptions' => KodeBarang::OPSI,
                'kodeRekening' => KodeRekening::milik($sekolahId)->orderBy('kode')->get(['id', 'kode', 'nama', 'kode_barang', 'uraian_kode_barang']),
            ]);
        });
    }

    public function store(Request $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        $validated = $request->validate([
            'nama_barang' => ['required', 'string', 'max:255'],
            'satuan' => ['nullable', 'string', 'max:50'],
            'kode_rekening_id' => ['required', 'uuid'],
            'sumber_dana' => ['required', Rule::in(SumberDana::SEMUA)],
            'harga_satuan' => ['required', 'integer', 'min:1'],
        ]);

        $sumberDana = SumberDana::normalisasi($validated['sumber_dana']);

        return SumberDana::dengan($sumberDana, function () use ($validated, $request, $sumberDana, $sekolahId): RedirectResponse {
            $rekening = KodeRekening::milik($sekolahId)->find($validated['kode_rekening_id']);

            if (! $rekening) {
                return back()->withErrors([
                    'kode_rekening_id' => 'Kode rekening tidak sesuai dengan sumber dana '.$sumberDana.' atau bukan milik sekolah ini.',
                ])->withInput();
            }

            try {
                $nusp = $this->nusp->generate($rekening, $sekolahId);
            } catch (RuntimeException $e) {
                return back()->withErrors(['kode_rekening_id' => $e->getMessage()])->withInput();
            }

            DB::transaction(function () use ($validated, $request, $rekening, $nusp, $sekolahId) {
                $barang = Barang::create([
                    'sekolah_id' => $sekolahId,
                    'kode_barang' => $nusp,
                    'nama_barang' => $validated['nama_barang'],
                    'spesifikasi_barang_nusp' => $nusp,
                    'satuan' => $validated['satuan'] ?? null,
                    'kode_rekening_id' => $rekening->id,
                ]);

                $barang->harga()->create([
                    'harga_satuan' => $validated['harga_satuan'],
                    'created_by' => $request->user()->id,
                ]);
            });

            return back()->with('success', 'Barang berhasil ditambahkan.');
        });
    }

    public function update(Request $request, Barang $barang): RedirectResponse
    {
        $this->pastikanMilik($request, $barang->sekolah_id);

        $validated = $request->validate([
            'nama_barang' => ['required', 'string', 'max:255'],
            'satuan' => ['nullable', 'string', 'max:50'],
            'kode_rekening_id' => ['required', 'uuid'],
            'sumber_dana' => ['required', Rule::in(SumberDana::SEMUA)],
        ]);

        $rekening = KodeRekening::milik($barang->sekolah_id)->find($validated['kode_rekening_id']);

        if (! $rekening) {
            return back()->withErrors([
                'kode_rekening_id' => 'Kode rekening tidak sesuai dengan sumber dana '.$barang->sumber_dana.' atau bukan milik sekolah ini.',
            ])->withInput();
        }

        // NUSP hanya di-generate ulang bila kode rekening berubah; selain itu
        // NUSP lama dipertahankan (agar penomoran dokumen historis tetap valid).
        $nusp = $barang->spesifikasi_barang_nusp;
        $kodeBarang = $barang->kode_barang;

        if ($barang->kode_rekening_id !== $rekening->id) {
            try {
                $nusp = $this->nusp->generate($rekening, $barang->sekolah_id);
                $kodeBarang = $nusp;
            } catch (RuntimeException $e) {
                return back()->withErrors(['kode_rekening_id' => $e->getMessage()])->withInput();
            }
        }

        $barang->update([
            'kode_barang' => $kodeBarang,
            'nama_barang' => $validated['nama_barang'],
            'spesifikasi_barang_nusp' => $nusp,
            'satuan' => $validated['satuan'] ?? null,
            'kode_rekening_id' => $rekening->id,
        ]);

        return back()->with('success', 'Barang berhasil diperbarui.');
    }

    public function destroy(Request $request, Barang $barang): RedirectResponse
    {
        $this->pastikanMilik($request, $barang->sekolah_id);

        $dipakai = PenerimaanDetail::where('barang_id', $barang->id)->exists()
            || PengajuanDetail::where('barang_id', $barang->id)->exists();

        if ($dipakai) {
            return back()->with('error', 'Barang tidak dapat dihapus karena masih dipakai pada penerimaan/pengajuan.');
        }

        DB::transaction(function () use ($barang) {
            $barang->harga()->delete();
            $barang->delete();
        });

        return back()->with('success', 'Barang berhasil dihapus.');
    }

    public function hargaIndex(Request $request, Barang $barang): Response
    {
        $this->pastikanMilik($request, $barang->sekolah_id);

        return Inertia::render('DistribusiBhp/Master/Barang/KelolaHarga', [
            'barang' => $barang->only(['id', 'kode_barang', 'nama_barang', 'spesifikasi_barang_nusp', 'satuan']),
            'sumberDana' => $barang->sumber_dana,
            'hargaList' => $barang->harga()->orderByDesc('created_at')->get(['id', 'harga_satuan', 'created_at']),
        ]);
    }

    public function storeHarga(Request $request, Barang $barang): RedirectResponse
    {
        $this->pastikanMilik($request, $barang->sekolah_id);

        $validated = $request->validate([
            'sumber_dana' => ['required', Rule::in(SumberDana::SEMUA)],
            'harga_satuan' => ['required', 'integer', 'min:1'],
        ]);

        $barang->harga()->create([
            'harga_satuan' => $validated['harga_satuan'],
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Harga barang berhasil ditambahkan.');
    }

    public function updateHarga(Request $request, HargaBarang $harga): RedirectResponse
    {
        $this->pastikanMilik($request, $harga->barang?->sekolah_id);

        $validated = $request->validate([
            'harga_satuan' => ['required', 'integer', 'min:1'],
        ]);

        $harga->update(['harga_satuan' => $validated['harga_satuan']]);

        return back()->with('success', 'Harga barang berhasil diperbarui.');
    }

    public function destroyHarga(Request $request, HargaBarang $harga): RedirectResponse
    {
        $this->pastikanMilik($request, $harga->barang?->sekolah_id);

        $harga->delete();

        return back()->with('success', 'Harga barang berhasil dihapus.');
    }

    /**
     * Impor data barang dari Excel (all-or-nothing: satu baris invalid = batal semua).
     *
     * Kolom (index berbasis 0): [0] Kode Rekening*, [1] Nama Barang*, [2] Satuan*,
     * [3] Harga Satuan*. Baris 1 = header, dilewati.
     *
     * Kode Barang & NUSP di-generate otomatis dari kode rekening. Untuk nama barang
     * yang sama dengan harga berbeda, harga baru ditambahkan ke daftar harga barang
     * yang sudah ada; nama & harga yang sama persis ditolak (duplikat).
     */
    public function import(Request $request): RedirectResponse|JsonResponse
    {
        return $this->impor($request, false);
    }

    public function previewImport(Request $request): JsonResponse|RedirectResponse
    {
        return $this->impor($request, true);
    }

    private function impor(Request $request, bool $preview): RedirectResponse|JsonResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);
        $validated = $request->validate([
            'file' => 'required|file|max:10240|mimes:xlsx,xls',
            'sumber_dana' => ['required', Rule::in(SumberDana::SEMUA)],
        ]);

        $sumberDana = SumberDana::normalisasi($validated['sumber_dana']);

        return SumberDana::dengan($sumberDana, function () use ($request, $preview, $sumberDana, $sekolahId): RedirectResponse|JsonResponse {
            try {
                $rows = Excel::toCollection(null, $request->file('file'))->first();
            } catch (Throwable) {
                return $this->gagalImpor('Berkas tidak dapat dibaca. Pastikan format .xlsx atau .xls yang valid.', $preview, $sumberDana);
            }

            $dataRows = $rows instanceof Collection ? $rows->slice(1)->values() : collect();

            // ponytail: batas 1000 baris per import, naikkan jika kebutuhan riil melebihi
            if ($dataRows->count() > 1000) {
                return $this->gagalImpor('Berkas terlalu besar: maksimal 1000 baris data per impor.', $preview, $sumberDana);
            }

            $dataRows = $dataRows->filter(fn ($row): bool => collect($row)->contains(fn ($v): bool => trim((string) $v) !== ''));

            if ($dataRows->isEmpty()) {
                return $this->gagalImpor('Berkas tidak berisi data untuk diimpor.', $preview, $sumberDana);
            }

            $rekeningPerKode = KodeRekening::milik($sekolahId)
                ->whereIn('kode', $dataRows->pluck(0)->map(fn ($v) => trim((string) $v))->filter()->unique())
                ->get()
                ->keyBy(fn (KodeRekening $r): string => (string) $r->kode);

            // Barang yang sudah ada, di-index per (nama lowercase) → instance.
            $barangPerNama = Barang::with('harga')
                ->milik($sekolahId)
                ->get()
                ->keyBy(fn (Barang $b): string => mb_strtolower(trim($b->nama_barang)));

            $errors = [];
            $hargaPerBaris = [];
            $terlihat = []; // "nama|harga" yang sudah muncul di berkas ini
            $barisPratinjau = [];
            $namaTerlihat = [];
            foreach ($dataRows as $i => $row) {
                $noBaris = $i + 2;
                $raw = fn (int $idx): mixed => $row[$idx] ?? null;
                $get = fn (int $idx): string => trim((string) ($raw($idx) ?? ''));

                $kodeRekening = $get(0);
                $rekening = $kodeRekening !== '' ? $rekeningPerKode->get($kodeRekening) : null;

                if ($kodeRekening === '') {
                    $errors[] = "Baris {$noBaris}: Kode Rekening wajib diisi.";
                } elseif (! $rekening) {
                    $errors[] = "Baris {$noBaris}: Kode Rekening \"{$kodeRekening}\" tidak ditemukan.";
                } elseif (trim((string) $rekening->kode_barang) === '') {
                    $errors[] = "Baris {$noBaris}: Kode Rekening \"{$kodeRekening}\" belum memiliki Kode Barang.";
                }

                $nama = $get(1);
                if ($nama === '') {
                    $errors[] = "Baris {$noBaris}: Nama Barang wajib diisi.";
                } elseif (mb_strlen($nama) > 255) {
                    $errors[] = "Baris {$noBaris}: Nama Barang maksimal 255 karakter.";
                }

                if ($get(2) === '') {
                    $errors[] = "Baris {$noBaris}: Satuan wajib diisi.";
                } elseif (mb_strlen($get(2)) > 50) {
                    $errors[] = "Baris {$noBaris}: Satuan maksimal 50 karakter.";
                }

                if (! $this->angkaBulat($raw(3))) {
                    $errors[] = "Baris {$noBaris}: Harga Satuan wajib berupa bilangan bulat.";
                } elseif ((int) $this->normalisasiAngka($raw(3)) <= 0) {
                    $errors[] = "Baris {$noBaris}: Harga Satuan harus lebih dari 0.";
                }

                $harga = (int) $this->normalisasiAngka($raw(3));
                $hargaPerBaris[$i] = $harga;

                if ($nama !== '') {
                    $key = mb_strtolower($nama);
                    $jejak = $key.'|'.$harga;

                    if (isset($terlihat[$jejak])) {
                        $errors[] = "Baris {$noBaris}: \"{$nama}\" dengan harga Rp".number_format($harga, 0, ',', '.').' muncul lebih dari sekali di berkas.';
                    } else {
                        $terlihat[$jejak] = true;
                    }

                    $existing = $barangPerNama->get($key);
                    if ($existing && $existing->harga->contains(fn ($h) => (int) $h->harga_satuan === $harga)) {
                        $errors[] = "Baris {$noBaris}: \"{$nama}\" dengan harga Rp".number_format($harga, 0, ',', '.').' sudah ada (duplikat).';
                    }
                }
            }

            if ($preview) {
                foreach ($dataRows as $i => $row) {
                    $nama = trim((string) ($row[1] ?? ''));
                    $key = mb_strtolower($nama);
                    $noBaris = $i + 2;
                    $barisPratinjau[] = [
                        'baris' => $noBaris,
                        'kolom' => [trim((string) ($row[0] ?? '')), $nama, trim((string) ($row[2] ?? '')), $this->angkaBulat($row[3] ?? null) ? (string) $hargaPerBaris[$i] : (string) ($row[3] ?? '')],
                        'aksi' => $barangPerNama->has($key) || isset($namaTerlihat[$key]) ? 'Tambah varian harga ke barang yang sama; satuan dan rekening barang tidak diubah' : 'Buat barang dan harga baru; NUSP dibuat saat simpan',
                        'errors' => array_values(array_filter($errors, fn (string $pesan): bool => str_starts_with($pesan, "Baris {$noBaris}:"))),
                    ];
                    $namaTerlihat[$key] = true;
                }

                return response()->json(['valid' => $errors === [], 'sumber_dana' => $sumberDana, 'sekolah_id' => $sekolahId, 'rows' => $barisPratinjau, 'errors' => $errors]);
            }

            if ($errors !== []) {
                $ringkasan = count($errors) > 5
                    ? implode(' ', array_slice($errors, 0, 5)).' (dan '.(count($errors) - 5).' kesalahan lain)'
                    : implode(' ', $errors);

                return back()->with('error', "Impor dibatalkan, tidak ada data tersimpan. {$ringkasan}");
            }

            $dibuat = 0;
            $hargaDitambah = 0;

            try {
                DB::transaction(function () use ($dataRows, $hargaPerBaris, $rekeningPerKode, $request, $sekolahId, &$dibuat, &$hargaDitambah) {
                    KodeRekening::milik($sekolahId)->whereIn('id', $rekeningPerKode->pluck('id'))->orderBy('id')->lockForUpdate()->get();
                    $barangPerNama = Barang::with('harga')->milik($sekolahId)->orderBy('id')->lockForUpdate()->get()->keyBy(fn (Barang $b): string => mb_strtolower(trim($b->nama_barang)));
                    foreach ($dataRows as $i => $row) {
                        $get = fn (int $idx): string => trim((string) ($row[$idx] ?? ''));
                        /** @var KodeRekening $rekening */
                        $rekening = $rekeningPerKode->get($get(0));
                        $nama = $get(1);
                        $key = mb_strtolower($nama);

                        $barang = $barangPerNama->get($key);
                        if ($barang && $barang->harga->contains(fn (HargaBarang $harga): bool => (int) $harga->harga_satuan === $hargaPerBaris[$i])) {
                            throw ValidationException::withMessages(['file' => 'Data master berubah: nama dan harga sudah ada. Periksa pratinjau kembali.']);
                        }

                        if (! $barang) {
                            $nusp = $this->nusp->generate($rekening, $sekolahId);
                            $barang = Barang::create([
                                'sekolah_id' => $sekolahId,
                                'kode_barang' => $nusp,
                                'nama_barang' => $nama,
                                'spesifikasi_barang_nusp' => $nusp,
                                'satuan' => $get(2),
                                'kode_rekening_id' => $rekening->id,
                            ]);
                            $barangPerNama->put($key, $barang);
                            $dibuat++;
                        }

                        $hargaBaru = $barang->harga()->create([
                            'harga_satuan' => $hargaPerBaris[$i],
                            'created_by' => $request->user()->id,
                        ]);
                        $barang->harga->push($hargaBaru);
                        $hargaDitambah++;
                    }
                });
            } catch (QueryException $e) {
                report($e);

                return back()->with('error', 'Impor gagal, tidak ada data tersimpan. Data master mungkin berubah; periksa pratinjau kembali.');
            }

            return back()->with('success', "{$dibuat} barang baru diimpor, {$hargaDitambah} harga ditambahkan.");
        });
    }

    /** Mutasi master hanya untuk sekolah pemiliknya; sekolah lain 404. */
    private function pastikanMilik(Request $request, ?string $sekolahPemilik): void
    {
        $sekolahId = $this->resolveSekolahId($request);

        if ($sekolahId !== null && (string) $sekolahId !== (string) $sekolahPemilik) {
            abort(404);
        }
    }

    private function gagalImpor(string $pesan, bool $preview, string $sumberDana): RedirectResponse|JsonResponse
    {
        return $preview
            ? response()->json(['valid' => false, 'sumber_dana' => $sumberDana, 'rows' => [], 'errors' => [$pesan]])
            : back()->with('error', $pesan);
    }

    public function template(Request $request): BinaryFileResponse
    {
        // Nilai asing tetap ditolak (422); kosong = ikuti prefix URL supaya
        // halaman /bopd/ tidak diam-diam mengunduh template BOS.
        $diminta = $request->query('sumber_dana');
        if ($diminta !== null && ! SumberDana::valid($diminta)) {
            abort(422, 'Sumber dana tidak valid.');
        }
        $sumberDana = SumberDana::normalisasi($diminta ?? SumberDana::pilih());

        $sekolahId = $this->resolveSekolahId($request);
        $contoh = SumberDana::dengan($sumberDana, fn () => KodeRekening::milik($sekolahId)->orderBy('kode')
            ->limit(3)
            ->get()
            ->map(fn (KodeRekening $r): array => [
                'kode_rekening' => (string) $r->kode,
                'nama_barang' => '',
                'satuan' => '',
                'harga_satuan' => 0,
            ])
            ->all());

        return Excel::download(
            new BhpBarangTemplateExport($contoh),
            "template-data-barang-{$sumberDana}.xlsx",
        );
    }

    private function normalisasiAngka(mixed $nilai): string
    {
        return str_replace(['.', ',', ' '], '', (string) $nilai);
    }

    private function angkaBulat(mixed $nilai): bool
    {
        if (is_int($nilai)) {
            return true;
        }

        if (is_float($nilai)) {
            return floor($nilai) === $nilai;
        }

        $teks = trim((string) $nilai);
        if ($teks === '') {
            return false;
        }

        return preg_match('/^\d+$/', str_replace(['.', ',', ' '], '', $teks)) === 1;
    }
}
