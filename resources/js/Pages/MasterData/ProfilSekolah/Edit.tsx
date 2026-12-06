import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@/Components/EmptyState';
import { Loader2, Save } from 'lucide-react';

interface Pejabat {
    nama: string;
    nip: string | null;
    pangkat: string | null;
}

interface Sekolah {
    id: string;
    nama_sekolah: string;
    npsn: string | null;
    kota_kab: string;
    kode_pos: string | null;
    kode_bast: string | null;
    kode_pengembalian: string | null;
    kode_fakta: string | null;
    alamat: string | null;
    telepon: string | null;
    website: string | null;
    email: string | null;
    logo_path: string | null;
    kode_sub_pengguna: string | null;
    kode_wilayah: string | null;
    pejabat: Record<string, Pejabat>;
}

interface Props {
    sekolah: Sekolah | null;
    sekolahOptions: { id: string; nama_sekolah: string }[];
    sekolahTerpilih: string | null;
}

/** Tiga blok pejabat berwenang, paritas `data_kop.php`. */
const BLOK_PEJABAT: { kode: string; label: string }[] = [
    { kode: 'kepala_sekolah', label: 'Kepala Sekolah' },
    { kode: 'wakasek_sarpras', label: 'Wakasek Sarpras' },
    { kode: 'pembantu_pengurus_barang', label: 'Pengurus Barang' },
];

