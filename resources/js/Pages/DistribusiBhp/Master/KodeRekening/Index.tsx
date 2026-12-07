import { Head, useForm, usePage, router } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@/Components/EmptyState';
import Pagination from '@/Components/Pagination';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import { useState } from 'react';
import { Save, Loader2 } from 'lucide-react';
import SekolahFilter from '@/Components/SekolahFilter';

interface KodeRekeningItem {
    id: string;
    kode: string;
    nama: string;
    sumber_dana: string;
    kode_barang?: string | null;
    uraian_kode_barang?: string | null;
}

interface KodeBarangOption {
    kode: string;
    uraian: string;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

export default function Index({ items, sumberDana, kodeBarangOptions, sekolahId, sekolahOptions }: {
    items: Paginated<KodeRekeningItem>;
    sumberDana: string;
    kodeBarangOptions: KodeBarangOption[];
    sekolahId: string | null;
    sekolahOptions: { id: string; nama_sekolah: string; npsn: string | null }[];
}) {
    const prefix = `/distribusi-bhp/${sumberDana.toLowerCase()}`;
    const { auth } = usePage<{ auth: { user: { permissions: string[] } | null } }>().props;
    const permissions = auth.user?.permissions ?? [];
    const canCreate = permissions.includes('kelola-master-bhp');
    const canAssign = permissions.includes('assign-kode-rekening-bhp');

    const form = useForm({ kode: '', nama: '', sumber_dana: sumberDana, sekolah_id: sekolahId ?? '', kode_barang: '', uraian_kode_barang: '' });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (form.processing) return;
        form.post(`${prefix}/master/kode-rekening`, {
            preserveScroll: true,
            onSuccess: (page) => {
                const responseFlash = page.props.flash;
                if (!responseFlash || typeof responseFlash !== 'object' || !('success' in responseFlash) || !responseFlash.success) return;
                form.reset('kode', 'nama', 'kode_barang', 'uraian_kode_barang');
            },
        });
    };

    const [assign, setAssign] = useState<Record<string, { kode_barang: string; uraian_kode_barang: string }>>({});
    const [saving, setSaving] = useState(false);

    const handleAssign = (id: string, kode: string) => {
        const opt = kodeBarangOptions.find(o => o.kode === kode);
        setAssign(previous => {
            const next = { ...previous };
            if (kode) next[id] = { kode_barang: kode, uraian_kode_barang: opt?.uraian ?? '' };
            else delete next[id];
            return next;
        });
    };

    const saveAssign = () => {
        const vals = Object.entries(assign).map(([id, v]) => ({ id, ...v }));
        if (!vals.length || saving) return;
        setSaving(true);
        setAssignErrors({});
        router.post(`${prefix}/master/kode-rekening/batch-assign`, { sumber_dana: sumberDana, sekolah_id: sekolahId, assignments: vals }, {
            preserveScroll: true,
            onSuccess: (page) => {
                const responseFlash = page.props.flash;
                if (!responseFlash || typeof responseFlash !== 'object' || !('success' in responseFlash) || !responseFlash.success) return;
                setAssign({});
            },
            onError: (errors) => {
                const nextErrors: Record<string, string> = {};
                for (const [key, message] of Object.entries(errors)) {
                    const match = /^assignments\.(\d+)\./.exec(key);
                    const id = match ? vals[Number(match[1])]?.id : undefined;
                    nextErrors[id ?? 'assignments'] = message;
                }
                setAssignErrors(nextErrors);
            },
            onFinish: () => setSaving(false),
        });
    };

    const [assignErrors, setAssignErrors] = useState<Record<string, string>>({});
    const hasLocalAssignments = Object.keys(assign).length > 0;

