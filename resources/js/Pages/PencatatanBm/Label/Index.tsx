import { Head, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@/Components/EmptyState';
import SearchInput from '@/Components/SearchInput';
import { Printer } from 'lucide-react';

interface UnitLabel {
    id: string;
    kode_barang: string;
    nama_barang: string | null;
    uraian: string | null;
    merk_tipe: string | null;
    nomor_register: string;
    tahun_perolehan: number;
    ruang: string | null;
    qr_url: string;
}

interface Props {
    units: UnitLabel[];
    tahunList: number[];
    filter: { search: string; tahun: string };
    canCetak: boolean;
    sekolah: { kode_wilayah: string | null; kode_sub_pengguna: string | null; logo_path: string | null };
}

export default function Index({ units, tahunList, filter, canCetak, sekolah }: Props) {
    const [terpilih, setTerpilih] = useState<string[]>([]);
    const [mengirim, setMengirim] = useState(false);
    const [galat, setGalat] = useState<string | null>(null);

    const terapkan = (patch: Partial<{ search: string; tahun: string }>) => {
        router.get(
            '/pencatatan-bm/label',
            { ...filter, ...patch } as Record<string, string>,
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const semuaTerpilih = units.length > 0 && units.every((u) => terpilih.includes(u.id));

    // Filter/pagination bisa menyembunyikan unit; jangan mencetak yang tidak tampil.
    useEffect(() => {
        setTerpilih((sebelum) => sebelum.filter((id) => units.some((u) => u.id === id)));
    }, [units]);

    const toggle = (id: string) => {
        setTerpilih((sebelum) => (sebelum.includes(id) ? sebelum.filter((x) => x !== id) : [...sebelum, id]));
    };

    const toggleSemua = () => {
        setTerpilih(semuaTerpilih ? [] : units.map((u) => u.id));
    };

    // PDF diunduh lewat fetch: POST Inertia tidak bisa memicu unduhan berkas.
    const cetak = async () => {
        if (terpilih.length === 0 || mengirim) {
            return;
        }

        setMengirim(true);
        setGalat(null);

        try {
            const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
            const res = await fetch('/pencatatan-bm/label-cetak', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    Accept: 'application/pdf',
                },
                body: JSON.stringify({ unit_ids: terpilih }),
            });

            const contentType = res.headers.get('content-type') ?? '';

            if (!res.ok || !contentType.includes('pdf')) {
                setGalat('Gagal mencetak label. Silakan pilih ulang barang dan coba lagi.');
                return;
            }

            const url = URL.createObjectURL(await res.blob());
            const tautan = document.createElement('a');
            tautan.href = url;
            tautan.download = 'label-aset.pdf';
            tautan.click();
            URL.revokeObjectURL(url);
        } catch {
            setGalat('Gagal mencetak label. Periksa koneksi lalu coba lagi.');
        } finally {
            setMengirim(false);
        }
    };

    return (
        <AppLayout>
            <Head title="Labeling Aset" />

            <div className="space-y-5">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-bold text-slate-800">Panel Cetak Label Aset</h1>
                        <p className="text-sm text-slate-500">Ketik untuk mencari barang secara realtime</p>
                    </div>
                    <span className="rounded-2xl bg-white px-3 py-2 text-sm font-bold text-slate-700 shadow-sm">
                        {terpilih.length} Label Terpilih
                    </span>
                </header>

                <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                    <div className="flex flex-wrap items-end gap-3 border-b border-slate-100 p-4">
                        <div className="w-full sm:w-72">
                            <label htmlFor="label-cari" className="block text-xs font-semibold text-slate-500">
                                Cari Nama Barang / Merk
                            </label>
                            <SearchInput
                                id="label-cari"
                                value={filter.search}
                                onChange={(value) => terapkan({ search: value })}
                                debounceMs={350}
                                placeholder="Ketik uraian atau merk barang..."
                                ariaLabel="Cari barang untuk label"
                                className="mt-1 w-full"
                            />
                        </div>
                        <div>
                            <label htmlFor="label-tahun" className="block text-xs font-semibold text-slate-500">
                                Filter Tahun
                            </label>
                            <select
                                id="label-tahun"
                                value={filter.tahun}
                                onChange={(e) => terapkan({ tahun: e.target.value })}
                                className="mt-1 min-h-10 rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700"
                            >
                                <option value="">Semua Tahun</option>
                                {tahunList.map((t) => (
                                    <option key={t} value={t}>{t}</option>
                                ))}
                            </select>
                        </div>
                        {/* Acuan punya tombol Refresh di samping filter
                            (`cetak_label.php:397-399`). */}
                        <button
                            type="button"
                            onClick={() => window.location.reload()}
                            className="inline-flex min-h-10 items-center rounded-xl border border-slate-300 bg-white px-3 text-xs font-bold text-slate-700"
                        >
                            Refresh
                        </button>
                    </div>

                    {terpilih.length > 0 && (
                        <div className="flex flex-wrap items-center gap-2 border-b border-blue-100 bg-blue-50 px-4 py-2.5">
                            <span className="mr-auto text-xs font-bold text-blue-800">{terpilih.length} label dipilih</span>
                            <button
                                type="button"
                                onClick={() => setTerpilih([])}
                                className="rounded-lg border border-blue-200 px-3 py-1.5 text-xs font-bold text-blue-700"
                            >
                                Batal
                            </button>
                        </div>
                    )}

                    {units.length === 0 ? (
                        <EmptyState title="Data tidak ditemukan dengan kriteria tersebut." description="Ubah kata kunci atau tambahkan barang lewat Inventaris." />
                    ) : (
                        <div className="divide-y divide-slate-50">
                            <label className="flex min-h-9 cursor-pointer items-center gap-3 bg-slate-50/60 px-4 py-2">
                                <input
                                    type="checkbox"
                                    checked={semuaTerpilih}
                                    onChange={toggleSemua}
                                    aria-label="Pilih Semua yang Tampil"
                                />
                                <span className="text-xs font-bold text-slate-600">Pilih Semua yang Tampil</span>
                            </label>

                            <div className="grid grid-cols-1 p-4 lg:grid-cols-2">
                                {units.map((unit) => (
                                    <label key={unit.id} className="min-w-0 cursor-pointer overflow-x-auto border-b border-dashed border-black p-1 lg:odd:border-r">
                                        <span className="mb-1 flex items-center gap-2 text-xs font-semibold text-black">
                                            <input type="checkbox" checked={terpilih.includes(unit.id)} onChange={() => toggle(unit.id)} aria-label={`Pilih ${unit.uraian ?? unit.nama_barang ?? unit.kode_barang} reg ${unit.nomor_register}`} />
                                            Merk: {unit.merk_tipe || '-'}
                                        </span>
                                        <span className="flex h-[80px] w-[370px] overflow-hidden border-2 border-black bg-white font-[Arial] text-black">
                                            <span className="flex w-[68px] shrink-0 items-center justify-center border-r-2 border-black">
                                                {sekolah.logo_path && <img src={`/storage/${sekolah.logo_path}`} width={61} height={68} className="h-[68px] w-[61px] object-contain" alt="Logo sekolah" />}
                                            </span>
                                            <span className="flex min-w-0 flex-1 flex-col items-center justify-center p-[5px] text-center font-normal">
                                                <span className="text-[12px] leading-normal">11.01.32.{sekolah.kode_wilayah || '00'}.000001.{(sekolah.kode_sub_pengguna || '000001').padStart(6, '0')}.{unit.tahun_perolehan}</span>
                                                <span className="my-[3px] w-[105%] border-t-2 border-black" />
                                                <span className="text-[12px] leading-normal">{unit.kode_barang}.{String(Number(unit.nomor_register)).padStart(4, '0')}</span>
                                                <span className="my-[3px] w-[105%] border-t-2 border-black" />
                                                <span className="w-full break-words pt-[3px] text-[10px] leading-[1.15]">{unit.uraian ?? unit.nama_barang ?? '-'}</span>
                                            </span>
                                            <span className="flex w-[68px] shrink-0 items-center justify-center border-l-2 border-black">
                                                <img src={unit.qr_url} width={61} height={68} className="h-[68px] w-[61px] object-contain" alt={`QR register ${unit.nomor_register}`} loading="lazy" />
                                            </span>
                                        </span>
                                    </label>
                                ))}
                            </div>
                        </div>
                    )}
                </section>

                <div className="flex flex-wrap items-center justify-end gap-2">
                    {galat && (
                        <p className="mr-auto rounded-lg bg-red-50 px-3 py-2 text-xs font-semibold text-red-700" role="alert">
                            {galat}
                        </p>
                    )}
                    {/* Acuan menutup panel dengan `Kembali` (ke `index.php`)
                        lalu `Cetak Label Terpilih` (`cetak_label.php:411-414`). */}
                    <button
                        type="button"
                        onClick={() => router.get('/pencatatan-bm')}
                        className="min-h-10 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-600"
                    >
                        Kembali
                    </button>
                    <button
                        type="button"
                        onClick={cetak}
                        disabled={terpilih.length === 0 || mengirim || !canCetak}
                        title={canCetak ? undefined : 'Butuh izin cetak inventaris'}
                        className="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-50"
                    >
                        <Printer className="h-4 w-4" /> {mengirim ? 'Menyiapkan...' : 'Cetak Label Terpilih'}
                    </button>
                </div>
            </div>
        </AppLayout>
    );
}