export default function Edit({ sekolah, sekolahOptions, sekolahTerpilih }: Props) {
    const form = useForm({
        sekolah_id: sekolahTerpilih ?? '',
        kode_pos: sekolah?.kode_pos ?? '',
        kode_bast: sekolah?.kode_bast ?? '',
        kode_pengembalian: sekolah?.kode_pengembalian ?? '',
        kode_fakta: sekolah?.kode_fakta ?? '',
        alamat: sekolah?.alamat ?? '',
        kota: sekolah?.kota_kab ?? '',
        telepon: sekolah?.telepon ?? '',
        website: sekolah?.website ?? '',
        email: sekolah?.email ?? '',
        logo: null as File | null,
        pejabat: BLOK_PEJABAT.reduce<Record<string, Pejabat>>((kumpulan, { kode }) => {
            kumpulan[kode] = {
                nama: sekolah?.pejabat?.[kode]?.nama ?? '',
                nip: sekolah?.pejabat?.[kode]?.nip ?? '',
                pangkat: sekolah?.pejabat?.[kode]?.pangkat ?? '',
            };

            return kumpulan;
        }, {}),
    });

    const pilihSekolah = (id: string) => {
        form.setData('sekolah_id', id);
        router.get('/master-data/profil-sekolah', id ? { sekolah_id: id } : {}, { preserveState: false });
    };

    const setPejabat = (kode: string, kunci: keyof Pejabat, nilai: string) => {
        form.setData('pejabat', {
            ...form.data.pejabat,
            [kode]: { ...form.data.pejabat[kode], [kunci]: nilai },
        });
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.put('/master-data/profil-sekolah', { forceFormData: true });
    };

    // Admin KCD tanpa sekolah_id: pilih sekolah dulu sebelum bisa mengisi profil.
    if (!sekolah) {
        return (
            <AppLayout title="Profil Sekolah">
                <Head title="Profil Sekolah" />

                <div className="space-y-6">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900">Profil Sekolah</h1>
                        <p className="text-sm text-slate-500">Pilih sekolah terlebih dahulu untuk mengelola profilnya.</p>
                    </div>

                    <div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
                        {sekolahOptions.length === 0 ? (
                            <EmptyState
                                title="Belum ada sekolah"
                                description="Tambahkan data sekolah terlebih dahulu sebelum mengelola profil."
                            />
                        ) : (
                            <div>
                                <label htmlFor="profil-sekolah-pilih" className="block text-xs font-bold uppercase text-slate-500 mb-1">Sekolah</label>
                                <select
                                    id="profil-sekolah-pilih"
                                    value={form.data.sekolah_id}
                                    onChange={(e) => pilihSekolah(e.target.value)}
                                    className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm"
                                >
                                    <option value="">Pilih sekolah...</option>
                                    {sekolahOptions.map((s) => (
                                        <option key={s.id} value={s.id}>{s.nama_sekolah}</option>
                                    ))}
                                </select>
                                {form.errors.sekolah_id && (
                                    <p className="text-xs text-rose-600 mt-1">{form.errors.sekolah_id}</p>
                                )}
                            </div>
                        )}
                    </div>
                </div>
            </AppLayout>
        );
    }

    return (
        <AppLayout title="Profil Sekolah">
            <Head title="Profil Sekolah" />

            <div className="space-y-6">
                <div>
                    <h1 className="text-lg font-bold text-slate-900">Struktur Manajemen</h1>
                    <p className="text-sm text-slate-500">Identitas sekolah, kop dokumen, dan pejabat berwenang.</p>
                </div>

                <section className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
                    <h2 className="text-sm font-bold uppercase tracking-wide text-slate-500">Identitas Sekolah</h2>
                    <div className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
                            <p className="text-xs font-semibold uppercase text-slate-500">Nama Unit Kerja</p>
                            <p className="truncate text-sm font-bold text-slate-800">{sekolah.nama_sekolah}</p>
                        </div>
                        <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
                            <p className="text-xs font-semibold uppercase text-slate-500">Kota / Kab</p>
                            <p className="truncate text-sm font-bold text-slate-800">{sekolah.kota_kab}</p>
                        </div>
                        <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
                            <p className="text-xs font-semibold uppercase text-slate-500">Sub Pengguna</p>
                            <p className="truncate text-sm font-bold text-slate-800">{sekolah.kode_sub_pengguna ?? '-'}</p>
                        </div>
                        <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
                            <p className="text-xs font-semibold uppercase text-slate-500">Kode Wilayah</p>
                            <p className="truncate text-sm font-bold text-slate-800">{sekolah.kode_wilayah ?? '-'}</p>
                        </div>
                    </div>
                </section>

                {/* Preview kop acuan (`data_kop.php:328-418`) menampilkan
                    perubahan alamat/email/kode pos sebelum disimpan. */}
                <section className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <h2 className="text-sm font-bold uppercase tracking-wide text-slate-500">Preview Kop</h2>
                    <div className="mt-3 rounded-xl border border-slate-200 bg-slate-50 p-4 text-center">
                        <div className="text-xs font-bold uppercase tracking-wide text-slate-700">
                            PEMERINTAH DAERAH PROVINSI JAWA BARAT
                        </div>
                        <div className="text-xs font-bold uppercase tracking-wide text-slate-700">DINAS PENDIDIKAN</div>
                        <div className="text-xs font-bold uppercase tracking-wide text-slate-700">
                            CABANG DINAS PENDIDIKAN WILAYAH X
                        </div>
                        <div className="mt-1 text-sm font-bold uppercase text-slate-900">{sekolah.nama_sekolah}</div>
                        <div className="mt-1 text-xs text-slate-600">
                            {form.data.alamat.trim() || 'Alamat belum diisi...'}
                            {form.data.email.trim() !== '' ? ` | Email: ${form.data.email}` : ''}
                            {form.data.kode_pos.trim() !== '' ? ` | Kode Pos: ${form.data.kode_pos}` : ''}
                        </div>
                        <div className="mt-2 border-t border-slate-300 pt-2 text-xs font-bold uppercase text-slate-800">
                            {form.data.kota.trim() || sekolah.kota_kab}
                            {form.data.kode_pos.trim() !== '' ? ` - ${form.data.kode_pos}` : ''}
                        </div>
                    </div>
                </section>

                <form onSubmit={submit} className="space-y-6">
                    <section className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
                        <h2 className="text-sm font-bold uppercase tracking-wide text-slate-500">Detail</h2>

                        <label htmlFor="profil-alamat" className="block text-xs font-semibold text-slate-600">
                            Alamat &amp; No. Telepon
                            <input
                                id="profil-alamat"
                                required
                                value={form.data.alamat}
                                onChange={(e) => form.setData('alamat', e.target.value)}
                                placeholder="Contoh: Jl. Raya Kuningan No. 123, Kuningan / 0232 123456"
                                className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                            />
                            {form.errors.alamat && <p className="mt-1 text-xs text-rose-600">{form.errors.alamat}</p>}
                        </label>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <label htmlFor="profil-email" className="block text-xs font-semibold text-slate-600">
                                Email Sekolah
                                <input
                                    id="profil-email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                    placeholder="Contoh: info@sekolah.sch.id"
                                    className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                                {form.errors.email && <p className="mt-1 text-xs text-rose-600">{form.errors.email}</p>}
                            </label>

                            <label htmlFor="profil-kota" className="block text-xs font-semibold text-slate-600">
                                {/* Acuan membiarkan Kab/Kota diisi operator
                                    (`data_kop.php:272-282`); backend menerima `kota`. */}
                                Kab / Kota
                                <input
                                    id="profil-kota"
                                    required
                                    value={form.data.kota}
                                    onChange={(e) => form.setData('kota', e.target.value)}
                                    placeholder="Contoh: Kuningan"
                                    className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                                {form.errors.kota && <p className="mt-1 text-xs text-rose-600">{form.errors.kota}</p>}
                            </label>

                            <label htmlFor="profil-kode-pos" className="block text-xs font-semibold text-slate-600">
                                Kode Pos
                                <input
                                    id="profil-kode-pos"
                                    required
                                    value={form.data.kode_pos}
                                    onChange={(e) => form.setData('kode_pos', e.target.value)}
                                    placeholder="Contoh: 45511"
                                    className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                                {form.errors.kode_pos && <p className="mt-1 text-xs text-rose-600">{form.errors.kode_pos}</p>}
                            </label>
                        </div>

                        <label htmlFor="profil-logo" className="block text-xs font-semibold text-blue-700">
                            Logo Sekolah / Labelling
                            <input
                                id="profil-logo"
                                type="file"
                                accept="image/jpeg, image/png"
                                onChange={(e) => form.setData('logo', e.target.files?.[0] ?? null)}
                                className="mt-1 w-full text-sm"
                            />
                            <span className="mt-1 block text-xs text-slate-500">
                                {sekolah.logo_path ? `Logo aktif: ${sekolah.logo_path}` : 'Belum ada logo, kop memakai logo provinsi.'}
                            </span>
                        </label>
                    </section>

                    <section className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
                        <h2 className="text-sm font-bold uppercase tracking-wide text-slate-500">Pejabat Berwenang</h2>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            {BLOK_PEJABAT.map(({ kode, label }) => (
                                <div key={kode} className="space-y-2 rounded-2xl bg-slate-50 p-4 text-center">
                                    <p className="text-xs font-bold text-slate-800">{label}</p>
                                    <input
                                        aria-label={`Nama ${label}`}
                                        value={form.data.pejabat[kode]?.nama ?? ''}
                                        onChange={(e) => setPejabat(kode, 'nama', e.target.value)}
                                        placeholder="Nama"
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                    <input
                                        aria-label={`NIP ${label}`}
                                        value={form.data.pejabat[kode]?.nip ?? ''}
                                        onChange={(e) => setPejabat(kode, 'nip', e.target.value)}
                                        placeholder="NIP"
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                    <input
                                        aria-label={`Pangkat ${label}`}
                                        value={form.data.pejabat[kode]?.pangkat ?? ''}
                                        onChange={(e) => setPejabat(kode, 'pangkat', e.target.value)}
                                        placeholder="Pangkat / Golongan"
                                        className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                            ))}
                        </div>
                    </section>

                    <section className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
                        <h2 className="text-sm font-bold text-slate-800">Kode Klasifikasi Surat Inventaris</h2>
                        <p className="mt-1 text-xs text-slate-500">
                            Dipakai menyusun nomor otomatis dokumen Pencatatan BM: <span className="font-mono">003/&lt;kode&gt;</span>.
                        </p>
                        <div className="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <label htmlFor="profil-kode-bast" className="block text-xs font-semibold text-slate-600">
                                Kode Klasifikasi BAST
                                <input
                                    id="profil-kode-bast"
                                    value={form.data.kode_bast}
                                    onChange={(e) => form.setData('kode_bast', e.target.value)}
                                    placeholder="Contoh: AR.03.05-CADISDIK.WIL-X"
                                    className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                                {form.errors.kode_bast && <p className="mt-1 text-xs text-rose-600">{form.errors.kode_bast}</p>}
                            </label>
                            <label htmlFor="profil-kode-pengembalian" className="block text-xs font-semibold text-slate-600">
                                Kode Klasifikasi Pengembalian
                                <input
                                    id="profil-kode-pengembalian"
                                    value={form.data.kode_pengembalian}
                                    onChange={(e) => form.setData('kode_pengembalian', e.target.value)}
                                    placeholder="Contoh: AR.03.05-CADISDIK.WIL-X"
                                    className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                                {form.errors.kode_pengembalian && <p className="mt-1 text-xs text-rose-600">{form.errors.kode_pengembalian}</p>}
                            </label>
                            <label htmlFor="profil-kode-fakta" className="block text-xs font-semibold text-slate-600">
                                Kode Klasifikasi Fakta Integritas
                                <input
                                    id="profil-kode-fakta"
                                    value={form.data.kode_fakta}
                                    onChange={(e) => form.setData('kode_fakta', e.target.value)}
                                    placeholder="Contoh: FKI.03.05"
                                    className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                                {form.errors.kode_fakta && <p className="mt-1 text-xs text-rose-600">{form.errors.kode_fakta}</p>}
                            </label>
                        </div>
                    </section>

                    <div className="flex justify-end">
                        <button type="submit" disabled={form.processing} className="inline-flex items-center gap-2 rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-bold text-white disabled:opacity-50">
                            {form.processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
                            {form.processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                        </button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
