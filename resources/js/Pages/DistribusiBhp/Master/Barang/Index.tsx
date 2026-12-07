import { Head, Link, useForm, usePage, type InertiaForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import Modal from '@/Components/Modal';
import ConfirmDialog from '@/Components/ConfirmDialog';
import CardStat from '@/Components/CardStat';
import EmptyState from '@/Components/EmptyState';
import SearchInput from '@/Components/SearchInput';
import { formatRupiah } from '@/Utils/format';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import SekolahFilter from '@/Components/SekolahFilter';
import { Package, Plus, Pencil, Trash2, DollarSign, Save, TrendingUp, Upload, Download } from 'lucide-react';
import axios from 'axios';

interface ImportPreview {
    valid: boolean;
    sumber_dana: string;
    sekolah_id?: string;
    rows: { baris: number; kolom: string[]; aksi: string; errors: string[] }[];
    errors: string[];
}

interface HargaItem {
    id: string;
    harga_satuan: number;
}

interface BarangItem {
    id: string;
    kode_barang: string | null;
    nama_barang: string;
    spesifikasi_barang_nusp: string | null;
    satuan: string | null;
    kode_rekening_id: string | null;
    kode_rekening?: { id: string; kode: string; nama: string } | null;
    harga: HargaItem[];
    created_at?: string;
}

interface KodeBarangOption {
    kode: string;
    uraian: string;
}

interface KodeRekeningOption {
    id: string;
    kode: string;
    nama: string;
    kode_barang?: string | null;
    uraian_kode_barang?: string | null;
}

interface Stats {
    total: number;
    stok_terpakai: number;
    bulan_ini: number;
}

const EMPTY_FORM = {
    kode_barang: '',
    nama_barang: '',
    satuan: '',
    kode_rekening_id: '',
    harga_satuan: 0,
};

type BarangForm = InertiaForm<typeof EMPTY_FORM & { sumber_dana: string }>;

export default function Index({
    items,
    sumberDana,
    stats,
    kodeBarangOptions,
    kodeRekening,
    sekolahId,
    sekolahOptions,
}: {
    items: BarangItem[];
    sumberDana: string;
    stats: Stats;
    kodeBarangOptions: KodeBarangOption[];
    kodeRekening: KodeRekeningOption[];
    sekolahId: string | null;
    sekolahOptions: { id: string; nama_sekolah: string; npsn: string | null }[];
}) {
    const prefix = `/distribusi-bhp/${sumberDana.toLowerCase()}`;
    const { auth, flash } = usePage<{ auth: { user: { permissions: string[] } | null }; flash?: { success?: string; error?: string } }>().props;
    const canManage = auth.user?.permissions.includes('kelola-barang-bhp') ?? false;
    const [search, setSearch] = useState('');
    const [showCreate, setShowCreate] = useState(false);
    const [showImport, setShowImport] = useState(false);
    const [importFile, setImportFile] = useState<File | null>(null);
    const [importPreview, setImportPreview] = useState<ImportPreview | null>(null);
    const [previewLoading, setPreviewLoading] = useState<boolean>(false);
    const [previewError, setPreviewError] = useState<string | null>(null);
    const [editTarget, setEditTarget] = useState<BarangItem | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<BarangItem | null>(null);

    const createForm = useForm({ ...EMPTY_FORM, sumber_dana: sumberDana, sekolah_id: sekolahId ?? '' });
    const editForm = useForm({ ...EMPTY_FORM, sumber_dana: sumberDana, sekolah_id: sekolahId ?? '' });
    const importForm = useForm<{ file: File | null; sumber_dana: string; sekolah_id: string }>({ file: null, sumber_dana: sumberDana, sekolah_id: sekolahId ?? '' });
    const deleteForm = useForm({ sumber_dana: sumberDana, sekolah_id: sekolahId ?? '' });

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return items;
        return items.filter((it) =>
            [it.nama_barang, it.kode_barang, it.kode_rekening?.kode]
                .filter(Boolean)
                .some((v) => String(v).toLowerCase().includes(q)),
        );
    }, [items, search]);

    // kode_barang kini berupa NUSP penuh (mis. "1.1.7.01.01.001"); uraian dicari
    // dari opsi kode barang berdasarkan prefix kode-nya.
    const uraianFor = (kode: string | null) =>
        kodeBarangOptions.find((o) => kode?.startsWith(o.kode))?.uraian;

    const submitCreate = (e: React.FormEvent) => {
        e.preventDefault();
        if (createForm.processing) return;
        createForm.post(`${prefix}/master/barang`, {
            preserveScroll: true,
            onSuccess: (page) => {
                const responseFlash = page.props.flash;
                if (!responseFlash || typeof responseFlash !== 'object' || !('success' in responseFlash) || !responseFlash.success) return;
                createForm.reset();
                setShowCreate(false);
            },
        });
    };

    const previewImport = async (): Promise<void> => {
        if (!importFile || previewLoading || importForm.processing) return;
        setPreviewLoading(true);
        setPreviewError(null);
        setImportPreview(null);
        const payload = new FormData();
        payload.append('file', importFile);
        payload.append('sumber_dana', sumberDana);
        if (sekolahId) payload.append('sekolah_id', sekolahId);
        try {
            const response = await axios.post<ImportPreview>(`${prefix}/master/barang/import/preview`, payload, { headers: { Accept: 'application/json' } });
            if (typeof response.data?.valid !== 'boolean' || !Array.isArray(response.data.rows) || !Array.isArray(response.data.errors)) throw new Error('invalid-preview-response');
            setImportPreview(response.data);
        } catch (error: unknown) {
            const pesan = axios.isAxiosError<{ message?: string }>(error) ? error.response?.data.message : null;
            setPreviewError(pesan ?? 'Pratinjau gagal dimuat. Periksa koneksi lalu coba kembali.');
        } finally {
            setPreviewLoading(false);
        }
    };

    const submitImport = () => {
        if (
            !importFile ||
            !importPreview?.valid ||
            importPreview.sumber_dana !== sumberDana ||
            importPreview.sekolah_id !== (sekolahId ?? '') ||
            previewLoading ||
            importForm.processing
        ) {
            return;
        }
        importForm.transform(() => ({ file: importFile, sumber_dana: sumberDana, sekolah_id: sekolahId ?? '' }));
        importForm.post(`${prefix}/master/barang/import`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: (page) => {
                const responseFlash = page.props.flash;
                if (!responseFlash || typeof responseFlash !== 'object' || !('success' in responseFlash) || !responseFlash.success) return;
                setImportFile(null);
                setImportPreview(null);
                setPreviewError(null);
                importForm.reset();
                setShowImport(false);
            },
        });
    };

    const openEdit = (item: BarangItem) => {
        setEditTarget(item);
        editForm.clearErrors();
        editForm.setData({
            kode_barang: item.kode_barang ?? '',
            nama_barang: item.nama_barang,
            satuan: item.satuan ?? '',
            kode_rekening_id: item.kode_rekening_id ?? '',
            harga_satuan: 0,
            sumber_dana: sumberDana,
            sekolah_id: sekolahId ?? '',
        });
    };

    const submitEdit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editTarget || editForm.processing) return;
        editForm.put(`${prefix}/master/barang/${editTarget.id}`, {
            preserveScroll: true,
            onSuccess: (page) => {
                const responseFlash = page.props.flash;
                if (!responseFlash || typeof responseFlash !== 'object' || !('success' in responseFlash) || !responseFlash.success) return;
                setEditTarget(null);
                editForm.reset();
            },
        });
    };

    const confirmDelete = () => {
        if (!deleteTarget || deleteForm.processing) return;
        deleteForm.delete(`${prefix}/master/barang/${deleteTarget.id}`, { preserveScroll: true });
    };

    const handleExport = () => {
        if (filtered.length === 0) return;
        const rows = [
            ['KODE BARANG', 'NAMA BARANG', 'SATUAN', 'HARGA SATUAN', 'KODE REKENING'],
            ...filtered.map((it) => [
                it.kode_barang ?? '',
                it.nama_barang,
                it.satuan ?? '',
                it.harga.at(-1)?.harga_satuan ?? '',
                it.kode_rekening?.kode ?? '',
            ]),
        ];
        const csv = rows
            .map((r) => r.map((c) => `"${String(c).replace(/"/g, '""')}"`).join(','))
            .join('\n');
        const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
        const a = document.createElement('a');
        a.href = url;
        a.download = `data-barang-${sumberDana.toLowerCase()}.csv`;
        a.click();
        URL.revokeObjectURL(url);
    };

    const fields = (form: BarangForm, isEdit: boolean) => {
        const selectedRekening = kodeRekening.find((r) => r.id === form.data.kode_rekening_id);
        const kodeBarangPreview = selectedRekening?.kode_barang ?? null;
        const rekeningChanged = isEdit && editTarget?.kode_rekening_id !== form.data.kode_rekening_id;
        // Modal create dan edit hidup bersama di DOM: id harus unik per form
        // agar htmlFor menunjuk input yang benar.
        const id = (name: string) => `${isEdit ? 'edit' : 'create'}-${name}`;

        return (
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="sm:col-span-2">
                    <FieldLabel htmlFor={id('kode-rekening')} label="Kode Rekening" required className="block text-xs font-bold uppercase text-slate-500">
                        <select
                            id={id('kode-rekening')}
                            value={form.data.kode_rekening_id}
                            onChange={(e) => form.setData('kode_rekening_id', e.target.value)}
                            className="mt-1 w-full px-3 py-2 border border-slate-300 rounded-xl text-sm bg-white"
                        >
                            <option value="">Pilih kode rekening</option>
                            {kodeRekening.map((r) => (
                                <option key={r.id} value={r.id}>{r.kode} · {r.nama}{!r.kode_barang ? ' (kode barang belum diisi)' : ''}</option>
                            ))}
                        </select>
                    </FieldLabel>
                    {form.errors.kode_rekening_id && <p className="text-xs text-rose-600 mt-1">{form.errors.kode_rekening_id}</p>}
                </div>

                <div className="sm:col-span-2">
                    <label htmlFor={id('kode-barang')} className="block text-xs font-bold uppercase text-slate-500">Kode Barang / NUSP</label>
                    <input
                        id={id('kode-barang')}
                        value={isEdit && !rekeningChanged ? form.data.kode_barang : (kodeBarangPreview ? `${kodeBarangPreview}.### (otomatis)` : '')}
                        readOnly
                        placeholder="Otomatis"
                        className="mt-1 w-full px-3 py-2 border border-slate-200 rounded-xl text-sm bg-slate-50 text-slate-600 cursor-not-allowed font-mono"
                    />
                    <p className="text-xs text-slate-500 mt-1">
                        {rekeningChanged ? 'Mengubah rekening akan membuat NUSP baru saat disimpan.' : 'NUSP dibuat otomatis dari kode barang pada kode rekening (mis. 1.1.7.01.01.001).'}
                    </p>
                </div>

                <div>
                    <FieldLabel htmlFor={id('satuan')} label="Satuan" className="block text-xs font-bold uppercase text-slate-500">
                        <input
                            id={id('satuan')}
                            value={form.data.satuan}
                            onChange={(e) => form.setData('satuan', e.target.value)}
                            placeholder="Unit, Pcs, Kg, Liter, dll"
                            className="mt-1 w-full px-3 py-2 border border-slate-300 rounded-xl text-sm"
                        />
                    </FieldLabel>
                    {form.errors.satuan && <p className="text-xs text-rose-600 mt-1">{form.errors.satuan}</p>}
                </div>

                <div>
                    <FieldLabel htmlFor={id('nama-barang')} label="Nama Barang" required className="block text-xs font-bold uppercase text-slate-500">
                        <input
                            id={id('nama-barang')}
                            value={form.data.nama_barang}
                            onChange={(e) => form.setData('nama_barang', e.target.value)}
                            placeholder="Contoh: kertas HVS A4 80 gram"
                            className="mt-1 w-full px-3 py-2 border border-slate-300 rounded-xl text-sm"
                        />
                    </FieldLabel>
                    {form.errors.nama_barang && <p className="text-xs text-rose-600 mt-1">{form.errors.nama_barang}</p>}
                </div>

                {!isEdit && (
                    <div className="sm:col-span-2">
                        <FieldLabel htmlFor={id('harga-satuan')} label="Harga Satuan" required className="block text-xs font-bold uppercase text-slate-500">
                            <input
                                id={id('harga-satuan')}
                                type="number"
                                min={1}
                                inputMode="numeric"
                                value={form.data.harga_satuan === 0 ? '' : form.data.harga_satuan}
                                onChange={(e) => form.setData('harga_satuan', Number(e.target.value))}
                                placeholder="Contoh: 55000"
                                className="mt-1 w-full px-3 py-2 border border-slate-300 rounded-xl text-sm"
                            />
                        </FieldLabel>
                        {form.errors.harga_satuan && <p className="text-xs text-rose-600 mt-1">{form.errors.harga_satuan}</p>}
                        {form.errors.sumber_dana && <p className="text-xs text-rose-600 mt-1">{form.errors.sumber_dana}</p>}
                        <p className="text-xs text-slate-500 mt-1">Harga referensi; harga aktual bisa berbeda saat penerimaan.</p>
                    </div>
                )}
                <div className="sm:col-span-2">
                    <WajibNote />
                </div>
            </div>
        );
    };

    return (
        <AppLayout title="Data Barang BHP">
            <Head title="Data Barang BHP" />

            <div className="space-y-6">
                {sekolahOptions.length > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3">
                        <p className="text-sm text-slate-600">Data master dipisah per sekolah. Pilih sekolah untuk melihat dan mengelola datanya.</p>
                        <SekolahFilter options={sekolahOptions} value={sekolahId} />
                    </div>
                )}
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 flex items-center gap-2">
                            <Package className={`w-5 h-5 ${sumberDana === 'BOPD' ? 'text-emerald-600' : 'text-blue-600'}`} />
                            Data Barang {sumberDana}
                        </h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Kelola data barang dan inventori {sumberDana} sekolah.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => setShowImport(true)}
                            hidden={!canManage}
                            className="inline-flex min-h-10 items-center gap-1.5 px-3 border border-slate-300 text-slate-700 rounded-xl text-sm font-bold hover:bg-slate-50"
                        >
                            <Upload className="w-4 h-4" /> Import
                        </button>
                        <button
                            type="button"
                            onClick={handleExport}
                            disabled={filtered.length === 0}
                            className="inline-flex min-h-10 items-center gap-1.5 px-3 border border-slate-300 text-slate-700 rounded-xl text-sm font-bold hover:bg-slate-50 disabled:opacity-50"
                        >
                            <Download className="w-4 h-4" /> Export
                        </button>
                        <button
                            type="button"
                            onClick={() => setShowCreate(true)}
                            hidden={!canManage}
                            className="inline-flex min-h-10 items-center gap-1.5 px-3 bg-blue-600 text-white rounded-xl text-sm font-bold hover:bg-blue-700 transition"
                        >
                            <Plus className="w-4 h-4" /> Tambah Barang
                        </button>
                    </div>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <CardStat label="Total Barang" value={stats.total.toLocaleString('id-ID')} icon={<Package className="w-5 h-5" />} color="blue" />
                    <CardStat label="Barang Berharga" value={stats.stok_terpakai.toLocaleString('id-ID')} icon={<DollarSign className="w-5 h-5" />} color="amber" />
                    <CardStat label="Bulan Ini" value={stats.bulan_ini.toLocaleString('id-ID')} icon={<TrendingUp className="w-5 h-5" />} color="emerald" />
                </div>

                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div className="p-4 border-b border-slate-100">
                        <SearchInput value={search} onChange={setSearch} placeholder="Cari nama, kode barang, atau rekening" className="w-full sm:max-w-md" />
                        <p className="mt-2 text-xs text-slate-500">{filtered.length.toLocaleString('id-ID')} dari {items.length.toLocaleString('id-ID')} barang {sumberDana}</p>
                    </div>

                    {filtered.length === 0 ? (
                        <EmptyState
                            title={search ? 'Barang Tidak Ditemukan' : 'Belum Ada Barang'}
                            description={
                                search
                                    ? `Tidak ada barang ${sumberDana} yang cocok dengan “${search}”.`
                                    : `Tambahkan barang ${sumberDana} lewat tombol Tambah Barang atau Import Excel.`
                            }
                        />
                    ) : (
                        <>
                            <ul className="md:hidden divide-y divide-slate-100">
                                {filtered.map((item) => {
                                    const harga = item.harga.at(-1)?.harga_satuan;

                                    return (
                                        <li key={item.id} className="p-4 space-y-3">
                                            <div className="min-w-0">
                                                <div className="font-semibold text-slate-800 break-words">{item.nama_barang}</div>
                                                <div className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
                                                    {item.kode_barang && <span className="font-mono">{item.kode_barang}</span>}
                                                    {item.satuan && <span>· {item.satuan}</span>}
                                                    {item.kode_rekening && <span>· {item.kode_rekening.kode}</span>}
                                                </div>
                                                <div className="mt-1 text-sm font-medium text-emerald-600">
                                                    {harga ? formatRupiah(harga) : '-'}
                                                    {item.harga.length > 1 && (
                                                        <span className="ml-2 text-xs font-normal text-blue-600">
                                                            {item.harga.length} harga
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                            <div className="grid grid-cols-3 gap-2">
                                                <Link
                                                    href={`${prefix}/master/barang/${item.id}/kelola-harga`}
                                                    className="inline-flex min-h-10 items-center justify-center rounded-xl text-sm font-bold text-white bg-emerald-600"
                                                >
                                                    Harga
                                                </Link>
                                                <button
                                                    type="button"
                                                    hidden={!canManage}
                                                    onClick={() => openEdit(item)}
                                                    className="inline-flex min-h-10 items-center justify-center border border-slate-300 rounded-xl text-sm font-bold text-slate-600"
                                                >
                                                    Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => setDeleteTarget(item)}
                                                    hidden={!canManage}
                                                    disabled={deleteForm.processing}
                                                    className="inline-flex min-h-10 items-center justify-center border border-rose-200 rounded-xl text-sm font-bold text-rose-600"
                                                >
                                                    Hapus
                                                </button>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-slate-50 text-slate-500 uppercase text-xs">
                                        <tr>
                                            <th className="text-left py-3 px-4">Nama Barang</th>
                                            <th className="text-left py-3 px-4">Kode Barang / NUSP</th>
                                            <th className="text-left py-3 px-4">Satuan</th>
                                            <th className="text-left py-3 px-4">Harga Satuan</th>
                                            <th className="text-left py-3 px-4">Kode Rekening</th>
                                            <th className="text-right py-3 px-4 w-52">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {filtered.map((item) => {
                                            const harga = item.harga.at(-1)?.harga_satuan;
                                            const priceCount = item.harga.length;

                                            return (
                                                <tr key={item.id} className="hover:bg-slate-50/60">
                                                    <td className="py-3 px-4 font-medium text-slate-800">{item.nama_barang}</td>
                                                    <td className="py-3 px-4">
                                                        {item.kode_barang ? (
                                                            <div className="space-y-1">
                                                                <span className="inline-flex items-center px-2 py-1 rounded-full text-xs font-mono font-medium bg-blue-100 text-blue-800">
                                                                    {item.kode_barang}
                                                                </span>
                                                                {uraianFor(item.kode_barang) && (
                                                                    <div className="text-xs text-slate-500">{uraianFor(item.kode_barang)}</div>
                                                                )}
                                                            </div>
                                                        ) : (
                                                            <span className="text-slate-500">-</span>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-4 text-slate-600">{item.satuan ?? '-'}</td>
                                                    <td className="py-3 px-4">
                                                        {harga ? (
                                                            <div className="space-y-1">
                                                                <span className="font-medium text-emerald-600 block">{formatRupiah(harga)}</span>
                                                                <span className={`text-xs px-2 py-1 rounded border ${
                                                                    priceCount > 1
                                                                        ? 'text-blue-600 bg-blue-50 border-blue-200'
                                                                        : 'text-emerald-600 bg-emerald-50 border-emerald-200'
                                                                }`}>
                                                                    {priceCount} harga
                                                                </span>
                                                            </div>
                                                        ) : (
                                                            <span className="text-slate-500">-</span>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-4">
                                                        {item.kode_rekening ? (
                                                            <div className="flex flex-col">
                                                                <span className="font-mono text-sm text-blue-600">{item.kode_rekening.kode}</span>
                                                                <span className="text-xs text-slate-500">{item.kode_rekening.nama}</span>
                                                            </div>
                                                        ) : (
                                                            <span className="text-slate-500">-</span>
                                                        )}
                                                    </td>
                                                    <td className="py-3 px-4">
                                                        <div className="flex items-center justify-end gap-2">
                                                            <Link
                                                                href={`${prefix}/master/barang/${item.id}/kelola-harga`}
                                                                className="inline-flex min-h-9 items-center gap-1 px-2.5 rounded-lg text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700"
                                                            >
                                                                <DollarSign className="w-3.5 h-3.5" /> Kelola Harga
                                                            </Link>
                                                            <button
                                                                type="button"
                                                                onClick={() => openEdit(item)}
                                                                hidden={!canManage}
                                                                className="inline-flex min-h-9 items-center gap-1 px-2.5 border border-slate-300 rounded-lg text-xs font-bold text-slate-600 hover:bg-slate-50"
                                                            >
                                                                <Pencil className="w-3.5 h-3.5" /> Edit
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() => setDeleteTarget(item)}
                                                                hidden={!canManage}
                                                                disabled={deleteForm.processing}
                                                                className="inline-flex min-h-9 items-center gap-1 px-2.5 border border-rose-200 rounded-lg text-xs font-bold text-rose-600 hover:bg-rose-50"
                                                            >
                                                                <Trash2 className="w-3.5 h-3.5" /> Hapus
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                </div>
            </div>

            <Modal isOpen={showCreate} onClose={() => { if (!createForm.processing) setShowCreate(false); }} title="Tambah Barang Baru" maxWidth="3xl">
                <form onSubmit={submitCreate} className="space-y-4">
                    <fieldset disabled={createForm.processing}>{fields(createForm, false)}</fieldset>
                    <div className="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                        <button type="button" disabled={createForm.processing} onClick={() => setShowCreate(false)} className="min-h-10 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl disabled:opacity-50">Batal</button>
                        <button type="submit" disabled={createForm.processing} className="inline-flex min-h-11 items-center justify-center gap-1.5 px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl disabled:opacity-50">
                            <Plus className="w-4 h-4" /> {createForm.processing ? 'Menambahkan...' : 'Tambah Barang'}
                        </button>
                    </div>
                </form>
            </Modal>

            <Modal isOpen={editTarget !== null} onClose={() => { if (!editForm.processing) setEditTarget(null); }} title="Edit Barang" maxWidth="3xl">
                <form onSubmit={submitEdit} className="space-y-4">
                    <fieldset disabled={editForm.processing}>{fields(editForm, true)}</fieldset>
                    <div className="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:justify-end">
                        <button type="button" disabled={editForm.processing} onClick={() => setEditTarget(null)} className="min-h-10 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl disabled:opacity-50">Batal</button>
                        <button type="submit" disabled={editForm.processing} className="inline-flex min-h-11 items-center justify-center gap-1.5 px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl disabled:opacity-50">
                            <Save className="w-4 h-4" /> {editForm.processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                        </button>
                    </div>
                </form>
            </Modal>

            <Modal isOpen={showImport} onClose={() => { if (!previewLoading && !importForm.processing) { setImportPreview(null); setShowImport(false); } }} title={`Import Data Barang (${sumberDana})`} maxWidth="3xl" closeDisabled={previewLoading || importForm.processing}>
                <div className="space-y-5">
                    <div className="flex flex-col items-start justify-between gap-4 rounded-2xl border border-blue-200 bg-blue-50/60 p-4 sm:flex-row">
                        <div>
                            <h4 className="text-sm font-bold text-blue-900">Unduh Template</h4>
                            <p className="text-xs text-blue-700 mt-1">Gunakan template Excel agar format kolom sesuai.</p>
                        </div>
                        <a href={`${prefix}/master/barang/template?sumber_dana=${sumberDana}`} className="inline-flex min-h-10 shrink-0 items-center gap-1.5 px-3 text-xs font-bold text-blue-700 border border-blue-300 rounded-xl hover:bg-blue-100">
                            <Download className="w-4 h-4" /> Unduh Template
                        </a>
                    </div>

                    <div>
                        <FieldLabel htmlFor="import-file" label="File Excel (.xlsx/.xls)" required className="block text-xs font-bold uppercase text-slate-500">
                            <input id="import-file" type="file" accept=".xlsx,.xls" disabled={previewLoading || importForm.processing} onChange={(e) => { setImportFile(e.target.files?.[0] ?? null); setImportPreview(null); setPreviewError(null); importForm.clearErrors(); }} className="mt-1 block w-full rounded-xl border border-slate-300 bg-white p-2 text-sm text-slate-600 file:mr-3 file:px-3 file:py-2 file:rounded-lg file:border-0 file:bg-slate-100 file:text-sm file:font-semibold" />
                        </FieldLabel>
                        {importForm.errors.file && <p className="text-xs text-rose-600 mt-1">{importForm.errors.file}</p>}
                        {importForm.errors.sumber_dana && <p className="text-xs text-rose-600 mt-1">{importForm.errors.sumber_dana}</p>}
                        {flash?.error && <p role="alert" className="mt-2 text-sm text-rose-600">{flash.error}</p>}
                        <WajibNote />
                    </div>

                    <div className="rounded-2xl border border-slate-200 bg-slate-50/60 p-4 text-xs text-slate-600 space-y-1">
                        <p className="font-bold text-slate-700">Petunjuk:</p>
                        <ul className="list-disc list-inside space-y-0.5">
                            <li>Urutan kolom: Kode Rekening, Nama Barang, Satuan, Harga Satuan.</li>
                            <li>Kode Barang &amp; NUSP dibuat otomatis dari Kode Rekening.</li>
                            <li>Kode Rekening wajib sudah memiliki Kode Barang.</li>
                            <li>Kode Rekening, Nama Barang, Satuan, dan Harga Satuan wajib diisi.</li>
                            <li>Harga Satuan berupa angka tanpa Rp/titik.</li>
                            <li>Nama sama + harga beda menambah varian harga; sama persis ditolak (duplikat).</li>
                            <li>Satu baris tidak valid membatalkan seluruh impor.</li>
                            <li>Maksimal 1000 baris per unggah, file maksimal 10MB.</li>
                        </ul>
                    </div>

                    {(previewLoading || importForm.processing) && <div role="status" className="space-y-2 text-sm text-blue-800"><p>{previewLoading ? 'Membaca berkas dan memeriksa seluruh baris…' : 'Memvalidasi ulang dan menyimpan seluruh impor…'}</p><progress aria-label="Proses impor barang" className="h-2 w-full" /></div>}
                    {previewError && <p role="alert" className="text-sm text-rose-700">{previewError}</p>}
                    {importPreview && <section aria-label="Pratinjau impor barang" className="space-y-3">
                        <h4 className="text-sm font-bold text-slate-800">Pratinjau {importFile?.name} · {importPreview.sumber_dana} · {importPreview.rows.length} baris</h4>
                        <p className="text-xs text-slate-600">Belum ada data disimpan. Saat dikonfirmasi, berkas asli diperiksa ulang; satu baris gagal membatalkan seluruh impor.</p>
                        {importPreview.errors.length > 0 && <details open className="rounded-xl border border-rose-200 p-3 text-sm text-rose-700"><summary className="min-h-11 font-semibold">{importPreview.errors.length} kesalahan, perbaiki berkas sebelum simpan</summary><ul className="max-h-48 list-disc space-y-1 overflow-y-auto pl-5">{importPreview.errors.map((pesan, i) => <li key={i}>{pesan}</li>)}</ul></details>}
                        <ol className="max-h-96 space-y-3 overflow-y-auto rounded-xl border border-slate-200 p-3">
                            {importPreview.rows.map((row) => <li key={row.baris} className="space-y-2 border-b border-slate-100 pb-3 last:border-b-0">
                                <p className="text-sm font-semibold text-slate-800">Baris Excel {row.baris} · {row.errors.length ? 'Perlu perbaikan' : row.aksi}</p>
                                <dl className="grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">{['Kode Rekening', 'Nama Barang', 'Satuan', 'Harga Satuan (Rp)'].map((label, index) => <div key={label} className="min-w-0"><dt className="text-xs text-slate-500">{label}</dt><dd className="break-words text-slate-800">{row.kolom[index] || '(kosong)'}</dd></div>)}</dl>
                                {row.errors.length > 0 && <ul className="list-disc pl-5 text-xs text-rose-700">{row.errors.map((pesan, i) => <li key={i}>{pesan}</li>)}</ul>}
                            </li>)}
                        </ol>
                    </section>}

                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button type="button" disabled={previewLoading || importForm.processing} onClick={() => { setImportPreview(null); setShowImport(false); }} className="min-h-11 rounded-xl px-4 text-sm font-bold text-slate-600 hover:bg-slate-100 disabled:opacity-50">Batal</button>
                        <button type="button" onClick={() => void previewImport()} disabled={!importFile || previewLoading || importForm.processing} className="min-h-11 rounded-xl border border-blue-200 px-4 text-sm font-semibold text-blue-700 hover:bg-blue-50 disabled:opacity-50">{importPreview ? 'Periksa Ulang' : 'Periksa Berkas'}</button>
                        <button type="button" onClick={submitImport} disabled={!importPreview?.valid || previewLoading || importForm.processing} className="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl bg-blue-600 px-4 text-sm font-bold text-white hover:bg-blue-700 disabled:opacity-50">
                            <Upload className="w-4 h-4" /> {importForm.processing ? 'Mengimpor…' : `Simpan Impor ${sumberDana}`}
                        </button>
                    </div>
                </div>
            </Modal>

            <ConfirmDialog isOpen={deleteTarget !== null} onClose={() => setDeleteTarget(null)} onConfirm={confirmDelete} title="Hapus Barang" message={`Hapus barang "${deleteTarget?.nama_barang ?? ''}"? Tindakan ini tidak dapat dibatalkan.`} confirmText="Ya, Hapus" isDestructive />
        </AppLayout>
    );
}
