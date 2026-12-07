import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import { useEffect, useRef } from 'react';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import SekolahFilter from '@/Components/SekolahFilter';
import EmptyState from '@/Components/EmptyState';

interface BhpSettings {
    format_nomor: string;
    format_nomor_nota_permintaan: string | null;
    format_nomor_surat_permintaan: string | null;
    format_nomor_surat_penyaluran: string | null;
    format_nomor_bast: string | null;
    format_nomor_bap: string | null;
    format_nomor_stok_opname: string | null;
    format_nomor_buku_pengeluaran: string | null;
    format_nomor_buku_penyaluran: string | null;
}

const JENIS_DOKUMEN: { key: keyof BhpSettings; label: string }[] = [
    { key: 'format_nomor', label: 'Default (semua jenis)' },
    { key: 'format_nomor_nota_permintaan', label: 'Nota Permintaan Barang (NPB)' },
    { key: 'format_nomor_surat_permintaan', label: 'Surat Permintaan Barang (SPB)' },
    { key: 'format_nomor_surat_penyaluran', label: 'Surat Perintah Penyaluran (SPPB)' },
    { key: 'format_nomor_bast', label: 'BAST' },
    { key: 'format_nomor_bap', label: 'BAP' },
    { key: 'format_nomor_stok_opname', label: 'Stok Opname (SO)' },
    { key: 'format_nomor_buku_pengeluaran', label: 'Buku Pengeluaran (BPB)' },
    { key: 'format_nomor_buku_penyaluran', label: 'Buku Penyaluran (BP)' },
];

export default function Edit({ settings, sumberDana, sekolahId, sekolahOptions }: {
    settings: BhpSettings | null;
    sumberDana: string;
    sekolahId: string | null;
    sekolahOptions: { id: string; nama_sekolah: string; npsn: string | null }[];
}) {
    const initial = {
        sumber_dana: sumberDana,
        sekolah_id: sekolahId ?? '',
        format_nomor: settings?.format_nomor ?? '',
        format_nomor_nota_permintaan: settings?.format_nomor_nota_permintaan ?? '',
        format_nomor_surat_permintaan: settings?.format_nomor_surat_permintaan ?? '',
        format_nomor_surat_penyaluran: settings?.format_nomor_surat_penyaluran ?? '',
        format_nomor_bast: settings?.format_nomor_bast ?? '',
        format_nomor_bap: settings?.format_nomor_bap ?? '',
        format_nomor_stok_opname: settings?.format_nomor_stok_opname ?? '',
        format_nomor_buku_pengeluaran: settings?.format_nomor_buku_pengeluaran ?? '',
        format_nomor_buku_penyaluran: settings?.format_nomor_buku_penyaluran ?? '',
    };
    const form = useForm(initial);
    const activeKey = useRef(`${sumberDana}|${sekolahId ?? ''}`);

    useEffect(() => {
        const key = `${sumberDana}|${sekolahId ?? ''}`;
        if (activeKey.current === key) return;
        activeKey.current = key;
        form.setData(initial);
        form.clearErrors();
    }, [sumberDana, sekolahId, settings]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (form.processing) return;
        form.put(`/distribusi-bhp/settings?sumber_dana=${sumberDana}`, { preserveScroll: true });
    };

    return (
        <AppLayout title={`Settings BHP ${sumberDana}`}>
            <Head title={`Settings BHP ${sumberDana}`} />
            <div className="space-y-6">
                {sekolahOptions.length > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3">
                        <p className="text-sm text-slate-600">Format nomor dokumen disimpan per sekolah. Pilih sekolah untuk mengatur formatnya.</p>
                        <SekolahFilter options={sekolahOptions} value={sekolahId} />
                    </div>
                )}
                <div className="flex flex-col items-start justify-between gap-3 sm:flex-row sm:items-center">
                    <h1 className="text-lg font-bold text-slate-900">Format Nomor Dokumen {sumberDana}</h1>
                    <nav aria-label="Sumber dana pengaturan" className="flex gap-2" inert={form.processing}>
                        {['BOS', 'BOPD'].map((dana) => (
                            <Link key={dana} href={`/distribusi-bhp/settings?sumber_dana=${dana}${sekolahId ? `&sekolah_id=${sekolahId}` : ''}`} aria-current={dana === sumberDana ? 'page' : undefined} className={`inline-flex min-h-10 items-center px-3 rounded-xl text-sm font-bold border ${dana === sumberDana ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-600 border-slate-300 hover:bg-slate-50'}`}>
                                {dana}
                            </Link>
                        ))}
                    </nav>
                </div>

                {settings === null ? (
                    <EmptyState
                        title="Pilih sekolah terlebih dahulu"
                        description="Format nomor dokumen disimpan per sekolah. Pilih sekolah pada daftar di atas untuk melihat dan mengubah formatnya."
                    />
                ) : (
                <form onSubmit={submit} className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-4 sm:p-6">
                    <p className="text-sm text-slate-600">Format disimpan terpisah untuk BOS dan BOPD. Isi format default; format per jenis boleh dikosongkan untuk mengikuti default.</p>
                    <input type="hidden" name="sumber_dana" value={sumberDana} />
                    <fieldset disabled={form.processing} className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        {JENIS_DOKUMEN.map(({ key, label }) => (
                            <div key={key} className={key === 'format_nomor' ? 'md:col-span-2' : undefined}>
                                <FieldLabel htmlFor={`format-${key}`} label={label} required={key === 'format_nomor'}>
                                    <input id={`format-${key}`} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} aria-describedby="format-help" className="mt-1 w-full px-3 py-2 border border-slate-300 rounded-xl text-sm font-mono" placeholder={key === 'format_nomor' ? '{urut:3}/{kode}/{sumber_dana}/{bulan_romawi}/{tahun}' : 'Kosongkan untuk mengikuti format default'} />
                                </FieldLabel>
                                {form.errors[key] && <p role="alert" className="text-xs text-rose-600 mt-1">{form.errors[key]}</p>}
                            </div>
                        ))}
                    </fieldset>
                    <div id="format-help" className="rounded-xl border border-blue-200 bg-blue-50 p-4 space-y-2 text-xs text-blue-900">
                        <p>Setiap format yang diisi wajib memuat nomor urut: <code>{'{urut:1}'}</code>, <code>{'{urut:2}'}</code>, <code>{'{urut:3}'}</code>, atau <code>{'{urut:4}'}</code>. Angka menunjukkan jumlah digit.</p>
                        <p>Placeholder lain: <code>{'{kode}'}</code>, <code>{'{sumber_dana}'}</code>, <code>{'{bulan_romawi}'}</code>, <code>{'{bulan}'}</code>, <code>{'{tahun}'}</code>. Gunakan kurung kurawal berpasangan.</p>
                    </div>
                    <WajibNote />
                    {form.errors.sumber_dana && <p role="alert" className="text-xs text-rose-600">{form.errors.sumber_dana}</p>}
                    <p className="text-xs text-slate-500">Data penandatangan dikelola di <strong>Master Data · Penugasan Pegawai</strong>.</p>
                    <button type="submit" disabled={form.processing} className="min-h-11 w-full px-4 bg-blue-600 text-white rounded-xl text-sm font-bold hover:bg-blue-700 disabled:opacity-50 sm:w-auto">{form.processing ? 'Menyimpan...' : `Simpan Format ${sumberDana}`}</button>
                </form>
                )}
            </div>
        </AppLayout>
    );
}