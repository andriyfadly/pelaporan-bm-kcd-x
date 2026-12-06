<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Controller;
use App\Models\Master\Jabatan;
use App\Models\Master\Pegawai;
use App\Models\Master\PenugasanPegawai;
use App\Models\Master\Sekolah;
use App\Services\Master\PenugasanPegawaiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Profil sekolah (nama, NPSN, alamat, kontak): master data per sekolah,
 * dikelola operator sekolah sendiri — sekolah_id selalu dari user login
 * (tenant-scoped), bukan dari input.
 */
class ProfilSekolahController extends Controller
{
    use ResolvesSekolah;

    public function edit(Request $request): Response
    {
        $sekolahId = $this->resolveSekolahId($request);

        // Admin KCD tanpa sekolah_id tidak punya tenant default. Jangan
        // menerka sekolah (bisa salah edit sekolah lain) — minta pilih dulu.
        if ($sekolahId === null) {
            return Inertia::render('MasterData/ProfilSekolah/Edit', [
                'sekolah' => null,
                'sekolahOptions' => Sekolah::orderBy('nama_sekolah')
                    ->get(['id', 'nama_sekolah'])
                    ->map(fn (Sekolah $s): array => ['id' => $s->id, 'nama_sekolah' => $s->nama_sekolah])
                    ->all(),
                'sekolahTerpilih' => null,
            ]);
        }

        $sekolah = Sekolah::findOrFail($sekolahId);

        return Inertia::render('MasterData/ProfilSekolah/Edit', [
            'sekolah' => [
                ...$sekolah->only([
                    'id', 'nama_sekolah', 'npsn', 'kota_kab', 'kode_pos', 'alamat', 'telepon', 'website', 'email',
                    'kode_bast', 'kode_pengembalian', 'kode_fakta', 'logo_path',
                    'kode_sub_pengguna', 'kode_wilayah',
                ]),
                // Kontrol form acuan memakai nama/nip/pangkat per jabatan.
                'pejabat' => $this->pejabatTersimpan($sekolah),
            ],
            'sekolahOptions' => [],
            'sekolahTerpilih' => $sekolah->id,
        ]);
    }

    /**
     * Nilai awal tiga blok pejabat berwenang: penugasan aktif terakhir per
     * jabatan wajib, dalam bentuk yang dipakai form acuan.
     *
     * @return array<string, array{nama: string, nip: string|null, pangkat: string|null}>
     */
    private function pejabatTersimpan(Sekolah $sekolah): array
    {
        $penugasan = app(PenugasanPegawaiService::class)->pejabatPada($sekolah->id);

        return collect(Jabatan::KODE_PENANDATANGAN)
            ->mapWithKeys(fn (string $kode): array => [$kode => [
                'nama' => (string) ($penugasan[$kode]['nama'] ?? ''),
                'nip' => $penugasan[$kode]['nip'] ?? null,
                'pangkat' => $penugasan[$kode]['pangkat_golongan'] ?? null,
            ]])
            ->all();
    }

