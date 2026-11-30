import { Head, useForm } from '@inertiajs/react';
import React from 'react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@/Components/EmptyState';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import { formatTanggalWaktu } from '@/Utils/format';
import { RefreshCw } from 'lucide-react';

interface SyncLog {
    id: string;
    status: string;
    dibuat: number;
    tetap: number;
    surplus: number;
    perlu_review: number;
    error: string | null;
    created_at: string;
}

interface PerluReview {
    id: string;
    nomor_register: string;
    kode_barang: string;
    nama_barang: string | null;
}

interface Props {
    logs: SyncLog[];
    perluReview: PerluReview[];
    sekolahList: { id: string; nama_sekolah: string }[];
    filter: { sekolah_id: string | null };
    canSinkronisasi: boolean;
}

const BADGE: Record<string, string> = {
    sukses: 'bg-emerald-50 text-emerald-700 border-emerald-100',
    berjalan: 'bg-blue-50 text-blue-700 border-blue-100',
    gagal: 'bg-rose-50 text-rose-700 border-rose-100',
};

export default function Index({ logs, perluReview, sekolahList, filter, canSinkronisasi }: Props) {
    const form = useForm({
        sekolah_id: filter.sekolah_id ?? '',
        bulan: String(new Date().getMonth() + 1),
        tahun: String(new Date().getFullYear()),
    });

    const jalankan = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/pencatatan-bm/sinkronisasi', { preserveScroll: true });
    };

    return (
        <AppLayout>
            <Head title="Sinkronisasi Inventaris" />

            <div className="space-y-5">
                <header>
                    <h1 className="text-xl font-bold text-slate-800">Sinkronisasi Inventaris</h1>
                    <p className="text-sm text-slate-500">
                        Hanya periode berstatus <strong>disetujui</strong> yang menghasilkan unit. Sinkronisasi aman diulang.
                    </p>
                </header>

                <form onSubmit={jalankan} className="flex flex-wrap items-end gap-2 rounded-2xl border border-slate-200 bg-white p-4">
                    <div className="w-full">
                        <WajibNote />
                    </div>
                    {sekolahList.length > 0 && (
                        <FieldLabel label="Sekolah" required className="text-xs font-semibold text-slate-600">
                            <select
                                value={form.data.sekolah_id}
                                onChange={(e) => form.setData('sekolah_id', e.target.value)}
                                className="mt-1 block rounded-xl border border-slate-200 px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                            >
                                <option value="">Pilih sekolah</option>
                                {sekolahList.map((sekolah) => (
                                    <option key={sekolah.id} value={sekolah.id}>
                                        {sekolah.nama_sekolah}
                                    </option>
                                ))}
                            </select>
                            {form.errors.sekolah_id && <p className="mt-1 text-xs text-rose-600">{form.errors.sekolah_id}</p>}
                        </FieldLabel>
                    )}
                    <FieldLabel label="Bulan" required className="text-xs font-semibold text-slate-600">
                        <input
                            type="number"
                            min={1}
                            max={12}
                            value={form.data.bulan}
                            onChange={(e) => form.setData('bulan', e.target.value)}
                            placeholder="1–12"
                            className="mt-1 block w-24 rounded-xl border border-slate-200 px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                        />
                    </FieldLabel>
                    <FieldLabel label="Tahun" required className="text-xs font-semibold text-slate-600">
                        <input
                            type="number"
                            min={2026}
                            value={form.data.tahun}
                            onChange={(e) => form.setData('tahun', e.target.value)}
                            placeholder="Contoh: 2026"
                            className="mt-1 block w-28 rounded-xl border border-slate-200 px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                        />
                    </FieldLabel>
                    <button
                        type="submit"
                        disabled={form.processing || !canSinkronisasi}
                        title={canSinkronisasi ? undefined : 'Butuh izin sinkronisasi inventaris'}
                        className="inline-flex items-center gap-1.5 rounded-xl bg-blue-600 px-4 min-h-10 py-2 text-xs font-bold text-white hover:bg-blue-700 disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                    >
                        <RefreshCw className="w-4 h-4" /> Jalankan
                    </button>
                </form>

                {perluReview.length > 0 && (
                    <section className="rounded-2xl border border-amber-200 bg-amber-50/60 p-4">
                        <h2 className="font-bold text-amber-800">Perlu Tinjau Manual</h2>
                        <p className="mt-1 text-xs text-amber-700">
                            Unit di bawah ini sudah pernah dimutasi padahal volume realisasi sumbernya sudah turun, jadi tidak
                            dipensiunkan otomatis.
                        </p>
                        <ul className="mt-2 space-y-1 text-xs text-amber-900">
                            {perluReview.map((unit) => (
                                <li key={unit.id}>
                                    <a href={`/pencatatan-bm/inventaris/${unit.id}`} className="font-semibold underline">
                                        {unit.nomor_register} · {unit.nama_barang ?? unit.kode_barang}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                    {logs.length === 0 ? (
                        <EmptyState title="Belum ada log sinkronisasi" description="Log muncul setelah sinkronisasi pertama dijalankan." />
                    ) : (
                        <>
                        <ul className="divide-y divide-slate-100 md:hidden">
                            {logs.map((log) => (
                                <li key={log.id} className="space-y-2 p-4">
                                    <div className="flex items-start justify-between gap-2">
                                        <span className={`rounded-full border px-2 py-0.5 text-xs font-bold ${BADGE[log.status] ?? ''}`}>
                                            {log.status}
                                        </span>
                                        <span className="text-right text-xs text-slate-500">{formatTanggalWaktu(log.created_at)}</span>
                                    </div>
                                    <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                        <dt className="text-slate-500">Dibuat</dt>
                                        <dd className="text-right text-slate-700">{log.dibuat}</dd>
                                        <dt className="text-slate-500">Tetap</dt>
                                        <dd className="text-right text-slate-700">{log.tetap}</dd>
                                        <dt className="text-slate-500">Surplus</dt>
                                        <dd className="text-right text-slate-700">{log.surplus}</dd>
                                        <dt className="text-slate-500">Perlu review</dt>
                                        <dd className="text-right text-slate-700">{log.perlu_review}</dd>
                                    </dl>
                                    {log.error && <p className="text-xs text-rose-600">{log.error}</p>}
                                </li>
                            ))}
                        </ul>

                        <div className="hidden md:block overflow-x-auto">
                            <table className="w-full min-w-[880px] text-sm">
                                <thead>
                                    <tr className="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-500">
                                        <th className="px-4 py-3">Waktu</th>
                                        <th className="px-4 py-3">Status</th>
                                        <th className="px-4 py-3 text-right">Dibuat</th>
                                        <th className="px-4 py-3 text-right">Tetap</th>
                                        <th className="px-4 py-3 text-right">Surplus</th>
                                        <th className="px-4 py-3 text-right">Review</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {logs.map((log) => (
                                        <tr key={log.id} className="border-b border-slate-50 last:border-0">
                                            <td className="whitespace-nowrap px-4 py-3 text-slate-600">{formatTanggalWaktu(log.created_at)}</td>
                                            <td className="px-4 py-3">
                                                <span className={`rounded-full border px-2 py-0.5 text-xs font-bold ${BADGE[log.status] ?? ''}`}>
                                                    {log.status}
                                                </span>
                                                {log.error && <p className="mt-1 text-xs text-rose-600">{log.error}</p>}
                                            </td>
                                            <td className="px-4 py-3 text-right text-slate-600">{log.dibuat}</td>
                                            <td className="px-4 py-3 text-right text-slate-600">{log.tetap}</td>
                                            <td className="px-4 py-3 text-right text-slate-600">{log.surplus}</td>
                                            <td className="px-4 py-3 text-right text-slate-600">{log.perlu_review}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        </>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
