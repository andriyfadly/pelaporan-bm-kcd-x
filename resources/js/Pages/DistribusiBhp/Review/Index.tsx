import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@/Components/EmptyState';
import Modal from '@/Components/Modal';
import Pagination from '@/Components/Pagination';
import ConfirmDialog from '@/Components/ConfirmDialog';
import { useState } from 'react';
import { formatTanggalTabel } from '@/Utils/format';

interface Detail {
    id: string;
    jumlah_diminta: number;
    jumlah_direservasi: number;
    keperluan?: string | null;
    barang?: { nama_barang: string; satuan: string | null } | null;
}

interface PengajuanItem {
    id: string;
    tanggal: string | null;
    sumber_dana: string;
    pemohon?: { name: string | null } | null;
    details: Detail[];
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

interface Props {
    items: Paginated<PengajuanItem>;
    sumberDana: string;
    pejabatWarning: string | null;
    dokumenOtomatis: Record<string, string>;
}

export default function Index({ items, sumberDana, pejabatWarning, dokumenOtomatis }: Props) {
    const [active, setActive] = useState<PengajuanItem | null>(null);
    const [decision, setDecision] = useState<'approve' | 'reject' | null>(null);
    const [submissionError, setSubmissionError] = useState<string | null>(null);
    const [disetujui, setDisetujui] = useState<string | null>(null);
    const form = useForm({ jumlah_disetujui: {} as Record<string, number>, review_notes: '', rejection_reason: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const rincian = active?.details ?? [];
    const jumlahTidakValid = rincian.some((item) => {
        const qty = form.data.jumlah_disetujui[item.id];
        return !Number.isInteger(qty) || qty < 0 || qty > item.jumlah_diminta;
    });
    const jumlahDiterima = rincian.filter((item) => (form.data.jumlah_disetujui[item.id] ?? 0) > 0).length;
    const jumlahDikoreksi = rincian.filter((item) => form.data.jumlah_disetujui[item.id] !== item.jumlah_diminta).length;

    // Halaman ini hidup di bawah prefix sumber dana: route flat jatuh ke
    // BOS sehingga antrean BOPD akan menyetujui pengajuan dana yang salah.
    const prefix = `/distribusi-bhp/${sumberDana.toLowerCase()}`;

    const open = (item: PengajuanItem) => {
        setActive(item);
        setDecision(null);
        setSubmissionError(null);
        form.clearErrors();
        form.setData({
            jumlah_disetujui: Object.fromEntries(item.details.map((d) => [d.id, d.jumlah_direservasi || d.jumlah_diminta])),
            review_notes: '',
            rejection_reason: '',
        });
    };

    const sendDecision = () => {
        if (!active || !decision || form.processing) return;
        setSubmissionError(null);
        form.transform((data) => decision === 'approve'
            ? { jumlah_disetujui: data.jumlah_disetujui, review_notes: data.review_notes }
            : { rejection_reason: data.review_notes });
        form.post(`${prefix}/review-pengajuan/${active.id}/${decision}`, {
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = page.props.flash;
                if (flash && typeof flash === 'object' && 'success' in flash && flash.success) {
                    if (decision === 'approve') setDisetujui(active.id);
                    setActive(null);
                } else setSubmissionError(flash && typeof flash === 'object' && 'error' in flash && typeof flash.error === 'string'
                    ? flash.error : 'Keputusan belum tersimpan. Periksa data dan coba lagi.');
                setDecision(null);
            },
            onError: () => setDecision(null),
        });
    };

    return (
        <AppLayout title="Review Pengajuan BHP">
            <Head title="Review Pengajuan BHP" />

            <div className="space-y-6">
                <div>
                    <h1 className="text-lg font-bold text-slate-900">Review Pengajuan BHP ({sumberDana})</h1>
                    <p className="text-sm text-slate-500">Periksa jumlah barang, lalu setujui atau tolak pengajuan. Keputusan memperbarui stok.</p>
                </div>

                {pejabatWarning && (
                    <div className="bg-amber-50 border border-amber-200 text-amber-800 rounded-2xl px-4 py-3 text-sm">
                        {pejabatWarning}. Approval akan ditolak sampai data pejabat dilengkapi di menu <strong>Master Data / Penugasan Pegawai</strong>.
                    </div>
                )}
                {disetujui && <div role="status" className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                    <p>Pengajuan disetujui. {Object.keys(dokumenOtomatis).length} dokumen transaksi siap dibuka.</p>
                    <Link href={`${prefix}/pengajuan/${disetujui}/dokumen`} className="inline-flex min-h-11 items-center rounded-xl border border-emerald-300 px-4 font-semibold hover:bg-emerald-100">Lihat Dokumen</Link>
                </div>}

                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    {items.data.length === 0 ? (
                        <EmptyState
                            title="Tidak Ada Antrean Review"
                            description={`Belum ada pengajuan ${sumberDana} yang menunggu keputusan.`}
                        />
                    ) : (
                        <>
                            {/* Mobile: review butuh membaca barang + mengisi jumlah,
                                jadi tabel 5 kolom tidak berguna — pakai kartu. */}
                            <ul className="md:hidden divide-y divide-slate-100">
                                {items.data.map((item) => (
                                    <li key={item.id} className="p-4 space-y-2">
                                        <div className="flex items-start justify-between gap-3">
                                            <div>
                                                <div className="font-semibold text-slate-800">
                                                    {item.pemohon?.name ?? '-'}
                                                </div>
                                                <div className="text-xs text-slate-500">
                                                    {formatTanggalTabel(item.tanggal)} · {item.sumber_dana} ·{' '}
                                                    {item.details.length} item
                                                </div>
                                            </div>
                                            <button
                                                onClick={() => open(item)}
                                                className="shrink-0 min-h-10 px-4 bg-blue-600 text-white rounded-xl text-sm font-bold"
                                            >
                                                Review
                                            </button>
                                        </div>
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-slate-50 text-slate-500 uppercase text-xs">
                                        <tr>
                                            <th className="text-left py-3 px-4">Tanggal</th>
                                            <th className="text-left py-3 px-4">Pemohon</th>
                                            <th className="text-left py-3 px-4">Sumber Dana</th>
                                            <th className="text-left py-3 px-4">Item</th>
                                            <th className="text-right py-3 px-4">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {items.data.map((item) => (
                                            <tr key={item.id}>
                                                <td className="py-3 px-4 whitespace-nowrap">{formatTanggalTabel(item.tanggal)}</td>
                                                <td className="py-3 px-4">{item.pemohon?.name ?? '-'}</td>
                                                <td className="py-3 px-4">{item.sumber_dana}</td>
                                                <td className="py-3 px-4">{item.details.length}</td>
                                                <td className="py-3 px-4 text-right">
                                                    <button
                                                        onClick={() => open(item)}
                                                        className="min-h-10 px-4 bg-blue-600 text-white rounded-xl text-sm font-bold"
                                                    >
                                                        Review
                                                    </button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                    <div className="border-t border-slate-100 px-4">
                        <Pagination links={items.links} total={items.total} />
                    </div>
                </div>
            </div>

            <Modal
                isOpen={active !== null && decision === null}
                onClose={() => { if (!form.processing) setActive(null); }}
                title="Review Pengajuan Barang"
                fullScreen
            >
                {active && (
                    <div className="flex h-full min-h-0 flex-col gap-4">
                        <div className="shrink-0 space-y-2">
                            <p className="text-sm font-semibold text-slate-700">{active.pemohon?.name ?? 'Pemohon'} · {formatTanggalTabel(active.tanggal)} · {sumberDana}</p>
                            <p className="text-xs text-slate-500">Periksa tiap barang. Isi 0 untuk tidak menyetujui satu barang; jumlah tidak boleh melebihi permintaan.</p>
                            <p role="status" className="text-sm text-slate-700">{jumlahDiterima} dari {rincian.length} barang disetujui · {jumlahDikoreksi} jumlah dikoreksi</p>
                        </div>
                        {submissionError && <p role="alert" className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">{submissionError}</p>}
                        {errors.jumlah_disetujui && <p role="alert" className="text-sm text-rose-700">{errors.jumlah_disetujui}</p>}
                        <div className="min-h-0 flex-1 space-y-4 overflow-y-auto pr-1">
                        {active.details.map((d) => (
                            <div
                                key={d.id}
                                className="flex flex-col gap-3 border border-slate-200 rounded-xl p-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4"
                            >
                                <div className="min-w-0">
                                    <div className="font-semibold text-slate-800">{d.barang?.nama_barang}</div>
                                    <div className="text-sm text-slate-600">Diminta: <strong>{d.jumlah_diminta} {d.barang?.satuan}</strong> · Direservasi: {d.jumlah_direservasi} {d.barang?.satuan}</div>
                                    {d.keperluan && <p className="mt-1 break-words text-sm text-slate-600">Keperluan: {d.keperluan}</p>}
                                </div>
                                <div className="space-y-2 sm:shrink-0">
                                    <label htmlFor={`qty-${d.id}`} className="block text-xs font-semibold text-slate-500 mb-1 sm:text-right">
                                        Disetujui
                                    </label>
                                    <input
                                        id={`qty-${d.id}`}
                                        type="number"
                                        min={0}
                                        max={d.jumlah_diminta}
                                        aria-label={`Jumlah disetujui ${d.barang?.nama_barang ?? 'barang'}`}
                                        placeholder={`0–${d.jumlah_diminta}`}
                                        disabled={form.processing}
                                        value={form.data.jumlah_disetujui[d.id] ?? 0}
                                        onChange={(e) => form.setData('jumlah_disetujui', { ...form.data.jumlah_disetujui, [d.id]: Number(e.target.value) })}
                                        className={`w-full px-3 py-2 border rounded-xl text-sm sm:w-36 ${!Number.isInteger(form.data.jumlah_disetujui[d.id]) || form.data.jumlah_disetujui[d.id] < 0 || form.data.jumlah_disetujui[d.id] > d.jumlah_diminta ? 'border-rose-400' : 'border-slate-300'}`}
                                    />
                                    {errors[`jumlah_disetujui.${d.id}`] && <p role="alert" className="mt-1 text-xs text-rose-700">{errors[`jumlah_disetujui.${d.id}`]}</p>}
                                    <div className="flex flex-wrap gap-2">
                                        <button type="button" onClick={() => form.setData('jumlah_disetujui', { ...form.data.jumlah_disetujui, [d.id]: d.jumlah_diminta })} className="min-h-11 rounded-lg border border-slate-300 px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50">Sesuai Permintaan</button>
                                        <button type="button" onClick={() => form.setData('jumlah_disetujui', { ...form.data.jumlah_disetujui, [d.id]: 0 })} className="min-h-11 rounded-lg border border-rose-200 px-3 text-xs font-semibold text-rose-700 hover:bg-rose-50">Tidak Disetujui</button>
                                    </div>
                                    <p className="text-xs text-slate-600">{form.data.jumlah_disetujui[d.id] === 0 ? 'Barang ini tidak disetujui.' : form.data.jumlah_disetujui[d.id] === d.jumlah_diminta ? 'Disetujui sesuai permintaan.' : `Disetujui sebagian: ${form.data.jumlah_disetujui[d.id]} ${d.barang?.satuan ?? ''}.`}</p>
                                </div>
                            </div>
                        ))}

                        <div>
                            <label htmlFor="alasan-review" className="block text-xs font-bold text-slate-600 mb-1">
                                Catatan persetujuan / alasan penolakan
                            </label>
                            <textarea
                                id="alasan-review"
                                placeholder="Jelaskan koreksi jumlah atau alasan penolakan"
                                disabled={form.processing}
                                value={form.data.review_notes}
                                onChange={(e) => form.setData('review_notes', e.target.value)}
                                className="w-full px-3 py-2 border border-slate-300 rounded-lg text-sm"
                                rows={3}
                            />
                            <p className="mt-1 text-xs text-slate-500">Opsional saat menyetujui, wajib saat menolak.</p>
                            {(errors.rejection_reason || errors.review_notes) && <p role="alert" className="mt-1 text-xs text-rose-700">{errors.rejection_reason || errors.review_notes}</p>}
                        </div>

                        </div>
                        {jumlahTidakValid && <p role="alert" className="shrink-0 text-sm text-rose-700">Perbaiki jumlah: bilangan bulat antara 0 dan jumlah diminta.</p>}
                        <div className="flex shrink-0 flex-wrap justify-end gap-2 border-t border-slate-200 pt-3">
                            <button
                                onClick={() => setActive(null)}
                                disabled={form.processing}
                                className="min-h-11 px-4 border border-slate-300 rounded-xl text-sm font-semibold disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                onClick={() => setDecision('reject')}
                                disabled={form.processing || !form.data.review_notes.trim()}
                                className="min-h-11 px-4 border border-rose-300 text-rose-700 rounded-xl text-sm font-semibold hover:bg-rose-50 disabled:opacity-50"
                            >
                                Tolak Pengajuan
                            </button>
                            <button
                                onClick={() => setDecision('approve')}
                                disabled={form.processing || jumlahTidakValid || Boolean(pejabatWarning)}
                                className="min-h-11 px-4 bg-blue-600 text-white rounded-xl text-sm font-semibold hover:bg-blue-700 disabled:opacity-50"
                            >
                                {form.processing ? 'Menyimpan keputusan…' : 'Setujui Pengajuan'}
                            </button>
                        </div>
                    </div>
                )}
            </Modal>
            <ConfirmDialog
                isOpen={active !== null && decision !== null}
                onClose={() => { if (!form.processing) setDecision(null); }}
                onConfirm={sendDecision}
                title={decision === 'reject' ? 'Tolak Pengajuan?' : 'Setujui Pengajuan?'}
                message={decision === 'reject'
                    ? 'Pengajuan akan ditolak dan reservasi stok dilepas. Alasan penolakan dikirim kepada pemohon.'
                    : `${jumlahDiterima} barang disetujui, ${rincian.length - jumlahDiterima} barang tidak disetujui. Stok diperbarui dan ${Object.keys(dokumenOtomatis).length} dokumen transaksi dibuat dalam satu transaksi; keputusan tidak dapat diubah.`}
                confirmText={decision === 'reject' ? 'Ya, Tolak' : 'Ya, Setujui'}
                isDestructive={decision === 'reject'}
                closeOnConfirm={false}
                processing={form.processing}
                processingText={decision === 'reject' ? 'Menyimpan penolakan dan melepas reservasi stok…' : `Menyetujui pengajuan dan membuat ${Object.keys(dokumenOtomatis).length} dokumen transaksi…`}
                details={<div className="mt-4 space-y-3">
                    {decision === 'approve' && <>
                        <ul className="max-h-48 space-y-2 overflow-y-auto text-sm">
                            {rincian.map((item) => <li key={item.id} className="flex flex-wrap justify-between gap-2 border-b border-slate-100 pb-2"><span className="min-w-0 break-words">{item.barang?.nama_barang}</span><strong>{item.jumlah_diminta} → {form.data.jumlah_disetujui[item.id]} {item.barang?.satuan}</strong></li>)}
                        </ul>
                        <p className="text-xs text-slate-600">Dokumen otomatis: {Object.values(dokumenOtomatis).join(', ')}. Stok Opname dibuat terpisah sesuai periode.</p>
                    </>}
                    {form.data.review_notes && <p className="break-words text-sm text-slate-700">{decision === 'reject' ? 'Alasan' : 'Catatan'}: {form.data.review_notes}</p>}
                </div>}
            />
        </AppLayout>
    );
}