    public function update(Request $request): RedirectResponse
    {
        $sekolahId = $this->resolveSekolahId($request);

        if ($sekolahId === null) {
            throw ValidationException::withMessages([
                'sekolah_id' => 'Pilih sekolah terlebih dahulu sebelum menyimpan profil.',
            ]);
        }

        $sekolah = Sekolah::findOrFail($sekolahId);

        // Nama/NPSN bagian identitas master (dikelola admin); operator mengisi
        // data kop, pejabat berwenang, dan logo — sama seperti `data_kop.php`.
        $validated = $request->validate([
            'kode_pos' => ['required', 'string', 'max:10'],
            'kode_bast' => ['nullable', 'string', 'max:100'],
            'kode_pengembalian' => ['nullable', 'string', 'max:100'],
            'kode_fakta' => ['nullable', 'string', 'max:100'],
            // Acuan menandai alamat, kota, dan kode pos `required`
            // (`data_kop.php:263-289`).
            'alamat' => ['required', 'string', 'max:500'],
            'kota' => ['required', 'string', 'max:100'],
            'telepon' => ['nullable', 'string', 'max:30'],
            'website' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            'pejabat' => ['nullable', 'array'],
            'pejabat.*.nama' => ['nullable', 'string', 'max:255'],
            'pejabat.*.nip' => ['nullable', 'string', 'max:50'],
            'pejabat.*.pangkat' => ['nullable', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($sekolah, $validated, $request): void {
            $atribut = Arr::except($validated, ['logo', 'pejabat', 'kota']);

            // `kota` di acuan adalah baris kota pada kop; di sini rumahnya kota_kab.
            if (array_key_exists('kota', $validated) && trim((string) $validated['kota']) !== '') {
                $atribut['kota_kab'] = trim((string) $validated['kota']);
            }

            $sekolah->update($atribut);

            if ($request->hasFile('logo')) {
                $sekolah->update([
                    'logo_path' => $request->file('logo')->store("sekolah/{$sekolah->id}", 'public'),
                ]);
            }

            $this->simpanPejabat($sekolah, $validated['pejabat'] ?? []);
        });

        activity('sistem')
            ->event('kelola-profil-sekolah')
            ->withProperties([
                'ringkasan' => "Perbarui profil sekolah {$sekolah->nama_sekolah}",
                'sekolah_id' => $sekolah->id,
            ])
            ->log('kelola-profil-sekolah');

        return back()->with('success', 'Profil sekolah berhasil disimpan.');
    }

    /**
     * Tiga pejabat berwenang pada `data_kop.php` disimpan lewat jalur yang sama
     * dengan penandatangan dokumen: `pegawai` + `penugasan`. Nama kosong berarti
     * penugasan jabatan itu diakhiri, bukan dihapus, supaya histori tetap utuh.
     *
     * @param  array<string, array<string, string|null>>  $pejabat
     */
    private function simpanPejabat(Sekolah $sekolah, array $pejabat): void
    {
        Jabatan::pastikanWajib($sekolah->id);

        $hariIni = now()->toDateString();

        foreach (Jabatan::KODE_PENANDATANGAN as $kode) {
            $data = $pejabat[$kode] ?? [];
            $nama = trim((string) ($data['nama'] ?? ''));
            $jabatan = Jabatan::where('sekolah_id', $sekolah->id)->where('kode', $kode)->firstOrFail();

            $aktif = PenugasanPegawai::query()
                ->where('sekolah_id', $sekolah->id)
                ->where('jabatan_id', $jabatan->id)
                ->whereNull('selesai_menjabat')
                ->get();

            if ($nama === '') {
                $aktif->each(fn (PenugasanPegawai $p) => $p->update(['selesai_menjabat' => $hariIni]));

                continue;
            }

            $pegawai = Pegawai::firstOrCreate(
                ['sekolah_id' => $sekolah->id, 'nama_lengkap' => $nama],
                [
                    'nip' => $data['nip'] ?? null,
                    'pangkat_golongan' => $data['pangkat'] ?? null,
                ],
            );

            $pegawai->update([
                'nip' => $data['nip'] ?? $pegawai->nip,
                'pangkat_golongan' => $data['pangkat'] ?? $pegawai->pangkat_golongan,
                // Kolom JABATAN acuan adalah teks bebas per pegawai; untuk
                // penandatangan diisi label jabatan yang sedang dipakai.
                'jabatan' => $pegawai->jabatan ?? Jabatan::LABEL_PENANDATANGAN[$kode],
            ]);

            if ($aktif->count() === 1 && $aktif->first()->pegawai_id === $pegawai->id) {
                continue;
            }

            $aktif->each(fn (PenugasanPegawai $p) => $p->update(['selesai_menjabat' => $hariIni]));

            PenugasanPegawai::create([
                'sekolah_id' => $sekolah->id,
                'pegawai_id' => $pegawai->id,
                'jabatan_id' => $jabatan->id,
                'jenis_penugasan' => 'definitif',
                'mulai_menjabat' => $hariIni,
            ]);
        }
    }
}
