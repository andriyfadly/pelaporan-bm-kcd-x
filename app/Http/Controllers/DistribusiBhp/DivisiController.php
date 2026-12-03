<?php

namespace App\Http\Controllers\DistribusiBhp;

use App\Http\Controllers\Controller;
use App\Models\DistribusiBhp\Divisi;
use App\Models\Master\Pegawai;
use App\Models\Master\PenugasanPegawai;
use App\Models\User;
use App\Services\Master\PenugasanPegawaiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class DivisiController extends Controller
{
    public function __construct(private readonly PenugasanPegawaiService $penugasan) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $sekolahId = $user->sekolah_id;
        abort_unless((string) $sekolahId !== '', 403, 'Akun Anda belum terhubung ke sekolah mana pun.');

        $divisis = Divisi::where('sekolah_id', $sekolahId)
            ->with(['users' => fn ($q) => $q->select('id', 'name', 'username', 'divisi_id', 'is_active')])
            ->withCount('pengajuan')
            ->orderBy('nama')
            ->get();

        // Koordinator dibaca dari penugasan aktif ber-divisi_id yang sama
        // (acuan `position_holder`). Satu query untuk semua divisi.
        $koordinator = PenugasanPegawai::query()
            ->with(['pegawai:id,nama_lengkap,nip', 'jabatan:id,nama'])
            ->where('sekolah_id', $sekolahId)
            ->whereNotNull('divisi_id')
            ->whereNull('selesai_menjabat')
            ->orderBy('mulai_menjabat')
            ->get()
            ->keyBy('divisi_id');

        return Inertia::render('DistribusiBhp/Divisi/Index', [
            'divisis' => $divisis->map(function (Divisi $divisi) use ($koordinator): array {
                $pejabat = $koordinator->get($divisi->id);

                return [
                    'id' => $divisi->id,
                    'nama' => $divisi->nama,
                    'koordinator' => $pejabat?->pegawai === null ? null : [
                        'pegawai_id' => $pejabat->pegawai_id,
                        'nama' => (string) $pejabat->pegawai->nama_lengkap,
                        'nip' => $pejabat->pegawai->nip,
                        'jabatan' => $pejabat->labelJabatan(),
                    ],
                    'users' => $divisi->users,
                    'pengajuan_count' => $divisi->pengajuan_count,
                ];
            })->all(),
            'pegawaiList' => Pegawai::query()
                ->where('sekolah_id', $sekolahId)
                ->whereNull('deleted_at')
                ->orderBy('nama_lengkap')
                ->get(['id', 'nama_lengkap', 'nip'])
                ->map(fn (Pegawai $pegawai): array => [
                    'id' => $pegawai->id,
                    'nama' => $pegawai->nama_lengkap,
                    'nip' => $pegawai->nip,
                ])
                ->all(),
            'npsn' => $user->sekolah?->npsn,
        ]);
    }

    /**
     * Koordinator diisi dengan memilih **pegawai** dari master sekolah; server
     * yang membuat/menutup penugasan `koordinator_divisi` untuk divisi itu,
     * sehingga riwayat periode tetap tercatat. `null` berarti koordinator
     * divisi diakhiri (histori tidak dihapus).
     *
     * @return array<int, mixed>
     */
    private function koordinatorRule(string $sekolahId): array
    {
        return [
            'nullable',
            'uuid',
            Rule::exists('master_data_pegawai', 'id')
                ->where('sekolah_id', $sekolahId)
                ->whereNull('deleted_at'),
        ];
    }

    /**
     * Sinkronkan penugasan koordinator divisi: tutup penugasan lama (H-1),
     * lalu buat periode baru untuk pegawai terpilih. Melempar RuntimeException
     * bila operasi gagal di tengah jalan agar transaksi pemanggil rollback.
     */
    private function tetapkanKoordinator(string $sekolahId, string $userId, Divisi $divisi, ?string $pegawaiId): void
    {
        $aktif = PenugasanPegawai::query()
            ->where('sekolah_id', $sekolahId)
            ->where('divisi_id', $divisi->id)
            ->whereNull('selesai_menjabat')
            ->get();

        if ($pegawaiId === null) {
            foreach ($aktif as $penugasan) {
                $penugasan->update([
                    'selesai_menjabat' => now()->subDay()->toDateString(),
                    'updated_by' => $userId,
                ]);
            }

            return;
        }

        // Sudah dijabat pegawai ini: tidak perlu menutup lalu membuat ulang.
        if ($aktif->contains(fn (PenugasanPegawai $p): bool => (string) $p->pegawai_id === $pegawaiId)) {
            return;
        }

        $pegawai = Pegawai::where('sekolah_id', $sekolahId)->findOrFail($pegawaiId);

        // Koreksi pada hari yang sama: perbarui periode yang masih berjalan
        // alih-alih menutupnya lalu membuat periode baru bertanggal sama.
        // Periode baru bertanggal sama akan menabrak unique (sekolah, jabatan,
        // divisi, mulai) dan meninggalkan periode lama yang mulai > selesai.
        $sehariIni = now()->toDateString();
        $berjalan = $aktif->first(fn (PenugasanPegawai $p): bool => $p->mulai_menjabat->toDateString() === $sehariIni);

        if ($berjalan !== null) {
            $berjalan->update([
                'pegawai_id' => $pegawai->id,
                'updated_by' => $userId,
            ]);

            return;
        }

        $this->penugasan->simpan($sekolahId, $userId, [
            'jabatan' => 'koordinator_divisi',
            'divisi_id' => $divisi->id,
            'nama' => (string) $pegawai->nama_lengkap,
            'nip' => $pegawai->nip,
            'pangkat_golongan' => $pegawai->pangkat_golongan,
            'jenis_penugasan' => 'definitif',
            'mulai_menjabat' => now()->toDateString(),
        ]);
    }

    /**
     * Buat divisi + akun operator_divisi pertamanya dalam satu transaction.
     * Username selalu {npsn}-{suffix} dari NPSN sekolah user, tidak pernah
     * menerima prefix dari client.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $sekolahId = $user->sekolah_id;
        abort_unless((string) $sekolahId !== '', 403, 'Akun Anda belum terhubung ke sekolah mana pun.');

        $sekolah = $user->sekolah;
        abort_unless((string) $sekolah?->npsn !== '', 403, 'Sekolah Anda belum memiliki NPSN. Hubungi admin KCD untuk melengkapi data.');

        $validated = $request->validate([
            'nama_divisi' => 'required|string|max:150',
            'nama_operator' => 'required|string|max:150',
            'username_suffix' => [
                'required',
                'string',
                'max:50',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            ],
            'password' => ['required', 'string', Password::min(8)->letters()->mixedCase()->numbers()->symbols()],
            'koordinator_pegawai_id' => $this->koordinatorRule((string) $sekolahId),
        ]);

        $username = $sekolah->npsn.'-'.$validated['username_suffix'];

        // NPSN sekolah lain tidak boleh dipakai: prefix ditentukan server.
        if (User::where('username', $username)->exists()) {
            throw ValidationException::withMessages([
                'username_suffix' => "Username {$username} sudah digunakan. Gunakan suffix lain.",
            ]);
        }

        DB::transaction(function () use ($validated, $sekolahId, $username, $request): void {
            $divisi = Divisi::firstOrCreate(
                ['sekolah_id' => $sekolahId, 'nama' => $validated['nama_divisi']],
            );

            $this->tetapkanKoordinator(
                (string) $sekolahId,
                (string) $request->user()->id,
                $divisi,
                $validated['koordinator_pegawai_id'] ?? null,
            );

            $operator = activity()->withoutLogging(fn () => User::create([
                'name' => $validated['nama_operator'],
                'username' => $username,
                'password' => $validated['password'],
                'sekolah_id' => $sekolahId,
                'divisi_id' => $divisi->id,
                'password_changed_at' => null,
            ]));
            $operator->assignRole('operator_divisi');

            activity('sistem')
                ->performedOn($operator)
                ->event('tambah-operator-divisi')
                ->withProperties([
                    'ringkasan' => "Tambah operator divisi {$operator->username} untuk divisi {$divisi->nama}",
                    'sekolah_id' => $sekolahId,
                    'divisi_id' => $divisi->id,
                ])
                ->log('tambah-operator-divisi');
        });

        return back()->with('success', 'Divisi dan akun operator berhasil dibuat.');
    }

    /** Ubah nama divisi milik sekolah sendiri. */
    public function update(Request $request, Divisi $divisi): RedirectResponse
    {
        abort_unless($divisi->sekolah_id === $request->user()->sekolah_id, 403, 'Tidak memiliki akses ke divisi ini.');

        $validated = $request->validate([
            'nama_divisi' => ['required', 'string', 'max:150'],
            // Field tidak dikirim = penunjukan lama dipertahankan (klien lama).
            'koordinator_pegawai_id' => $request->has('koordinator_pegawai_id')
                ? $this->koordinatorRule($divisi->sekolah_id)
                : ['sometimes'],
        ]);

        DB::transaction(function () use ($validated, $divisi, $request): void {
            $divisi->update(['nama' => $validated['nama_divisi']]);

            if ($request->has('koordinator_pegawai_id')) {
                $this->tetapkanKoordinator(
                    (string) $divisi->sekolah_id,
                    (string) $request->user()->id,
                    $divisi,
                    $validated['koordinator_pegawai_id'] ?? null,
                );
            }
        });

        activity('sistem')
            ->performedOn($divisi)
            ->event('ubah-divisi')
            ->withProperties([
                'ringkasan' => "Ubah divisi {$divisi->nama}",
                'sekolah_id' => $divisi->sekolah_id,
            ])
            ->log('ubah-divisi');

        return back()->with('success', 'Divisi berhasil diperbarui.');
    }

    /** Hapus divisi beserta seluruh akun operatornya. Ditolak bila masih ada pengajuan. */
    public function destroy(Request $request, Divisi $divisi): RedirectResponse
    {
        abort_unless($divisi->sekolah_id === $request->user()->sekolah_id, 403, 'Tidak memiliki akses ke divisi ini.');

        if ($divisi->pengajuan()->exists()) {
            return back()->with('error', 'Divisi tidak dapat dihapus karena masih memiliki pengajuan.');
        }

        $nama = $divisi->nama;

        DB::transaction(function () use ($divisi, $nama, $request) {
            $operatorIds = $divisi->users()->pluck('id');
            DB::table('sessions')->whereIn('user_id', $operatorIds)->delete();
            $divisi->users()->delete();
            $divisi->delete();

            activity('sistem')
                ->event('hapus-divisi')
                ->withProperties([
                    'ringkasan' => "Hapus divisi {$nama}",
                    'sekolah_id' => $request->user()->sekolah_id,
                ])
                ->log('hapus-divisi');
        });

        return back()->with('success', 'Divisi dan akun operatornya berhasil dihapus.');
    }

    /** Reset password akun operator divisi milik sekolah sendiri. */
    public function resetPassword(Request $request, User $operator): RedirectResponse
    {
        abort_unless($operator->divisi_id && $operator->sekolah_id === $request->user()->sekolah_id, 403, 'Tidak memiliki akses ke akun ini.');

        $validated = $request->validate([
            'password' => ['required', 'string', Password::min(8)->letters()->mixedCase()->numbers()->symbols()],
        ]);

        activity()->withoutLogging(fn () => $operator->update([
            'password' => $validated['password'],
            'password_changed_at' => null,
        ]));

        DB::table('sessions')->where('user_id', $operator->id)->delete();

        activity('sistem')
            ->performedOn($operator)
            ->event('reset-password-operator-divisi')
            ->withProperties([
                'ringkasan' => "Reset password operator divisi {$operator->username}",
                'sekolah_id' => $request->user()->sekolah_id,
            ])
            ->log('reset-password-operator-divisi');

        return back()->with('success', 'Password operator divisi berhasil direset.');
    }

    /** Aktif/nonaktifkan akun operator divisi milik sekolah sendiri. */
    public function toggleActive(Request $request, User $operator): RedirectResponse
    {
        abort_unless($operator->divisi_id && $operator->sekolah_id === $request->user()->sekolah_id, 403, 'Tidak memiliki akses ke akun ini.');

        if ($operator->id === $request->user()->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        $operator->update(['is_active' => ! $operator->is_active]);

        if (! $operator->is_active) {
            DB::table('sessions')->where('user_id', $operator->id)->delete();
        }

        return back()->with('success', $operator->is_active ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.');
    }
}
