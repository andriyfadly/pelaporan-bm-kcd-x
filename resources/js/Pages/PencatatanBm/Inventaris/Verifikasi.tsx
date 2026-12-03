import { Head, Link, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import { formatRupiah } from '@/Utils/format';
import { CheckCheck, CheckCircle2, ChevronRight, TriangleAlert } from 'lucide-react';

interface BarisImpor {
    nomor: number;
    register: string;
    kode_barang: string;
    nama_barang: string;
    merk_tipe: string | null;
    tanggal_perolehan: string;
    tahun_perolehan: number;
    satuan: string | null;
    volume: number;
    harga_satuan: number;
}

interface IsianItem {
    bahan: string;
    asal_perolehan: string;
    kondisi: string;
    no_sertifikat: string;
    keterangan: string;
}

interface Props {
    items: BarisImpor[];
}

const KONDISI_OPTIONS = [
    { kode: 'B', label: 'Baik (B)' },
    { kode: 'RR', label: 'Rusak Ringan (RR)' },
    { kode: 'RB', label: 'Rusak Berat (RB)' },
];

const ISIAN_KOSONG: IsianItem = {
    bahan: '',
    asal_perolehan: '',
    kondisi: '',
    no_sertifikat: '',
    keterangan: '',
};

const isLengkap = (isian: IsianItem | undefined): boolean =>
    (isian?.bahan ?? '').trim() !== ''
    && (isian?.asal_perolehan ?? '').trim() !== ''
    && (isian?.kondisi ?? '') !== '';

export default function Verifikasi({ items }: Props) {
    const [aktif, setAktif] = useState(1);
    const [isian, setIsian] = useState<Record<number, IsianItem>>({});
    const [memproses, setMemproses] = useState(false);
    const [konfirmasi, setKonfirmasi] = useState(false);

    const terisi = (nomor: number): IsianItem => isian[nomor] ?? ISIAN_KOSONG;

    const selesai = useMemo(() => items.filter((item) => isLengkap(isian[item.nomor])).length, [items, isian]);
    const persen = items.length > 0 ? Math.round((selesai / items.length) * 100) : 0;
    const semuaLengkap = selesai === items.length && items.length > 0;
    const itemAktif = items.find((item) => item.nomor === aktif) ?? items[0];

    const ubah = (nomor: number, patch: Partial<IsianItem>) => {
        setIsian((sebelum) => ({
            ...sebelum,
            [nomor]: { ...(sebelum[nomor] ?? ISIAN_KOSONG), ...patch },
        }));
    };

    const simpan = () => {
        if (!semuaLengkap || memproses) {
            return;
        }

        // Acuan meminta konfirmasi sebelum menyimpan seluruh baris
        // (`preview_import.php:411-413`).
        setKonfirmasi(true);
    };

    const kirim = () => {
        setKonfirmasi(false);
        setMemproses(true);
        router.post(
            '/pencatatan-bm/inventaris-import/simpan',
            {
                items: items.map((item) => ({
                    nomor: item.nomor,
                    ...terisi(item.nomor),
                })),
            },
            { onFinish: () => setMemproses(false) },
        );
    };

    if (!itemAktif) {
        return (
            <AppLayout>
                <Head title="Verifikasi Data Import" />
                <p className="rounded-2xl border border-slate-200 bg-white p-6 text-sm text-slate-500">
                    Tidak ada data impor untuk diverifikasi.
                </p>
            </AppLayout>
        );
    }

    return (
        <AppLayout>
            <Head title="Verifikasi Data Import" />

            <div className="space-y-4">
                <header className="rounded-2xl bg-gradient-to-br from-blue-900 to-blue-600 px-5 py-4 text-white">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h1 className="text-lg font-bold">Verifikasi Data Import</h1>
                            <p className="text-xs text-white/80">
                                Register akan reset ke 001 jika <span className="font-bold">Tahun Perolehan</span>{' '}
                                berbeda dari data sebelumnya.
                            </p>
                        </div>
                        <Link
                            href="/pencatatan-bm/inventaris-import/batalkan"
                            className="inline-flex min-h-10 items-center rounded-full bg-white px-4 text-xs font-bold text-rose-600"
                        >
                            Batalkan
                        </Link>
                    </div>
                </header>

                <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                    <aside className="space-y-3">
                        <div className="rounded-2xl border border-slate-200 bg-white p-3">
                            <div className="flex items-center justify-between">
                                <span className="text-sm font-bold text-slate-800">Progress Kelengkapan</span>
                                <span className="rounded-full bg-blue-600 px-2 py-0.5 text-xs font-bold text-white">
                                    {persen}%
                                </span>
                            </div>
                            <div className="mt-2 h-3 overflow-hidden rounded-full bg-slate-200">
                                <div className="h-3 rounded-full bg-emerald-500 transition-all" style={{ width: `${persen}%` }} />
                            </div>
                            <p className="mt-2 text-xs text-slate-500">
                                {selesai} dari {items.length} item siap.
                            </p>
                        </div>

                        <ul className="divide-y divide-slate-100 overflow-hidden rounded-2xl border border-slate-200 bg-white">
                            {items.map((item) => {
                                const lengkap = isLengkap(isian[item.nomor]);

                                return (
                                    <li key={item.nomor}>
                                        <button
                                            type="button"
                                            onClick={() => setAktif(item.nomor)}
                                            aria-current={item.nomor === aktif}
                                            className={`flex w-full items-start justify-between gap-2 px-3 py-3 text-left ${
                                                item.nomor === aktif ? 'bg-blue-50' : 'hover:bg-slate-50'
                                            }`}
                                        >
                                            <span className="min-w-0">
                                                <span className="block truncate text-sm font-bold text-slate-800">
                                                    {item.nama_barang}
                                                </span>
                                                <span className="mt-1 flex flex-wrap gap-1 text-xs">
                                                    <span className="rounded-full bg-blue-100 px-2 py-0.5 text-blue-800">
                                                        K: {item.kode_barang}
                                                    </span>
                                                    <span className="rounded-full bg-amber-100 px-2 py-0.5 text-amber-800">
                                                        T: {item.tahun_perolehan}
                                                    </span>
                                                    <span className="rounded-full bg-slate-100 px-2 py-0.5 text-slate-700">
                                                        Reg: {item.register}
                                                    </span>
                                                </span>
                                            </span>
                                            {lengkap && <CheckCircle2 className="h-5 w-5 shrink-0 text-emerald-600" aria-hidden="true" />}
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    </aside>

                    <section className="rounded-2xl border border-slate-200 bg-white p-4 lg:col-span-2">
                        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                            <h2 className="text-base font-bold text-blue-700">Verifikasi Item #{itemAktif.nomor}</h2>
                            <span className="rounded-full border border-blue-200 px-3 py-1 text-xs font-bold text-blue-700">
                                Tahun: {itemAktif.tahun_perolehan} | Kode: {itemAktif.kode_barang}
                            </span>
                        </div>

                        <WajibNote />

                        <div className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            <label htmlFor={`reg-${itemAktif.nomor}`} className="block text-xs font-semibold text-slate-600">
                                No. Register (Otomatis)
                                <input
                                    id={`reg-${itemAktif.nomor}`}
                                    readOnly
                                    placeholder="Otomatis"
                                    value={itemAktif.register}
                                    className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-sm text-slate-500"
                                />
                            </label>

                            <label htmlFor={`nama-${itemAktif.nomor}`} className="block text-xs font-semibold text-slate-600 sm:col-span-2 lg:col-span-1">
                                Nama / Jenis Barang
                                <input
                                    id={`nama-${itemAktif.nomor}`}
                                    readOnly
                                    placeholder="Otomatis"
                                    value={itemAktif.nama_barang}
                                    className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-500"
                                />
                            </label>

                            <label htmlFor={`tahun-${itemAktif.nomor}`} className="block text-xs font-semibold text-slate-600">
                                Tahun Perolehan
                                <input
                                    id={`tahun-${itemAktif.nomor}`}
                                    readOnly
                                    placeholder="Otomatis"
                                    value={String(itemAktif.tahun_perolehan)}
                                    className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-500"
                                />
                            </label>

                            <label htmlFor={`merek-${itemAktif.nomor}`} className="block text-xs font-semibold text-slate-600">
                                Merek / Type
                                <input
                                    id={`merek-${itemAktif.nomor}`}
                                    readOnly
                                    placeholder="Otomatis"
                                    value={itemAktif.merk_tipe ?? '-'}
                                    className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-500"
                                />
                            </label>

                            <label htmlFor={`harga-${itemAktif.nomor}`} className="block text-xs font-semibold text-slate-600">
                                Harga Satuan
                                <input
                                    id={`harga-${itemAktif.nomor}`}
                                    readOnly
                                    placeholder="Otomatis"
                                    value={formatRupiah(itemAktif.harga_satuan)}
                                    className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-500"
                                />
                            </label>

                            <label htmlFor={`volume-${itemAktif.nomor}`} className="block text-xs font-semibold text-slate-600">
                                Volume
                                <input
                                    id={`volume-${itemAktif.nomor}`}
                                    readOnly
                                    placeholder="Otomatis"
                                    value={String(itemAktif.volume)}
                                    className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-500"
                                />
                            </label>

                            <FieldLabel htmlFor={`bahan-${itemAktif.nomor}`} label="Bahan / Material (WAJIB ISI)" required>
                                <input
                                    id={`bahan-${itemAktif.nomor}`}
                                    value={terisi(itemAktif.nomor).bahan}
                                    onChange={(e) => ubah(itemAktif.nomor, { bahan: e.target.value })}
                                    placeholder="Kayu / Besi / Plastik"
                                    className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                                />
                            </FieldLabel>

                            <FieldLabel htmlFor={`asal-${itemAktif.nomor}`} label="Asal Perolehan (WAJIB ISI)" required>
                                <input
                                    id={`asal-${itemAktif.nomor}`}
                                    value={terisi(itemAktif.nomor).asal_perolehan}
                                    onChange={(e) => ubah(itemAktif.nomor, { asal_perolehan: e.target.value })}
                                    placeholder="APBD / Hibah / Dana BOS"
                                    className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                                />
                            </FieldLabel>

                            <FieldLabel htmlFor={`kondisi-${itemAktif.nomor}`} label="Kondisi Barang (WAJIB ISI)" required>
                                <select
                                    id={`kondisi-${itemAktif.nomor}`}
                                    value={terisi(itemAktif.nomor).kondisi}
                                    onChange={(e) => ubah(itemAktif.nomor, { kondisi: e.target.value })}
                                    className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                                >
                                    <option value="" disabled>- Pilih Kondisi -</option>
                                    {KONDISI_OPTIONS.map((opsi) => (
                                        <option key={opsi.kode} value={opsi.kode}>{opsi.label}</option>
                                    ))}
                                </select>
                            </FieldLabel>

                            <label htmlFor={`identitas-${itemAktif.nomor}`} className="block text-xs font-semibold text-slate-600">
                                No Identitas (Mesin/Sertifikat/Chasis)
                                <input
                                    id={`identitas-${itemAktif.nomor}`}
                                    value={terisi(itemAktif.nomor).no_sertifikat}
                                    onChange={(e) => ubah(itemAktif.nomor, { no_sertifikat: e.target.value })}
                                    placeholder="Opsional"
                                    className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                                />
                            </label>

                            <label htmlFor={`keterangan-${itemAktif.nomor}`} className="block text-xs font-semibold text-slate-600">
                                Keterangan Tambahan
                                <input
                                    id={`keterangan-${itemAktif.nomor}`}
                                    value={terisi(itemAktif.nomor).keterangan}
                                    onChange={(e) => ubah(itemAktif.nomor, { keterangan: e.target.value })}
                                    placeholder="Opsional"
                                    className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                                />
                            </label>
                        </div>

                        <div className="mt-4 flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-3">
                            {itemAktif.nomor < items.length ? (
                                <button
                                    type="button"
                                    onClick={() => setAktif(itemAktif.nomor + 1)}
                                    disabled={!isLengkap(isian[itemAktif.nomor])}
                                    className="inline-flex min-h-11 items-center gap-1 rounded-full bg-blue-600 px-5 text-sm font-bold text-white disabled:opacity-50"
                                >
                                    Item Berikutnya <ChevronRight className="h-4 w-4" aria-hidden="true" />
                                </button>
                            ) : (
                                <span className="inline-flex items-center gap-1 text-sm font-bold text-emerald-600">
                                    <CheckCheck className="h-4 w-4" aria-hidden="true" /> Item Terakhir Telah Dicapai
                                </span>
                            )}
                        </div>
                    </section>
                </div>

                <div className="flex flex-col gap-3 rounded-2xl border border-slate-200 border-t-4 border-t-emerald-500 bg-white p-4 sm:flex-row sm:items-center">
                    <div className="flex-1 text-sm">
                        {semuaLengkap ? (
                            <p className="flex items-center gap-2 font-bold text-emerald-600">
                                <CheckCircle2 className="h-4 w-4" aria-hidden="true" />
                                Mantap! Semua data sudah valid dan siap disimpan.
                            </p>
                        ) : (
                            <p className="flex items-center gap-2 font-bold text-rose-600">
                                <TriangleAlert className="h-4 w-4" aria-hidden="true" />
                                Data belum lengkap! Isi semua kolom bertanda (WAJIB ISI).
                            </p>
                        )}
                    </div>
                    <button
                        type="button"
                        onClick={simpan}
                        disabled={!semuaLengkap || memproses}
                        className="inline-flex min-h-11 items-center justify-center rounded-full bg-emerald-600 px-6 text-sm font-bold text-white disabled:opacity-50"
                    >
                        Simpan Ke Inventaris
                    </button>
                </div>

                <ConfirmDialog
                    isOpen={konfirmasi}
                    onClose={() => setKonfirmasi(false)}
                    onConfirm={kirim}
                    title="Konfirmasi Simpan"
                    message={`Apakah Anda yakin ingin menyimpan seluruh ${items.length} data barang ini?`}
                    confirmText="Simpan"
                    isDestructive={false}
                />
            </div>
        </AppLayout>
    );
}
