import { Head, router } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@/Components/EmptyState';
import SearchInput from '@/Components/SearchInput';

interface BarisSekolah {
    id: string;
    no: number;
    nama_sekolah: string;
    kota_kab: string | null;
    kode_sub_pengguna: string | null;
    kode_wilayah: string | null;
}

interface Props {
    sekolah: BarisSekolah[];
    ringkasan: { total: number; ditampilkan: number; kota: number; terakhir: string | null };
    filter: { search: string };
}

/**
 * Data kode sekolah (sub pengguna barang), paritas `kode_sekolah.php`.
 * Hanya-baca: isian datang dari seeder/impor, bukan dari halaman ini.
 */
export default function Index({ sekolah, ringkasan, filter }: Props) {
    const cari = (search: string) => {
        router.get('/master-data/kode-sekolah', search ? { search } : {}, { preserveState: true, replace: true });
    };

    const token = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';

    return (
        <AppLayout>
            <Head title="Kode Sekolah" />

            <div className="space-y-5">
                <header>
                    <h1 className="text-xl font-bold text-slate-800">Data Kode Sekolah (Sub Pengguna Barang)</h1>
                    <p className="text-sm text-slate-500">
                        Daftar kode sub pengguna barang dan kode wilayah tiap sekolah.
                    </p>
                </header>

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    {[
                        ['Total Sekolah', ringkasan.total],
                        ['Total Ditampilkan', ringkasan.ditampilkan],
                        ['Total Kota/Kab', ringkasan.kota],
                        ['Sekolah Terakhir', ringkasan.terakhir ?? '-'],
                    ].map(([label, nilai]) => (
                        <div key={label} className="rounded-2xl border border-slate-200 bg-white p-4">
                            <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p>
                            <p className="mt-1 text-2xl font-bold text-slate-800">{nilai}</p>
                        </div>
                    ))}
                </div>

                {/* Acuan punya unduh template dan form impor
                    (`kode_sekolah.php:126-150`). */}
                <div className="flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200 bg-white p-4">
                    <a
                        href="/master-data/kode-sekolah/template"
                        className="inline-flex min-h-10 items-center rounded-xl bg-emerald-600 px-3 text-xs font-bold text-white"
                    >
                        Unduh Template Excel
                    </a>
                    <form
                        method="post"
                        action="/master-data/kode-sekolah/import"
                        encType="multipart/form-data"
                        className="flex flex-1 flex-wrap items-center gap-2"
                    >
                        <input type="hidden" name="_token" value={token} />
                        <input
                            type="file"
                            name="file"
                            required
                            accept=".xlsx,.xls,.csv"
                            className="min-h-10 flex-1 text-xs text-slate-600 file:mr-2 file:cursor-pointer file:rounded-lg file:border file:border-slate-200 file:bg-white file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-slate-700"
                        />
                        <button type="submit" className="inline-flex min-h-10 items-center rounded-xl bg-blue-600 px-3 text-xs font-bold text-white">
                            Import Excel
                        </button>
                    </form>
                </div>

                <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                    <div className="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
                        <h2 className="mr-auto font-bold text-slate-800">Daftar Kode Sekolah</h2>
                        <SearchInput
                            value={filter.search}
                            onChange={cari}
                            debounceMs={350}
                            placeholder="Ketik untuk mencari Nama Sekolah / Kode Sub Pengguna..."
                            ariaLabel="Cari kode sekolah"
                            className="w-full sm:w-96"
                        />
                        {/* Acuan menaruh tombol Reset di samping pencarian
                            (`kode_sekolah.php:158-165`). */}
                        <button
                            type="button"
                            onClick={() => router.get('/master-data/kode-sekolah', {})}
                            className="inline-flex min-h-10 items-center rounded-xl border border-slate-300 px-3 text-xs font-bold text-slate-700"
                        >
                            Reset
                        </button>
                    </div>

                    {sekolah.length === 0 ? (
                        <EmptyState
                            title="Sekolah tidak ditemukan"
                            description="Ubah kata kunci pencarian atau isi data sekolah lewat seeder/impor."
                        />
                    ) : (
                        <>
                            <ul className="divide-y divide-slate-100 md:hidden">
                                {sekolah.map((item) => (
                                    <li key={item.id} className="space-y-2 p-4">
                                        <p className="font-semibold text-slate-800">{item.nama_sekolah}</p>
                                        <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                            <dt className="text-slate-500">Kota / Kab</dt>
                                            <dd className="text-right text-slate-700">{item.kota_kab ?? '-'}</dd>
                                            <dt className="text-slate-500">Kode Sub Pengguna</dt>
                                            <dd className="text-right font-mono text-slate-700">{item.kode_sub_pengguna ?? '-'}</dd>
                                            <dt className="text-slate-500">Kode Wilayah</dt>
                                            <dd className="text-right font-mono text-slate-700">{item.kode_wilayah ?? '-'}</dd>
                                        </dl>
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-500">
                                            <th className="px-4 py-3">NO</th>
                                            <th className="px-4 py-3">NAMA SEKOLAH</th>
                                            <th className="px-4 py-3">KOTA / KAB</th>
                                            <th className="px-4 py-3">KODE SUB PENGGUNA</th>
                                            <th className="px-4 py-3">KODE WILAYAH</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {sekolah.map((item) => (
                                            <tr key={item.id} className="border-b border-slate-50 last:border-0">
                                                <td className="px-4 py-3 text-slate-500">{item.no}</td>
                                                <td className="px-4 py-3 font-semibold text-slate-700">{item.nama_sekolah}</td>
                                                <td className="px-4 py-3 text-slate-600">{item.kota_kab ?? '-'}</td>
                                                <td className="px-4 py-3 font-mono text-xs text-slate-600">{item.kode_sub_pengguna ?? '-'}</td>
                                                <td className="px-4 py-3 font-mono text-xs text-slate-600">{item.kode_wilayah ?? '-'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