    return (
        <AppLayout title="Kode Rekening BHP">
            <Head title="Kode Rekening BHP" />
            {sekolahOptions.length > 0 && (
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3">
                    <p className="text-sm text-slate-600">Kode rekening dipisah per sekolah. Pilih sekolah untuk melihat dan mengubah datanya.</p>
                    <SekolahFilter options={sekolahOptions} value={sekolahId} />
                </div>
            )}

            <div className="space-y-6">
                <div className="flex items-center justify-between">
                    <h1 className="text-lg font-bold text-slate-900">Kode Rekening BHP {sumberDana}</h1>
                </div>

                {canCreate && (
                    <form onSubmit={submit} className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-4 sm:p-6">
                        <fieldset disabled={form.processing} className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 items-end">
                            <div>
                                <FieldLabel htmlFor="kode-rekening-kode" label="Kode" required>
                                    <input id="kode-rekening-kode" value={form.data.kode} onChange={(e) => form.setData('kode', e.target.value)} placeholder="Contoh: 5.1.02.01.01.0001" className="mt-1 w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                                </FieldLabel>
                                {form.errors.kode && <p className="text-xs text-rose-600 mt-1">{form.errors.kode}</p>}
                            </div>
                            <div>
                                <FieldLabel htmlFor="kode-rekening-nama" label="Nama" required>
                                    <input id="kode-rekening-nama" value={form.data.nama} onChange={(e) => form.setData('nama', e.target.value)} placeholder="Contoh: belanja alat tulis kantor" className="mt-1 w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                                </FieldLabel>
                                {form.errors.nama && <p className="text-xs text-rose-600 mt-1">{form.errors.nama}</p>}
                            </div>
                            <div>
                                <label htmlFor="kode-rekening-barang" className="block text-xs font-semibold text-slate-600 mb-1">Kode Barang (opsional)</label>
                                <select id="kode-rekening-barang" value={form.data.kode_barang} onChange={(e) => {
                                    const selected = kodeBarangOptions.find(o => o.kode === e.target.value);
                                    form.setData({ ...form.data, kode_barang: e.target.value, uraian_kode_barang: selected?.uraian ?? '' });
                                }} className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm bg-white">
                                    <option value="">Belum ditentukan</option>
                                    {kodeBarangOptions.map((o) => <option key={o.kode} value={o.kode}>{o.kode} · {o.uraian}</option>)}
                                </select>
                                {form.errors.kode_barang && <p className="text-xs text-rose-600 mt-1">{form.errors.kode_barang}</p>}
                            </div>
                            <button type="submit" disabled={form.processing} className="min-h-11 px-4 bg-blue-600 text-white rounded-xl text-sm font-bold hover:bg-blue-700 disabled:opacity-50">{form.processing ? 'Menambahkan...' : 'Tambah Kode Rekening'}</button>
                        </fieldset>
                        {form.errors.sumber_dana && <p className="text-xs text-rose-600">{form.errors.sumber_dana}</p>}
                        <WajibNote />
                    </form>
                )}

                {canAssign && hasLocalAssignments && (
                    <div className="rounded-xl border border-blue-200 bg-blue-50 p-4 space-y-3">
                        <p className="text-sm text-blue-900">Simpan pilihan kode barang sebelum pindah halaman. Batalkan pilihan untuk membuka navigasi halaman kembali.</p>
                        {assignErrors.assignments && <p role="alert" className="text-sm text-rose-600">{assignErrors.assignments}</p>}
                        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <button type="button" disabled={saving} onClick={() => { setAssign({}); setAssignErrors({}); }} className="min-h-10 px-4 border border-blue-300 rounded-xl text-sm font-bold text-blue-800 hover:bg-blue-100 disabled:opacity-50">Batalkan Pilihan</button>
                            <button type="button" onClick={saveAssign} disabled={saving} className="inline-flex min-h-11 items-center justify-center gap-2 px-4 bg-blue-600 text-white rounded-xl text-sm font-bold hover:bg-blue-700 disabled:opacity-50">
                                {saving ? <Loader2 className="h-4 w-4 animate-spin motion-reduce:animate-none" /> : <Save className="h-4 w-4" />}
                                {saving ? 'Menyimpan...' : `Simpan ${Object.keys(assign).length} Pilihan`}
                            </button>
                        </div>
                    </div>
                )}

                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    {items.data.length === 0 ? (
                        <EmptyState
                            title="Belum Ada Kode Rekening"
                            description={`Belum ada kode rekening untuk sumber dana ${sumberDana}.`}
                        />
                    ) : (
                        <>
                            <ul className="md:hidden divide-y divide-slate-100">
                                {items.data.map((item) => (
                                    <li key={item.id} className="p-4 space-y-2">
                                        <div>
                                            <div className="font-mono text-sm font-semibold text-slate-800">{item.kode}</div>
                                            <div className="text-sm text-slate-600 break-words">{item.nama}</div>
                                        </div>
                                        <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                            <dt className="text-slate-500">Kode Barang</dt>
                                            <dd className="text-right font-mono text-slate-700">{item.kode_barang ?? '—'}</dd>
                                            <dt className="text-slate-500">Sumber Dana</dt>
                                            <dd className="text-right text-slate-700">{item.sumber_dana}</dd>
                                        </dl>
                                        {canAssign && !item.kode_barang && (
                                            <div>
                                                <label htmlFor={`assign-mobile-${item.id}`} className="block text-xs font-semibold text-slate-500 mb-1">
                                                    Assign Kode Barang
                                                </label>
                                                <select
                                                    id={`assign-mobile-${item.id}`}
                                                    value={assign[item.id]?.kode_barang ?? ''}
                                                    onChange={(e) => handleAssign(item.id, e.target.value)}
                                                    disabled={saving}
                                                    className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm bg-white"
                                                >
                                                    <option value="">— Pilih —</option>
                                                    {kodeBarangOptions.map((o) => (
                                                        <option key={o.kode} value={o.kode}>{o.kode} — {o.uraian}</option>
                                                    ))}
                                                </select>
                                                {assignErrors[item.id] && <p role="alert" className="mt-1 text-xs text-rose-600">{assignErrors[item.id]}</p>}
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-slate-50 text-slate-500 uppercase text-xs">
                                        <tr>
                                            <th className="text-left py-3 px-4">Kode</th>
                                            <th className="text-left py-3 px-4">Nama</th>
                                            <th className="text-left py-3 px-4">Kode Barang</th>
                                            <th className="text-left py-3 px-4">Uraian Barang</th>
                                            <th className="text-left py-3 px-4">Sumber Dana</th>
                                            {canAssign && <th className="text-left py-3 px-4">Assign</th>}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {items.data.map((item) => (
                                            <tr key={item.id}>
                                                <td className="py-3 px-4 font-mono text-slate-700">{item.kode}</td>
                                                <td className="py-3 px-4">{item.nama}</td>
                                                <td className="py-3 px-4 font-mono text-xs text-slate-500">{item.kode_barang ?? '—'}</td>
                                                <td className="py-3 px-4 text-xs text-slate-500">{item.uraian_kode_barang ?? '—'}</td>
                                                <td className="py-3 px-4">{item.sumber_dana}</td>
                                                {canAssign && (
                                                    <td className="py-3 px-4">
                                                        {item.kode_barang ? (
                                                            <span className="text-xs text-emerald-700 font-medium">✓ Sudah</span>
                                                        ) : (
                                                            <select
                                                                aria-label={`Assign kode barang untuk ${item.kode}`}
                                                                value={assign[item.id]?.kode_barang ?? ''}
                                                                onChange={(e) => handleAssign(item.id, e.target.value)}
                                                                className="w-full px-2 py-1.5 border border-slate-300 rounded-lg text-xs bg-white"
                                                                disabled={saving}
                                                            >
                                                                <option value="">— Pilih —</option>
                                                                {kodeBarangOptions.map((o) => (
                                                                    <option key={o.kode} value={o.kode}>{o.kode} — {o.uraian}</option>
                                                                ))}
                                                            </select>
                                                        )}
                                                        {assignErrors[item.id] && <p role="alert" className="mt-1 text-xs text-rose-600">{assignErrors[item.id]}</p>}
                                                    </td>
                                                )}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                    <div className="border-t border-slate-100 px-4" inert={hasLocalAssignments || saving}>
                        <Pagination links={items.links} total={items.total} />
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}