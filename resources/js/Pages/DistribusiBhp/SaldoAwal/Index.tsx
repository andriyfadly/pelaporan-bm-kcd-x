import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import CardStat from '@/Components/CardStat';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import Modal from '@/Components/Modal';
import axios from 'axios';
import { useRef, useState } from 'react';
import { Boxes, Package, Wallet } from 'lucide-react';
import { formatRupiah } from '@/Utils/format';

interface SaldoAwalItem {
    id: string;
    penerimaan_id: string;
    barang_id: string;
    nama_barang: string | null;
    kode_barang: string | null;
    satuan: string | null;
    jumlah: number;
    harga_satuan: number;
    nilai_total: number;
}

interface ImportPreview {
    valid: boolean;
    sumber_dana: string;
    periode_tahun: number;
    rows: { baris: number; kolom: string[]; aksi: string; errors: string[] }[];
    errors: string[];
}


export default function Index({
    items,
    stats,
    sumberDana,
    periode,
    availablePeriods,
    barang,
}: {
    items: SaldoAwalItem[];
    stats: { total_barang: number; total_unit: number; total_nilai: number };
    sumberDana: string;
    periode: number;
    availablePeriods: number[];
    barang: { id: string; kode_barang: string | null; nama_barang: string; satuan: string | null }[];
}) {
    const tahunIni = new Date().getFullYear();
    const periods = Array.from(new Set([...availablePeriods, periode, tahunIni, tahunIni + 1])).sort((a, b) => b - a);

    const [hapus, setHapus] = useState<SaldoAwalItem | null>(null);
    const [file, setFile] = useState<File | null>(null);
    const fileInput = useRef<HTMLInputElement>(null);
    const [importError, setImportError] = useState<string | null>(null);
    const [importPreview, setImportPreview] = useState<ImportPreview | null>(null);
    const [previewLoading, setPreviewLoading] = useState<boolean>(false);
    const form = useForm({
        sumber_dana: sumberDana,
        periode_tahun: periode,
        details: [{ barang_id: '', jumlah: 1, harga_satuan: 0 }],
    });
    const importForm = useForm<{ file: File | null; sumber_dana: string; periode_tahun: number }>({
        file: null,
        sumber_dana: sumberDana,
        periode_tahun: periode,
    });

    // Selalu lewat prefix sumber dana: URL flat membuat sidebar berhenti
    // menyorot grup BOS/BOPD setelah periode diganti.
    const prefix = `/distribusi-bhp/${sumberDana.toLowerCase()}`;

    const pindah = (patch: Record<string, string | number>) =>
        router.get(`${prefix}/saldo-awal`, { periode, ...patch }, { preserveState: false });

    const updateRow = (patch: Partial<(typeof form.data.details)[number]>) =>
        form.setData('details', [{ ...form.data.details[0], ...patch }]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(`${prefix}/saldo-awal`, {
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = page.props.flash;
                if (flash && typeof flash === 'object' && 'success' in flash && flash.success) form.reset('details');
            },
        });
    };

    const previewImport = async (): Promise<void> => {
        if (!file || previewLoading || importForm.processing) return;
        setPreviewLoading(true);
        setImportError(null);
        const payload = new FormData();
        payload.append('file', file);
        payload.append('sumber_dana', sumberDana);
        payload.append('periode_tahun', String(periode));
        try {
            const response = await axios.post<ImportPreview>(`${prefix}/saldo-awal/import/preview`, payload, { headers: { Accept: 'application/json' } });
            if (typeof response.data?.valid !== 'boolean' || !Array.isArray(response.data.rows) || !Array.isArray(response.data.errors)) throw new Error('invalid-preview-response');
            setImportPreview(response.data);
        } catch (error: unknown) {
            const pesan = axios.isAxiosError<{ message?: string }>(error) ? error.response?.data.message : null;
            setImportError(pesan ?? 'Pratinjau gagal dimuat. Periksa koneksi lalu coba kembali.');
        } finally {
            setPreviewLoading(false);
        }
    };

    const simpanImport = (): void => {
        if (!file || !importPreview?.valid || importPreview.sumber_dana !== sumberDana || importPreview.periode_tahun !== periode || importForm.processing) return;
        setImportError(null);
        importForm.transform(() => ({ file, sumber_dana: sumberDana, periode_tahun: periode }));
        importForm.post(`${prefix}/saldo-awal/import`, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = page.props.flash;
                if (flash && typeof flash === 'object' && 'success' in flash && flash.success) {
                    setFile(null);
                    setImportPreview(null);
                    importForm.reset();
                    if (fileInput.current) fileInput.current.value = '';
                } else if (flash && typeof flash === 'object' && 'error' in flash && typeof flash.error === 'string') {
                    setImportError(flash.error);
                }
            },
        });
    };

    return (
        <AppLayout title="Saldo Awal BHP">
            <Head title="Saldo Awal BHP" />

            <div className="space-y-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900">Saldo Awal BHP ({sumberDana})</h1>
                        <p className="text-xs text-slate-500 mt-1">Posisi persediaan pada 1 Januari {periode}. Pilih tahun yang benar sebelum menambah atau mengimpor saldo.</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <label htmlFor="periode-saldo" className="sr-only">Periode</label>
                        <select
                            id="periode-saldo"
                            value={periode}
                            onChange={(e) => pindah({ periode: Number(e.target.value) })}
                            className="min-h-10 px-3 border border-slate-300 rounded-xl text-sm"
                        >
                            {periods.map((p) => (
                                <option key={p} value={p}>Periode {p}</option>
                            ))}
                        </select>
                    </div>
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <CardStat label="Jumlah Barang" value={stats.total_barang} icon={<Package className="w-5 h-5" />} color="blue" />
                    <CardStat label="Total Unit" value={stats.total_unit} icon={<Boxes className="w-5 h-5" />} color="amber" />
                    <CardStat label="Total Nilai Saldo" value={formatRupiah(stats.total_nilai)} icon={<Wallet className="w-5 h-5" />} color="emerald" />
                </div>

                <form onSubmit={submit} className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-4 sm:p-6">
                    <h2 className="text-sm font-bold text-slate-900">Tambah Saldo Awal {periode}</h2>
                    <WajibNote />
                    <div className="grid grid-cols-1 gap-3 xl:grid-cols-4">
                        <div className="xl:col-span-2">
                            <FieldLabel htmlFor="saldo-barang" label="Barang" required>{null}</FieldLabel>
                            <select
                                id="saldo-barang"
                                value={form.data.details[0].barang_id}
                                onChange={(e) => updateRow({ barang_id: e.target.value })}
                                className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm"
                            >
                                <option value="">Pilih barang...</option>
                                {barang.map((b) => (
                                    <option key={b.id} value={b.id}>{b.nama_barang} ({b.satuan})</option>
                                ))}
                            </select>
                        </div>
                        <div>
                            <FieldLabel htmlFor="saldo-jumlah" label="Jumlah" required>{null}</FieldLabel>
                            <input
                                id="saldo-jumlah"
                                type="number"
                                min={1}
                                placeholder="Minimal 1"
                                value={form.data.details[0].jumlah}
                                onChange={(e) => updateRow({ jumlah: Number(e.target.value) })}
                                className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm"
                            />
                        </div>
                        <div>
                            <FieldLabel htmlFor="saldo-harga" label="Harga Satuan (Rp)" required>{null}</FieldLabel>
                            <input
                                id="saldo-harga"
                                type="number"
                                min={0}
                                placeholder="Contoh: 25000"
                                value={form.data.details[0].harga_satuan}
                                onChange={(e) => updateRow({ harga_satuan: Number(e.target.value) })}
                                className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm"
                            />
                        </div>
                    </div>
                    {Object.keys(form.errors).length > 0 && (
                        <ul className="text-xs text-rose-600 list-disc list-inside space-y-1">
                            {Object.values(form.errors).map((pesan, i) => (
                                <li key={i}>{pesan}</li>
                            ))}
                        </ul>
                    )}
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="min-h-11 w-full px-4 bg-blue-600 text-white rounded-xl text-sm font-bold disabled:opacity-50 sm:w-auto"
                    >
                        {form.processing ? 'Menyimpan…' : `Simpan Saldo Awal ${periode}`}
                    </button>
                </form>

                <div className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-4 sm:p-6">
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 className="text-sm font-bold text-slate-900">Import Saldo Awal</h2>
                            <p className="text-xs text-slate-500 mt-1">
                                Excel .xlsx/.xls, maksimal 10 MB dan 2.000 baris. Satu baris tidak valid membatalkan seluruh impor. Tujuan: {sumberDana}, tahun {periode}.
                            </p>
                        </div>
                        <a
                            href={`${prefix}/saldo-awal/template`}
                            className="inline-flex min-h-10 shrink-0 items-center justify-center px-3 text-sm font-semibold text-blue-600 border border-blue-200 rounded-xl"
                        >
                            Unduh Template
                        </a>
                    </div>

                    <label htmlFor="saldo-import-file" className="block text-sm font-semibold text-slate-700">Berkas Excel saldo awal</label>
                    <input
                        ref={fileInput}
                        id="saldo-import-file"
                        disabled={previewLoading || importForm.processing}
                        type="file"
                        accept=".xlsx,.xls"
                        aria-label="Berkas Excel saldo awal"
                        onChange={(e) => { setFile(e.target.files?.[0] ?? null); setImportPreview(null); setImportError(null); importForm.clearErrors(); }}
                        className="block w-full rounded-xl border border-slate-300 bg-white text-sm text-slate-600 file:mr-3 file:px-3 file:py-2 file:rounded-xl file:border-0 file:bg-slate-100 file:text-sm file:font-semibold"
                    />

                    <button type="button" disabled={!file || previewLoading || importForm.processing} onClick={() => void previewImport()} className="min-h-11 rounded-xl bg-blue-600 px-4 text-sm font-bold text-white hover:bg-blue-700 disabled:opacity-50">{previewLoading ? 'Memeriksa…' : `Periksa Berkas untuk Tahun ${periode}`}</button>
                    {previewLoading && <progress aria-label="Memeriksa berkas saldo awal" className="h-2 w-full" />}
                    {importError && <p role="alert" className="text-sm text-rose-700">{importError}</p>}

                    {Object.keys(importForm.errors).length > 0 && (
                        <ul className="text-xs text-rose-600 list-disc list-inside space-y-1">
                            {Object.values(importForm.errors).map((pesan, i) => (
                                <li key={i}>{pesan}</li>
                            ))}
                        </ul>
                    )}
                </div>

                <Modal isOpen={importPreview !== null} onClose={() => { if (!importForm.processing) setImportPreview(null); }} title={`Pratinjau Saldo Awal (${sumberDana}, ${periode})`} maxWidth="3xl" closeDisabled={importForm.processing}>
                    {importPreview && <div className="space-y-4">
                        <p className="break-words text-sm font-semibold text-slate-800">{file?.name} · {importPreview.rows.length} baris · {importPreview.sumber_dana} · Tahun {importPreview.periode_tahun}</p>
                        <p className="text-xs text-slate-600">Belum ada saldo disimpan. Berkas asli diperiksa ulang saat simpan; tidak ada baris gagal yang dilewati.</p>
                        {importPreview.errors.length > 0 && <details open className="rounded-xl border border-rose-200 p-3 text-sm text-rose-700"><summary className="min-h-11 font-semibold">{importPreview.errors.length} kesalahan, perbaiki berkas sebelum simpan</summary><ul className="max-h-48 list-disc space-y-1 overflow-y-auto pl-5">{importPreview.errors.map((pesan, i) => <li key={i}>{pesan}</li>)}</ul></details>}
                        <ol className="max-h-80 space-y-3 overflow-y-auto rounded-xl border border-slate-200 p-3">
                            {importPreview.rows.map((row) => <li key={row.baris} className="space-y-2 border-b border-slate-100 pb-3 last:border-b-0"><p className="text-sm font-semibold text-slate-800">Baris Excel {row.baris} · {row.errors.length ? 'Perlu perbaikan' : row.aksi}</p><dl className="grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">{['Kode Barang', 'Nama Barang', 'Jumlah', 'Harga Satuan (Rp)', 'Merek/Tipe', 'Keterangan'].map((label, index) => <div key={label} className="min-w-0"><dt className="text-xs text-slate-500">{label}</dt><dd className="break-words text-slate-800">{row.kolom[index] || '(kosong)'}</dd></div>)}</dl>{row.errors.length > 0 && <ul className="list-disc pl-5 text-xs text-rose-700">{row.errors.map((pesan, i) => <li key={i}>{pesan}</li>)}</ul>}</li>)}
                        </ol>
                        {importError && <p role="alert" className="text-sm text-rose-700">{importError}</p>}
                        {Object.values(importForm.errors).map((pesan, i) => <p role="alert" key={i} className="text-sm text-rose-700">{pesan}</p>)}
                        {importForm.processing && <div role="status" className="space-y-2 text-sm text-blue-800"><p>Memvalidasi ulang dan menyimpan seluruh saldo awal…</p><progress aria-label="Menyimpan saldo awal" className="h-2 w-full" /></div>}
                        <div className="flex flex-wrap justify-end gap-2"><button type="button" disabled={importForm.processing} onClick={() => setImportPreview(null)} className="min-h-11 rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50">Batal</button><button type="button" onClick={simpanImport} disabled={!importPreview.valid || importForm.processing} className="min-h-11 rounded-xl bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50">{importForm.processing ? 'Mengimpor…' : `Simpan Saldo Awal ${periode}`}</button></div>
                    </div>}
                </Modal>

                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    {items.length === 0 ? (
                        <EmptyState title="Belum ada saldo awal" description={`Belum ada saldo awal ${sumberDana} periode ${periode}.`} />
                    ) : (
                        <>
                            <ul className="md:hidden divide-y divide-slate-100">
                                {items.map((item) => (
                                    <li key={item.id} className="p-4 space-y-2">
                                        <div>
                                            <div className="font-semibold text-slate-900 break-words">{item.nama_barang ?? '-'}</div>
                                            <div className="text-xs text-slate-500 font-mono">{item.kode_barang ?? '-'}</div>
                                        </div>
                                        <dl className="grid grid-cols-3 gap-2 text-xs">
                                            <div>
                                                <dt className="text-slate-500">Jumlah</dt>
                                                <dd className="font-semibold text-slate-800">{item.jumlah} {item.satuan ?? ''}</dd>
                                            </div>
                                            <div>
                                                <dt className="text-slate-500">Harga</dt>
                                                <dd className="text-slate-800">{formatRupiah(item.harga_satuan ?? 0)}</dd>
                                            </div>
                                            <div className="text-right">
                                                <dt className="text-slate-500">Nilai Total</dt>
                                                <dd className="font-semibold text-slate-800">{formatRupiah(item.nilai_total ?? 0)}</dd>
                                            </div>
                                        </dl>
                                        <button
                                            type="button"
                                            onClick={() => setHapus(item)}
                                            className="min-h-10 w-full rounded-xl text-sm font-semibold text-rose-600 border border-rose-200"
                                        >
                                            Hapus
                                        </button>
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-slate-50 text-slate-500 uppercase text-xs">
                                        <tr>
                                            <th className="text-left py-3 px-4">Kode</th>
                                            <th className="text-left py-3 px-4">Nama Barang</th>
                                            <th className="text-right py-3 px-4">Jumlah</th>
                                            <th className="text-right py-3 px-4">Harga Satuan</th>
                                            <th className="text-right py-3 px-4">Nilai Total</th>
                                            <th className="text-left py-3 px-4">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {items.map((item) => (
                                            <tr key={item.id}>
                                                <td className="py-3 px-4 text-slate-500">{item.kode_barang ?? '-'}</td>
                                                <td className="py-3 px-4 font-medium text-slate-900">{item.nama_barang ?? '-'}</td>
                                                <td className="py-3 px-4 text-right">{item.jumlah} {item.satuan ?? ''}</td>
                                                <td className="py-3 px-4 text-right">{formatRupiah(item.harga_satuan ?? 0)}</td>
                                                <td className="py-3 px-4 text-right font-semibold">{formatRupiah(item.nilai_total ?? 0)}</td>
                                                <td className="py-3 px-4">
                                                    <button
                                                        type="button"
                                                        onClick={() => setHapus(item)}
                                                        className="inline-flex min-h-9 items-center px-3 text-rose-600 border border-rose-200 rounded-xl text-sm font-semibold"
                                                    >
                                                        Hapus
                                                    </button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                </div>
            </div>

            <ConfirmDialog
                isOpen={hapus !== null}
                onClose={() => setHapus(null)}
                onConfirm={() => {
                    if (hapus) router.delete(`${prefix}/saldo-awal/${hapus.id}`, { preserveScroll: true });
                }}
                title="Hapus Saldo Awal"
                message={
                    hapus
                        ? `Hapus saldo awal ${hapus.nama_barang ?? ''}? Stok fisik akan berkurang ${hapus.jumlah} ${hapus.satuan ?? ''}. Tindakan ini tidak dapat dibatalkan.`
                        : ''
                }
                confirmText="Hapus"
            />
        </AppLayout>
    );
}
