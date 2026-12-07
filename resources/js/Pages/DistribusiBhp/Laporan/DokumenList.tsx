import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@/Components/EmptyState';
import Pagination from '@/Components/Pagination';
import PeriodeFilter, { periodeQuery, type PeriodeValue } from '@/Components/PeriodeFilter';
import SekolahFilter from '@/Components/SekolahFilter';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import { formatTanggalTabel } from '@/Utils/format';

interface PengajuanRef {
    id: string;
    nomor: string | null;
    tanggal: string | null;
    sekolah_id: string;
}

interface DocItem {
    id: string;
    nomor: string | null;
    tanggal: string | null;
    pengajuan: PengajuanRef | null;
}

interface PaginatedDocs {
    data: DocItem[];
    links: Array<{ url: string | null; label: string; active: boolean }>;
    total: number;
}

export default function DokumenList({
    jenis,
    jenisLabel,
    sumberDana,
    items,
    periode,
    semuaPeriode,
    sekolahId,
    sekolahOptions,
}: {
    jenis: string;
    jenisLabel: string;
    sumberDana: string;
    items: PaginatedDocs;
    periode: PeriodeValue;
    semuaPeriode: boolean;
    sekolahId: string | null;
    sekolahOptions: { id: string; nama_sekolah: string; npsn: string | null }[];
}) {
    const { auth } = usePage<{ auth: { user: { permissions: string[] } } }>().props;
    const permissions: string[] = auth?.user?.permissions || [];
    // Halaman ini read-only dan boleh dibuka pemegang `lihat-distribusi-bhp`,
    // tetapi menautkan PDF tanpa izin cetak hanya menghasilkan 403.
    const canCetak = permissions.includes('cetak-dokumen-bhp');
    const prefix = `/distribusi-bhp/${sumberDana.toLowerCase()}`;
    const [memuat, setMemuat] = useState<boolean>(false);
    const [pesan, setPesan] = useState<string | null>(null);
    const form = useForm<{ tanggal: string }>({ tanggal: '' });
    const path = window.location.pathname;
    const sekolahQuery = sekolahId ? `?sekolah_id=${encodeURIComponent(sekolahId)}` : '';
    const isStokOpname = jenis === 'stok_opname';
    const pdfHref = (doc: DocItem): string => isStokOpname
        ? `${prefix}/laporan/stok-opname/${doc.id}/pdf`
        : `${prefix}/pengajuan/${doc.pengajuan?.id}/dokumen/${doc.id}/pdf`;

    const buatStokOpname = (event: React.FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        setPesan(null);
        form.post(`${prefix}/laporan/stok-opname${sekolahQuery}`, {
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = page.props.flash as { success?: string; error?: string } | undefined;
                setPesan(flash?.error ?? flash?.success ?? 'Periksa arsip dokumen.');
                if (flash?.success) form.reset();
            },
        });
    };

    return (
        <AppLayout title={`Laporan ${jenisLabel}`}>
            <Head title={`Laporan ${jenisLabel} | BHP`} />

            <div className="space-y-6">
                <div>
                    <h1 className="text-lg font-bold text-slate-900">
                        Laporan Distribusi BHP · {jenisLabel} ({sumberDana})
                    </h1>
                    <p className="text-sm text-slate-500">
                        Daftar dokumen {jenisLabel.toLowerCase()} yang sudah dibuat, terbaru lebih dulu.
                    </p>
                    <p className="mt-1 text-xs text-slate-500">{items.total.toLocaleString('id-ID')} dokumen · {semuaPeriode ? 'Seluruh periode' : periode.label}</p>
                </div>

                <section aria-label="Filter arsip dokumen" className="flex flex-wrap items-end gap-4 rounded-xl border border-slate-200 bg-white p-4">
                    <SekolahFilter options={sekolahOptions} value={sekolahId} />
                    <PeriodeFilter path={path} periode={periode} sumberDana={sumberDana} extra={sekolahId ? { sekolah_id: sekolahId } : {}} onLoadingChange={setMemuat} />
                    {semuaPeriode && <Link href={`${path}?${periodeQuery(periode)}${sekolahId ? `&sekolah_id=${encodeURIComponent(sekolahId)}` : ''}`} className="inline-flex min-h-10 items-center text-sm font-semibold text-blue-700 hover:underline">Tampilkan periode terpilih</Link>}
                    <Link href={`${path}${sekolahQuery}`} className="inline-flex min-h-10 items-center text-sm font-semibold text-blue-700 hover:underline">Semua periode</Link>
                </section>

                {isStokOpname && canCetak && (
                    <section className="space-y-3 rounded-xl border border-slate-200 bg-white p-4 sm:p-6">
                        <h2 className="text-base font-bold text-slate-800">Buat Stok Opname</h2>
                        <p className="text-sm text-slate-600">Satu dokumen per sekolah, sumber dana, dan bulan. Saldo dihitung sampai tanggal pemeriksaan.</p>
                        {sekolahId ? (
                            <form onSubmit={buatStokOpname} className="space-y-3">
                                <WajibNote />
                                <div className="flex flex-col items-start gap-3 sm:flex-row sm:items-end">
                                    <div className="w-full sm:w-auto">
                                        <FieldLabel htmlFor="tanggal-opname" label="Tanggal pemeriksaan" required>{null}</FieldLabel>
                                        <input id="tanggal-opname" type="date" required value={form.data.tanggal} onChange={(e) => form.setData('tanggal', e.target.value)} disabled={form.processing} aria-invalid={Boolean(form.errors.tanggal)} aria-describedby="opname-hint" className="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm" />
                                    </div>
                                    <button type="submit" disabled={form.processing || memuat} className="min-h-11 w-full rounded-xl bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto">{form.processing ? 'Membuat…' : 'Buat Stok Opname'}</button>
                                </div>
                                <p id="opname-hint" className="text-xs text-slate-500">Pilih hari kerja. Dokumen yang sudah ada pada bulan itu tetap dipertahankan. Gunakan filter periode sesuai tanggal dokumen untuk melihat hasilnya.</p>
                                {form.errors.tanggal && <p role="alert" className="text-sm text-rose-700">{form.errors.tanggal}</p>}
                                {pesan && <p role="status" className="text-sm text-slate-700">{pesan}</p>}
                            </form>
                        ) : <p className="text-sm text-amber-800">Pilih sekolah terlebih dahulu untuk membuat Stok Opname.</p>}
                    </section>
                )}

                <div aria-busy={memuat} className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    {items.data.length === 0 ? (
                        <EmptyState
                            title={`Belum Ada Dokumen ${jenisLabel}`}
                            description={`Belum ada dokumen ${jenisLabel.toLowerCase()} ${sumberDana}${semuaPeriode ? '' : ` pada ${periode.label}`}.`}
                        />
                    ) : (
                        <>
                            <ul className="md:hidden divide-y divide-slate-100">
                                {items.data.map((doc) => (
                                    <li key={doc.id} className="p-4 space-y-1">
                                        <div className="font-semibold text-slate-800 break-words">{doc.nomor ?? '-'}</div>
                                        <div className="text-xs text-slate-500">{formatTanggalTabel(doc.tanggal)}</div>
                                        {doc.pengajuan ? (
                                            <>
                                                <Link href={`${prefix}/pengajuan/${doc.pengajuan.id}/dokumen`} className="inline-flex min-h-10 items-center break-all text-sm font-semibold text-blue-600 hover:underline">
                                                    Pengajuan: {doc.pengajuan.nomor ?? 'Lihat dokumen'} ({formatTanggalTabel(doc.pengajuan.tanggal)})
                                                </Link>
                                            </>
                                        ) : <p className="text-xs text-slate-500">{isStokOpname ? 'Dokumen periode sekolah' : 'Referensi pengajuan tidak tersedia.'}</p>}
                                        {canCetak && (doc.pengajuan || isStokOpname) && <a href={pdfHref(doc)} aria-label={`Unduh PDF ${jenisLabel} ${doc.nomor ?? ''}`} className="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-blue-600 px-3 text-sm font-semibold text-white hover:bg-blue-700">Unduh PDF</a>}
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full min-w-[640px] text-sm">
                                    <thead className="bg-slate-50 text-slate-500 uppercase text-xs">
                                        <tr>
                                            <th className="text-left py-3 px-4">Nomor Dokumen</th>
                                            <th className="text-left py-3 px-4">Tanggal</th>
                                            <th className="text-left py-3 px-4">Referensi Pengajuan</th>
                                            {canCetak && <th className="text-center py-3 px-4">Unduh</th>}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {items.data.map((doc) => (
                                            <tr key={doc.id}>
                                                <td className="py-3 px-4 font-semibold">{doc.nomor ?? '-'}</td>
                                                <td className="py-3 px-4 whitespace-nowrap">{formatTanggalTabel(doc.tanggal)}</td>
                                                <td className="py-3 px-4">
                                                    {doc.pengajuan ? (
                                                        <Link href={`${prefix}/pengajuan/${doc.pengajuan.id}/dokumen`} className="inline-flex min-h-10 items-center text-blue-600 hover:underline font-semibold">
                                                            {doc.pengajuan.nomor ?? 'Lihat dokumen'} ({formatTanggalTabel(doc.pengajuan.tanggal)})
                                                        </Link>
                                                    ) : <span className="text-slate-500">{isStokOpname ? 'Dokumen periode sekolah' : 'Referensi tidak tersedia'}</span>}
                                                </td>
                                                {canCetak && <td className="py-3 px-4 text-center">{(doc.pengajuan || isStokOpname) && <a href={pdfHref(doc)} aria-label={`Unduh PDF ${jenisLabel} ${doc.nomor ?? ''}`} className="inline-flex min-h-9 items-center whitespace-nowrap rounded-lg bg-blue-600 px-3 text-xs font-semibold text-white hover:bg-blue-700">Unduh PDF</a>}</td>}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                    {items.total > 0 && (
                        <div className="border-t border-slate-100 p-4">
                            <Pagination links={items.links} total={items.total} />
                        </div>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
