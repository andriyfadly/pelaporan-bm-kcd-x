import { Head, Link, router, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@/Components/EmptyState';
import { FileDown } from 'lucide-react';
import axios from 'axios';
import { formatTanggalTabel } from '@/Utils/format';

interface DokumenItem {
    id: string;
    jenis: string;
    nomor: string;
    tanggal_titimangsa: string | null;
}

interface Detail {
    id: string;
    jumlah_diminta: number;
    jumlah_disetujui: number | null;
    barang?: { nama_barang: string; satuan: string | null } | null;
}

interface Pengajuan {
    id: string;
    sumber_dana: string;
    status: string;
    tanggal: string | null;
    details: Detail[];
    dokumen: DokumenItem[];
}

const labelJenis: Record<string, string> = {
    nota_permintaan: 'Nota Permintaan Barang',
    surat_permintaan: 'Surat Permintaan Barang',
    surat_penyaluran: 'Surat Perintah Penyaluran Barang',
    bast: 'Berita Acara Serah Terima',
    bap: 'Berita Acara Pemeriksaan',
    stok_opname: 'Berita Acara Stok Opname',
    buku_pengeluaran: 'Buku Pengeluaran Barang',
    buku_penyaluran: 'Buku Penyaluran Barang',
};

export default function Show({ pengajuan }: { pengajuan: Pengajuan }) {
    // Tanggal titimangsa dokumen tambahan. Kosong = tanggal pengajuan. Tanggal
    // lampau berarti snapshot isi mengikuti periode tanggal itu.
    const [tanggal, setTanggal] = useState('');
    const [membuat, setMembuat] = useState<string | null>(null);
    const [mengunduh, setMengunduh] = useState<boolean>(false);
    const [downloadError, setDownloadError] = useState<string | null>(null);
    const [downloadReady, setDownloadReady] = useState<boolean>(false);
    const downloadLock = useRef<boolean>(false);
    const { auth, errors, flash } = usePage<{ auth: { user: { permissions: string[] } }; flash: { error?: string } }>().props;
    const canCetak = auth.user.permissions.includes('cetak-dokumen-bhp');
    const canBuat = canCetak && pengajuan.status === 'approved';

    // Selalu lewat prefix sumber dana pengajuan: route tanpa prefix jatuh ke
    // sumber dana aktif request, bukan sumber dana dokumen ini.
    const prefix = `/distribusi-bhp/${pengajuan.sumber_dana.toLowerCase()}`;

    const buat = (jenis: string) => {
        if (membuat || !canBuat || pengajuan.dokumen.some((doc) => doc.jenis === jenis)) return;
        setMembuat(jenis);
        router.post(
            `${prefix}/pengajuan/${pengajuan.id}/dokumen/tambahan`,
            { jenis, tanggal: tanggal || null },
            { preserveState: true, preserveScroll: true, onFinish: () => setMembuat(null) },
        );
    };

    const unduhBatch = async (): Promise<void> => {
        if (!canCetak || downloadLock.current || pengajuan.dokumen.length === 0) return;
        downloadLock.current = true;
        setMengunduh(true);
        setDownloadError(null);
        setDownloadReady(false);
        try {
            const response = await axios.post<Blob>(`${prefix}/pengajuan/${pengajuan.id}/dokumen/batch`, {}, { responseType: 'blob', headers: { Accept: 'application/zip, application/json' } });
            if (!String(response.headers['content-type']).includes('application/zip') || response.data.size === 0) {
                throw new Error('invalid-download');
            }
            const url = URL.createObjectURL(response.data);
            const link = document.createElement('a');
            link.href = url;
            link.download = `batch_dokumen_bhp_${pengajuan.sumber_dana}.zip`;
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
            setDownloadReady(true);
        } catch (error: unknown) {
            const status = axios.isAxiosError(error) ? error.response?.status : null;
            setDownloadError(status === 403 ? 'Anda tidak memiliki izin mengunduh dokumen ini.' : status === 419 ? 'Sesi kedaluwarsa. Muat ulang halaman lalu coba kembali.' : 'ZIP gagal disiapkan. Periksa koneksi lalu coba kembali; dokumen tetap tersimpan.');
        } finally {
            downloadLock.current = false;
            setMengunduh(false);
        }
    };

    return (
        <AppLayout title="Dokumen BHP">
            <Head title="Dokumen Distribusi BHP" />

            <div className="space-y-6">
                <div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h1 className="text-lg font-bold text-slate-900">Dokumen Distribusi BHP</h1>
                            <p className="text-sm text-slate-500">
                                Sumber Dana {pengajuan.sumber_dana} · {pengajuan.status === 'approved' ? 'Disetujui' : pengajuan.status === 'submitted' ? 'Menunggu Review' : pengajuan.status === 'rejected' ? 'Ditolak' : 'Draft'} · Tanggal {formatTanggalTabel(pengajuan.tanggal)}
                            </p>
                        </div>
                        <Link
                            href={`${prefix}/pengajuan`}
                            className="inline-flex min-h-10 shrink-0 items-center text-sm font-semibold text-blue-600 hover:text-blue-700"
                        >
                            ← Kembali
                        </Link>
                    </div>
                    <p className="mt-4 text-sm font-semibold text-slate-800">{pengajuan.dokumen.length} dokumen siap {canCetak ? 'diunduh' : 'dilihat'}</p>
                    {canCetak && pengajuan.dokumen.length > 0 && <button type="button" onClick={() => void unduhBatch()} disabled={mengunduh} className="mt-3 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto"><FileDown className="size-4" />{mengunduh ? 'Menyiapkan ZIP…' : 'Unduh Semua PDF (ZIP)'}</button>}
                    {mengunduh && <div role="status" className="mt-3 space-y-2 text-sm text-blue-800"><p>Menunggu server menyiapkan arsip PDF. Jangan tutup halaman.</p><progress aria-label="Menyiapkan unduhan ZIP" className="h-2 w-full" /></div>}
                    {downloadError && <p role="alert" className="mt-3 text-sm text-rose-700">{downloadError}</p>}
                    {downloadReady && <p role="status" className="mt-3 text-sm text-emerald-800">ZIP diterima dan diteruskan ke unduhan browser.</p>}
                    {!canBuat && <p className="mt-4 text-sm text-slate-500">{canCetak ? 'Dokumen tersedia setelah pengajuan disetujui.' : 'Akses Anda hanya untuk melihat dokumen; unduhan memerlukan izin cetak.'}</p>}
                </div>

                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div className="px-4 py-4 border-b border-slate-200 font-bold text-sm text-slate-700 sm:px-6">Dokumen</div>
                    {pengajuan.dokumen.length === 0 ? (
                        <EmptyState
                            title="Belum Ada Dokumen"
                            description={canBuat ? 'Lengkapi dokumen transaksi lama pada bagian di bawah.' : pengajuan.status === 'approved' ? 'Dokumen belum dibuat untuk pengajuan ini.' : 'Dokumen akan tersedia setelah pengajuan disetujui.'}
                        />
                    ) : (
                        <>
                            <ul className="md:hidden divide-y divide-slate-100">
                                {pengajuan.dokumen.map((doc) => (
                                    <li key={doc.id} className="p-4 space-y-2">
                                        <div>
                                            <div className="font-semibold text-slate-800">
                                                {labelJenis[doc.jenis] ?? doc.jenis}
                                            </div>
                                            <div className="font-mono text-xs text-slate-500">{doc.nomor}</div>
                                            <div className="text-xs text-slate-500">
                                                {formatTanggalTabel(doc.tanggal_titimangsa)}
                                            </div>
                                        </div>
                                        {canCetak && (
                                        <a
                                            href={`${prefix}/pengajuan/${pengajuan.id}/dokumen/${doc.id}/pdf`}
                                            aria-label={`Unduh PDF ${labelJenis[doc.jenis] ?? doc.jenis}, ${doc.nomor}`}
                                            className="inline-flex min-h-10 w-full items-center justify-center gap-1 rounded-xl text-sm font-semibold bg-blue-600 text-white"
                                        >
                                            <FileDown className="w-4 h-4" /> Unduh PDF
                                        </a>
                                        )}
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-slate-50 text-slate-500 uppercase text-xs">
                                        <tr>
                                            <th className="text-left py-3 px-4">Jenis</th>
                                            <th className="text-left py-3 px-4">Nomor</th>
                                            <th className="text-left py-3 px-4">Tanggal Titimangsa</th>
                                            <th className="text-center py-3 px-4">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {pengajuan.dokumen.map((doc) => (
                                            <tr key={doc.id}>
                                                <td className="py-3 px-4">{labelJenis[doc.jenis] ?? doc.jenis}</td>
                                                <td className="py-3 px-4 font-mono text-slate-700">{doc.nomor}</td>
                                                <td className="py-3 px-4">{formatTanggalTabel(doc.tanggal_titimangsa)}</td>
                                                <td className="py-3 px-4 text-center">
                                                    {canCetak && <a
                                                        href={`${prefix}/pengajuan/${pengajuan.id}/dokumen/${doc.id}/pdf`}
                                                        aria-label={`Unduh PDF ${labelJenis[doc.jenis] ?? doc.jenis}, ${doc.nomor}`}
                                                        className="inline-flex min-h-9 items-center gap-1 px-3 rounded-lg text-xs font-semibold bg-blue-600 text-white hover:bg-blue-700"
                                                    >
                                                        <FileDown className="w-3.5 h-3.5" /> Unduh PDF
                                                    </a>}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                </div>

                {canBuat && <section aria-label="Pembuatan dokumen tambahan" className="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 sm:p-6">
                    <Link href={`${prefix}/laporan/stok-opname`} className="inline-flex min-h-11 items-center text-sm font-semibold text-blue-700 hover:underline">Buka Stok Opname Periode</Link>
                    {['bast', 'bap', 'buku_pengeluaran', 'buku_penyaluran'].some((jenis) => !pengajuan.dokumen.some((doc) => doc.jenis === jenis)) && <div>
                        <label htmlFor="tanggal-dokumen" className="mb-1 block text-sm font-semibold text-slate-700">Tanggal Titimangsa</label>
                        <input id="tanggal-dokumen" type="date" value={tanggal} onChange={(e) => setTanggal(e.target.value)} disabled={membuat !== null} aria-invalid={Boolean(errors.tanggal)} aria-describedby="tanggal-dokumen-hint" className="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm sm:w-auto" />
                        <p id="tanggal-dokumen-hint" className="mt-1 text-xs text-slate-500">Untuk melengkapi dokumen transaksi lama. Kosong memakai tanggal pengajuan.</p>
                        {errors.tanggal && <p role="alert" className="mt-1 text-sm text-rose-700">{errors.tanggal}</p>}
                    </div>}
                    {['bast', 'bap', 'buku_pengeluaran', 'buku_penyaluran'].some((jenis) => !pengajuan.dokumen.some((doc) => doc.jenis === jenis)) && <div className="space-y-3 border-t border-slate-200 pt-4"><h3 className="text-sm font-bold text-slate-800">Lengkapi Dokumen Transaksi Lama</h3><p className="text-xs text-slate-500">Hanya dokumen yang belum tersedia ditampilkan. Dokumen lama tidak ditimpa.</p><div className="flex flex-wrap gap-2">{['bast', 'bap', 'buku_pengeluaran', 'buku_penyaluran'].filter((jenis) => !pengajuan.dokumen.some((doc) => doc.jenis === jenis)).map((jenis) => <button key={jenis} type="button" onClick={() => buat(jenis)} disabled={membuat !== null} className="min-h-11 rounded-xl border border-slate-300 px-3 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50">{membuat === jenis ? 'Membuat…' : `Buat ${labelJenis[jenis]}`}</button>)}</div></div>}
                    {errors.jenis && <p role="alert" className="text-sm text-rose-700">{errors.jenis}</p>}
                    {flash.error && <p role="alert" className="text-sm text-rose-700">{flash.error}</p>}
                </section>}

                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div className="px-4 py-4 border-b border-slate-200 font-bold text-sm text-slate-700 sm:px-6">Barang Pengajuan</div>
                    {pengajuan.details.length === 0 && <EmptyState title="Belum Ada Barang" description="Pengajuan ini tidak memiliki rincian barang." />}
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-slate-50 text-slate-500 uppercase text-xs">
                                <tr>
                                    <th className="text-left py-3 px-4">Barang / Satuan</th>
                                    <th className="text-right py-3 px-4">Diminta</th>
                                    <th className="text-right py-3 px-4">Disetujui</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {pengajuan.details.map((d) => (
                                    <tr key={d.id}>
                                        <td className="py-3 px-4 break-words">{d.barang?.nama_barang ?? '-'} <span className="text-xs text-slate-500">({d.barang?.satuan ?? '-'})</span></td>
                                        <td className="py-3 px-4 text-right">{d.jumlah_diminta}</td>
                                        <td className="py-3 px-4 text-right">{d.jumlah_disetujui ?? '-'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
