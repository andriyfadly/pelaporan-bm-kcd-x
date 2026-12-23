import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';

import SearchInput from '@/Components/SearchInput';
import EmptyState from '@/Components/EmptyState';
import Modal from '@/Components/Modal';
import ConfirmDialog from '@/Components/ConfirmDialog';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import { formatAngka, formatRupiah, tanggalHariIni } from '@/Utils/format';
import { Download, Pencil, Plus, ShieldCheck, Trash2, Upload } from 'lucide-react';

interface UnitDetailItem {
    id: string;
    nomor_register: string;
    kondisi: string;
}

interface UnitItem {
    id: string;
    unit_ids: string[];
    unit_detail: UnitDetailItem[];
    nomor_register: string;
    volume: number;
    kode_barang: string;
    nama_barang: string | null;
    jenis_aset: string | null;
    merk_tipe: string | null;
    bahan: string | null;
    foto_path: string | null;
    satuan: string | null;
    tanggal_perolehan: string | null;
    tahun_perolehan: number;
    asal_perolehan: string | null;
    harga_satuan: string;
    nilai_perolehan_unit: string;
    no_sertifikat: string | null;
    keterangan: string | null;
    kondisi: string;
    keadaan_perolehan: string | null;
    kondisi_counts: { B: number; RR: number; RB: number };
    status: string;
    ruang?: { id: string; nama_ruang: string } | null;
    pegawai?: { id: string; nama_lengkap: string } | null;
    foto_terbaru: { id: string } | null;
}

interface Props {
    /** Acuan merender seluruh baris dalam satu wadah bergulir, tanpa paginasi. */
    units: UnitItem[];
    filter: { search: string; tahun: string; asal: string };
    tahunList: number[];
    asalList: string[];
    kondisiList: Record<string, string>;
    canKelola: boolean;
}

/**
 * Ringkasan kondisi per baris dihitung backend dari anggota baris pembelian
 * (`barisRentang()`), sama seperti acuan yang menjumlah `kondisi_barang_detail`
 * per `data_barang`.
 */
function hitungKondisi(unit: UnitItem): { B: number; RR: number; RB: number } {
    return unit.kondisi_counts;
}

const BADGE_KONDISI: readonly [keyof ReturnType<typeof hitungKondisi>, string, string][] = [
    ['B', 'Baik', 'bg-emerald-100 text-emerald-800'],
    ['RR', 'RR', 'bg-amber-100 text-amber-800'],
    ['RB', 'RB', 'bg-rose-100 text-rose-800'],
];

function KondisiBadge({ unit }: { unit: UnitItem }) {
    const jumlah = hitungKondisi(unit);

    return (
        <span className="inline-flex flex-wrap gap-1">
            {BADGE_KONDISI.map(([kode, label, kelas]) => (
                <span key={kode} className={`rounded-full px-2 py-0.5 text-xs font-bold ${kelas}`}>
                    {label}: {jumlah[kode]}
                </span>
            ))}
        </span>
    );
}

interface KodeBarangSaran {
    kode_barang: string;
    uraian: string;
    jenis_aset: string | null;
    satuan: string | null;
}

interface KodeBarangAutocompleteProps {
    id: string;
    label: string;
    value: string;
    required?: boolean;
    placeholder?: string;
    error?: string;
    onChange: (value: string) => void;
    onSelect: (item: KodeBarangSaran) => void;
}

