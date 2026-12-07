import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import Modal from '@/Components/Modal';
import Pagination from '@/Components/Pagination';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import { useEffect, useMemo, useState } from 'react';
import { formatTanggalTabel, tanggalHariIni } from '@/Utils/format';

interface Detail {
    id: string;
    barang_id: string | null;
    jumlah_diminta: number;
    jumlah_disetujui: number | null;
    keperluan: string | null;
    barang?: { id: string; nama_barang: string; satuan: string | null } | null;
}

interface PengajuanItem {
    id: string;
    tanggal: string | null;
    sumber_dana: string;
    status: string;
    rejection_reason?: string | null;
    details: Detail[];
}

interface Barang {
    id: string;
    kode_barang: string | null;
    nama_barang: string;
    satuan: string | null;
    tersedia: number;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

const statusStyle: Record<string, string> = {
    submitted: 'bg-amber-50 text-amber-700',
    approved: 'bg-emerald-50 text-emerald-700',
    rejected: 'bg-rose-50 text-rose-700',
};

const statusLabel: Record<string, string> = {
    submitted: 'Menunggu Review',
    approved: 'Disetujui',
    rejected: 'Ditolak',
};

type Row = { barang_id: string; jumlah_diminta: number; keperluan: string };

/** Isian yang belum diajukan: disimpan di perangkat, bukan di database. */
const pulihkanDraf = (kunci: string, idBarang: string[]): { tanggal: string; rows: Row[] } => {
    const kosong = { tanggal: tanggalHariIni(), rows: [] as Row[] };
    try {
        const tersimpan: unknown = JSON.parse(localStorage.getItem(kunci) ?? 'null');
        if (!tersimpan || typeof tersimpan !== 'object' || !('rows' in tersimpan) || !Array.isArray(tersimpan.rows)) return kosong;
        const rows = tersimpan.rows.filter((row: unknown): row is Row => {
            if (!row || typeof row !== 'object') return false;
            return 'barang_id' in row && typeof row.barang_id === 'string'
                && 'jumlah_diminta' in row && typeof row.jumlah_diminta === 'number'
                && 'keperluan' in row && typeof row.keperluan === 'string'
                && (!row.barang_id || idBarang.includes(row.barang_id));
        });
        const tanggal = 'tanggal' in tersimpan && typeof tersimpan.tanggal === 'string' && tersimpan.tanggal ? tersimpan.tanggal : kosong.tanggal;
        return { tanggal, rows };
    } catch {
        // draf rusak, mulai dari isian kosong
    }
    return kosong;
};

export default function Index({
    items,
    sumberDana,
    barang,
}: {
    items: Paginated<PengajuanItem>;
    sumberDana: string;
    barang: Barang[];
}) {
    // Halaman dokumen hidup di bawah prefix sumber dana: route tanpa prefix
    // memakai sumber dana aktif request, bukan sumber dana pengajuannya.
    const prefix = `/distribusi-bhp/${sumberDana.toLowerCase()}`;
    const draftKey = `distribusi_bhp_pengajuan_${sumberDana}`;

    const [detail, setDetail] = useState<PengajuanItem | null>(null);
    const [akanAjukan, setAkanAjukan] = useState(false);
    const [submissionError, setSubmissionError] = useState<string | null>(null);
    const [storageError, setStorageError] = useState(false);
    const [drafAwal] = useState(() => pulihkanDraf(draftKey, barang.map((b) => b.id)));
    const [rows, setRows] = useState<Row[]>(drafAwal.rows);
    const [pemilihTerbuka, setPemilihTerbuka] = useState(false);
    const [pilihanBarang, setPilihanBarang] = useState<string[]>([]);
    const [pencarianBarang, setPencarianBarang] = useState('');
    const [tampilanPemilih, setTampilanPemilih] = useState<'katalog' | 'terpilih'>('katalog');
    const barangById = useMemo(() => new Map(barang.map((item) => [item.id, item])), [barang]);
    const sudahDitambahkan = useMemo(() => new Set(rows.map((row) => row.barang_id)), [rows]);
    const barangTerpilih = useMemo(() => new Set(pilihanBarang), [pilihanBarang]);
    const katalog = useMemo(() => {
        const query = pencarianBarang.trim().toLocaleLowerCase('id-ID');
        return query ? barang.filter((item) => `${item.nama_barang} ${item.kode_barang ?? ''}`.toLocaleLowerCase('id-ID').includes(query)) : barang;
    }, [barang, pencarianBarang]);

    const form = useForm({
        sumber_dana: sumberDana,
        tanggal: drafAwal.tanggal,
        items: rows,
    });

    const errors = form.errors as Record<string, string | undefined>;
    // Isian disimpan per sumber dana supaya draf BOS tidak menimpa BOPD.
    useEffect(() => {
        const timer = setTimeout(() => {
            try {
                localStorage.setItem(draftKey, JSON.stringify({ tanggal: form.data.tanggal, rows }));
                setStorageError(false);
            } catch {
                setStorageError(true);
            }
        }, 400);
        return () => clearTimeout(timer);
    }, [draftKey, form.data.tanggal, rows]);


    const updateRow = (index: number, patch: Partial<Row>) =>
        setRows((prev) => prev.map((row, i) => (i === index ? { ...row, ...patch } : row)));

    const bukaPemilih = (): void => {
        setPilihanBarang([]);
        setPencarianBarang('');
        setTampilanPemilih('katalog');
        setPemilihTerbuka(true);
    };

    const tambahkanPilihan = (): void => {
        const baru = pilihanBarang.filter((id) => !sudahDitambahkan.has(id) && (barangById.get(id)?.tersedia ?? 0) > 0);
        if (!baru.length) return;
        setRows((prev) => {
            let next = 0;
            // Draf dari form lama dapat memiliki baris belum dipilih; pertahankan isian jumlah/keperluannya.
            const terisi = prev.map((row) => !row.barang_id && next < baru.length ? { ...row, barang_id: baru[next++] } : row);
            return [...terisi, ...baru.slice(next).map((id): Row => ({ barang_id: id, jumlah_diminta: 1, keperluan: '' }))];
        });
        form.clearErrors();
        setPemilihTerbuka(false);
    };

    const ajukan = (e: React.FormEvent) => {
        e.preventDefault();
        if (!rows.length || form.processing) return;
        setAkanAjukan(true);
    };

    const kirim = () => {
        setAkanAjukan(false);
        if (form.processing) return;
        setSubmissionError(null);
        form.transform((data) => ({ ...data, items: rows }));
        form.post(`${prefix}/pengajuan`, {
            // Inertia memanggil onSuccess juga saat server membalas dengan
            // flash error (stok kurang). Isian hanya boleh dibersihkan kalau
            // pengajuannya benar-benar tersimpan.
            onSuccess: (page) => {
                const flash = page.props.flash;
                if (!flash || typeof flash !== 'object' || !('success' in flash) || !flash.success) {
                    const message = flash && typeof flash === 'object' && 'error' in flash && typeof flash.error === 'string'
                        ? flash.error : 'Pengajuan belum tersimpan. Periksa isian dan coba lagi.';
                    setSubmissionError(message);
                    return;
                }
                try { localStorage.removeItem(draftKey); } catch { setStorageError(true); }
                setRows([]);
                form.setData('tanggal', tanggalHariIni());
            },
        });
    };

    return (
        <AppLayout title="Pengajuan BHP">
            <Head title="Pengajuan BHP" />

            <div className="space-y-6">
                <div>
                    <h1 className="text-lg font-bold text-slate-900">Pengajuan BHP ({sumberDana})</h1>
                    <p className="text-sm text-slate-500">Pilih barang dan jumlah, lalu ajukan untuk ditinjau. Stok direservasi setelah pengajuan berhasil.</p>
                </div>

                <form onSubmit={ajukan} className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-5 sm:p-6">
                    <WajibNote />
                    <p role="status" className={`text-xs ${storageError ? 'text-amber-800' : 'text-slate-500'}`}>
                        {storageError ? 'Penyimpanan perangkat tidak tersedia. Jangan tinggalkan halaman sebelum pengajuan berhasil.' : 'Isian disimpan otomatis di perangkat ini, terpisah untuk BOS dan BOPD.'}
                    </p>
                    {submissionError && <p role="alert" className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">{submissionError}</p>}
                    {barang.length === 0 && <p className="text-sm text-amber-800">Belum ada barang {sumberDana}. Hubungi pengelola untuk melengkapi Data Barang dan penerimaan stok.</p>}
                    <div className="max-w-xs">
                        <FieldLabel htmlFor="tanggal-pengajuan" label="Tanggal Pengajuan" required>{null}</FieldLabel>
                        <input
                            id="tanggal-pengajuan"
                            type="date"
                            value={form.data.tanggal}
                            onChange={(e) => form.setData('tanggal', e.target.value)}
                            disabled={form.processing}
                            className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm"
                        />
                        {form.errors.tanggal && <p className="text-xs text-rose-600 mt-1">{form.errors.tanggal}</p>}
                    </div>

                    <div className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-sm font-bold text-slate-700">
                                Barang Diminta ({rows.length})
                            </h2>
                            <button
                                type="button"
                                onClick={bukaPemilih}
                                disabled={form.processing || barang.length === 0}
                                className="inline-flex min-h-11 items-center rounded-xl border border-blue-200 px-3 text-sm font-semibold text-blue-700 hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                + Tambah Barang
                            </button>
                        </div>
                        {rows.length === 0 && <EmptyState title="Belum Ada Barang Dipilih" description="Klik Tambah Barang untuk memilih beberapa barang sekaligus. Jumlah dan keperluan diisi di sini." />}
                        {rows.map((row, index) => {
                            const tersedia = row.barang_id ? barangById.get(row.barang_id)?.tersedia ?? 0 : null;
                            const melebihi = tersedia !== null && row.jumlah_diminta > tersedia;

                            return (
                                <div key={index} className="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 p-3 xl:grid-cols-12 xl:items-start">
                                    <div className="min-w-0 xl:col-span-5">
                                        <h3 className="break-words text-sm font-semibold text-slate-800">{barangById.get(row.barang_id)?.nama_barang ?? 'Belum memilih barang'}</h3>
                                        <p className="mt-1 break-all text-xs text-slate-500">NUSP: {barangById.get(row.barang_id)?.kode_barang ?? '-'}</p>
                                        {!row.barang_id && <p className="mt-1 text-xs text-amber-800">Klik Tambah Barang untuk melengkapi baris dari draf sebelumnya.</p>}
                                        {errors[`items.${index}.barang_id`] && <p role="alert" className="mt-1 text-xs text-rose-700">{errors[`items.${index}.barang_id`]}</p>}
                                    </div>
                                    <div className="xl:col-span-2">
                                        <FieldLabel htmlFor={`jumlah-${index}`} label="Jumlah" required>{null}</FieldLabel>
                                        <input
                                            id={`jumlah-${index}`}
                                            type="number"
                                            min={1}
                                            placeholder="Minimal 1"
                                            value={row.jumlah_diminta}
                                            onChange={(e) => updateRow(index, { jumlah_diminta: Number(e.target.value) })}
                                            disabled={form.processing}
                                            className={`w-full px-3 py-2 border rounded-xl text-sm ${melebihi ? 'border-rose-300 text-rose-700' : 'border-slate-300'}`}
                                        />
                                        <p className={`text-xs mt-1 ${melebihi ? 'text-rose-600 font-semibold' : 'text-slate-500'}`}>
                                            Tersedia: {tersedia ?? '-'} {barangById.get(row.barang_id)?.satuan}. {melebihi && 'Jumlah melebihi stok tersedia.'}
                                        </p>
                                        {errors[`items.${index}.jumlah_diminta`] && <p role="alert" className="mt-1 text-xs text-rose-700">{errors[`items.${index}.jumlah_diminta`]}</p>}
                                    </div>
                                    <div className="xl:col-span-4">
                                        <label htmlFor={`keperluan-${index}`} className="block text-xs font-semibold text-slate-500 mb-1">
                                            Keperluan
                                        </label>
                                        <input
                                            id={`keperluan-${index}`}
                                            maxLength={255}
                                            value={row.keperluan}
                                            onChange={(e) => updateRow(index, { keperluan: e.target.value })}
                                            placeholder="cth. Kegiatan praktik"
                                            disabled={form.processing}
                                            className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm"
                                        />
                                        {errors[`items.${index}.keperluan`] && <p role="alert" className="mt-1 text-xs text-rose-700">{errors[`items.${index}.keperluan`]}</p>}
                                    </div>
                                    <div className="xl:col-span-1 xl:pt-5">
                                        <button
                                            type="button"
                                            onClick={() => { setRows((prev) => prev.filter((_, i) => i !== index)); form.clearErrors(); }}
                                            disabled={form.processing}
                                            aria-label={`Hapus ${barangById.get(row.barang_id)?.nama_barang ?? `baris ${index + 1}`}`}
                                            className="inline-flex min-h-10 w-full items-center justify-center px-3 text-rose-600 border border-rose-200 rounded-xl text-sm font-semibold disabled:opacity-40 disabled:cursor-not-allowed"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            );
                        })}
                        {form.errors.items && <p className="text-xs text-rose-600">{form.errors.items}</p>}
                    </div>

                    <button
                        type="submit"
                        disabled={form.processing || rows.length === 0 || barang.length === 0}
                        className="min-h-11 w-full px-4 bg-blue-600 text-white rounded-xl text-sm font-bold hover:bg-blue-700 disabled:opacity-50 sm:w-auto"
                    >
                        {form.processing ? 'Mengajukan…' : 'Ajukan Pengajuan'}
                    </button>
                </form>

                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div className="px-4 py-4 border-b border-slate-200 sm:px-6">
                        <h2 className="font-bold text-sm text-slate-700">Riwayat Pengajuan</h2>
                    </div>

                    {items.data.length === 0 ? (
                        <EmptyState
                            title="Belum Ada Pengajuan"
                            description={`Belum ada pengajuan untuk sumber dana ${sumberDana}.`}
                        />
                    ) : (
                        <>
                            <ul className="md:hidden divide-y divide-slate-100">
                                {items.data.map((item) => (
                                    <li key={item.id} className="p-4 space-y-3">
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <div className="font-semibold text-slate-800">
                                                    {formatTanggalTabel(item.tanggal)}
                                                </div>
                                                <div className="text-xs text-slate-500">
                                                    {item.sumber_dana} · {item.details.length} item
                                                </div>
                                            </div>
                                            <span className={`shrink-0 px-2.5 py-1 rounded-lg text-xs font-bold ${statusStyle[item.status] ?? 'bg-slate-100 text-slate-700'}`}>
                                                {statusLabel[item.status] ?? item.status}
                                            </span>
                                        </div>
                                        <div className="flex gap-2">
                                            <button
                                                onClick={() => setDetail(item)}
                                                className="inline-flex min-h-10 flex-1 items-center justify-center border border-slate-300 rounded-xl text-sm font-bold"
                                            >
                                                Detail
                                            </button>
                                            {item.status === 'approved' && <Link
                                                href={`${prefix}/pengajuan/${item.id}/dokumen`}
                                                className="inline-flex min-h-10 flex-1 items-center justify-center border border-slate-300 rounded-xl text-sm font-bold"
                                            >
                                                Dokumen
                                            </Link>}
                                        </div>
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-slate-50 text-slate-500 uppercase text-xs">
                                        <tr>
                                            <th className="text-left py-3 px-4">Tanggal</th>
                                            <th className="text-left py-3 px-4">Sumber Dana</th>
                                            <th className="text-left py-3 px-4">Jumlah Item</th>
                                            <th className="text-left py-3 px-4">Status</th>
                                            <th className="text-right py-3 px-4">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {items.data.map((item) => (
                                            <tr key={item.id}>
                                                <td className="py-3 px-4 font-medium text-slate-700 whitespace-nowrap">{formatTanggalTabel(item.tanggal)}</td>
                                                <td className="py-3 px-4">{item.sumber_dana}</td>
                                                <td className="py-3 px-4">{item.details.length}</td>
                                                <td className="py-3 px-4">
                                                    <span className={`px-2.5 py-1 rounded-lg text-xs font-bold ${statusStyle[item.status] ?? 'bg-slate-100 text-slate-700'}`}>
                                                        {statusLabel[item.status] ?? item.status}
                                                    </span>
                                                </td>
                                                <td className="py-3 px-4 text-right">
                                                    <div className="flex justify-end gap-2">
                                                        <button
                                                            onClick={() => setDetail(item)}
                                                            className="min-h-9 px-3 border border-slate-300 rounded-lg text-xs font-bold"
                                                        >
                                                            Detail
                                                        </button>
                                                        {item.status === 'approved' && <Link
                                                            href={`${prefix}/pengajuan/${item.id}/dokumen`}
                                                            className="inline-flex min-h-9 items-center px-3 border border-slate-300 rounded-lg text-xs font-bold"
                                                        >
                                                            Dokumen
                                                        </Link>}
                                                    </div>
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

            <Modal isOpen={pemilihTerbuka} onClose={() => setPemilihTerbuka(false)} title={`Pilih Barang (${sumberDana})`} fullScreen>
                <div className="flex h-full min-h-0 flex-col gap-3">
                    <p className="shrink-0 text-xs text-slate-500">Pilih barang untuk ditambahkan. Jumlah dan keperluan diisi di halaman pengajuan; stok belum direservasi.</p>
                    <div className="grid shrink-0 grid-cols-2 gap-2 md:hidden" aria-label="Tampilan pemilih barang">
                        <button type="button" aria-pressed={tampilanPemilih === 'katalog'} aria-controls="katalog-pengajuan" onClick={() => setTampilanPemilih('katalog')} className={`min-h-11 rounded-xl border px-3 text-sm font-semibold ${tampilanPemilih === 'katalog' ? 'border-blue-600 bg-blue-50 text-blue-700' : 'border-slate-300 text-slate-700 hover:bg-slate-50'}`}>Katalog</button>
                        <button type="button" aria-pressed={tampilanPemilih === 'terpilih'} aria-controls="pilihan-pengajuan" onClick={() => setTampilanPemilih('terpilih')} className={`min-h-11 rounded-xl border px-3 text-sm font-semibold ${tampilanPemilih === 'terpilih' ? 'border-blue-600 bg-blue-50 text-blue-700' : 'border-slate-300 text-slate-700 hover:bg-slate-50'}`}>Terpilih ({pilihanBarang.length})</button>
                    </div>
                    <div className="grid min-h-0 flex-1 gap-4 md:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                        <section id="katalog-pengajuan" aria-label="Katalog barang" className={`min-h-0 min-w-0 flex-col gap-3 ${tampilanPemilih === 'katalog' ? 'flex' : 'hidden md:flex'}`}>
                            <div className="shrink-0">
                                <label htmlFor="cari-barang-pengajuan" className="mb-1 block text-xs font-semibold text-slate-700">Cari nama barang atau NUSP</label>
                                <input id="cari-barang-pengajuan" type="search" value={pencarianBarang} onChange={(e) => setPencarianBarang(e.target.value)} placeholder="Contoh: kertas atau 1.1.7" className="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm" />
                                <p role="status" className="mt-1 text-xs text-slate-500">{katalog.length} barang ditemukan</p>
                            </div>
                            <ul className="min-h-0 flex-1 divide-y divide-slate-200 overflow-y-auto rounded-xl border border-slate-200">
                                {katalog.length === 0 && <li><EmptyState title="Barang Tidak Ditemukan" description="Coba nama barang atau NUSP lain." /></li>}
                                {katalog.map((item) => {
                                    const sudahAda = sudahDitambahkan.has(item.id);
                                    const stokKosong = item.tersedia <= 0;
                                    return (
                                        <li key={item.id}>
                                            <label htmlFor={`pilih-${item.id}`} className={`flex min-h-11 items-start gap-3 p-3 ${sudahAda || stokKosong ? 'cursor-not-allowed bg-slate-50' : 'cursor-pointer hover:bg-blue-50'}`}>
                                                <input id={`pilih-${item.id}`} type="checkbox" checked={sudahAda || barangTerpilih.has(item.id)} disabled={sudahAda || stokKosong} onChange={(e) => setPilihanBarang((prev) => e.target.checked ? [...prev, item.id] : prev.filter((id) => id !== item.id))} className="mt-1 size-5 shrink-0 accent-blue-600" />
                                                <span className="min-w-0 space-y-1">
                                                    <span className="block break-words text-sm font-semibold text-slate-800">{item.nama_barang}</span>
                                                    <span className="block break-all text-xs text-slate-500">NUSP: {item.kode_barang ?? '-'}</span>
                                                    <span className={`block text-xs ${stokKosong ? 'text-amber-800' : 'text-slate-600'}`}>Tersedia: {item.tersedia} {item.satuan}{stokKosong && ' · Stok kosong, tidak dapat dipilih'}</span>
                                                    {sudahAda && <span className="block text-xs font-semibold text-blue-700">Sudah ditambahkan ke pengajuan</span>}
                                                </span>
                                            </label>
                                        </li>
                                    );
                                })}
                            </ul>
                        </section>
                        <section id="pilihan-pengajuan" aria-label="Barang terpilih" className={`min-h-0 min-w-0 flex-col gap-3 md:border-l md:border-slate-200 md:pl-4 ${tampilanPemilih === 'terpilih' ? 'flex' : 'hidden md:flex'}`}>
                            <h4 role="status" className="shrink-0 text-sm font-bold text-slate-700">Barang Terpilih ({pilihanBarang.length})</h4>
                            <ul className="min-h-0 flex-1 divide-y divide-slate-200 overflow-y-auto">
                                {pilihanBarang.length === 0 && <li><EmptyState title="Belum Ada Pilihan" description="Centang barang di katalog. Pilihan tetap ada saat mencari barang lain." /></li>}
                                {pilihanBarang.map((id) => {
                                    const item = barangById.get(id);
                                    return (
                                        <li key={id} className="flex flex-wrap items-start justify-between gap-2 py-3">
                                            <div className="min-w-0 flex-1">
                                                <p className="break-words text-sm font-semibold text-slate-800">{item?.nama_barang}</p>
                                                <p className="mt-1 break-all text-xs text-slate-500">NUSP: {item?.kode_barang ?? '-'}</p>
                                            </div>
                                            <button type="button" onClick={() => setPilihanBarang((prev) => prev.filter((barangId) => barangId !== id))} aria-label={`Hapus pilihan ${item?.nama_barang}`} className="min-h-11 rounded-lg px-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Hapus</button>
                                        </li>
                                    );
                                })}
                            </ul>
                        </section>
                    </div>
                    <div className="flex shrink-0 flex-wrap justify-end gap-2 border-t border-slate-200 pt-3">
                        <button type="button" onClick={() => setPemilihTerbuka(false)} className="min-h-11 rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                        <button type="button" onClick={tambahkanPilihan} disabled={pilihanBarang.length === 0} className="min-h-11 flex-1 rounded-xl bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50 sm:flex-none">Tambahkan ke Pengajuan ({pilihanBarang.length})</button>
                    </div>
                </div>
            </Modal>

            <Modal
                isOpen={detail !== null}
                onClose={() => setDetail(null)}
                title={`Detail Pengajuan (${detail?.sumber_dana ?? ''})`}
                maxWidth="2xl"
            >
                {detail && (
                    <div className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="text-sm text-slate-500">Tanggal: {formatTanggalTabel(detail.tanggal)}</div>
                                            <span className={`px-2.5 py-1 rounded-lg text-xs font-bold ${statusStyle[detail.status] ?? 'bg-slate-100 text-slate-700'}`}>
                                                {statusLabel[detail.status] ?? detail.status}
                                            </span>
                        </div>
                        {detail.rejection_reason && (
                            <div className="bg-rose-50 border border-rose-200 text-rose-700 rounded-xl px-3 py-2 text-sm">
                                Ditolak: {detail.rejection_reason}
                            </div>
                        )}
                        {detail.details.map((d) => (
                            <div key={d.id} className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between border border-slate-200 rounded-xl p-3 text-sm">
                                <div className="min-w-0 break-words">
                                    <div className="font-semibold text-slate-800">{d.barang?.nama_barang ?? '-'}</div>
                                    {d.keperluan && <div className="text-xs text-slate-500">Keperluan: {d.keperluan}</div>}
                                </div>
                                <div className="text-right">
                                    <div>Diminta: {d.jumlah_diminta} {d.barang?.satuan}</div>
                                    {d.jumlah_disetujui !== null && (
                                        <div className="text-emerald-600">Disetujui: {d.jumlah_disetujui}</div>
                                    )}
                                </div>
                            </div>
                        ))}
                        <div className="flex justify-end gap-2 pt-2">
                            {detail.status === 'approved' && <Link
                                href={`${prefix}/pengajuan/${detail.id}/dokumen`}
                                className="inline-flex min-h-11 items-center px-4 bg-blue-600 text-white rounded-xl text-sm font-semibold"
                            >
                                Lihat Dokumen
                            </Link>}
                            <button onClick={() => setDetail(null)} className="px-4 py-2 border border-slate-300 rounded-xl text-sm font-semibold">
                                Tutup
                            </button>
                        </div>
                    </div>
                )}
            </Modal>

            <ConfirmDialog
                isOpen={akanAjukan}
                onClose={() => setAkanAjukan(false)}
                onConfirm={kirim}
                title="Ajukan Pengajuan"
                message={`${rows.length} baris barang akan diajukan dan stoknya langsung direservasi. Setelah diajukan, pengajuan tidak bisa diubah lagi.`}
                confirmText="Ya, Ajukan"
                isDestructive={false}
            />
        </AppLayout>
    );
}
