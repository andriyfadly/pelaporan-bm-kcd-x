import { Head, Link, router, useForm } from '@inertiajs/react';
import React, { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@/Components/EmptyState';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import { formatRupiah, formatTanggalIndonesia, formatTanggalTabel, tanggalHariIni } from '@/Utils/format';
import { bukaPdfDokumen } from '@/Utils/dokumen';
import { ArrowLeft, FileText, History, QrCode, Tag, Upload } from 'lucide-react';

interface Unit {
    id: string;
    nomor_register: string;
    kode_barang: string;
    nama_barang: string | null;
    jenis_aset: string | null;
    merk_tipe: string | null;
    no_sertifikat: string | null;
    asal_perolehan: string | null;
    satuan: string | null;
    tanggal_perolehan: string | null;
    harga_satuan: string;
    nilai_perolehan_unit: string;
    kondisi: string;
    status: string;
    keterangan: string | null;
    ruang_id: string | null;
    pegawai_id: string | null;
    realisasi?: { no_spk: string | null; ba_no: string | null; ba_tgl: string | null } | null;
    foto_terbaru: { id: string } | null;
}

interface UnitRentangItem {
    id: string;
    nomor_register: string;
    kondisi: string;
    ruang_id: string | null;
    pegawai_id: string | null;
    keterangan: string | null;
    status: string;
    ruang?: { id: string; nama_ruang: string } | null;
    pegawai?: { id: string; nama_lengkap: string } | null;
}

interface MutasiItem {
    id: string;
    jenis: string;
    tanggal: string;
    asal_kondisi: string | null;
    tujuan_kondisi: string | null;
    keterangan: string | null;
    unit?: { id: string; nomor_register: string } | null;
    asal_ruang?: { nama_ruang: string } | null;
    tujuan_ruang?: { nama_ruang: string } | null;
    asal_pegawai?: { nama_lengkap: string } | null;
    tujuan_pegawai?: { nama_lengkap: string } | null;
    user?: { name: string } | null;
}

interface Props {
    unit: Unit;
    rentangRegister?: string;
    unitRentang?: UnitRentangItem[];
    mutasi: MutasiItem[];
    ruangList: { id: string; nama_ruang: string }[];
    pegawaiList: { id: string; nama_lengkap: string }[];
    kondisiList: Record<string, string>;
}

interface FormItemRentang {
    id: string;
    nomor_register: string;
    kondisi: string;
    ruang_id: string;
    pegawai_id: string;
    keterangan: string;
    belumDisalurkan: boolean;
}

const LABEL_JENIS: Record<string, string> = {
    penyaluran: 'Penyaluran',
    mutasi: 'Mutasi',
    pengembalian: 'Pengembalian',
    koreksi: 'Koreksi',
};

export default function Show({ unit, rentangRegister, unitRentang = [], mutasi, ruangList, pegawaiList, kondisiList }: Props) {
    const banyakUnit = unitRentang.length > 1;
    const [editing, setEditing] = useState(false);
    const form = useForm({
        kondisi: unit.kondisi,
        keterangan: unit.keterangan ?? '',
        ruang_id: unit.ruang_id ?? '',
        pegawai_id: unit.pegawai_id ?? '',
    });

    const buatItemsAwal = (): FormItemRentang[] =>
        unitRentang.map((u) => ({
            id: u.id,
            nomor_register: u.nomor_register,
            kondisi: u.kondisi,
            ruang_id: u.ruang_id ?? '',
            pegawai_id: u.pegawai_id ?? '',
            keterangan: u.keterangan ?? '',
            belumDisalurkan: !u.ruang_id && !u.pegawai_id,
        }));

    const [itemsForm, setItemsForm] = useState<FormItemRentang[]>(buatItemsAwal);
    const [terapkanSemua, setTerapkanSemua] = useState({
        kondisi: unit.kondisi,
        ruang_id: '',
        pegawai_id: '',
        keterangan: '',
    });
    const [prosesMassal, setProsesMassal] = useState(false);
    const [galatMassal, setGalatMassal] = useState<string | null>(null);

    const bukaTutupEdit = () => {
        setEditing((prev) => {
            if (!prev) {
                setItemsForm(buatItemsAwal());
                setGalatMassal(null);
            }
            return !prev;
        });
    };

    const ubahItem = (id: string, field: 'kondisi' | 'ruang_id' | 'pegawai_id' | 'keterangan', nilai: string) => {
        setItemsForm((prev) => prev.map((item) => (item.id === id ? { ...item, [field]: nilai } : item)));
    };

    const terapkanKeSemuaUnit = () => {
        setItemsForm((prev) =>
            prev.map((item) => ({
                ...item,
                kondisi: terapkanSemua.kondisi || item.kondisi,
                ruang_id: !item.belumDisalurkan && terapkanSemua.ruang_id !== '' ? terapkanSemua.ruang_id : item.ruang_id,
                pegawai_id:
                    !item.belumDisalurkan && terapkanSemua.pegawai_id !== '' ? terapkanSemua.pegawai_id : item.pegawai_id,
                keterangan: terapkanSemua.keterangan !== '' ? terapkanSemua.keterangan : item.keterangan,
            })),
        );
    };

    const [berkas, setBerkas] = useState<File | null>(null);
    const [unggah, setUnggah] = useState(false);
    const [errorFoto, setErrorFoto] = useState<string | null>(null);
    // Tanggal dokumen menentukan pejabat yang di-snapshot, jadi harus bisa
    // diisi mundur — bukan selalu hari ini.
    const [tanggalDokumen, setTanggalDokumen] = useState(() => tanggalHariIni());
    const [galatDokumen, setGalatDokumen] = useState<string | null>(null);

    const kirimFoto = (e: React.FormEvent) => {
        e.preventDefault();
        if (!berkas) {
            return;
        }

        setUnggah(true);
        setErrorFoto(null);
        const data = new FormData();
        data.append('foto', berkas);

        router.post(`/pencatatan-bm/inventaris/${unit.id}/foto`, data, {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => setBerkas(null),
            onError: (bag) => setErrorFoto(bag.foto ?? 'Berkas ditolak.'),
            onFinish: () => setUnggah(false),
        });
    };

    const buatBast = () => {
        router.post(`/pencatatan-bm/dokumen/bast/${unit.id}`, { tanggal: tanggalDokumen }, {
            preserveScroll: true,
            onSuccess: (page) => bukaPdfDokumen(page),
            onError: (errors) => setGalatDokumen(Object.values(errors)[0] ?? 'BAST gagal dibuat.'),
        });
    };

    const buatFaktaIntegritas = () => {
        if (!unit.pegawai_id) {
            return;
        }

        router.post(
            `/pencatatan-bm/dokumen/fakta-integritas/${unit.pegawai_id}`,
            { tanggal: tanggalDokumen },
            {
                preserveScroll: true,
                onSuccess: (page) => bukaPdfDokumen(page),
                onError: (errors) => setGalatDokumen(Object.values(errors)[0] ?? 'Fakta Integritas gagal dibuat.'),
            },
        );
    };

    const simpan = (e: React.FormEvent) => {
        e.preventDefault();
        if (banyakUnit) {
            setProsesMassal(true);
            setGalatMassal(null);
            router.put(
                `/pencatatan-bm/inventaris/${unit.id}/kondisi`,
                {
                    items: itemsForm.map((item) => ({
                        id: item.id,
                        kondisi: item.kondisi,
                        ruang_id: item.belumDisalurkan ? null : item.ruang_id || null,
                        pegawai_id: item.belumDisalurkan ? null : item.pegawai_id || null,
                        keterangan: item.keterangan || null,
                    })),
                },
                {
                    preserveScroll: true,
                    onSuccess: () => setEditing(false),
                    onError: (errors) => setGalatMassal(Object.values(errors)[0] ?? 'Perubahan gagal disimpan.'),
                    onFinish: () => setProsesMassal(false),
                },
            );
            return;
        }

        form.put(`/pencatatan-bm/inventaris/${unit.id}/kondisi`, {
            preserveScroll: true,
            onSuccess: () => setEditing(false),
        });
    };

    // Penempatan pertama lewat menu Penyaluran; halaman ini hanya mengoreksi
    // kondisi atau memindahkan unit yang sudah punya lokasi.
    const belumDisalurkan = !unit.ruang_id && !unit.pegawai_id;

    return (
        <AppLayout>
            <Head title={`Unit ${unit.nomor_register}`} />

            <div className="space-y-5">
                <header className="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
                    <div className="flex items-center gap-3">
                        <Link
                            href="/pencatatan-bm/inventaris"
                            className="rounded-lg p-2 text-slate-500 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                            aria-label="Kembali ke daftar inventaris"
                        >
                            <ArrowLeft className="w-4 h-4" />
                        </Link>
                        <div>
                            <h1 className="text-xl font-bold text-slate-800">
                                {unit.nama_barang ?? 'Unit Inventaris'} · {banyakUnit ? `${rentangRegister} (${unitRentang.length} unit)` : unit.nomor_register}
                            </h1>
                            <p className="font-mono text-xs text-slate-500">{unit.kode_barang}</p>
                        </div>
                    </div>
                    <div className="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                        <a
                            href={`/pencatatan-bm/inventaris/${unit.id}/kartu`}
                            className="inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 px-3 min-h-10 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
                        >
                            <Tag className="w-3.5 h-3.5" /> Cetak Kartu Barang
                        </a>
                        <button
                            type="button"
                            onClick={bukaTutupEdit}
                            className="inline-flex items-center justify-center rounded-xl bg-blue-600 px-4 min-h-10 py-2 text-xs font-bold text-white hover:bg-blue-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                        >
                            {editing ? 'Batal' : 'Ubah Kondisi / Penempatan'}
                        </button>
                    </div>
                </header>

                <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                    <section className={`rounded-2xl border border-slate-200 bg-white p-5 ${editing && !banyakUnit ? 'lg:col-span-2' : 'lg:col-span-3'}`}>
                        <h2 className="mb-3 font-bold text-slate-800">Data Unit</h2>
                        <dl className="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                            <Baris label="Merk / Tipe" nilai={unit.merk_tipe} />
                            <Baris label="Jenis Aset" nilai={unit.jenis_aset} />
                            <Baris label="Asal Perolehan" nilai={unit.asal_perolehan} />
                            <Baris label="No. Sertifikat" nilai={unit.no_sertifikat} />
                            <Baris label="Satuan" nilai={unit.satuan} />
                            <Baris label="Tanggal Perolehan" nilai={formatTanggalIndonesia(unit.tanggal_perolehan)} />
                            <Baris label="Nilai Perolehan" nilai={formatRupiah(unit.nilai_perolehan_unit)} />
                            <Baris label="No. SPK" nilai={unit.realisasi?.no_spk} />
                            <Baris label="No. BA" nilai={unit.realisasi?.ba_no} />
                        </dl>
                        {unit.keterangan && <p className="mt-4 text-xs text-slate-500">{unit.keterangan}</p>}
                    </section>

                    {editing && !banyakUnit && (
                        <section className="rounded-2xl border border-slate-200 bg-white p-5">
                            <h2 className="mb-3 font-bold text-slate-800">Perubahan</h2>
                            <form onSubmit={simpan} className="space-y-3">
                                <WajibNote />
                                <FieldLabel label="Kondisi" required>
                                    <select
                                        value={form.data.kondisi}
                                        onChange={(e) => form.setData('kondisi', e.target.value)}
                                        className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                    >
                                        {Object.entries(kondisiList).map(([kode, label]) => (
                                            <option key={kode} value={kode}>
                                                {label}
                                            </option>
                                        ))}
                                    </select>
                                    {form.errors.kondisi && <p className="mt-1 text-xs text-rose-600">{form.errors.kondisi}</p>}
                                </FieldLabel>

                                <label className="block text-xs font-semibold text-slate-600">
                                    Ruang
                                    <select
                                        value={form.data.ruang_id}
                                        onChange={(e) => form.setData('ruang_id', e.target.value)}
                                        disabled={belumDisalurkan}
                                        className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 disabled:bg-slate-50 disabled:text-slate-500"
                                    >
                                        <option value="">-</option>
                                        {ruangList.map((ruang) => (
                                            <option key={ruang.id} value={ruang.id}>
                                                {ruang.nama_ruang}
                                            </option>
                                        ))}
                                    </select>
                                </label>

                                <label className="block text-xs font-semibold text-slate-600">
                                    Penanggung Jawab
                                    <select
                                        value={form.data.pegawai_id}
                                        onChange={(e) => form.setData('pegawai_id', e.target.value)}
                                        disabled={belumDisalurkan}
                                        className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 disabled:bg-slate-50 disabled:text-slate-500"
                                    >
                                        <option value="">-</option>
                                        {pegawaiList.map((pegawai) => (
                                            <option key={pegawai.id} value={pegawai.id}>
                                                {pegawai.nama_lengkap}
                                            </option>
                                        ))}
                                    </select>
                                </label>

                                {belumDisalurkan && (
                                    <p className="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                        Unit ini belum disalurkan. Penempatan pertama dilakukan lewat menu Penyaluran.
                                    </p>
                                )}

                                <label className="block text-xs font-semibold text-slate-600">
                                    Keterangan
                                    <textarea
                                        value={form.data.keterangan}
                                        onChange={(e) => form.setData('keterangan', e.target.value)}
                                        rows={2}
                                        placeholder="Catatan tambahan"
                                        className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                    />
                                </label>

                                <button
                                    type="submit"
                                    disabled={form.processing}
                                    className="w-full rounded-xl bg-blue-600 px-4 min-h-10 py-2 text-xs font-bold text-white hover:bg-blue-700 disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                >
                                    Simpan
                                </button>
                            </form>
                        </section>
                    )}
                </div>

                {editing && banyakUnit && (
                    <section className="rounded-2xl border border-slate-200 bg-white p-5">
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 className="font-bold text-slate-800">
                                    Ubah Kondisi / Penempatan ({itemsForm.length} Unit · Reg. {rentangRegister})
                                </h2>
                                <p className="text-xs text-slate-500">
                                    Ubah per detail unit di bawah ini atau gunakan terapkan ke semua untuk menyamakan nilai sekaligus.
                                </p>
                            </div>
                        </div>

                        <div className="mb-4 rounded-xl border border-blue-100 bg-blue-50/50 p-3">
                            <p className="mb-2 text-xs font-bold text-blue-900">Terapkan ke Semua Unit</p>
                            <div className="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-5">
                                <label className="block text-xs font-semibold text-slate-600">
                                    Kondisi
                                    <select
                                        value={terapkanSemua.kondisi}
                                        onChange={(e) => setTerapkanSemua((prev) => ({ ...prev, kondisi: e.target.value }))}
                                        className="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                    >
                                        {Object.entries(kondisiList).map(([kode, label]) => (
                                            <option key={kode} value={kode}>
                                                {label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="block text-xs font-semibold text-slate-600">
                                    Ruang
                                    <select
                                        value={terapkanSemua.ruang_id}
                                        onChange={(e) => setTerapkanSemua((prev) => ({ ...prev, ruang_id: e.target.value }))}
                                        className="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                    >
                                        <option value="">Biarkan per unit</option>
                                        {ruangList.map((ruang) => (
                                            <option key={ruang.id} value={ruang.id}>
                                                {ruang.nama_ruang}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="block text-xs font-semibold text-slate-600">
                                    Penanggung Jawab
                                    <select
                                        value={terapkanSemua.pegawai_id}
                                        onChange={(e) => setTerapkanSemua((prev) => ({ ...prev, pegawai_id: e.target.value }))}
                                        className="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                    >
                                        <option value="">Biarkan per unit</option>
                                        {pegawaiList.map((pegawai) => (
                                            <option key={pegawai.id} value={pegawai.id}>
                                                {pegawai.nama_lengkap}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <label className="block text-xs font-semibold text-slate-600">
                                    Keterangan
                                    <input
                                        type="text"
                                        value={terapkanSemua.keterangan}
                                        onChange={(e) => setTerapkanSemua((prev) => ({ ...prev, keterangan: e.target.value }))}
                                        placeholder="Opsional"
                                        className="mt-1 w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                    />
                                </label>
                                <div className="flex items-end">
                                    <button
                                        type="button"
                                        onClick={terapkanKeSemuaUnit}
                                        className="w-full rounded-xl border border-blue-200 bg-white px-3 min-h-10 py-2 text-xs font-bold text-blue-700 hover:bg-blue-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                    >
                                        Terapkan ke Semua
                                    </button>
                                </div>
                            </div>
                        </div>

                        <form onSubmit={simpan} className="space-y-4">
                            <WajibNote />
                            <ul className="divide-y divide-slate-100 rounded-xl border border-slate-200">
                                {itemsForm.map((item) => (
                                    <li key={item.id} className="p-3">
                                        <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                                            <span className="font-mono text-xs font-bold text-slate-700">
                                                Reg. {item.nomor_register}
                                            </span>
                                            {item.belumDisalurkan && (
                                                <span className="rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-800">
                                                    Belum disalurkan (penempatan lewat menu Penyaluran)
                                                </span>
                                            )}
                                        </div>
                                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                            <FieldLabel label="Kondisi" required>
                                                <select
                                                    value={item.kondisi}
                                                    onChange={(e) => ubahItem(item.id, 'kondisi', e.target.value)}
                                                    className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                                >
                                                    {Object.entries(kondisiList).map(([kode, label]) => (
                                                        <option key={kode} value={kode}>
                                                            {label}
                                                        </option>
                                                    ))}
                                                </select>
                                            </FieldLabel>
                                            <label className="block text-xs font-semibold text-slate-600">
                                                Ruang
                                                <select
                                                    value={item.ruang_id}
                                                    onChange={(e) => ubahItem(item.id, 'ruang_id', e.target.value)}
                                                    disabled={item.belumDisalurkan}
                                                    className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 disabled:bg-slate-50 disabled:text-slate-500"
                                                >
                                                    <option value="">-</option>
                                                    {ruangList.map((ruang) => (
                                                        <option key={ruang.id} value={ruang.id}>
                                                            {ruang.nama_ruang}
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                            <label className="block text-xs font-semibold text-slate-600">
                                                Penanggung Jawab
                                                <select
                                                    value={item.pegawai_id}
                                                    onChange={(e) => ubahItem(item.id, 'pegawai_id', e.target.value)}
                                                    disabled={item.belumDisalurkan}
                                                    className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 disabled:bg-slate-50 disabled:text-slate-500"
                                                >
                                                    <option value="">-</option>
                                                    {pegawaiList.map((pegawai) => (
                                                        <option key={pegawai.id} value={pegawai.id}>
                                                            {pegawai.nama_lengkap}
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                            <label className="block text-xs font-semibold text-slate-600">
                                                Keterangan
                                                <input
                                                    type="text"
                                                    value={item.keterangan}
                                                    onChange={(e) => ubahItem(item.id, 'keterangan', e.target.value)}
                                                    placeholder="Catatan tambahan"
                                                    className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                                />
                                            </label>
                                        </div>
                                    </li>
                                ))}
                            </ul>

                            {galatMassal && <p className="text-xs text-rose-600">{galatMassal}</p>}

                            <div className="flex justify-end gap-2">
                                <button
                                    type="button"
                                    onClick={() => setEditing(false)}
                                    className="rounded-xl px-4 min-h-10 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                >
                                    Batal
                                </button>
                                <button
                                    type="submit"
                                    disabled={prosesMassal}
                                    className="rounded-xl bg-blue-600 px-5 min-h-11 py-2 text-xs font-bold text-white hover:bg-blue-700 disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                >
                                    {prosesMassal ? 'Menyimpan...' : `Simpan Semua (${itemsForm.length} Unit)`}
                                </button>
                            </div>
                        </form>
                    </section>
                )}

                <section className="rounded-2xl border border-slate-200 bg-white p-5">
                    <h2 className="mb-1 font-bold text-slate-800">Dokumen & Label</h2>
                    <p className="mb-3 text-xs text-slate-500">
                        Penandatangan diambil dari riwayat penugasan yang berlaku pada tanggal dokumen — isi tanggal lampau bila
                        dokumennya mundur.
                    </p>
                    <div className="mb-4 rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600">
                        <p className="font-semibold text-slate-700">Alur pembuatan BAST &amp; Pakta Integritas:</p>
                        <ol className="mt-1 list-decimal space-y-0.5 pl-4">
                            <li>
                                Salurkan unit dan tetapkan pegawai penanggung jawab melalui menu{' '}
                                <Link href="/pencatatan-bm/penyaluran" className="font-semibold text-blue-600 hover:underline">
                                    Buku Penyaluran
                                </Link>
                                .
                            </li>
                            <li>
                                Tentukan <span className="font-semibold text-slate-700">Tanggal dokumen</span>, lalu klik{' '}
                                <span className="font-semibold text-slate-700">Buat BAST</span> terlebih dahulu (1 BAST aktif mendasari
                                1 Pakta Integritas).
                            </li>
                            <li>
                                Setelah BAST terbit, klik <span className="font-semibold text-slate-700">Fakta Integritas</span> untuk
                                mengunduh PDF dan menyimpannya di{' '}
                                <Link href="/pencatatan-bm/berita-acara" className="font-semibold text-blue-600 hover:underline">
                                    Rekapan BA
                                </Link>
                                .
                            </li>
                        </ol>
                    </div>
                    <label className="mb-3 block w-44 text-xs font-semibold text-slate-600">
                        Tanggal dokumen
                        <input
                            type="date"
                            value={tanggalDokumen}
                            onChange={(e) => setTanggalDokumen(e.target.value)}
                            className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                        />
                    </label>
                    <div className="flex flex-wrap items-center gap-2">
                        <a
                            href={`/pencatatan-bm/label/${unit.id}/pdf`}
                            target="_blank"
                            rel="noopener"
                            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 px-3 min-h-10 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                        >
                            <Tag className="w-3.5 h-3.5" /> Label PDF
                        </a>
                        <a
                            href={`/pencatatan-bm/label/${unit.id}/qr`}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 px-3 min-h-10 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                        >
                            <QrCode className="w-3.5 h-3.5" /> QR
                        </a>
                        <button
                            type="button"
                            onClick={buatBast}
                            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 px-3 min-h-10 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                        >
                            <FileText className="w-3.5 h-3.5" /> Buat BAST
                        </button>
                        <button
                            type="button"
                            onClick={buatFaktaIntegritas}
                            disabled={!unit.pegawai_id}
                            title={unit.pegawai_id ? undefined : 'Tetapkan pegawai pada unit ini dulu'}
                            className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 px-3 min-h-10 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                        >
                            <FileText className="w-3.5 h-3.5" /> Fakta Integritas
                        </button>
                    </div>

                    {galatDokumen && <p className="mt-2 text-xs text-rose-600">{galatDokumen}</p>}

                    {unit.foto_terbaru && (
                        <img
                            src={`/pencatatan-bm/foto/${unit.foto_terbaru.id}`}
                            alt="Foto unit"
                            className="mt-4 mb-3 h-40 rounded-xl border border-slate-200 object-cover"
                        />
                    )}
                    <form onSubmit={kirimFoto} className="mt-4 flex flex-wrap items-center gap-2">
                        <input
                            id="foto-unit"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            onChange={(e) => setBerkas(e.target.files?.[0] ?? null)}
                            aria-label="Pilih foto unit"
                            className="block w-full max-w-xs cursor-pointer rounded-xl border border-slate-200 bg-slate-50 text-xs text-slate-600 file:mr-3 file:cursor-pointer file:border-0 file:border-r file:border-slate-200 file:bg-white file:px-3 file:py-2.5 file:text-xs file:font-bold file:text-slate-700 hover:file:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                        />
                        <button
                            type="submit"
                            disabled={!berkas || unggah}
                            className="inline-flex items-center gap-1.5 rounded-xl bg-slate-800 px-3 min-h-10 py-2 text-xs font-bold text-white hover:bg-slate-900 disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                        >
                            <Upload className="w-3.5 h-3.5" /> Unggah Foto
                        </button>
                        {errorFoto && <p className="text-xs text-rose-600">{errorFoto}</p>}
                    </form>
                </section>

                <section className="rounded-2xl border border-slate-200 bg-white">
                    <div className="flex items-center gap-2 border-b border-slate-100 px-5 py-4">
                        <History className="w-4 h-4 text-slate-500" />
                        <h2 className="font-bold text-slate-800">Riwayat Mutasi</h2>
                    </div>
                    {mutasi.length === 0 ? (
                        <EmptyState title="Belum ada mutasi" description="Unit ini belum pernah dipindah atau dikembalikan." />
                    ) : (
                        <ul className="divide-y divide-slate-50">
                            {mutasi.map((item) => (
                                <li key={item.id} className="px-5 py-3 text-sm">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="font-semibold text-slate-700">
                                            {LABEL_JENIS[item.jenis] ?? item.jenis}
                                            {banyakUnit && item.unit?.nomor_register ? ` · Reg. ${item.unit.nomor_register}` : ''}
                                        </span>
                                        <span className="text-xs text-slate-500">{formatTanggalTabel(item.tanggal)}</span>
                                    </div>
                                    <p className="mt-1 text-xs text-slate-500">
                                        {item.asal_ruang?.nama_ruang ?? '-'} → {item.tujuan_ruang?.nama_ruang ?? '-'} ·{' '}
                                        {item.asal_pegawai?.nama_lengkap ?? '-'} → {item.tujuan_pegawai?.nama_lengkap ?? '-'} ·{' '}
                                        {item.asal_kondisi ?? '-'} → {item.tujuan_kondisi ?? '-'}
                                    </p>
                                    {item.keterangan && <p className="text-xs text-slate-500">{item.keterangan}</p>}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}

function Baris({ label, nilai }: { label: string; nilai: string | null | undefined }) {
    return (
        <div>
            <dt className="text-xs text-slate-500">{label}</dt>
            <dd className="font-semibold text-slate-700">{nilai || '-'}</dd>
        </div>
    );
}
