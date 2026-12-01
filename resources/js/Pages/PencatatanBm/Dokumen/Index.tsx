import { Head } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { FileDown } from 'lucide-react';
import { tanggalHariIni } from '@/Utils/format';

interface RuangRingkas {
    id: string;
    nama_ruang: string;
}

interface Props {
    ruangList: RuangRingkas[];
    pjPerRuang: Record<string, { id: string; nama: string }[]>;
    canCetak: boolean;
}

/**
 * Kartu Inventaris Ruangan, paritas `kartu_inventaris_ruangan.php`: satu form
 * pilih ruangan + tanggal cetak + maksimal tiga penanda tangan (PJ ruangan
 * opsional), lalu buka PDF di tab baru.
 */
export default function Index({ ruangList, pjPerRuang, canCetak }: Props) {
    // Acuan mulai dengan ruangan kosong dan nol centang
    // (`kartu_inventaris_ruangan.php:353-380,428`): tombol baru aktif setelah
    // ruangan dipilih dan minimal dua penanda tangan dicentang.
    const [ruangId, setRuangId] = useState('');
    const opsiPj = pjPerRuang[ruangId] ?? [];
    const [tanggalKir, setTanggalKir] = useState(() => tanggalHariIni());
    const [penandaTangan, setPenandaTangan] = useState<Record<'show_ks' | 'show_wks' | 'show_pb', boolean>>({
        show_ks: false,
        show_wks: false,
        show_pb: false,
    });
    const [showPj, setShowPj] = useState(false);
    const [penanggungJawab, setPenanggungJawab] = useState('');
    const [galatKir, setGalatKir] = useState<string | null>(null);

    const jumlahPenandaTangan =
        (['show_ks', 'show_wks', 'show_pb'] as const).filter((k) => penandaTangan[k]).length + (showPj ? 1 : 0);

    const togglePenandaTangan = (kunci: 'show_ks' | 'show_wks' | 'show_pb', nilai: boolean) => {
        setGalatKir(null);
        const berikut = { ...penandaTangan, [kunci]: nilai };
        const total =
            (['show_ks', 'show_wks', 'show_pb'] as const).filter((k) => berikut[k]).length + (showPj ? 1 : 0);

        if (total > 3) {
            setGalatKir('Anda hanya dapat memilih maksimal 3 penanda tangan untuk laporan ini.');

            return;
        }

        setPenandaTangan(berikut);
    };

    const togglePj = (nilai: boolean) => {
        setGalatKir(null);

        if (nilai && jumlahPenandaTangan >= 3) {
            setGalatKir('Anda hanya dapat memilih maksimal 3 penanda tangan untuk laporan ini.');

            return;
        }

        setShowPj(nilai);

        if (!nilai) {
            setPenanggungJawab('');
        }
    };

    const bukaKir = () => {
        if (!ruangId) {
            setGalatKir('Silakan pilih lokasi ruangan terlebih dahulu.');

            return;
        }

        if (jumlahPenandaTangan < 2) {
            setGalatKir('Pilih minimal 2 penanda tangan untuk laporan ini.');

            return;
        }

        setGalatKir(null);
        const params = new URLSearchParams({ ruang: ruangId, tanggal: tanggalKir });
        (['show_ks', 'show_wks', 'show_pb'] as const).forEach((k) => {
            if (penandaTangan[k]) {
                params.set(k, '1');
            }
        });

        if (showPj) {
            params.set('show_pj', '1');

            if (penanggungJawab) {
                params.set('penanggung_jawab', penanggungJawab);
            }
        }

        window.open(`/pencatatan-bm/dokumen/kir?${params.toString()}`, '_blank');
    };

    return (
        <AppLayout>
            <Head title="Kartu Inventaris Ruangan" />

            <div className="mx-auto max-w-3xl space-y-5">
                <header>
                    <h1 className="text-xl font-bold text-slate-800">Cetak Laporan KIR</h1>
                    <p className="text-sm text-slate-500">Kartu Inventaris Ruangan</p>
                </header>

                <section className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <label htmlFor="kir-ruang" className="block text-xs font-semibold text-slate-600 sm:col-span-2">
                            Lokasi Ruangan
                            <select
                                id="kir-ruang"
                                value={ruangId}
                                onChange={(e) => {
                                    setRuangId(e.target.value);
                                    setPenanggungJawab('');
                                }}
                                className="mt-1 min-h-10 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            >
                                <option value="">-- Pilih Ruangan --</option>
                                {ruangList.map((ruang) => (
                                    <option key={ruang.id} value={ruang.id}>
                                        {ruang.nama_ruang}
                                    </option>
                                ))}
                            </select>
                        </label>

                        <label htmlFor="kir-tanggal" className="block text-xs font-semibold text-slate-600">
                            Tanggal Cetak
                            <input
                                id="kir-tanggal"
                                type="date"
                                value={tanggalKir}
                                onChange={(e) => setTanggalKir(e.target.value)}
                                className="mt-1 min-h-10 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                            />
                        </label>
                    </div>

                    <div className="rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <p className="flex items-center justify-between text-xs font-bold uppercase tracking-wide text-slate-600">
                            <span>Penanda Tangan</span>
                            <span className="rounded-full bg-white px-2 py-0.5 font-bold text-slate-700">
                                {jumlahPenandaTangan} / 3
                            </span>
                        </p>

                        <div className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-3">
                            <label htmlFor="kir-show-ks" className="flex min-h-9 items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700">
                                Kepala Sekolah
                                <input
                                    id="kir-show-ks"
                                    type="checkbox"
                                    checked={penandaTangan.show_ks}
                                    onChange={(e) => togglePenandaTangan('show_ks', e.target.checked)}
                                    className="rounded border-slate-300"
                                />
                            </label>

                            <label htmlFor="kir-show-wks" className="flex min-h-9 items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700">
                                Wakasek Sarpras
                                <input
                                    id="kir-show-wks"
                                    type="checkbox"
                                    checked={penandaTangan.show_wks}
                                    onChange={(e) => togglePenandaTangan('show_wks', e.target.checked)}
                                    className="rounded border-slate-300"
                                />
                            </label>

                            <label htmlFor="kir-show-pb" className="flex min-h-9 items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700">
                                Pengurus Barang
                                <input
                                    id="kir-show-pb"
                                    type="checkbox"
                                    checked={penandaTangan.show_pb}
                                    onChange={(e) => togglePenandaTangan('show_pb', e.target.checked)}
                                    className="rounded border-slate-300"
                                />
                            </label>
                        </div>

                        <div className="mt-3 rounded-lg border border-slate-200 bg-white p-3">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-bold text-slate-700">PJ Ruangan (Opsional)</span>
                                <input
                                    id="kir-show-pj"
                                    type="checkbox"
                                    checked={showPj}
                                    onChange={(e) => togglePj(e.target.checked)}
                                    className="rounded border-slate-300"
                                />
                            </div>
                            <select
                                id="kir-pj"
                                value={penanggungJawab}
                                onChange={(e) => setPenanggungJawab(e.target.value)}
                                disabled={!showPj || !ruangId}
                                className="mt-2 min-h-10 w-full rounded-lg border border-slate-200 px-3 py-2 text-sm disabled:bg-slate-50 disabled:text-slate-400"
                            >
                                <option value="">-- Pilih Lokasi Dahulu --</option>
                                {opsiPj.map((pegawai) => (
                                    <option key={pegawai.id} value={pegawai.id}>{pegawai.nama}</option>
                                ))}
                            </select>
                            {/* Acuan menampilkan status pemuatan di bawah select
                                (`kartu_inventaris_ruangan.php:332-334`). */}
                            <p className="mt-1 text-xs font-semibold text-rose-600" id="pj_status">
                                Data akan dimuat otomatis.
                            </p>
                        </div>
                    </div>

                    {galatKir && (
                        <p className="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800" role="alert">
                            {galatKir}
                        </p>
                    )}

                    <button
                        type="button"
                        onClick={bukaKir}
                        disabled={!canCetak}
                        title={canCetak ? undefined : 'Butuh izin cetak inventaris'}
                        className="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 text-sm font-bold tracking-wide text-white disabled:opacity-50"
                    >
                        <FileDown className="h-4 w-4" /> GENERATE PDF
                    </button>
                </section>
            </div>
        </AppLayout>
    );
}
