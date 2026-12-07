import { Head, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import Modal from '@/Components/Modal';
import Pagination from '@/Components/Pagination';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import { Pencil, Plus, Trash2, Truck } from 'lucide-react';
import SekolahFilter from '@/Components/SekolahFilter';

interface PenyediaItem {
    id: string;
    nama: string;
    alamat: string | null;
    telepon: string | null;
    email: string | null;
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

export default function Index({ items, sekolahId, sekolahOptions }: {
    items: Paginated<PenyediaItem>;
    sekolahId: string | null;
    sekolahOptions: { id: string; nama_sekolah: string; npsn: string | null }[];
}) {
    const { auth } = usePage<{ auth: { user: { permissions: string[] } | null } }>().props;
    const canManage = auth.user?.permissions.includes('kelola-penyedia-bhp') ?? false;
    const [showCreate, setShowCreate] = useState(false);
    const [editTarget, setEditTarget] = useState<PenyediaItem | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<PenyediaItem | null>(null);

    const createForm = useForm({ nama: '', alamat: '', telepon: '', email: '', sekolah_id: sekolahId ?? '' });
    const deleteForm = useForm({});

    const submitCreate = (e: React.FormEvent) => {
        e.preventDefault();
        if (createForm.processing) return;
        createForm.post('/distribusi-bhp/penyedia', {
            preserveScroll: true,
            onSuccess: (page) => {
                const responseFlash = page.props.flash;
                if (!responseFlash || typeof responseFlash !== 'object' || !('success' in responseFlash) || !responseFlash.success) return;
                createForm.reset();
                setShowCreate(false);
            },
        });
    };

    const editForm = useForm({ nama: '', alamat: '', telepon: '', email: '', sekolah_id: sekolahId ?? '' });

    const openEdit = (item: PenyediaItem) => {
        setEditTarget(item);
        editForm.clearErrors();
        editForm.setData({
            nama: item.nama,
            alamat: item.alamat ?? '',
            telepon: item.telepon ?? '',
            email: item.email ?? '',
        });
    };

    const submitEdit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editTarget || editForm.processing) return;
        editForm.put(`/distribusi-bhp/penyedia/${editTarget.id}`, {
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
        deleteForm.delete(`/distribusi-bhp/penyedia/${deleteTarget.id}`, { preserveScroll: true });
    };

    return (
        <AppLayout title="Penyedia BHP">
            <Head title="Penyedia BHP" />
            {sekolahOptions.length > 0 && (
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-4 py-3">
                    <p className="text-sm text-slate-600">Penyedia dipisah per sekolah. Pilih sekolah untuk melihat dan mengubah datanya.</p>
                    <SekolahFilter options={sekolahOptions} value={sekolahId} />
                </div>
            )}

            <div className="space-y-6">
                <div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 flex items-center gap-2">
                            <Truck className="w-5 h-5 text-blue-600" /> Penyedia
                        </h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Data rekanan/supplier untuk pengisian dokumen penerimaan barang.
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={() => setShowCreate(true)}
                        className="inline-flex shrink-0 items-center gap-1.5 px-4 py-2.5 bg-blue-600 text-white rounded-xl text-sm font-bold hover:bg-blue-700 transition"
                        hidden={!canManage}
                    >
                        <Plus className="w-4 h-4" /> Tambah Penyedia
                    </button>
                </div>

                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    {items.data.length === 0 ? (
                        <EmptyState
                            title="Belum Ada Penyedia"
                            description="Tambahkan rekanan/supplier agar bisa dipilih saat mencatat penerimaan barang."
                        />
                    ) : (
                        <>
                            <ul className="md:hidden divide-y divide-slate-100">
                                {items.data.map((item) => (
                                    <li key={item.id} className="p-4 space-y-3">
                                        <div>
                                            <div className="font-semibold text-slate-800 break-words">{item.nama}</div>
                                            <div className="text-xs text-slate-500 break-words">{item.alamat ?? '-'}</div>
                                        </div>
                                        <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                            <dt className="text-slate-500">Telepon</dt>
                                            <dd className="text-right text-slate-700">{item.telepon ?? '-'}</dd>
                                            <dt className="text-slate-500">Email</dt>
                                            <dd className="text-right break-all text-slate-700">{item.email ?? '-'}</dd>
                                        </dl>
                                        <div className="grid grid-cols-2 gap-2">
                                            <button
                                                type="button"
                                                onClick={() => openEdit(item)}
                                                hidden={!canManage}
                                                className="inline-flex min-h-10 items-center justify-center gap-1 border border-slate-300 rounded-xl text-sm font-bold text-slate-600"
                                            >
                                                <Pencil className="w-3.5 h-3.5" /> Edit
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setDeleteTarget(item)}
                                                className="inline-flex min-h-10 items-center justify-center gap-1 border border-rose-200 rounded-xl text-sm font-bold text-rose-600"
                                                hidden={!canManage}
                                                disabled={deleteForm.processing}
                                            >
                                                <Trash2 className="w-3.5 h-3.5" /> Hapus
                                            </button>
                                        </div>
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-slate-50 text-slate-500 uppercase text-xs">
                                        <tr>
                                            <th className="text-left py-3 px-4">Nama</th>
                                            <th className="text-left py-3 px-4">Alamat</th>
                                            <th className="text-left py-3 px-4">Telepon</th>
                                            <th className="text-left py-3 px-4">Email</th>
                                            <th className="text-right py-3 px-4 w-40">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {items.data.map((item) => (
                                            <tr key={item.id}>
                                                <td className="py-3 px-4 font-medium text-slate-800">{item.nama}</td>
                                                <td className="py-3 px-4 text-slate-600">{item.alamat ?? '-'}</td>
                                                <td className="py-3 px-4">{item.telepon ?? '-'}</td>
                                                <td className="py-3 px-4">{item.email ?? '-'}</td>
                                                <td className="py-3 px-4">
                                                    <div className="flex items-center justify-end gap-2">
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

            <Modal isOpen={showCreate} onClose={() => { if (!createForm.processing) setShowCreate(false); }} title="Tambah Penyedia" maxWidth="2xl">
                <form onSubmit={submitCreate} className="space-y-4">
                    <fieldset disabled={createForm.processing} className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div className="sm:col-span-2">
                            <FieldLabel htmlFor="create-penyedia-nama" label="Nama" required children={null} className="block text-xs font-bold uppercase text-slate-500 mb-1" />
                            <input id="create-penyedia-nama" value={createForm.data.nama} onChange={(e) => createForm.setData('nama', e.target.value)} placeholder="cth. CV Sumber Rejeki" className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {createForm.errors.nama && <p className="text-xs text-rose-600 mt-1">{createForm.errors.nama}</p>}
                        </div>
                        <div className="sm:col-span-2">
                            <label htmlFor="create-penyedia-alamat" className="block text-xs font-bold uppercase text-slate-500 mb-1">Alamat</label>
                            <input id="create-penyedia-alamat" value={createForm.data.alamat} onChange={(e) => createForm.setData('alamat', e.target.value)} placeholder="cth. Jl. Merdeka No. 10, Bandung" className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {createForm.errors.alamat && <p className="text-xs text-rose-600 mt-1">{createForm.errors.alamat}</p>}
                        </div>
                        <div>
                            <label htmlFor="create-penyedia-telepon" className="block text-xs font-bold uppercase text-slate-500 mb-1">Telepon</label>
                            <input id="create-penyedia-telepon" type="tel" autoComplete="tel" value={createForm.data.telepon} onChange={(e) => createForm.setData('telepon', e.target.value)} placeholder="cth. 0812-3456-7890" className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {createForm.errors.telepon && <p className="text-xs text-rose-600 mt-1">{createForm.errors.telepon}</p>}
                        </div>
                        <div>
                            <label htmlFor="create-penyedia-email" className="block text-xs font-bold uppercase text-slate-500 mb-1">Email</label>
                            <input id="create-penyedia-email" inputMode="email" autoComplete="email" value={createForm.data.email} onChange={(e) => createForm.setData('email', e.target.value)} placeholder="cth. supplier@contoh.co.id" className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {createForm.errors.email && <p className="text-xs text-rose-600 mt-1">{createForm.errors.email}</p>}
                        </div>
                    </fieldset>
                    <WajibNote />
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button type="button" disabled={createForm.processing} onClick={() => setShowCreate(false)} className="min-h-10 px-4 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl disabled:opacity-50">
                            Batal
                        </button>
                        <button type="submit" disabled={createForm.processing} className="inline-flex min-h-11 items-center justify-center gap-1.5 px-4 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl disabled:opacity-50">
                            <Plus className="w-4 h-4" /> {createForm.processing ? 'Menambahkan...' : 'Tambah Penyedia'}
                        </button>
                    </div>
                </form>
            </Modal>

            <Modal isOpen={editTarget !== null} onClose={() => { if (!editForm.processing) setEditTarget(null); }} title="Edit Penyedia" maxWidth="2xl">
                <form onSubmit={submitEdit} className="space-y-4">
                    <fieldset disabled={editForm.processing} className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div className="sm:col-span-2">
                            <FieldLabel htmlFor="edit-penyedia-nama" label="Nama" required children={null} className="block text-xs font-bold uppercase text-slate-500 mb-1" />
                            <input id="edit-penyedia-nama" value={editForm.data.nama} onChange={(e) => editForm.setData('nama', e.target.value)} placeholder="cth. CV Sumber Rejeki" className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {editForm.errors.nama && <p className="text-xs text-rose-600 mt-1">{editForm.errors.nama}</p>}
                        </div>
                        <div className="sm:col-span-2">
                            <label htmlFor="edit-penyedia-alamat" className="block text-xs font-bold uppercase text-slate-500 mb-1">Alamat</label>
                            <input id="edit-penyedia-alamat" value={editForm.data.alamat} onChange={(e) => editForm.setData('alamat', e.target.value)} placeholder="cth. Jl. Merdeka No. 10, Bandung" className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {editForm.errors.alamat && <p className="text-xs text-rose-600 mt-1">{editForm.errors.alamat}</p>}
                        </div>
                        <div>
                            <label htmlFor="edit-penyedia-telepon" className="block text-xs font-bold uppercase text-slate-500 mb-1">Telepon</label>
                            <input id="edit-penyedia-telepon" type="tel" autoComplete="tel" value={editForm.data.telepon} onChange={(e) => editForm.setData('telepon', e.target.value)} placeholder="cth. 0812-3456-7890" className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {editForm.errors.telepon && <p className="text-xs text-rose-600 mt-1">{editForm.errors.telepon}</p>}
                        </div>
                        <div>
                            <label htmlFor="edit-penyedia-email" className="block text-xs font-bold uppercase text-slate-500 mb-1">Email</label>
                            <input id="edit-penyedia-email" inputMode="email" autoComplete="email" value={editForm.data.email} onChange={(e) => editForm.setData('email', e.target.value)} placeholder="cth. supplier@contoh.co.id" className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {editForm.errors.email && <p className="text-xs text-rose-600 mt-1">{editForm.errors.email}</p>}
                        </div>
                    </fieldset>
                    <WajibNote />
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button type="button" disabled={editForm.processing} onClick={() => setEditTarget(null)} className="min-h-10 px-4 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl disabled:opacity-50">
                            Batal
                        </button>
                        <button type="submit" disabled={editForm.processing} className="min-h-11 px-4 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl disabled:opacity-50">
                            {editForm.processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                        </button>
                    </div>
                </form>
            </Modal>

            <ConfirmDialog
                isOpen={deleteTarget !== null}
                onClose={() => setDeleteTarget(null)}
                onConfirm={confirmDelete}
                title="Hapus Penyedia"
                message={`Hapus penyedia "${deleteTarget?.nama ?? ''}"? Tindakan ini tidak dapat dibatalkan.`}
                confirmText="Ya, Hapus"
                isDestructive
            />
        </AppLayout>
    );
}