function KodeBarangAutocomplete({
    id,
    label,
    value,
    required = false,
    placeholder,
    error,
    onChange,
    onSelect,
}: KodeBarangAutocompleteProps) {
    const [saran, setSaran] = useState<KodeBarangSaran[]>([]);
    const [terbuka, setTerbuka] = useState(false);
    const [memuat, setMemuat] = useState(false);
    const timerRef = useRef<number | null>(null);
    const abortRef = useRef<AbortController | null>(null);
    // Dropdown yang baru saja dipilih tidak boleh ditimpa handler blur.
    const dipilihRef = useRef(false);

    useEffect(() => {
        return () => {
            if (timerRef.current !== null) {
                window.clearTimeout(timerRef.current);
            }
            abortRef.current?.abort();
        };
    }, []);

    const cari = (keyword: string) => {
        if (timerRef.current !== null) {
            window.clearTimeout(timerRef.current);
        }
        abortRef.current?.abort();

        const bersih = keyword.trim();
        if (bersih === '') {
            setSaran([]);
            setTerbuka(false);
            setMemuat(false);
            return;
        }

        setMemuat(true);
        setTerbuka(true);

        timerRef.current = window.setTimeout(() => {
            const controller = new AbortController();
            abortRef.current = controller;

            fetch(`/pencatatan-bm/inventaris/cari-kode-barang?q=${encodeURIComponent(bersih)}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((r) => (r.ok ? r.json() : Promise.reject(new Error('gagal'))))
                .then((data: KodeBarangSaran[]) => {
                    setSaran(data);
                    setMemuat(false);
                })
                .catch((err: unknown) => {
                    if (err instanceof DOMException && err.name === 'AbortError') {
                        return;
                    }
                    setSaran([]);
                    setMemuat(false);
                });
        }, 200);
    };

    /**
     * Acuan `import_barang.php:942-951`: mengetik kode persis lalu meninggalkan
     * input langsung mengisi nama barang, tanpa harus memilih dropdown.
     */
    const terapkanKodePersis = () => {
        setTerbuka(false);

        if (dipilihRef.current) {
            dipilihRef.current = false;

            return;
        }

        const bersih = value.trim();
        if (bersih === '') {
            return;
        }

        const cocok = saran.find((item) => item.kode_barang === bersih);
        if (cocok) {
            onSelect(cocok);

            return;
        }

        const controller = new AbortController();
        abortRef.current = controller;

        fetch(`/pencatatan-bm/inventaris/cari-kode-barang?q=${encodeURIComponent(bersih)}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((r) => (r.ok ? r.json() : Promise.reject(new Error('gagal'))))
            .then((data: KodeBarangSaran[]) => {
                const tepat = data.find((item) => item.kode_barang === bersih);
                if (tepat) {
                    onSelect(tepat);
                }
            })
            .catch((err: unknown) => {
                if (err instanceof DOMException && err.name === 'AbortError') {
                    return;
                }
            });
    };

    return (
        <div className="relative">
            <FieldLabel htmlFor={id} label={label} required={required}>
                <input
                    id={id}
                    type="text"
                    autoComplete="off"
                    value={value}
                    onChange={(e) => {
                        onChange(e.target.value);
                        cari(e.target.value);
                    }}
                    onFocus={() => {
                        if (saran.length > 0) {
                            setTerbuka(true);
                        }
                    }}
                    onBlur={terapkanKodePersis}
                    onKeyDown={(e) => {
                        if (e.key === 'Escape' && terbuka) {
                            e.stopPropagation();
                            setTerbuka(false);
                        }
                    }}
                    placeholder={placeholder}
                    className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm font-normal text-slate-800"
                />
                {error && <p className="mt-1 text-xs text-rose-600">{error}</p>}
            </FieldLabel>

            {terbuka && (
                <div className="absolute left-0 right-0 z-30 mt-1 max-h-60 overflow-y-auto rounded-xl border border-slate-200 bg-white py-1 shadow-lg">
                    {memuat ? (
                        <div className="px-3 py-2 text-xs text-slate-500">Mencari referensi kode barang...</div>
                    ) : saran.length === 0 ? (
                        <div className="px-3 py-2 text-xs text-slate-500">Tidak ada kode barang yang cocok.</div>
                    ) : (
                        saran.map((item) => (
                            <button
                                key={item.kode_barang}
                                type="button"
                                onMouseDown={(e) => e.preventDefault()}
                                onClick={() => {
                                    dipilihRef.current = true;
                                    onSelect(item);
                                    setTerbuka(false);
                                }}
                                className="flex w-full items-center gap-2 px-3 py-2 text-left text-xs hover:bg-blue-50 transition"
                            >
                                <span className="font-mono font-bold text-slate-800">{item.kode_barang}</span>
                                <span className="text-slate-500">—</span>
                                <span className="text-slate-700">{item.uraian}</span>
                                {item.jenis_aset && (
                                    <span className="ml-auto shrink-0 rounded bg-slate-100 px-1.5 py-0.5 text-xs font-semibold text-slate-600">
                                        {item.jenis_aset}
                                    </span>
                                )}
                            </button>
                        ))
                    )}
                </div>
            )}
        </div>
    );
}

/** Acuan `edit_kondisi_unit.php:195` memaginasi daftar unit 10 per halaman. */
const KONDISI_PER_HALAMAN = 10;

const KOSONG = {
    kode_barang: '',
    nama_barang: '',
    jenis_aset: '',
    merk_tipe: '',
    bahan: '',
    satuan: '',
    tanggal_perolehan: tanggalHariIni(),
    volume: 1,
    harga_satuan: 0,
    asal_perolehan: '',
    no_sertifikat: '',
    keadaan_perolehan: 'B',
    keterangan: '',
};

export default function Index({ units, filter, tahunList, asalList, kondisiList, canKelola }: Props) {
    const halaman = usePage<{
        errors: Record<string, string>;
        auth: { user: { sekolah: { nama_sekolah: string } | null } };
    }>().props;
    const galatHalaman = halaman.errors;
    const namaSekolah = halaman.auth.user.sekolah?.nama_sekolah;
    const galatImpor = Object.entries(galatHalaman ?? {}).filter(([kunci]) => kunci.startsWith('baris.'));

    const [modalInput, setModalInput] = useState(false);
    const [modalEdit, setModalEdit] = useState<UnitItem | null>(null);
    const [hapus, setHapus] = useState<UnitItem | null>(null);
    const [berkasImpor, setBerkasImpor] = useState<File | null>(null);
    const [berkasImporLangsung, setBerkasImporLangsung] = useState<File | null>(null);
    const [registerPratinjau, setRegisterPratinjau] = useState('');
    const [registerPratinjauEdit, setRegisterPratinjauEdit] = useState('');
    const [fotoPratinjau, setFotoPratinjau] = useState<string | null>(null);

    const [kondisiUnit, setKondisiUnit] = useState<UnitItem | null>(null);
    const [kondisiPerUnit, setKondisiPerUnit] = useState<Record<string, string>>({});
    const [kondisiSemuaUnit, setKondisiSemuaUnit] = useState('');
    const [halamanKondisi, setHalamanKondisi] = useState(1);
    const [prosesKondisi, setProsesKondisi] = useState(false);
    const [galatKondisi, setGalatKondisi] = useState<string | null>(null);
    const [fotoProses, setFotoProses] = useState<string | null>(null);
    const [galatFoto, setGalatFoto] = useState<Record<string, string>>({});

    const unggahFoto = (unitId: string, berkas: File | null, input: HTMLInputElement | null) => {
        if (!berkas) {
            return;
        }

        setFotoProses(unitId);
        setGalatFoto((sebelum) => ({ ...sebelum, [unitId]: '' }));

        router.post(`/pencatatan-bm/inventaris/${unitId}/foto`, { foto: berkas }, {
            forceFormData: true,
            preserveScroll: true,
            onError: () => {
                setGalatFoto((sebelum) => ({ ...sebelum, [unitId]: 'Gagal mengunggah foto. Coba lagi.' }));
            },
            onFinish: () => {
                setFotoProses(null);
                if (input) {
                    input.value = '';
                }
            },
        });
    };

    const form = useForm({ ...KOSONG, foto: null as File | null });
    const edit = useForm({
        kode_barang: '',
        nama_barang: '',
        jenis_aset: '',
        merk_tipe: '',
        bahan: '',
        satuan: '',
        tanggal_perolehan: '',
        harga_satuan: 0,
        nilai_perolehan_unit: 0,
        asal_perolehan: '',
        no_sertifikat: '',
        keterangan: '',
        volume: 1,
        unit_ids: [] as string[],
    });

    const terapkan = (patch: Partial<{ search: string; tahun: string; asal: string }>) => {
        router.get(
            '/pencatatan-bm/inventaris',
            { ...filter, ...patch } as Record<string, string>,
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const pratinjauRegister = (kode: string, tanggal: string, volume: number) => {
        if (kode.trim() === '') {
            setRegisterPratinjau('');
            return;
        }

        const tahun = tanggal ? new Date(tanggal).getFullYear() : new Date().getFullYear();
        const params = new URLSearchParams({
            kode_barang: kode,
            tahun: String(tahun),
            volume: String(Math.max(1, volume || 1)),
        });
        if (tanggal) {
            params.set('tanggal_perolehan', tanggal);
        }

        fetch(`/pencatatan-bm/inventaris/register-berikutnya?${params.toString()}`, {
            headers: { Accept: 'application/json' },
        })
            .then((r) => (r.ok ? r.json() : Promise.reject(new Error('gagal'))))
            .then((data: { register: string }) => setRegisterPratinjau(data.register))
            .catch(() => setRegisterPratinjau(''));
    };

    /** Acuan menghitung ulang `view_reg` saat kode/volume/tanggal edit berubah (`import_barang.php:873-890`). */
    const pratinjauRegisterEdit = (kode: string, tanggal: string, volume: number) => {
        if (kode.trim() === '') {
            setRegisterPratinjauEdit('');
            return;
        }

        const tahun = tanggal ? new Date(tanggal).getFullYear() : new Date().getFullYear();
        const params = new URLSearchParams({
            kode_barang: kode,
            tahun: String(tahun),
            volume: String(Math.max(1, volume || 1)),
        });
        if (tanggal) {
            params.set('tanggal_perolehan', tanggal);
        }

        fetch(`/pencatatan-bm/inventaris/register-berikutnya?${params.toString()}`, {
            headers: { Accept: 'application/json' },
        })
            .then((r) => (r.ok ? r.json() : Promise.reject(new Error('gagal'))))
            .then((data: { register: string }) => setRegisterPratinjauEdit(data.register))
            .catch(() => setRegisterPratinjauEdit(''));
    };

    const pilihFotoInput = (berkas: File | null) => {
        form.setData('foto', berkas);

        if (fotoPratinjau) {
            URL.revokeObjectURL(fotoPratinjau);
        }

        setFotoPratinjau(berkas ? URL.createObjectURL(berkas) : null);
    };

    const simpanInput = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/pencatatan-bm/inventaris', {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => tutupInput(),
        });
    };

    const simpanEdit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!modalEdit) {
            return;
        }

        edit.put(`/pencatatan-bm/inventaris/${modalEdit.id}`, {
            preserveScroll: true,
            onSuccess: () => tutupEdit(),
        });
    };

    const konfirmasiHapus = () => {
        if (!hapus) {
            return;
        }

        router.delete(`/pencatatan-bm/inventaris/${hapus.id}`, {
            data: { unit_ids: hapus.unit_ids },
            preserveScroll: true,
            onSuccess: () => setHapus(null),
        });
    };

    const impor = (e: React.FormEvent) => {
        e.preventDefault();
        if (!berkasImpor) {
            return;
        }

        router.post(
            '/pencatatan-bm/inventaris-import',
            { file: berkasImpor },
            { preserveScroll: true, forceFormData: true, onSuccess: () => setBerkasImpor(null) },
        );
    };

    const imporLangsung = (e: React.FormEvent) => {
        e.preventDefault();
        if (!berkasImporLangsung) {
            return;
        }

        router.post(
            '/pencatatan-bm/inventaris-import-langsung',
            { file: berkasImporLangsung },
            { preserveScroll: true, forceFormData: true, onSuccess: () => setBerkasImporLangsung(null) },
        );
    };

    const tutupInput = () => {
        setModalInput(false);
        form.reset();
        form.clearErrors();
        setRegisterPratinjau('');

        if (fotoPratinjau) {
            URL.revokeObjectURL(fotoPratinjau);
        }

        setFotoPratinjau(null);
    };

    const bukaEdit = (unit: UnitItem) => {
        edit.setData({
            kode_barang: unit.kode_barang,
            nama_barang: unit.nama_barang ?? '',
            jenis_aset: unit.jenis_aset ?? '',
            merk_tipe: unit.merk_tipe ?? '',
            bahan: unit.bahan ?? '',
            satuan: unit.satuan ?? '',
            tanggal_perolehan: unit.tanggal_perolehan ?? '',
            harga_satuan: Number(unit.harga_satuan),
            nilai_perolehan_unit: Number(unit.nilai_perolehan_unit),
            asal_perolehan: unit.asal_perolehan ?? '',
            no_sertifikat: unit.no_sertifikat ?? '',
            keterangan: unit.keterangan ?? '',
            volume: unit.volume,
            unit_ids: unit.unit_ids,
        });
        setRegisterPratinjauEdit(unit.nomor_register);
        setModalEdit(unit);
    };

    const tutupEdit = () => {
        setModalEdit(null);
        setRegisterPratinjauEdit('');
        edit.reset();
        edit.clearErrors();
    };

    const bukaKondisiUnit = (unit: UnitItem) => {
        const awal: Record<string, string> = {};

        unit.unit_detail.forEach((d) => {
            awal[d.id] = d.kondisi === '-' ? 'B' : d.kondisi;
        });

        setKondisiUnit(unit);
        setKondisiPerUnit(awal);
        setKondisiSemuaUnit('');
        setHalamanKondisi(1);
        setGalatKondisi(null);
    };

    const pilihKondisiSemuaUnit = (kode: string) => {
        setKondisiSemuaUnit(kode);

        if (kode === '') {
            return;
        }

        const baru: Record<string, string> = {};
        Object.keys(kondisiPerUnit).forEach((id) => {
            baru[id] = kode;
        });
        setKondisiPerUnit(baru);
    };

    const simpanKondisiUnit = (e: React.FormEvent) => {
        e.preventDefault();

        if (!kondisiUnit) {
            return;
        }
        setProsesKondisi(true);
        setGalatKondisi(null);

        router.put(
            `/pencatatan-bm/inventaris/${kondisiUnit.id}/kondisi`,
            {
                items: kondisiUnit.unit_detail.map((d) => ({
                    id: d.id,
                    kondisi: kondisiPerUnit[d.id],
                })),
            },
            {
                preserveScroll: true,
                onSuccess: () => setKondisiUnit(null),
                onError: (errors) => setGalatKondisi(Object.values(errors)[0] ?? 'Kondisi gagal disimpan.'),
                onFinish: () => setProsesKondisi(false),
            },
        );
    };

    return (
        <AppLayout>
            <Head title="Inventaris BM" />

            <div className="space-y-5">
                <header className="rounded-2xl bg-gradient-to-br from-blue-900 to-blue-600 px-5 py-4 text-white">
                    <p className="text-xs font-semibold uppercase tracking-[2px] text-white/75">Sistem Inventaris</p>
                    <h2 className="text-xl font-bold">{namaSekolah ?? '-'}</h2>
                </header>

                {canKelola && (
                    <section className="rounded-2xl border border-slate-200 bg-white p-4">
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                            <div>
                                <h2 className="font-bold text-slate-800">Import</h2>
                                <p className="mt-1 text-xs text-slate-500">Format file: .xlsx</p>
                                <a href="/pencatatan-bm/inventaris-template" className="mt-2 inline-flex min-h-9 items-center rounded-lg border border-emerald-200 bg-emerald-50 px-3 text-xs font-bold text-emerald-700">
                                    <Download className="mr-1.5 h-3.5 w-3.5" /> Download Template
                                </a>
                            </div>
                            <div className="md:col-span-2 md:border-l md:border-slate-200 md:pl-4">
                                <form onSubmit={impor}>
                                    <label htmlFor="berkas-impor" className="block text-xs font-semibold text-slate-600">
                                        Pilih File Excel
                                    </label>
                                    <div className="mt-2 flex flex-wrap items-center gap-2">
                                        <input
                                            id="berkas-impor"
                                            type="file"
                                            accept=".xlsx,.xls,.csv"
                                            onChange={(e) => setBerkasImpor(e.target.files?.[0] ?? null)}
                                            className="min-h-10 flex-1 text-xs text-slate-600 file:mr-2 file:cursor-pointer file:rounded-lg file:border file:border-slate-200 file:bg-white file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-slate-700"
                                        />
                                        <button
                                            type="submit"
                                            disabled={!berkasImpor}
                                            className="inline-flex min-h-10 items-center gap-1.5 rounded-lg bg-slate-800 px-3 text-xs font-bold text-white disabled:opacity-50"
                                        >
                                            <Upload className="h-3.5 w-3.5" /> Preview & Import
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setModalInput(true)}
                                            className="inline-flex min-h-10 items-center gap-1.5 rounded-lg bg-blue-600 px-3 text-xs font-bold text-white"
                                        >
                                            <Plus className="h-3.5 w-3.5" /> Input Manual Barang
                                        </button>
                                    </div>
                                </form>

                                <div className="mt-4 border-t border-slate-200 pt-3">
                                    <h3 className="text-xs font-bold text-slate-700">Import Langsung</h3>
                                    <p className="mt-1 text-xs text-slate-500">Format file: .xlsx (11 kolom, termasuk Sumber Perolehan dan Bahan).</p>
                                    <a href="/pencatatan-bm/inventaris-template-langsung" className="mt-2 inline-flex min-h-9 items-center rounded-lg border border-emerald-200 bg-emerald-50 px-3 text-xs font-bold text-emerald-700">
                                        <Download className="mr-1.5 h-3.5 w-3.5" /> Download Template
                                    </a>
                                    <form onSubmit={imporLangsung} className="mt-2">
                                        <label htmlFor="berkas-impor-langsung" className="block text-xs font-semibold text-slate-600">
                                            Pilih File Excel
                                        </label>
                                        <div className="mt-2 flex flex-wrap items-center gap-2">
                                            <input
                                                id="berkas-impor-langsung"
                                                type="file"
                                                accept=".xlsx,.xls,.csv"
                                                onChange={(e) => setBerkasImporLangsung(e.target.files?.[0] ?? null)}
                                                className="min-h-10 flex-1 text-xs text-slate-600 file:mr-2 file:cursor-pointer file:rounded-lg file:border file:border-slate-200 file:bg-white file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-slate-700"
                                            />
                                            <button
                                                type="submit"
                                                disabled={!berkasImporLangsung}
                                                className="inline-flex min-h-10 items-center gap-1.5 rounded-lg bg-emerald-700 px-3 text-xs font-bold text-white disabled:opacity-50"
                                            >
                                                <Upload className="h-3.5 w-3.5" /> Import Data
                                            </button>
                                        </div>
                                    </form>
                                </div>

                                {galatImpor.length > 0 && (
                                    <ul className="mt-3 space-y-1 rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700">
                                        {galatImpor.map(([kunci, pesan]) => (
                                            <li key={kunci}>{pesan}</li>
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </div>
                    </section>
                )}

                <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                    {/* Acuan: judul dan filter dalam satu bilah gradasi biru. */}
                    <div className="flex flex-wrap items-center gap-2 bg-gradient-to-br from-blue-900 to-blue-600 p-4">
                        <h2 className="mr-auto text-base font-bold text-white">Daftar Barang</h2>
                        <select
                            value={filter.tahun}
                            onChange={(e) => terapkan({ tahun: e.target.value })}
                            aria-label="Filter tahun"
                            className="min-h-10 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-800"
                        >
                            <option value="">Semua Tahun</option>
                            {tahunList.map((t) => (
                                <option key={t} value={t}>{t}</option>
                            ))}
                        </select>
                        <select
                            value={filter.asal}
                            onChange={(e) => terapkan({ asal: e.target.value })}
                            aria-label="Filter sumber perolehan"
                            className="min-h-10 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-800"
                        >
                            <option value="">Semua Sumber Perolehan</option>
                            {asalList.map((a) => (
                                <option key={a} value={a}>{a}</option>
                            ))}
                        </select>
                        <SearchInput
                            value={filter.search}
                            onChange={(value) => terapkan({ search: value })}
                            debounceMs={350}
                            placeholder="Cari nama, kode, atau merk..."
                            ariaLabel="Cari barang inventaris"
                            className="w-full sm:w-72"
                        />
                    </div>

                    {units.length === 0 && (
                        <EmptyState title="Data barang tidak ditemukan..." description="Ubah filter atau tambahkan barang baru." />
                    )}
                    {units.length > 0 && (
                        <>
                        <ul className="divide-y divide-slate-100 md:hidden">
                            {units.map((unit, index) => (
                                <li key={unit.id} className="space-y-3 p-4">
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-bold text-slate-800">{unit.nama_barang ?? '-'}</p>
                                            <p className="text-xs text-slate-500">{unit.merk_tipe ?? '-'}</p>
                                        </div>
                                        <span className="shrink-0 rounded-full border border-slate-200 px-2 py-0.5 font-mono text-xs text-slate-600">
                                            {unit.nomor_register}
                                        </span>
                                    </div>

                                    {unit.foto_terbaru && (
                                        <img
                                            src={`/pencatatan-bm/foto/${unit.foto_terbaru.id}`}
                                            alt={`Foto ${unit.nama_barang ?? unit.kode_barang}`}
                                            className="h-20 w-28 rounded-lg border border-slate-200 object-cover"
                                        />
                                    )}

                                    <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                        <dt className="text-slate-500">Kode</dt>
                                        <dd className="text-right font-mono text-slate-700">{unit.kode_barang}</dd>
                                        <dt className="text-slate-500">Tgl Perolehan</dt>
                                        <dd className="text-right text-slate-700">{unit.tanggal_perolehan ? unit.tanggal_perolehan.split('-').reverse().join('/') : '-'}</dd>
                                        <dt className="text-slate-500">Sumber</dt>
                                        <dd className="text-right text-slate-700">{unit.asal_perolehan ?? '-'}</dd>
                                        <dt className="text-slate-500">Volume</dt>
                                        <dd className="text-right text-slate-700">{`${unit.volume} ${unit.satuan ?? ''}`.trim()}</dd>
                                        <dt className="text-slate-500">Harga Satuan</dt>
                                        <dd className="text-right text-slate-700">{formatRupiah(unit.harga_satuan)}</dd>
                                        <dt className="text-slate-500">Kondisi</dt>
                                        <dd className="text-right">
                                            <KondisiBadge unit={unit} />
                                        </dd>
                                    </dl>

                                    <div className="flex flex-wrap items-center gap-1">
                                        {canKelola && (
                                            <button
                                                type="button"
                                                onClick={() => bukaKondisiUnit(unit)}
                                                aria-label={`Edit kondisi unit ${unit.nomor_register}`}
                                                className="inline-flex min-h-9 items-center gap-1 rounded-lg border border-slate-200 px-2 text-xs font-bold text-slate-700"
                                            >
                                                <ShieldCheck className="h-4 w-4" /> Kondisi
                                            </button>
                                        )}
                                        {canKelola && (
                                            <>
                                                <button
                                                    type="button"
                                                    onClick={() => bukaEdit(unit)}
                                                    aria-label={`Edit unit ${unit.nomor_register}`}
                                                    className="inline-flex min-h-9 items-center gap-1 rounded-lg border border-slate-200 px-2 text-xs font-bold text-slate-700"
                                                >
                                                    <Pencil className="h-4 w-4" /> Edit
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => setHapus(unit)}
                                                    aria-label={`Hapus unit ${unit.nomor_register}`}
                                                    className="inline-flex min-h-9 items-center gap-1 rounded-lg border border-rose-200 px-2 text-xs font-bold text-rose-600"
                                                >
                                                    <Trash2 className="h-4 w-4" /> Hapus
                                                </button>
                                                <label className="inline-flex min-h-9 items-center gap-1 rounded-lg border border-slate-200 px-2 text-xs font-bold text-blue-700">
                                                    {fotoProses === unit.id ? 'Mengunggah...' : 'Foto'}
                                                    <input
                                                        type="file"
                                                        accept="image/jpeg,image/png,image/webp"
                                                        className="hidden"
                                                        disabled={fotoProses === unit.id}
                                                        onChange={(e) => {
                                                            const input = e.currentTarget;
                                                            unggahFoto(unit.id, input.files?.[0] ?? null, input);
                                                        }}
                                                    />
                                                </label>
                                            </>
                                        )}
                                    </div>
                                    {galatFoto[unit.id] && (
                                        <p className="text-xs text-rose-600">{galatFoto[unit.id]}</p>
                                    )}
                                </li>
                            ))}
                        </ul>

                        <div className="hidden md:block max-h-[600px] overflow-auto">
                            <table className="w-full min-w-[1080px] text-sm">
                                {/* Acuan menempelkan header saat daftar digulir (`import_barang.php:438`). */}
                                <thead>
                                    <tr className="sticky top-0 z-10 border-b border-slate-100 bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                                        <th className="px-4 py-3">No</th>
                                        <th className="px-4 py-3">No. Reg</th>
                                        <th className="px-4 py-3">Foto Barang</th>
                                        <th className="px-4 py-3">Nama Barang / Merk</th>
                                        <th className="px-4 py-3">Tgl Perolehan</th>
                                        <th className="px-4 py-3">Sumber Perolehan</th>
                                        <th className="px-4 py-3">Vol</th>
                                        <th className="px-4 py-3 text-right">Harga Satuan</th>
                                        <th className="px-4 py-3">Kondisi</th>
                                        <th className="px-4 py-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {units.map((unit, index) => (
                                        <tr key={unit.id} className="border-b border-slate-50 last:border-0 hover:bg-slate-50/60">
                                            <td className="px-4 py-3 text-slate-500">{index + 1}</td>
                                            <td className="whitespace-nowrap px-4 py-3 font-mono text-xs font-bold text-slate-700">{unit.nomor_register || '-'}</td>
                                            <td className="px-4 py-3">
                                                {unit.foto_terbaru ? (
                                                    <img
                                                        src={`/pencatatan-bm/foto/${unit.foto_terbaru.id}`}
                                                        alt={`Foto ${unit.nama_barang ?? unit.kode_barang}`}
                                                        className="h-16 w-20 rounded-lg border border-slate-200 object-cover"
                                                    />
                                                ) : (
                                                    // Acuan menampilkan `upload/no-photo.png` lalu jatuh ke
                                                    // placeholder yang sama saat berkas tidak ada.
                                                    <img
                                                        src="https://placehold.co/100x100?text=Barang"
                                                        alt="Belum ada foto"
                                                        className="h-16 w-20 rounded-lg border border-slate-200 object-cover"
                                                    />
                                                )}
                                                {canKelola && (
                                                    <label className="mt-1 block cursor-pointer text-xs font-bold text-blue-600 hover:underline">
                                                        {fotoProses === unit.id ? 'Mengunggah...' : 'Pilih Foto'}
                                                        <input
                                                            type="file"
                                                            accept="image/jpeg,image/png,image/webp"
                                                            className="hidden"
                                                            disabled={fotoProses === unit.id}
                                                            onChange={(e) => {
                                                                const input = e.currentTarget;
                                                                unggahFoto(unit.id, input.files?.[0] ?? null, input);
                                                            }}
                                                        />
                                                    </label>
                                                )}
                                                {galatFoto[unit.id] && (
                                                    <p className="mt-1 text-xs text-rose-600">{galatFoto[unit.id]}</p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="font-semibold text-slate-700">{unit.nama_barang ?? '-'}</p>
                                                <p className="text-xs text-slate-500">{unit.merk_tipe ?? '-'}</p>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-slate-600">
                                                {unit.tanggal_perolehan ? unit.tanggal_perolehan.split('-').reverse().join('/') : '-'}
                                            </td>
                                            <td className="px-4 py-3 text-slate-600">{unit.asal_perolehan ?? '-'}</td>
                                            <td className="whitespace-nowrap px-4 py-3 text-slate-600">{`${unit.volume} ${unit.satuan ?? ''}`.trim()}</td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right text-slate-600">{formatRupiah(unit.harga_satuan)}</td>
                                            <td className="px-4 py-3">
                                                <KondisiBadge unit={unit} />
                                            </td>
                                            <td className="px-4 py-3">
                                                <div className="flex items-center justify-end gap-1">
                                                    {canKelola && (
                                                        <button
                                                            type="button"
                                                            title="Edit Detail Kondisi Unit"
                                                            aria-label="Edit Detail Kondisi Unit"
                                                            onClick={() => bukaKondisiUnit(unit)}
                                                            className="inline-flex min-h-9 min-w-9 items-center justify-center rounded-lg p-1.5 text-emerald-600 hover:bg-emerald-50"
                                                        >
                                                            <ShieldCheck className="h-4 w-4" />
                                                        </button>
                                                    )}
                                                    {canKelola && (
                                                        <>
                                                            <button
                                                                type="button"
                                                                title="Edit Barang"
                                                                aria-label="Edit Barang"
                                                                onClick={() => bukaEdit(unit)}
                                                                className="inline-flex min-h-9 min-w-9 items-center justify-center rounded-lg p-1.5 text-slate-500 hover:bg-slate-100"
                                                            >
                                                                <Pencil className="h-4 w-4" />
                                                            </button>
                                                            <button
                                                                type="button"
                                                                title="Hapus Barang"
                                                                aria-label="Hapus Barang"
                                                                onClick={() => setHapus(unit)}
                                                                className="inline-flex min-h-9 min-w-9 items-center justify-center rounded-lg p-1.5 text-rose-500 hover:bg-rose-50"
                                                            >
                                                                <Trash2 className="h-4 w-4" />
                                                            </button>
                                                        </>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        </>
                    )}
                </section>

            </div>

            <Modal isOpen={modalInput} onClose={tutupInput} title="INPUT DATA INVENTARIS MANUAL" maxWidth="4xl">
                <form
                    onSubmit={simpanInput}
                    encType="multipart/form-data"
                    className="space-y-3"
                >
                    <WajibNote />

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <p className="text-xs font-extrabold uppercase tracking-wide text-blue-900 sm:col-span-2">Informasi Sistem</p>

                        <div className="sm:col-span-2">
                            <p className="block text-xs font-semibold text-slate-600">Preview Foto</p>
                            <div className="mt-1 flex items-center justify-center rounded-xl border border-dashed border-slate-300 bg-slate-50 p-2">
                                {fotoPratinjau ? (
                                    <img src={fotoPratinjau} alt="Pratinjau foto barang" className="h-40 w-full rounded-lg object-contain" />
                                ) : (
                                    <p className="py-12 text-xs text-slate-500">Belum ada foto dipilih</p>
                                )}
                            </div>
                            <FieldLabel htmlFor="input-foto" label="Upload Foto Barang">
                                <input
                                    id="input-foto"
                                    type="file"
                                    accept="image/*"
                                    onChange={(e) => pilihFotoInput(e.target.files?.[0] ?? null)}
                                    className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                                />
                            </FieldLabel>
                        </div>

                        <label htmlFor="input-register-pratinjau" className="block text-xs font-semibold text-slate-600">
                            No. Register (Otomatis)
                            <input
                                id="input-register-pratinjau"
                                readOnly
                                placeholder="Otomatis"
                                value={registerPratinjau || '.......'}
                                className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-sm text-slate-500"
                            />
                        </label>

                        <label htmlFor="input-no-sertifikat" className="block text-xs font-semibold text-slate-600">
                            No. Identitas
                            <input
                                id="input-no-sertifikat"
                                type="text"
                                placeholder="Nomor identitas barang"
                                value={form.data.no_sertifikat}
                                onChange={(e) => form.setData('no_sertifikat', e.target.value)}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </label>

                        <p className="text-xs font-extrabold uppercase tracking-wide text-blue-900 sm:col-span-2">Data Utama</p>

                        <KodeBarangAutocomplete
                            id="input-kode-barang"
                            label="Kode Barang / Cari Nama Barang"
                            required
                            value={form.data.kode_barang}
                            placeholder="Contoh: 1.02.01 atau ketik nama barang Laptop..."
                            error={form.errors.kode_barang}
                            onChange={(val) => {
                                form.setData('kode_barang', val);
                                pratinjauRegister(val, form.data.tanggal_perolehan, form.data.volume);
                            }}
                            onSelect={(item) => {
                                form.setData((prev) => ({
                                    ...prev,
                                    kode_barang: item.kode_barang,
                                    nama_barang: item.uraian,
                                    jenis_aset: item.jenis_aset ?? '',
                                    satuan: prev.satuan.trim() === '' && item.satuan ? item.satuan : prev.satuan,
                                }));
                                pratinjauRegister(item.kode_barang, form.data.tanggal_perolehan, form.data.volume);
                            }}
                        />

                        <label htmlFor="input-nama-barang" className="block text-xs font-semibold text-slate-600">
                            Nama Jenis Barang (Otomatis dari Kode Barang)
                            <input
                                required
                                id="input-nama-barang"
                                type="text"
                                readOnly
                                value={form.data.nama_barang}
                                onChange={(e) => form.setData('nama_barang', e.target.value)}
                                placeholder="Terisi otomatis setelah Kode Aset dipilih"
                                className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600"
                            />
                        </label>

                        <label htmlFor="input-jenis-aset" className="block text-xs font-semibold text-slate-600">
                            Jenis Aset (Otomatis dari Kode Barang)
                            <input
                                id="input-jenis-aset"
                                type="text"
                                readOnly
                                value={form.data.jenis_aset}
                                placeholder="Otomatis"
                                className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600"
                            />
                        </label>

                        <FieldLabel htmlFor="input-merk-tipe" label="Merek / Type" required>
                            <input
                                required
                                id="input-merk-tipe"
                                type="text"
                                placeholder="Contoh: Lenovo ThinkPad"
                                value={form.data.merk_tipe}
                                onChange={(e) => form.setData('merk_tipe', e.target.value)}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </FieldLabel>

                        <FieldLabel htmlFor="input-bahan" label="Bahan / Material" required>
                            <input
                                required
                                id="input-bahan"
                                type="text"
                                placeholder="Contoh: Besi"
                                value={form.data.bahan}
                                onChange={(e) => form.setData('bahan', e.target.value)}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </FieldLabel>

                        <FieldLabel htmlFor="input-volume" label="Volume" required>
                            <input
                                required
                                id="input-volume"
                                type="number"
                                min={1}
                                max={500}
                                placeholder="1–500"
                                value={form.data.volume}
                                onChange={(e) => {
                                    form.setData('volume', Number(e.target.value));
                                    pratinjauRegister(form.data.kode_barang, form.data.tanggal_perolehan, Number(e.target.value));
                                }}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                            {form.errors.volume && <p className="mt-1 text-xs text-rose-600">{form.errors.volume}</p>}
                        </FieldLabel>

                        <FieldLabel htmlFor="input-satuan" label="Satuan" required>
                            <input
                                required
                                id="input-satuan"
                                type="text"
                                value={form.data.satuan}
                                onChange={(e) => form.setData('satuan', e.target.value)}
                                placeholder="Unit"
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </FieldLabel>

                        <label htmlFor="input-keadaan" className="block text-xs font-semibold text-slate-600">
                            Keadaan Barang
                            <select
                                id="input-keadaan"
                                value={form.data.keadaan_perolehan}
                                onChange={(e) => form.setData('keadaan_perolehan', e.target.value)}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            >
                                {Object.entries(kondisiList).map(([kode, label]) => (
                                    <option key={kode} value={kode}>{`${kode} (${label})`}</option>
                                ))}
                            </select>
                        </label>

                        <FieldLabel htmlFor="input-harga-satuan" label="Harga Satuan (Rp)" required>
                            <input
                                required
                                id="input-harga-satuan"
                                type="text"
                                inputMode="numeric"
                                placeholder="Contoh: 9.000.000"
                                value={formatAngka(form.data.harga_satuan)}
                                onChange={(e) => form.setData('harga_satuan', Number(e.target.value.replace(/[^0-9]/g, '') || 0))}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </FieldLabel>

                        <label htmlFor="input-keterangan" className="block text-xs font-semibold text-slate-600 sm:col-span-2">
                            Keterangan
                            <textarea
                                id="input-keterangan"
                                value={form.data.keterangan}
                                placeholder="Catatan tambahan, mis. kondisi saat diterima"
                                onChange={(e) => form.setData('keterangan', e.target.value)}
                                rows={2}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </label>

                        <p className="text-xs font-extrabold uppercase tracking-wide text-blue-900 sm:col-span-2">Data Perolehan</p>

                        <label htmlFor="input-asal-perolehan" className="block text-xs font-semibold text-slate-600">
                            Asal Usul Perolehan
                            <input
                                id="input-asal-perolehan"
                                type="text"
                                value={form.data.asal_perolehan}
                                onChange={(e) => form.setData('asal_perolehan', e.target.value)}
                                placeholder="BOS / APBN / Hibah"
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </label>

                        <FieldLabel htmlFor="input-tanggal-perolehan" label="Tanggal Perolehan" required>
                            <input
                                id="input-tanggal-perolehan"
                                type="date"
                                value={form.data.tanggal_perolehan}
                                onChange={(e) => {
                                    form.setData('tanggal_perolehan', e.target.value);
                                    pratinjauRegister(form.data.kode_barang, e.target.value, form.data.volume);
                                }}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                            {form.errors.tanggal_perolehan && (
                                <p className="mt-1 text-xs text-rose-600">{form.errors.tanggal_perolehan}</p>
                            )}
                        </FieldLabel>
                    </div>

                    <div className="flex justify-end gap-2 pt-2">
                        <button type="button" onClick={tutupInput} className="rounded-xl px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100">
                            Tutup
                        </button>
                        <button type="submit" disabled={form.processing} className="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white disabled:opacity-60">
                            Simpan Barang
                        </button>
                    </div>
                </form>
            </Modal>

            <Modal
                isOpen={kondisiUnit !== null}
                onClose={() => setKondisiUnit(null)}
                title="EDIT KONDISI BARANG PER UNIT"
            >
                <form onSubmit={simpanKondisiUnit} className="space-y-3">
                    <WajibNote />
                    {galatKondisi && <p role="alert" className="text-sm text-rose-700">{galatKondisi}</p>}
                    <div>
                        <p className="font-bold text-slate-800">
                            {kondisiUnit?.merk_tipe
                                ? `${kondisiUnit.nama_barang ?? '-'} - ${kondisiUnit.merk_tipe}`
                                : (kondisiUnit?.nama_barang ?? '-')}
                        </p>
                        <p className="text-sm text-slate-500">Silakan tentukan kondisi fisik untuk setiap unit item:</p>
                    </div>

                    <div className="flex items-center justify-between gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2">
                        <label htmlFor="input-kondisi-semua" className="text-xs font-bold text-slate-600">Ubah Semua Sekaligus:</label>
                        <select
                            id="input-kondisi-semua"
                            value={kondisiSemuaUnit}
                            onChange={(e) => pilihKondisiSemuaUnit(e.target.value)}
                            className="min-h-10 w-40 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-bold focus:ring-2 focus:ring-blue-500"
                        >
                            <option value="">-- Pilih Kondisi --</option>
                            {Object.entries(kondisiList).map(([kode, label]) => (
                                <option key={kode} value={kode}>{`${kode} (${label})`}</option>
                            ))}
                        </select>
                    </div>

                    <div className="max-h-72 space-y-2 overflow-y-auto pr-1">
                        {kondisiUnit?.unit_detail
                            .slice((halamanKondisi - 1) * KONDISI_PER_HALAMAN, halamanKondisi * KONDISI_PER_HALAMAN)
                            .map((unit) => (
                            <div key={unit.id} className="flex items-center gap-3 rounded-xl border border-slate-100 px-3 py-2">
                                <FieldLabel label={`Nomor Unit: ${unit.nomor_register.padStart(3, '0')}`} htmlFor={`kondisi-unit-${unit.id}`} required className="flex w-full flex-wrap items-center justify-between gap-3 text-sm font-bold text-slate-700">
                                    <select
                                        id={`kondisi-unit-${unit.id}`}
                                        value={kondisiPerUnit[unit.id] ?? 'B'}
                                        onChange={(e) => setKondisiPerUnit((s2) => ({ ...s2, [unit.id]: e.target.value }))}
                                        aria-label={`Kondisi unit ${unit.nomor_register}`}
                                        className="min-h-10 w-40 rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs font-bold focus:ring-2 focus:ring-blue-500"
                                    >
                                        {Object.entries(kondisiList).map(([kode, label]) => (
                                            <option key={kode} value={kode}>{`${kode} (${label})`}</option>
                                        ))}
                                    </select>
                                </FieldLabel>
                            </div>
                        ))}
                    </div>

                    {kondisiUnit && Math.ceil(kondisiUnit.unit_detail.length / KONDISI_PER_HALAMAN) > 1 && (
                        <nav aria-label="Halaman kondisi unit" className="flex flex-wrap items-center justify-center gap-1">
                            {Array.from(
                                { length: Math.ceil(kondisiUnit.unit_detail.length / KONDISI_PER_HALAMAN) },
                                (_, i) => i + 1,
                            ).map((nomor) => (
                                <button
                                    key={nomor}
                                    type="button"
                                    onClick={() => setHalamanKondisi(nomor)}
                                    aria-current={nomor === halamanKondisi}
                                    className={`min-h-9 min-w-9 rounded-lg border px-2 text-xs font-bold ${
                                        nomor === halamanKondisi
                                            ? 'border-blue-600 bg-blue-600 text-white'
                                            : 'border-slate-200 text-slate-700'
                                    }`}
                                >
                                    {nomor}
                                </button>
                            ))}
                        </nav>
                    )}

                    <div className="flex justify-end gap-2 pt-1">
                        <button
                            type="button"
                            onClick={() => setKondisiUnit(null)}
                            className="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-600"
                        >
                            Tutup
                        </button>
                        <button
                            type="submit"
                            disabled={prosesKondisi}
                            className="min-h-11 rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-50"
                        >
                            Simpan Kondisi
                        </button>
                    </div>
                </form>
            </Modal>

            <Modal isOpen={modalEdit !== null} onClose={tutupEdit} title="EDIT DATA INVENTARIS" maxWidth="4xl">
                <form onSubmit={simpanEdit} className="space-y-3">
                    <WajibNote />

                    <label htmlFor="edit-register" className="block text-xs font-semibold text-slate-600">
                        No. Register Saat Ini
                        <input
                            id="edit-register"
                            readOnly
                            placeholder="Otomatis"
                            value={registerPratinjauEdit || (modalEdit?.nomor_register ?? '')}
                            className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-sm text-slate-500"
                        />
                    </label>

                    <label htmlFor="edit-no-sertifikat" className="block text-xs font-semibold text-slate-600">
                        No. Identitas
                        <input
                            id="edit-no-sertifikat"
                            type="text"
                            readOnly
                            placeholder="Otomatis"
                            value={edit.data.no_sertifikat}
                            className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-500"
                        />
                    </label>

                    <p className="text-xs font-extrabold uppercase tracking-wide text-blue-900">Data Utama</p>

                    <KodeBarangAutocomplete
                        id="edit-kode-barang"
                        label="Kode Barang / Cari Nama Barang"
                        required
                        value={edit.data.kode_barang}
                        placeholder="Ketik kode baru atau nama barang baru untuk merubah..."
                        error={edit.errors.kode_barang}
                        onChange={(val) => {
                            edit.setData('kode_barang', val);
                            pratinjauRegisterEdit(val, edit.data.tanggal_perolehan, edit.data.volume);
                        }}
                        onSelect={(item) => {
                            edit.setData((prev) => ({
                                ...prev,
                                kode_barang: item.kode_barang,
                                nama_barang: item.uraian,
                                jenis_aset: item.jenis_aset ?? '',
                                satuan: prev.satuan.trim() === '' && item.satuan ? item.satuan : prev.satuan,
                            }));
                            pratinjauRegisterEdit(item.kode_barang, edit.data.tanggal_perolehan, edit.data.volume);
                        }}
                    />

                    <label htmlFor="edit-nama-barang" className="block text-xs font-semibold text-slate-600">
                        Nama Jenis Barang (otomatis dari kode barang)
                        <input
                            required
                            id="edit-nama-barang"
                            type="text"
                            readOnly
                            placeholder="Otomatis berubah mengikuti kode barang diatas"
                            value={edit.data.nama_barang}
                            className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600"
                        />
                        {edit.errors.nama_barang && <p className="mt-1 text-xs text-rose-600">{edit.errors.nama_barang}</p>}
                    </label>

                    <label htmlFor="edit-jenis-aset" className="block text-xs font-semibold text-slate-600">
                        Jenis Aset (otomatis dari kode barang)
                        <input
                            id="edit-jenis-aset"
                            type="text"
                            readOnly
                            placeholder="Otomatis"
                            value={edit.data.jenis_aset}
                            className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600"
                        />
                    </label>

                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label htmlFor="edit-merk-tipe" className="block text-xs font-semibold text-slate-600">
                            Merek / Type
                            <input
                                required
                                id="edit-merk-tipe"
                                type="text"
                                placeholder="Contoh: Lenovo ThinkPad"
                                value={edit.data.merk_tipe}
                                onChange={(e) => edit.setData('merk_tipe', e.target.value)}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </label>

                        <label htmlFor="edit-bahan" className="block text-xs font-semibold text-slate-600">
                            Bahan / Material
                            <input
                                required
                                id="edit-bahan"
                                type="text"
                                placeholder="Contoh: Besi"
                                value={edit.data.bahan}
                                onChange={(e) => edit.setData('bahan', e.target.value)}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </label>

                        <FieldLabel htmlFor="edit-volume" label="Volume" required>
                            <input
                                required
                                id="edit-volume"
                                type="number"
                                min={1}
                                max={500}
                                placeholder="1–500"
                                value={edit.data.volume}
                                onChange={(e) => {
                                    edit.setData('volume', Number(e.target.value));
                                    pratinjauRegisterEdit(edit.data.kode_barang, edit.data.tanggal_perolehan, Number(e.target.value));
                                }}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                            {edit.errors.volume && <p className="mt-1 text-xs text-rose-600">{edit.errors.volume}</p>}
                        </FieldLabel>

                        <label htmlFor="edit-satuan" className="block text-xs font-semibold text-slate-600">
                            Satuan
                            <input
                                required
                                id="edit-satuan"
                                type="text"
                                placeholder="Unit"
                                value={edit.data.satuan}
                                onChange={(e) => edit.setData('satuan', e.target.value)}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </label>

                        <FieldLabel htmlFor="edit-harga-satuan" label="Harga Satuan (Rp)" required>
                            <input
                                required
                                id="edit-harga-satuan"
                                type="text"
                                inputMode="numeric"
                                placeholder="Contoh: 9.000.000"
                                value={formatAngka(edit.data.harga_satuan)}
                                onChange={(e) => edit.setData('harga_satuan', Number(e.target.value.replace(/[^0-9]/g, '') || 0))}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </FieldLabel>

                        <label htmlFor="edit-keterangan" className="block text-xs font-semibold text-slate-600 sm:col-span-2">
                            Keterangan
                            <textarea
                                id="edit-keterangan"
                                value={edit.data.keterangan}
                                placeholder="Catatan tambahan, mis. kondisi saat diterima"
                                onChange={(e) => edit.setData('keterangan', e.target.value)}
                                rows={2}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </label>

                        <p className="text-xs font-extrabold uppercase tracking-wide text-blue-900 sm:col-span-2">Data Perolehan (Bisa Diubah)</p>

                        <label htmlFor="edit-asal-perolehan" className="block text-xs font-semibold text-slate-600">
                            Asal Usul Perolehan
                            <input
                                id="edit-asal-perolehan"
                                type="text"
                                placeholder="BOS / APBN / Hibah"
                                value={edit.data.asal_perolehan}
                                onChange={(e) => edit.setData('asal_perolehan', e.target.value)}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </label>

                        <FieldLabel htmlFor="edit-tanggal-perolehan" label="Tanggal Perolehan" required>
                            <input
                                id="edit-tanggal-perolehan"
                                type="date"
                                value={edit.data.tanggal_perolehan}
                                onChange={(e) => {
                                    edit.setData('tanggal_perolehan', e.target.value);
                                    pratinjauRegisterEdit(edit.data.kode_barang, e.target.value, edit.data.volume);
                                }}
                                className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </FieldLabel>
                    </div>

                    <div className="flex justify-end gap-2 pt-2">
                        <button type="button" onClick={tutupEdit} className="rounded-xl px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-100">
                            Tutup
                        </button>
                        <button type="submit" disabled={edit.processing} className="rounded-xl bg-blue-600 px-4 py-2 text-xs font-bold text-white disabled:opacity-60">
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </Modal>

            <ConfirmDialog
                isOpen={hapus !== null}
                title="Hapus Data?"
                message="Data barang ini akan dihapus permanen dan tidak dapat dikembalikan."
                confirmText="Ya, Hapus"
                onConfirm={konfirmasiHapus}
                onClose={() => setHapus(null)}
            />
        </AppLayout>
    );
}
