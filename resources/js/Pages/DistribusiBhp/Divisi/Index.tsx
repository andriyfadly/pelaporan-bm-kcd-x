import { Head, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import Modal from '@/Components/Modal';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import { Building2, Eye, EyeOff, KeyRound, Pencil, Power, Trash2, UserPlus } from 'lucide-react';

interface OperatorDivisi {
    id: string;
    name: string;
    username: string;
    is_active: boolean;
}

interface KoordinatorRingkas {
    pegawai_id: string;
    nama: string;
    nip: string | null;
    jabatan: string;
}

interface PegawaiRingkas {
    id: string;
    nama: string;
    nip: string | null;
}

interface DivisiItem {
    id: string;
    nama: string;
    koordinator: KoordinatorRingkas | null;
    users: OperatorDivisi[];
    pengajuan_count: number;
}

export default function Index({ divisis, pegawaiList, npsn }: { divisis: DivisiItem[]; pegawaiList: PegawaiRingkas[]; npsn: string | null }) {
    const { auth } = usePage<{ auth: { user: { id: string } | null } }>().props;
    const [resetTarget, setResetTarget] = useState<OperatorDivisi | null>(null);
    const [showPassword, setShowPassword] = useState(false);
    const [showCreate, setShowCreate] = useState(false);

    const {
        data,
        setData,
        post,
        processing,
        errors,
        reset,
    } = useForm({
        nama_divisi: '',
        nama_operator: '',
        username_suffix: '',
        password: '',
        koordinator_pegawai_id: '',
    });
    const closeCreate = () => {
        if (processing) return;
        reset('password');
        setShowPassword(false);
        setShowCreate(false);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (processing || !npsn) return;
        post('/distribusi-bhp/divisi', {
            preserveScroll: true,
            onSuccess: (page) => {
                const responseFlash = page.props.flash;
                if (!responseFlash || typeof responseFlash !== 'object' || !('success' in responseFlash) || !responseFlash.success) return;
                reset();
                setShowCreate(false);
                setShowPassword(false);
            },
        });
    };

    const resetPasswordForm = useForm({ password: '' });
    const closeReset = () => {
        if (resetPasswordForm.processing) return;
        resetPasswordForm.reset();
        resetPasswordForm.clearErrors();
        setResetTarget(null);
    };

    const submitReset = (e: React.FormEvent) => {
        e.preventDefault();
        if (!resetTarget || resetPasswordForm.processing) return;
        resetPasswordForm.put(`/distribusi-bhp/divisi/operator/${resetTarget.id}/password`, {
            preserveScroll: true,
            onSuccess: (page) => {
                const responseFlash = page.props.flash;
                if (!responseFlash || typeof responseFlash !== 'object' || !('success' in responseFlash) || !responseFlash.success) return;
                setResetTarget(null);
                resetPasswordForm.reset();
            },
        });
    };

    const toggleActiveForm = useForm({});

    const [toggleTarget, setToggleTarget] = useState<OperatorDivisi | null>(null);
    const confirmToggle = () => {
        if (!toggleTarget || toggleActiveForm.processing) return;
        toggleActiveForm.put(`/distribusi-bhp/divisi/operator/${toggleTarget.id}/toggle`, { preserveScroll: true, onSuccess: (page) => { const flash = page.props.flash; if (flash && typeof flash === 'object' && 'success' in flash && flash.success) setToggleTarget(null); } });
    };

    const [editTarget, setEditTarget] = useState<DivisiItem | null>(null);
    const [deleteTarget, setDeleteTarget] = useState<DivisiItem | null>(null);

    const editForm = useForm({ nama_divisi: '', koordinator_pegawai_id: '' });

    /** Nilai awal = pegawai yang sedang menjabat sebagai koordinator. */
    const openEdit = (divisi: DivisiItem) => {
        setEditTarget(divisi);
        editForm.clearErrors();
        editForm.setData({
            nama_divisi: divisi.nama,
            koordinator_pegawai_id: divisi.koordinator?.pegawai_id ?? '',
        });
    };

    const submitEdit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editTarget || editForm.processing) return;
        editForm.put(`/distribusi-bhp/divisi/${editTarget.id}`, {
            preserveScroll: true,
            onSuccess: (page) => {
                const responseFlash = page.props.flash;
                if (!responseFlash || typeof responseFlash !== 'object' || !('success' in responseFlash) || !responseFlash.success) return;
                setEditTarget(null);
                editForm.reset();
            },
        });
    };

    const deleteForm = useForm({});

    const confirmDelete = () => {
        if (!deleteTarget || deleteForm.processing) return;
        deleteForm.delete(`/distribusi-bhp/divisi/${deleteTarget.id}`, { preserveScroll: true, onSuccess: (page) => { const flash = page.props.flash; if (flash && typeof flash === 'object' && 'success' in flash && flash.success) setDeleteTarget(null); } });
    };

    return (
        <AppLayout title="Divisi BHP">
            <Head title="Divisi BHP" />

            <div className="space-y-6">
                <div className="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 flex items-center gap-2">
                            <Building2 className="w-5 h-5 text-blue-600" /> Divisi Sekolah
                        </h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Kelola divisi beserta akun operatornya. Username login otomatis berformat{' '}
                            <code className="font-mono text-xs">{npsn ?? 'NPSN-belum-ada'}-{'{username divisi}'}</code>.
                        </p>
                    </div>
                    <button
                        type="button"
                        onClick={() => setShowCreate(true)}
                        disabled={!npsn}
                        className="inline-flex shrink-0 items-center gap-1.5 px-4 py-2.5 bg-blue-600 text-white rounded-xl text-sm font-bold hover:bg-blue-700 transition"
                    >
                        <UserPlus className="w-4 h-4" /> Tambah Divisi
                    </button>
                    {!npsn && <p role="alert" className="text-sm text-rose-600">NPSN sekolah belum diisi. Hubungi admin KCD sebelum membuat akun operator.</p>}
                </div>

                <div className="space-y-4">
                    {divisis.length === 0 && (
                        <EmptyState title="Belum Ada Divisi" description="Tambahkan divisi beserta akun operator agar dapat mengajukan kebutuhan barang." />
                    )}
                    {divisis.map((divisi) => (
                        <div key={divisi.id} className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm sm:p-6">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div className="flex flex-wrap items-baseline gap-2 min-w-0">
                                    <h3 className="text-base font-bold text-slate-900">{divisi.nama}</h3>
                                    <span className="text-xs text-slate-500">{divisi.pengajuan_count} pengajuan</span>
                                </div>
                                <div className="flex items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() => openEdit(divisi)}
                                        aria-label={`Edit divisi ${divisi.nama}`}
                                        className="inline-flex min-h-11 items-center gap-1 rounded-lg border border-slate-300 px-3 text-xs font-bold text-slate-700 hover:bg-slate-50"
                                    >
                                        <Pencil className="w-3.5 h-3.5" /> Edit Divisi
                                    </button>
                                    <button
                                        type="button"
                                        disabled={deleteForm.processing}
                                        onClick={() => setDeleteTarget(divisi)}
                                        aria-label={`Hapus divisi ${divisi.nama} beserta akun operator`}
                                        className="inline-flex min-h-11 items-center gap-1 rounded-lg border border-rose-200 px-3 text-xs font-bold text-rose-700 hover:bg-rose-50"
                                    >
                                        <Trash2 className="w-3.5 h-3.5" /> Hapus Divisi
                                    </button>
                                </div>
                            </div>
                            <div className="mt-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
                                <p className="text-xs font-bold uppercase tracking-wide text-slate-500">Koordinator Divisi</p>
                                {divisi.koordinator ? (
                                    <p className="mt-1 text-sm text-slate-800">
                                        {divisi.koordinator.nama}
                                        {divisi.koordinator.nip ? ` · ${divisi.koordinator.nip}` : ''}
                                        <span className="ml-1 text-xs text-slate-500">({divisi.koordinator.jabatan})</span>
                                    </p>
                                ) : (
                                    <p className="mt-1 text-xs text-slate-500">
                                        Belum ditunjuk. Pilih penugasan pegawai lewat tombol Edit agar Nota Permintaan mencantumkan
                                        nama pemohon.
                                    </p>
                                )}
                            </div>
                            <div className="mt-4 space-y-2">
                                <h3 className="text-sm font-bold text-slate-800">Akun Operator</h3>
                                <p className="text-xs text-slate-500">Aksi berikut hanya mengubah akun, bukan data divisi.</p>
                                {divisi.users.length === 0 && (
                                    <p className="text-xs text-slate-500">Belum ada akun operator pada divisi ini.</p>
                                )}
                                {divisi.users.map((operator) => (
                                    <div
                                        key={operator.id}
                                        className="rounded-xl bg-slate-50 px-4 py-3 sm:flex sm:items-center sm:justify-between sm:gap-3"
                                    >
                                        <div className="flex items-center justify-between gap-2 sm:block">
                                            <div>
                                                <div className="text-sm font-semibold text-slate-800">{operator.name}</div>
                                                <div className="break-all font-mono text-xs text-slate-600">{operator.username}</div>
                                            </div>
                                            <span className={`shrink-0 px-2 py-1 rounded-full text-xs font-bold sm:hidden ${operator.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-200 text-slate-500'}`}>
                                                {operator.is_active ? 'Aktif' : 'Nonaktif'}
                                            </span>
                                        </div>
                                        <div className="mt-2 flex flex-wrap items-center gap-2 sm:mt-0 sm:shrink-0">
                                            <span className={`hidden px-2 py-1 rounded-full text-xs font-bold sm:inline ${operator.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-200 text-slate-500'}`}>
                                                {operator.is_active ? 'Aktif' : 'Nonaktif'}
                                            </span>
                                            <button
                                                onClick={() => { resetPasswordForm.reset(); resetPasswordForm.clearErrors(); setResetTarget(operator); }}
                                                aria-label={`Reset password ${operator.username}`}
                                                className="inline-flex min-h-11 flex-1 items-center justify-center gap-1 rounded-lg border border-slate-300 px-2.5 text-xs font-bold text-slate-700 hover:bg-white sm:flex-none"
                                            >
                                                <KeyRound className="w-3.5 h-3.5" /> Reset Password
                                            </button>
                                            <button
                                                onClick={() => setToggleTarget(operator)}
                                                disabled={toggleActiveForm.processing}
                                                hidden={operator.id === auth.user?.id}
                                                aria-label={`${operator.is_active ? 'Nonaktifkan' : 'Aktifkan'} ${operator.username}`}
                                                className="inline-flex min-h-11 flex-1 items-center justify-center gap-1 rounded-lg border border-slate-300 px-2.5 text-xs font-bold text-slate-700 hover:bg-white sm:flex-none"
                                            >
                                                <Power className="w-3.5 h-3.5" /> {operator.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                            </button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>
            </div>

            <Modal isOpen={resetTarget !== null} onClose={closeReset} title="Reset Password Operator" maxWidth="sm" closeDisabled={resetPasswordForm.processing}>
                <form onSubmit={submitReset} className="space-y-4">
                    <p className="text-sm text-slate-600">
                        Buat password baru untuk akun <span className="font-mono font-bold">{resetTarget?.username ?? ''}</span>. Operator akan
                        diminta mengganti password saat login berikutnya.
                    </p>
                    <div>
                        <FieldLabel htmlFor="reset-password" label="Password Baru" required children={null} className="block text-xs font-bold uppercase text-slate-500 mb-1" />
                        <input
                            id="reset-password"
                            type="password"
                            autoComplete="new-password"
                            value={resetPasswordForm.data.password}
                            onChange={(e) => resetPasswordForm.setData('password', e.target.value)}
                            disabled={resetPasswordForm.processing}
                            placeholder="Minimal 8 karakter"
                            aria-describedby="reset-password-help"
                            className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm"
                        />
                        {resetPasswordForm.errors.password && <p className="text-xs text-rose-600 mt-1">{resetPasswordForm.errors.password}</p>}
                    </div>
                    <p id="reset-password-help" className="text-xs text-slate-500">Minimal 8 karakter, huruf besar dan kecil, angka, serta simbol.</p>
                    <WajibNote />
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button type="button" disabled={resetPasswordForm.processing} onClick={closeReset} className="min-h-10 px-4 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl disabled:opacity-50">
                            Batal
                        </button>
                        <button type="submit" disabled={resetPasswordForm.processing} className="min-h-11 px-4 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl disabled:opacity-50">
                            {resetPasswordForm.processing ? 'Mereset...' : 'Reset Password'}
                        </button>
                    </div>
                </form>
            </Modal>

            <Modal isOpen={showCreate} onClose={closeCreate} title="Tambah Divisi + Operator" maxWidth="2xl" closeDisabled={processing}>
                <form onSubmit={submit} className="space-y-4">
                    <p className="text-sm text-slate-600">Operator divisi mengajukan kebutuhan dan melihat pengajuan divisinya sendiri. Tidak dapat mengelola master atau menyetujui pengajuan. Password awal wajib diganti saat login pertama.</p>
                    <fieldset disabled={processing} className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <FieldLabel htmlFor="nama-divisi" label="Nama Divisi" required children={null} className="block text-xs font-bold uppercase text-slate-500 mb-1" />
                            <input
                                id="nama-divisi"
                                value={data.nama_divisi}
                                onChange={(e) => setData('nama_divisi', e.target.value)}
                                placeholder="Sarpras"
                                className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm"
                            />
                            {errors.nama_divisi && <p className="text-xs text-rose-600 mt-1">{errors.nama_divisi}</p>}
                        </div>
                        <div>
                            <FieldLabel htmlFor="nama-operator" label="Nama Operator" required children={null} className="block text-xs font-bold uppercase text-slate-500 mb-1" />
                            <input
                                id="nama-operator"
                                value={data.nama_operator}
                                onChange={(e) => setData('nama_operator', e.target.value)}
                                placeholder="Nama lengkap operator"
                                className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm"
                            />
                            {errors.nama_operator && <p className="text-xs text-rose-600 mt-1">{errors.nama_operator}</p>}
                        </div>
                        <div>
                            <FieldLabel htmlFor="username-suffix" label="Username" required children={null} className="block text-xs font-bold uppercase text-slate-500 mb-1" />
                            <div className="flex items-center">
                                <span className="px-3 py-2 bg-slate-100 border border-r-0 border-slate-300 rounded-l-xl text-sm font-mono text-slate-500 whitespace-nowrap">
                                    {npsn ?? '???'}-
                                </span>
                                <input
                                    id="username-suffix"
                                    value={data.username_suffix}
                                    aria-describedby="username-preview"
                                    onChange={(e) => setData('username_suffix', e.target.value.toLowerCase())}
                                    placeholder="sarpras"
                                    className="min-w-0 w-full px-3 py-2 border border-slate-300 rounded-r-xl text-sm font-mono"
                                />
                            </div>
                            <p className="mt-1 text-xs text-slate-500">Huruf kecil, angka, dan tanda hubung; tanpa spasi.</p>
                            <p id="username-preview" role="status" className="mt-2 break-all text-sm font-semibold text-slate-800">Username login: {npsn}-{data.username_suffix || '(isi username)'}</p>
                            {errors.username_suffix && <p className="text-xs text-rose-600 mt-1">{errors.username_suffix}</p>}
                        </div>
                        <div>
                            <FieldLabel htmlFor="password-operator" label="Password Awal" required children={null} className="block text-xs font-bold uppercase text-slate-500 mb-1" />
                            <div className="relative">
                                <input
                                    id="password-operator"
                                    type={showPassword ? 'text' : 'password'}
                                    autoComplete="new-password"
                                    value={data.password}
                                    onChange={(e) => setData('password', e.target.value)}
                                    placeholder="Minimal 8 karakter"
                                    aria-describedby="password-help"
                                    className="w-full px-3 py-2 pr-11 border border-slate-300 rounded-xl text-sm"
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPassword((v) => !v)}
                                    className="absolute right-0 top-0 inline-flex h-10 w-10 items-center justify-center text-slate-500 hover:text-slate-700"
                                    aria-label={showPassword ? 'Sembunyikan password' : 'Tampilkan password'}
                                >
                                    {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                                </button>
                            </div>
                            <p id="password-help" className="mt-1 text-xs text-slate-500">Minimal 8 karakter, huruf besar dan kecil, angka, serta simbol.</p>
                            {errors.password && <p className="text-xs text-rose-600 mt-1">{errors.password}</p>}
                        </div>
                        <div className="sm:col-span-2">
                            <label htmlFor="koordinator-divisi" className="block text-xs font-bold uppercase text-slate-500 mb-1">Koordinator Divisi</label>
                            <select
                                id="koordinator-divisi"
                                value={data.koordinator_pegawai_id}
                                onChange={(e) => setData('koordinator_pegawai_id', e.target.value)}
                                className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm bg-white focus:ring-2 focus:ring-blue-500"
                            >
                                <option value="">-- Belum ditunjuk --</option>
                                {pegawaiList.map((pegawai) => (
                                    <option key={pegawai.id} value={pegawai.id}>
                                        {`${pegawai.nama}${pegawai.nip ? ` · ${pegawai.nip}` : ''}`}
                                    </option>
                                ))}
                            </select>
                            <p className="text-xs text-slate-500 mt-1">
                                Pilih pegawai dari master sekolah; penugasannya dicatat sebagai riwayat jabatan.
                            </p>
                            {errors.koordinator_pegawai_id && <p className="text-xs text-rose-600 mt-1">{errors.koordinator_pegawai_id}</p>}
                        </div>
                    </fieldset>
                    <WajibNote />
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <button type="button" disabled={processing} onClick={closeCreate} className="min-h-10 px-4 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl disabled:opacity-50">
                            Batal
                        </button>
                        <button type="submit" disabled={processing || !npsn} className="inline-flex min-h-11 items-center justify-center gap-1.5 px-4 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl disabled:opacity-50">
                            <UserPlus className="w-4 h-4" /> {processing ? 'Membuat...' : 'Buat Divisi & Operator'}
                        </button>
                    </div>
                </form>
            </Modal>

            <Modal isOpen={editTarget !== null} onClose={() => { if (!editForm.processing) setEditTarget(null); }} title="Edit Divisi" maxWidth="sm" closeDisabled={editForm.processing}>
                <form onSubmit={submitEdit} className="space-y-4">
                    <div>
                        <FieldLabel htmlFor="edit-nama-divisi" label="Nama Divisi" required children={null} className="block text-xs font-bold uppercase text-slate-500 mb-1" />
                        <input
                            id="edit-nama-divisi"
                            value={editForm.data.nama_divisi}
                            onChange={(e) => editForm.setData('nama_divisi', e.target.value)}
                            disabled={editForm.processing}
                            placeholder="Contoh: Sarpras"
                            className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm"
                        />
                        {editForm.errors.nama_divisi && <p className="text-xs text-rose-600 mt-1">{editForm.errors.nama_divisi}</p>}
                    </div>
                    <div>
                        <label htmlFor="edit-koordinator" className="block text-xs font-bold uppercase text-slate-500 mb-1">Koordinator Divisi</label>
                        <select
                            id="edit-koordinator"
                            value={editForm.data.koordinator_pegawai_id}
                            onChange={(e) => editForm.setData('koordinator_pegawai_id', e.target.value)}
                            disabled={editForm.processing}
                            className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm bg-white focus:ring-2 focus:ring-blue-500"
                        >
                            <option value="">-- Belum ditunjuk --</option>
                            {pegawaiList.map((pegawai) => (
                                <option key={pegawai.id} value={pegawai.id}>
                                    {`${pegawai.nama}${pegawai.nip ? ` · ${pegawai.nip}` : ''}`}
                                </option>
                            ))}
                        </select>
                        <p className="text-xs text-slate-500 mt-1">
                            Mengosongkan pilihan mengakhiri masa jabatan koordinator; riwayat tetap tersimpan.
                        </p>
                        {editForm.errors.koordinator_pegawai_id && <p className="text-xs text-rose-600 mt-1">{editForm.errors.koordinator_pegawai_id}</p>}
                    </div>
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

            <ConfirmDialog isOpen={toggleTarget !== null} onClose={() => setToggleTarget(null)} onConfirm={confirmToggle} title={toggleTarget?.is_active ? 'Nonaktifkan Operator' : 'Aktifkan Operator'} message={toggleTarget?.is_active ? `Nonaktifkan akun ${toggleTarget.username}? Sesi login operator akan dihentikan. Data divisi dan pengajuan tetap tersimpan.` : `Aktifkan kembali akun ${toggleTarget?.username ?? ''}? Data divisi tidak berubah.`} confirmText={toggleTarget?.is_active ? 'Nonaktifkan' : 'Aktifkan'} isDestructive={toggleTarget?.is_active ?? false} processing={toggleActiveForm.processing} processingText="Memperbarui status akun…" />

            <ConfirmDialog
                isOpen={deleteTarget !== null}
                onClose={() => setDeleteTarget(null)}
                onConfirm={confirmDelete}
                title="Hapus Divisi"
                message={`Hapus divisi "${deleteTarget?.nama ?? ''}" beserta seluruh akun operatornya? Tindakan ini tidak dapat dibatalkan.`}
                confirmText="Ya, Hapus"
                processing={deleteForm.processing}
                processingText="Menghapus divisi dan akun operator…"
                isDestructive
            />
        </AppLayout>
    );
}
