<?php

namespace App\Http\Controllers\PencatatanBm;

use App\Exports\InventarisTemplateExport;
use App\Exports\TemplateExport;
use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Controller;
use App\Http\Requests\PencatatanBm\PendaftaranInventarisRequest;
use App\Models\Master\KodeBarang;
use App\Models\PencatatanBm\Foto;
use App\Models\PencatatanBm\InventarisRegisterSequence;
use App\Models\PencatatanBm\InventarisUnit;
use App\Services\PencatatanBm\PendaftaranInventarisService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pendaftaran unit inventaris di luar realisasi: input manual dan impor Excel.
 * Keduanya memakai layanan yang sama supaya penomoran register tetap satu pintu.
 *
 * Impor mengikuti acuan: unggah berkas → halaman verifikasi per item → simpan.
 * Tidak ada jalur impor yang langsung menulis sebelum operator memverifikasi.
 */
class PendaftaranInventarisController extends Controller
{
    use ResolvesSekolah;

    /** Kunci session berisi baris hasil parse yang menunggu verifikasi. */
    public const SESSION_IMPOR = 'inventaris_import_baris';

    /** Header template acuan; urutan ini yang dibaca parser. */
    public const HEADER_ACUAN = [
        'Kode Barang', 'Nama Barang', 'Merek / Type', 'Tanggal',
        'Bulan Perolehan', 'Tahun Perolehan', 'Satuan', 'Volume', 'Harga Satuan',
    ];

    /**
     * Header `template_import_inventaris_langsung.xlsx`. Urutan ini yang dibaca
     * `importLangsung()`; berbeda dari HEADER_ACUAN (Sumber Perolehan + Bahan).
     */
    public const HEADER_IMPOR_LANGSUNG = [
        'Sumber Perolehan', 'Kode Barang', 'Nama Barang', 'Merek / Type', 'Bahan',
        'Tanggal', 'Bulan Perolehan', 'Tahun Perolehan', 'Satuan', 'Volume', 'Harga Satuan',
    ];

    /** Kondisi yang ditawarkan halaman verifikasi, sama dengan acuan. */
    public const KONDISI_VERIFIKASI = ['B', 'RR', 'RB'];

    public function __construct(private readonly PendaftaranInventarisService $pendaftaran) {}

    public function store(PendaftaranInventarisRequest $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        $unit = $this->pendaftaran->daftarkan($sekolahId, [
            ...$request->safe()->except('foto'),
            'keadaan_perolehan' => $request->validated('keadaan_perolehan') ?? 'B',
        ]);

        // Acuan menyimpan satu foto per baris barang; unit lain dalam baris yang
        // sama memakai foto unit pertama sebagai pratinjau.
        if ($request->hasFile('foto')) {
            $berkas = $request->file('foto');
            $path = $berkas->store("inventaris/foto/{$sekolahId}", 'public');

            $foto = Foto::create([
                'sekolah_id' => $sekolahId,
                'inventaris_unit_id' => $unit[0]->id,
                'path' => (string) $path,
                'mime' => (string) $berkas->getMimeType(),
                'size' => (int) $berkas->getSize(),
                'checksum' => hash_file('sha256', $berkas->getRealPath()) ?: '',
                'uploaded_by' => $request->user()->id,
            ]);

            $unit[0]->update(['foto_path' => $foto->path]);
        }

        return back()->with('success', 'Data Barang Berhasil Ditambahkan!');
    }

