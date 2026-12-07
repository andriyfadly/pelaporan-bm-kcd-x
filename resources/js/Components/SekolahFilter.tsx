import { router } from '@inertiajs/react';

interface SekolahOption {
    id: string;
    nama_sekolah: string;
    npsn: string | null;
}

/**
 * Pemilih sekolah untuk admin KCD. Halaman master terkunci ke sekolah pengguna
 * untuk operator sekolah, sehingga komponen ini tidak dirender bagi mereka
 * (daftar opsi kosong).
 */
export default function SekolahFilter({ options, value }: { options: SekolahOption[]; value: string | null }) {
    if (options.length === 0) {
        return null;
    }

    const pilih = (sekolahId: string) => {
        const query = new URLSearchParams(window.location.search);
        query.delete('page');

        if (sekolahId) {
            query.set('sekolah_id', sekolahId);
        } else {
            query.delete('sekolah_id');
        }

        router.get(`${window.location.pathname}${query.toString() ? `?${query}` : ''}`, {}, { preserveState: false });
    };

    return (
        <div className="flex min-w-0 w-full flex-col gap-2 sm:w-auto sm:flex-row sm:items-center">
            <label htmlFor="filter-sekolah" className="text-sm font-medium text-slate-700">
                Sekolah
            </label>
            <select
                id="filter-sekolah"
                value={value ?? ''}
                onChange={(e) => pilih(e.target.value)}
                className="min-h-10 min-w-0 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm sm:max-w-xs"
            >
                <option value="">Semua sekolah</option>
                {options.map((s) => (
                    <option key={s.id} value={s.id}>
                        {s.nama_sekolah}
                        {s.npsn ? ` (${s.npsn})` : ''}
                    </option>
                ))}
            </select>
        </div>
    );
}
