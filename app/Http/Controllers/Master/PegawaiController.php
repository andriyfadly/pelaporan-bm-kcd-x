<?php

namespace App\Http\Controllers\Master;

use App\Exports\TemplateExport;
use App\Http\Controllers\Concerns\ImportsBaris;
use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Concerns\TenantScope;
use App\Http\Controllers\Controller;
use App\Models\Master\Jabatan;
use App\Models\Master\Pegawai;
use App\Models\Master\PenugasanPegawai;
use App\Support\NormalisasiTeks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PegawaiController extends Controller
{
    use ImportsBaris, ResolvesSekolah, TenantScope;

    public function index(Request $request): Response
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        return Inertia::render('MasterData/Pegawai/Index', [
            'pegawai' => Pegawai::where('sekolah_id', $sekolahId)
                ->withCount('unitAktif')
                ->with(['penugasan' => fn ($q) => $q->whereNull('selesai_menjabat')->latest('mulai_menjabat')->with('jabatan:id,kode,nama')])
                ->orderBy('nama_lengkap')
                ->get()
                ->map(fn (Pegawai $p): array => [
                    'id' => $p->id,
                    'nama_lengkap' => $p->nama_lengkap,
                    'nip' => $p->nip,
                    'pangkat_golongan' => $p->pangkat_golongan,
                    'unit_aktif_count' => $p->unit_aktif_count,
                    // Kolom JABATAN acuan: jabatan yang sedang dijabat.
                    'jabatan' => $p->penugasan->first()?->jabatan?->nama,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        $pegawai = Pegawai::create($this->validated($request) + ['sekolah_id' => $sekolahId]);

        $this->catatJabatan($sekolahId, $pegawai, $request->input('jabatan'));

        return back()->with('success', 'Pegawai ditambahkan.');
    }

    /** Tambah banyak baris sekaligus (acuan: data_pegawai.php). */
    public function storeMassal(Request $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        $validated = $request->validate([
            'baris' => ['required', 'array', 'min:1', 'max:100'],
            'baris.*.nama_lengkap' => ['required', 'string', 'max:150'],
            'baris.*.nip' => ['nullable', 'string', 'max:30'],
            'baris.*.pangkat_golongan' => ['nullable', 'string', 'max:50'],
            'baris.*.jabatan' => ['nullable', 'string', 'max:100'],
        ]);

        $baris = collect($validated['baris'])
            ->map(fn (array $row): array => [
                'nama_lengkap' => NormalisasiTeks::namaPegawai($row['nama_lengkap']),
                'nip' => NormalisasiTeks::nip($row['nip'] ?? null),
                'pangkat_golongan' => filled($row['pangkat_golongan'] ?? null) ? trim((string) $row['pangkat_golongan']) : null,
            ]);

        $jumlah = DB::transaction(function () use ($sekolahId, $baris, $validated): int {
            $jumlah = $this->simpanBaris($sekolahId, $baris);

            // Kolom `Jabatan` acuan adalah teks bebas; di sini disimpan sebagai
            // penugasan supaya riwayat jabatan tetap terlacak.
            foreach ($validated['baris'] as $row) {
                $nama = NormalisasiTeks::namaPegawai((string) ($row['nama_lengkap'] ?? ''));

                if ($nama === '' || blank($row['jabatan'] ?? null)) {
                    continue;
                }

                $pegawai = Pegawai::where('sekolah_id', $sekolahId)->where('nama_lengkap', $nama)->latest()->first();

                if ($pegawai !== null) {
                    $this->catatJabatan($sekolahId, $pegawai, $row['jabatan']);
                }
            }

            return $jumlah;
        });

        return back()->with('success', "{$jumlah} data pegawai berhasil disimpan");
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
        ]);

        $sekolahId = $this->resolveSekolahIdWajib($request);

        $rows = $this->barisImpor($request->file('file'));

        if ($rows->count() > 1000) {
            return back()->with('error', 'Berkas terlalu besar: maksimal 1000 baris data per impor.');
        }

        $baris = $rows
            ->map(fn (Collection $row): array => [
                'nama_lengkap' => NormalisasiTeks::namaPegawai((string) ($row[0] ?? '')),
                'nip' => NormalisasiTeks::nip((string) ($row[1] ?? '')),
                'pangkat_golongan' => trim((string) ($row[2] ?? '')) ?: null,
                'jabatan' => trim((string) ($row[3] ?? '')) ?: null,
            ])
            ->filter(fn (array $row): bool => $row['nama_lengkap'] !== '')
            ->values();

        if ($baris->isEmpty()) {
            return back()->with('error', 'Berkas tidak berisi data untuk diimpor.');
        }

        $dilewati = 0;

        DB::transaction(function () use ($sekolahId, $baris, &$dilewati): void {
            foreach ($baris as $row) {
                if ($this->sudahAda($sekolahId, $row['nama_lengkap'], $row['nip'])) {
                    $dilewati++;

                    continue;
                }

                $pegawai = Pegawai::create(Arr::except($row, 'jabatan') + ['sekolah_id' => $sekolahId]);

                $this->catatJabatan($sekolahId, $pegawai, $row['jabatan'] ?? null);
            }
        });

        $masuk = $baris->count() - $dilewati;

        if ($masuk === 0) {
            return back()->with('error', 'Gagal Import: Semua data pegawai dalam file Excel sudah pernah diinputkan!');
        }

        $pesan = "{$masuk} data pegawai berhasil diimport";

        return back()->with('success', $dilewati > 0 ? "{$pesan} ({$dilewati} dilewati karena sudah ada)" : $pesan);
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(
            new TemplateExport(
                ['Nama Lengkap', 'NIP', 'Pangkat/Golongan', 'Jabatan'],
                collect([['Budi Santoso', '198001012005011001', 'III/a', 'Guru IPA']]),
            ),
            'template-import-pegawai.xlsx',
        );
    }

    public function destroySemua(Request $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);

        // Permission sudah dijaga middleware `kelola-pegawai-bm` di route.
        // Soft delete: histori mutasi dan unit lama tetap merujuk ID ini.
        Pegawai::where('sekolah_id', $sekolahId)->get()->each->delete();

        return back()->with('success', 'Seluruh data pegawai berhasil dihapus');
    }

    public function update(Request $request, Pegawai $pegawai): RedirectResponse
    {
        $this->pastikanSekolahSendiri($request, $pegawai->sekolah_id);
        Gate::authorize('kelolaPegawai', $pegawai);

        $pegawai->update(Arr::except($this->validated($request), 'jabatan'));

        $this->catatJabatan($pegawai->sekolah_id, $pegawai, $request->input('jabatan'));

        return back()->with('success', 'Pegawai diperbarui.');
    }

    public function destroy(Request $request, Pegawai $pegawai): RedirectResponse
    {
        $this->pastikanSekolahSendiri($request, $pegawai->sekolah_id);
        Gate::authorize('kelolaPegawai', $pegawai);

        // Soft delete: histori mutasi tetap merujuk pegawai ini.
        $pegawai->delete();

        return back()->with('success', 'Pegawai dihapus.');
    }

    /**
     * Kolom `Jabatan` acuan (teks bebas) disimpan sebagai penugasan aktif.
     * Jabatan yang namanya belum ada dibuat baru dengan kode slug.
     */
    private function catatJabatan(string $sekolahId, Pegawai $pegawai, ?string $namaJabatan): void
    {
        $nama = trim((string) $namaJabatan);

        if ($nama === '') {
            return;
        }

        $jabatan = Jabatan::firstOrCreate(
            ['sekolah_id' => $sekolahId, 'nama' => $nama],
            ['kode' => $this->kodeJabatan($sekolahId, $nama), 'kategori' => 'struktural'],
        );

        $aktif = PenugasanPegawai::query()
            ->where('sekolah_id', $sekolahId)
            ->where('jabatan_id', $jabatan->id)
            ->whereNull('selesai_menjabat')
            ->get();

        if ($aktif->count() === 1 && $aktif->first()->pegawai_id === $pegawai->id) {
            return;
        }

        $aktif->each(fn (PenugasanPegawai $p) => $p->update(['selesai_menjabat' => now()->toDateString()]));

        PenugasanPegawai::create([
            'sekolah_id' => $sekolahId,
            'pegawai_id' => $pegawai->id,
            'jabatan_id' => $jabatan->id,
            'jenis_penugasan' => 'definitif',
            'mulai_menjabat' => now()->toDateString(),
        ]);
    }

    /** Kode jabatan unik per sekolah dari nama bebas. */
    private function kodeJabatan(string $sekolahId, string $nama): string
    {
        $dasar = Str::slug($nama, '_') ?: 'jabatan';
        $kode = $dasar;
        $urut = 2;

        while (Jabatan::withTrashed()->where('sekolah_id', $sekolahId)->where('kode', $kode)->exists()) {
            $kode = "{$dasar}_{$urut}";
            $urut++;
        }

        return $kode;
    }

    /**
     * @param  Collection<int, array{nama_lengkap: string, nip: ?string, pangkat_golongan: ?string}>  $baris
     */
    private function simpanBaris(string $sekolahId, Collection $baris): int
    {
        $namaTerpakai = [];

        foreach ($baris as $row) {
            $kunci = mb_strtolower($row['nama_lengkap']);

            if (in_array($kunci, $namaTerpakai, true) || $this->sudahAda($sekolahId, $row['nama_lengkap'], $row['nip'])) {
                throw ValidationException::withMessages([
                    'baris' => "Data gagal disimpan! Pegawai/NIP '{$row['nama_lengkap']}' sudah pernah diinputkan.",
                ]);
            }

            $namaTerpakai[] = $kunci;
            Pegawai::create($row + ['sekolah_id' => $sekolahId]);
        }

        return $baris->count();
    }

    private function sudahAda(string $sekolahId, string $nama, ?string $nip): bool
    {
        $nama = NormalisasiTeks::namaPegawai($nama);
        $nip = NormalisasiTeks::nip($nip);

        return Pegawai::where('sekolah_id', $sekolahId)
            ->where(fn ($q) => $q
                ->whereRaw('lower(nama_lengkap) = ?', [mb_strtolower(trim($nama))])
                ->when(filled($nip), fn ($q) => $q->orWhere('nip', $nip)))
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'nip' => ['nullable', 'string', 'max:30'],
            'pangkat_golongan' => ['nullable', 'string', 'max:50'],
            'jabatan' => ['nullable', 'string', 'max:100'],
        ]);

        $validated['nama_lengkap'] = NormalisasiTeks::namaPegawai($validated['nama_lengkap']);
        $validated['nip'] = NormalisasiTeks::nip($validated['nip'] ?? null);

        return $validated;
    }
}