    /** Tahap unggah: parse berkas, simpan hasil ke session, arahkan ke verifikasi. */
    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,csv'],
        ]);

        $this->resolveSekolahIdWajib($request);

        $rows = Excel::toCollection(null, $request->file('file'))->first();
        $rows = $rows instanceof Collection ? $rows : collect();

        $header = $rows->first();
        if (! $this->headerSesuaiAcuan($header)) {
            return back()->with('error', 'Header template tidak sesuai. Unduh template terbaru.');
        }

        // Kunci koleksi dipertahankan supaya nomor baris Excel bisa dilaporkan.
        $dataRows = $rows->slice(1);

        // ponytail: batas 1000 baris per impor, naikkan jika kebutuhan riil melebihi
        if ($dataRows->count() > 1000) {
            return back()->with('error', 'Berkas terlalu besar: maksimal 1000 baris data per impor.');
        }

        // Acuan melewati baris tanpa nama barang (kolom B), bukan tanpa kode.
        $dataRows = $dataRows->filter(fn ($row) => trim((string) ($row[1] ?? '')) !== '');

        if ($dataRows->isEmpty()) {
            return back()->with('error', 'Berkas tidak berisi data untuk diimpor.');
        }

        $errors = [];
        $baris = [];

        // Nomor item 1..n dipakai halaman verifikasi; nomor baris Excel-nya
        // (item + 1, karena baris 1 adalah header) dipakai kunci galat.
        foreach ($dataRows->values() as $index => $row) {
            $nomor = (int) $index + 1;
            $barisExcel = $nomor + 1;

            [$data, $galat] = $this->bacaBaris($row);

            foreach ($galat as $field => $pesan) {
                $errors["baris.{$barisExcel}.{$field}"] = "Baris {$barisExcel}: {$pesan}";
            }

            $baris[$nomor] = $data;
        }

        // Validasi seluruh berkas sebelum operator memverifikasi: satu baris salah
        // membatalkan impor, dan nomor barisnya bisa ditindaklanjuti operator.
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // Urutan item mengikuti acuan: kode barang (case-insensitive), lalu tahun
        // perolehan (`preview_import.php:49-55`). Nomor item dipakai halaman
        // verifikasi, jadi urutannya harus sama dengan sidebar acuan.
        uasort($baris, function (array $a, array $b): int {
            $kode = strcmp(mb_strtolower((string) $a['kode_barang']), mb_strtolower((string) $b['kode_barang']));

            if ($kode !== 0) {
                return $kode;
            }

            $tahunA = Carbon::parse((string) $a['tanggal_perolehan'])->year;
            $tahunB = Carbon::parse((string) $b['tanggal_perolehan'])->year;

            return $tahunA <=> $tahunB;
        });

        // Nomor item 1..n dihitung ulang setelah urutan berubah supaya kunci
        // `items.*.nomor` tetap berurutan dan cocok dengan sidebar verifikasi.
        $baris = array_values($baris);
        $baris = array_combine(range(1, count($baris)), $baris);

        session()->put(self::SESSION_IMPOR, $baris);

        return redirect()->route('pencatatan-bm.inventaris.verifikasi');
    }

    /** Tahap verifikasi: tampilkan baris hasil parse + pratinjau nomor register. */
    public function halamanVerifikasi(Request $request): InertiaResponse|RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        $baris = $this->barisSession();

        if ($baris === []) {
            return redirect()->route('pencatatan-bm.inventaris.index')
                ->with('error', 'Tidak ada berkas impor untuk diverifikasi.');
        }

        $pratinjau = $this->pratinjauRegister($sekolahId, $baris);

        $items = [];

        foreach ($baris as $nomor => $data) {
            $items[] = [
                'nomor' => $nomor,
                'register' => $pratinjau[$nomor],
                'kode_barang' => $data['kode_barang'],
                'nama_barang' => $data['nama_barang'],
                'merk_tipe' => $data['merk_tipe'],
                'tanggal_perolehan' => $data['tanggal_perolehan'],
                'tahun_perolehan' => (int) Carbon::parse((string) $data['tanggal_perolehan'])->year,
                'satuan' => $data['satuan'],
                'volume' => (int) $data['volume'],
                'harga_satuan' => (float) $data['harga_satuan'],
            ];
        }

        return Inertia::render('PencatatanBm/Inventaris/Verifikasi', [
            'items' => $items,
        ]);
    }

    /** Tombol `Batalkan` acuan: buang baris yang menunggu verifikasi. */
    public function batalkanVerifikasi(): RedirectResponse
    {
        session()->forget(self::SESSION_IMPOR);

        // Acuan kembali ke dashboard, bukan daftar inventaris (`preview_import.php:36`).
        return redirect()->route('pencatatan-bm.dashboard');
    }

    /** Tahap simpan: validasi isian wajib verifikasi lalu tulis satu transaksi. */
    public function simpanVerifikasi(Request $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        $baris = $this->barisSession();

        if ($baris === []) {
            return redirect()->route('pencatatan-bm.inventaris.index')
                ->with('error', 'Tidak ada berkas impor untuk diverifikasi.');
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.nomor' => ['required', 'integer'],
            'items.*.bahan' => ['required', 'string', 'max:100'],
            'items.*.asal_perolehan' => ['required', 'string', 'max:150'],
            'items.*.kondisi' => ['required', Rule::in(self::KONDISI_VERIFIKASI)],
            'items.*.no_sertifikat' => ['nullable', 'string', 'max:255'],
            'items.*.keterangan' => ['nullable', 'string', 'max:1000'],
        ]);

        $jumlahUnit = 0;

        DB::transaction(function () use ($validated, $baris, $sekolahId, &$jumlahUnit): void {
            foreach ($validated['items'] as $item) {
                $nomor = (int) $item['nomor'];
                $data = $baris[$nomor] ?? null;

                if ($data === null) {
                    throw ValidationException::withMessages([
                        "items.{$nomor}.nomor" => "Baris {$nomor} tidak ada di berkas impor.",
                    ]);
                }

                $jumlahUnit += count($this->pendaftaran->daftarkan($sekolahId, [
                    ...$data,
                    'bahan' => $item['bahan'],
                    'asal_perolehan' => $item['asal_perolehan'],
                    'kondisi' => $item['kondisi'],
                    'no_sertifikat' => $item['no_sertifikat'] ?? null,
                    'keterangan' => $item['keterangan'] ?? null,
                ], true));
            }
        });

        session()->forget(self::SESSION_IMPOR);

        // Acuan mendarat di dashboard setelah simpan (`preview_import.php:481`).
        return redirect()->route('pencatatan-bm.dashboard')
            ->with('success', "Berhasil! Seluruh {$jumlahUnit} data barang sukses disimpan ke database.");
    }

    /**
     * Impor langsung tanpa halaman verifikasi (`proses_import_langsung.php`).
     * Kolom mengikuti template 11 kolom: bahan dan sumber perolehan dibaca dari
     * berkas. Berbeda dari acuan yang melewati baris tanpa nama, satu baris
     * tidak valid membatalkan seluruh berkas.
     */
    public function importLangsung(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,csv'],
        ]);

        $sekolahId = $this->resolveSekolahIdWajib($request);

        $rows = Excel::toCollection(null, $request->file('file'))->first();
        $rows = $rows instanceof Collection ? $rows : collect();

        if (! $this->headerSesuai(self::HEADER_IMPOR_LANGSUNG, $rows->first())) {
            return back()->with('error', 'Header template impor langsung tidak sesuai. Unduh template terbaru.');
        }

        $dataRows = $rows->slice(1);

        // ponytail: batas 1000 baris per impor, naikkan jika kebutuhan riil melebihi
        if ($dataRows->count() > 1000) {
            return back()->with('error', 'Berkas terlalu besar: maksimal 1000 baris data per impor.');
        }

        $dataRows = $dataRows->filter(fn ($row) => trim((string) ($row[1] ?? '')) !== ''
            || trim((string) ($row[2] ?? '')) !== '');

        if ($dataRows->isEmpty()) {
            return back()->with('error', 'Berkas tidak berisi data untuk diimpor.');
        }

        $errors = [];
        $baris = [];

        foreach ($dataRows->values() as $index => $row) {
            $nomor = (int) $index + 1;
            $barisExcel = $nomor + 1;

            [$data, $galat] = $this->bacaBaris(collect([
                $row[1] ?? null,   // Kode Barang
                $row[2] ?? null,   // Nama Barang
                $row[3] ?? null,   // Merek / Type
                $row[5] ?? null,   // Tanggal
                $row[6] ?? null,   // Bulan Perolehan
                $row[7] ?? null,   // Tahun Perolehan
                $row[8] ?? null,   // Satuan
                $row[9] ?? null,   // Volume
                $row[10] ?? null,  // Harga Satuan
            ]));

            $bahan = trim((string) ($row[4] ?? ''));
            if (mb_strlen($bahan) > 100) {
                $galat['bahan'] = 'Bahan maksimal 100 karakter.';
            }

            $asal = trim((string) ($row[0] ?? ''));
            if (mb_strlen($asal) > 150) {
                $galat['asal_perolehan'] = 'Sumber perolehan maksimal 150 karakter.';
            }

            foreach ($galat as $field => $pesan) {
                $errors["baris.{$barisExcel}.{$field}"] = "Baris {$barisExcel}: {$pesan}";
            }

            $baris[$nomor] = [
                ...$data,
                'bahan' => $bahan !== '' ? $bahan : null,
                'asal_perolehan' => $asal !== '' ? $asal : null,
                // Acuan mengosongkan keadaan barang pada jalur impor langsung.
                'keadaan_perolehan' => InventarisUnit::KONDISI_BELUM_DISET,
            ];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::transaction(function () use ($baris, $sekolahId): void {
            foreach ($baris as $data) {
                $this->pendaftaran->daftarkan($sekolahId, $data, true);
            }
        });

        return redirect()->route('pencatatan-bm.inventaris.index')
            ->with('success', 'Import berhasil! Total '.count($baris).' barang ditambahkan ke database.');
    }

    /**
     * Pratinjau nomor register per baris, dihitung dari sequence tanpa menaikkannya.
     * Baris dengan kode+tahun yang sama melanjutkan nomor sebelumnya, sama seperti
     * `getLastRegisterByKodeAndYear()` acuan yang dipanggil sekali per grup.
     *
     * @param  array<int, array<string, mixed>>  $baris
     * @return array<int, string>
     */
    private function pratinjauRegister(string $sekolahId, array $baris): array
    {
        $counter = [];
        $hasil = [];

        foreach ($baris as $nomor => $data) {
            $kode = (string) $data['kode_barang'];
            $tahun = (int) Carbon::parse((string) $data['tanggal_perolehan'])->year;
            $kunci = mb_strtolower($kode).'|'.$tahun;

            $counter[$kunci] ??= (int) (InventarisRegisterSequence::query()
                ->where('sekolah_id', $sekolahId)
                ->where('kode_barang', $kode)
                ->where('tahun', $tahun)
                ->value('next_number') ?? 1);

            $awal = $counter[$kunci];
            $volume = max(1, (int) $data['volume']);
            $akhir = $awal + $volume - 1;

            $hasil[$nomor] = $volume === 1
                ? str_pad((string) $awal, 3, '0', STR_PAD_LEFT)
                : str_pad((string) $awal, 3, '0', STR_PAD_LEFT).'-'.str_pad((string) $akhir, 3, '0', STR_PAD_LEFT);

            $counter[$kunci] = $akhir + 1;
        }

        return $hasil;
    }

    /**
     * Baris hasil parse yang menunggu verifikasi.
     *
     * @return array<int, array<string, mixed>>
     */
    private function barisSession(): array
    {
        $baris = session(self::SESSION_IMPOR, []);

        return is_array($baris) ? $baris : [];
    }

    /**
     * @param  Collection<int, mixed>|null  $header
     */
    private function headerSesuaiAcuan(?Collection $header): bool
    {
        return $this->headerSesuai(self::HEADER_ACUAN, $header);
    }

    /**
     * @param  array<int, string>  $acuan
     * @param  Collection<int, mixed>|null  $header
     */
    private function headerSesuai(array $acuan, ?Collection $header): bool
    {
        if ($header === null) {
            return false;
        }

        $teks = [];

        foreach (range(0, count($acuan) - 1) as $kolom) {
            $teks[] = trim((string) ($header[$kolom] ?? ''));
        }

        return $teks === $acuan;
    }

    /**
     * Baca satu baris 9 kolom acuan dan validasi dengan aturan yang sama seperti
     * input manual. `bahan`, `asal_perolehan`, dan `kondisi` diisi di halaman
     * verifikasi, bukan dari berkas.
     *
     * @param  Collection<int, mixed>  $row
     * @return array{0: array<string, mixed>, 1: array<string, string>}
     */
    private function bacaBaris(Collection $row): array
    {
        $errors = [];

        $kode = trim((string) ($row[0] ?? ''));
        if ($kode === '') {
            $errors['kode_barang'] = 'Kode barang wajib diisi.';
        } elseif (mb_strlen($kode) > 100) {
            $errors['kode_barang'] = 'Kode barang maksimal 100 karakter.';
        }

        $nama = trim((string) ($row[1] ?? ''));
        if ($nama === '') {
            $errors['nama_barang'] = 'Nama barang wajib diisi.';
        } elseif (mb_strlen($nama) > 255) {
            $errors['nama_barang'] = 'Nama barang maksimal 255 karakter.';
        }

        $merk = trim((string) ($row[2] ?? ''));
        if (mb_strlen($merk) > 255) {
            $errors['merk_tipe'] = 'Merek/tipe maksimal 255 karakter.';
        }

        $tanggal = null;
        try {
            $tanggal = $this->tanggalPerolehan($row);
        } catch (\RuntimeException $e) {
            $errors['tanggal_perolehan'] = $e->getMessage();
        }

        $satuan = trim((string) ($row[6] ?? ''));
        if (mb_strlen($satuan) > 50) {
            $errors['satuan'] = 'Satuan maksimal 50 karakter.';
        }

        $volume = 1;
        $volumeMentah = $row[7] ?? null;

        if ($volumeMentah !== null && trim((string) $volumeMentah) !== '') {
            if (! is_numeric($volumeMentah) || (float) $volumeMentah !== (float) (int) $volumeMentah) {
                $errors['volume'] = 'Volume harus berupa bilangan bulat.';
            } else {
                $volume = (int) $volumeMentah;

                if ($volume < 1 || $volume > 500) {
                    $errors['volume'] = 'Volume harus antara 1 dan 500.';
                }
            }
        }

        $harga = 0.0;
        $hargaMentah = trim(str_replace([',', ' '], '', (string) ($row[8] ?? '')));

        if ($hargaMentah !== '') {
            if (! is_numeric($hargaMentah)) {
                $errors['harga_satuan'] = 'Harga satuan harus berupa angka.';
            } else {
                $harga = (float) $hargaMentah;

                if ($harga < 0) {
                    $errors['harga_satuan'] = 'Harga satuan tidak boleh negatif.';
                }
            }
        }

        return [[
            'kode_barang' => $kode,
            'nama_barang' => $nama,
            'merk_tipe' => $merk !== '' ? $merk : null,
            'tanggal_perolehan' => $tanggal ?? now()->toDateString(),
            'satuan' => $satuan !== '' ? $satuan : null,
            'volume' => $volume,
            'harga_satuan' => $harga,
        ], $errors];
    }

    public function template(): BinaryFileResponse
    {
        $contoh = KodeBarang::orderBy('kode_barang')
            ->limit(2)
            ->get()
            ->map(fn (KodeBarang $kode): array => [
                $kode->kode_barang,
                $kode->uraian,
                '',                          // Merek / Type
                now()->day,
                now()->month,
                now()->year,
                $kode->satuan ?: 'Unit',
                1,
                (float) ($kode->harga_standar ?? 0),
            ]);

        return Excel::download(new InventarisTemplateExport($contoh), 'template_import_inventaris.xlsx');
    }

    /** Template 11 kolom untuk `importLangsung()`, isi hanya baris header. */
    public function templateLangsung(): BinaryFileResponse
    {
        return Excel::download(
            new TemplateExport(self::HEADER_IMPOR_LANGSUNG, collect()),
            'template_import_inventaris_langsung.xlsx',
        );
    }

    /**
     * Tanggal/Bulan/Tahun pada template acuan dipisah ke tiga kolom (D/E/F).
     * Excel kadang mengirimnya sebagai tanggal utuh, jadi dua bentuk itu diterima.
     *
     * @param  Collection<int, mixed>  $row
     */
    private function tanggalPerolehan(Collection $row): string
    {
        $tanggal = $row[3] ?? null;

        if ($tanggal instanceof \DateTimeInterface) {
            return Carbon::instance($tanggal)->toDateString();
        }

        $mentah = trim((string) $tanggal);

        // Kolom tanggal berisi teks bebas (bukan angka hari / tanggal Excel):
        // parse langsung supaya nilai ngawur ditolak, bukan diam-diam jadi 1.
        if ($mentah !== '' && ! is_numeric($mentah)) {
            try {
                return Carbon::parse($mentah)->toDateString();
            } catch (\Throwable) {
                throw new \RuntimeException("Tanggal perolehan '{$mentah}' tidak dikenali.");
            }
        }

        $hari = (int) $mentah;
        $bulan = (int) ($row[4] ?? 0);
        $tahun = (int) ($row[5] ?? 0);

        if ($tahun < 1900) {
            throw new \RuntimeException('Tahun perolehan wajib diisi: nomor register diulang tiap tahun.');
        }

        $bulan = $bulan ?: 1;
        $hari = $hari ?: 1;

        try {
            $tanggal = Carbon::create($tahun, $bulan, $hari);
        } catch (\Throwable) {
            throw new \RuntimeException("Tanggal perolehan {$hari}/{$bulan}/{$tahun} tidak valid.");
        }

        // Carbon menggeser tanggal mustahil (mis. 31/2) ke bulan berikutnya;
        // tolak nilai yang tidak round-trip supaya periode tidak berubah diam-diam.
        if ($tanggal->year !== $tahun || $tanggal->month !== $bulan || $tanggal->day !== $hari) {
            throw new \RuntimeException("Tanggal perolehan {$hari}/{$bulan}/{$tahun} tidak valid.");
        }

        return $tanggal->toDateString();
    }
}
