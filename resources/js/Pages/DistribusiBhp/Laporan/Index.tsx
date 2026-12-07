import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@/Components/EmptyState';
import PeriodeFilter, { periodeQuery, type PeriodeValue } from '@/Components/PeriodeFilter';
import { BULAN_LIST, formatRupiah, formatTanggalTabel } from '@/Utils/format';
import { AlertTriangle, FileSpreadsheet } from 'lucide-react';

interface StokRow {
    barang_id: string;
    kode_barang: string | null;
    nama_barang: string;
    satuan: string | null;
    fisik: number;
    terpakai: number;
    reservasi: number;
    tersedia: number;
    fisik_nyata: number;
    harga_satuan: number;
    nilai_total: number;
}

interface PengeluaranRow {
    tanggal: string | null;
    nomor_pengajuan: string | null;
    nama_barang: string;
    satuan: string | null;
    jumlah: number;
    keperluan: string | null;
}

interface BulanRekap {
    buka: number;
    masuk: number;
    keluar: number;
    tutup: number;
}

interface BarangRekap {
    barang_id: string;
    kode_barang: string | null;
    nama_barang: string;
    satuan: string | null;
    saldo_awal: number;
    bulan: Record<string, BulanRekap>;
    saldo_akhir: number;
}

interface Rekonsiliasi {
    tahun: number;
    bulan_awal: number;
    bulan_akhir: number;
    sumber_dana: string;
    barang: BarangRekap[];
    anomali: string[];
}

export default function Index({
    sumberDana,
    periode,
    bulanAwal,
    bulanAkhir,
    stok,
    pengeluaran,
    rekonsiliasi,
}: {
    sumberDana: string;
    periode: PeriodeValue;
    bulanAwal: number;
    bulanAkhir: number;
    stok: StokRow[];
    pengeluaran: PengeluaranRow[];
    rekonsiliasi: Rekonsiliasi;
}) {
    const [pilihBulanAwal, setPilihBulanAwal] = useState(bulanAwal);
    const [pilihBulanAkhir, setPilihBulanAkhir] = useState(bulanAkhir);
    const [memuat, setMemuat] = useState(false);
    const { auth } = usePage<{ auth: { user: { permissions: string[] } } }>().props;
    const canCetak = auth.user.permissions.includes('cetak-dokumen-bhp');
    useEffect(() => {
        setPilihBulanAwal(bulanAwal);
        setPilihBulanAkhir(bulanAkhir);
    }, [bulanAwal, bulanAkhir, periode.tahun, periode.bulan, sumberDana]);

    const prefix = `/distribusi-bhp/${sumberDana.toLowerCase()}`;
    const query = periodeQuery(periode);
    const bulanTampil = BULAN_LIST.slice(bulanAwal - 1, bulanAkhir);

    const terapkanRentang = () => {
        if (memuat || pilihBulanAwal > pilihBulanAkhir) return;
        router.get(
            `${prefix}/laporan`,
            {
                tahun: periode.tahun,
                bulan: periode.bulan,
                bulan_awal: pilihBulanAwal,
                bulan_akhir: pilihBulanAkhir,
            },
            { preserveState: true, preserveScroll: true, onStart: () => setMemuat(true), onFinish: () => setMemuat(false) },
        );
    };

    return (
        <AppLayout title="Laporan BHP">
            <Head title="Laporan BHP" />

            <div className="space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900">Laporan Distribusi BHP · {sumberDana}</h1>
                        <p className="text-sm text-slate-500">
                            Posisi stok dan pengeluaran per akhir {periode.label}.
                        </p>
                    </div>
                    <PeriodeFilter
                        path={`${prefix}/laporan`}
                        periode={periode}
                        sumberDana={sumberDana}
                        disabled={memuat}
                        onLoadingChange={setMemuat}
                    />
                </div>

                <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap">
                    <a
                        href={`${prefix}/laporan/kartu-persediaan?${query}`}
                        className="inline-flex min-h-10 items-center justify-center gap-2 px-4 rounded-xl text-sm font-semibold bg-white text-slate-700 border border-slate-300 hover:bg-slate-50"
                    >
                        Kartu Persediaan
                    </a>
                    {canCetak && stok.length > 0 && !memuat && (
                    <a
                        href={`${prefix}/laporan/export?${query}&jenis=stok`}
                        className="inline-flex min-h-10 items-center justify-center gap-2 px-4 rounded-xl text-sm font-semibold bg-emerald-600 text-white hover:bg-emerald-700"
                    >
                        <FileSpreadsheet className="w-4 h-4" /> Unduh Stok Excel
                    </a>
                    )}
                    {canCetak && pengeluaran.length > 0 && !memuat && (
                    <a
                        href={`${prefix}/laporan/export?${query}&jenis=pengeluaran`}
                        className="inline-flex min-h-10 items-center justify-center gap-2 px-4 rounded-xl text-sm font-semibold bg-emerald-600 text-white hover:bg-emerald-700"
                    >
                        <FileSpreadsheet className="w-4 h-4" /> Unduh Buku Pengeluaran Excel
                    </a>
                    )}
                </div>

                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div className="px-4 py-4 border-b border-slate-200 font-bold text-sm text-slate-700 sm:px-6">
                        Laporan Stok · akhir {periode.label}
                    </div>
                    {stok.length === 0 ? (
                        <EmptyState title="Belum Ada Data Stok" description="Belum ada barang dengan mutasi pada periode ini." />
                    ) : (
                        <>
                            <ul className="md:hidden divide-y divide-slate-100">
                                {stok.map((row) => (
                                    <li key={row.barang_id} className="p-4 space-y-2">
                                        <div className="font-semibold text-slate-800 break-words">
                                            {row.nama_barang} <span className="text-xs font-normal text-slate-500">({row.satuan ?? '-'})</span>
                                        </div>
                                        <dl className="grid grid-cols-2 gap-2 text-xs sm:grid-cols-4">
                                            <div><dt className="text-slate-500">Fisik</dt><dd className="font-semibold text-slate-800">{row.fisik}</dd></div>
                                            <div><dt className="text-slate-500">Terpakai</dt><dd className="font-semibold text-slate-800">{row.terpakai}</dd></div>
                                            <div><dt className="text-slate-500">Reservasi</dt><dd className="font-semibold text-slate-800">{row.reservasi}</dd></div>
                                            <div><dt className="text-slate-500">Tersedia</dt><dd className="font-bold text-emerald-700">{row.tersedia}</dd></div>
                                        </dl>
                                        <div className="text-xs text-slate-500">
                                            Nilai persediaan: <span className="font-semibold text-slate-800">{formatRupiah(row.nilai_total)}</span>
                                        </div>
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full min-w-[720px] text-sm">
                                    <thead className="bg-slate-50 text-slate-500 uppercase text-xs">
                                        <tr>
                                            <th className="text-left py-3 px-4">Barang</th>
                                            <th className="text-right py-3 px-4">Fisik</th>
                                            <th className="text-right py-3 px-4">Terpakai</th>
                                            <th className="text-right py-3 px-4">Reservasi</th>
                                            <th className="text-right py-3 px-4">Tersedia</th>
                                            <th className="text-right py-3 px-4 whitespace-nowrap">Nilai (Rp)</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {stok.map((row) => (
                                            <tr key={row.barang_id}>
                                                <td className="py-3 px-4">{row.nama_barang} <span className="text-xs text-slate-500">({row.satuan ?? '-'})</span></td>
                                                <td className="py-3 px-4 text-right">{row.fisik}</td>
                                                <td className="py-3 px-4 text-right">{row.terpakai}</td>
                                                <td className="py-3 px-4 text-right">{row.reservasi}</td>
                                                <td className="py-3 px-4 text-right font-bold">{row.tersedia}</td>
                                                <td className="py-3 px-4 text-right whitespace-nowrap">{formatRupiah(row.nilai_total)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                </div>

                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div className="px-4 py-4 border-b border-slate-200 font-bold text-sm text-slate-700 sm:px-6">
                        Buku Pengeluaran · {periode.label}
                    </div>
                    {pengeluaran.length === 0 ? (
                        <EmptyState title="Belum Ada Pengeluaran" description="Belum ada barang keluar pada periode ini." />
                    ) : (
                        <>
                            <ul className="md:hidden divide-y divide-slate-100">
                                {pengeluaran.map((row, i) => (
                                    <li key={i} className="p-4 space-y-1">
                                        <div className="flex items-start justify-between gap-2">
                                            <span className="font-semibold text-slate-800 break-words">{row.nama_barang}</span>
                                            <span className="shrink-0 text-sm font-bold text-slate-900">{row.jumlah} {row.satuan}</span>
                                        </div>
                                        <div className="text-xs text-slate-500">{formatTanggalTabel(row.tanggal)}</div>
                                        {row.keperluan && <div className="text-xs text-slate-500">{row.keperluan}</div>}
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-slate-50 text-slate-500 uppercase text-xs">
                                        <tr>
                                            <th className="text-left py-3 px-4">Tanggal</th>
                                            <th className="text-left py-3 px-4">Barang</th>
                                            <th className="text-right py-3 px-4">Jumlah</th>
                                            <th className="text-left py-3 px-4">Keperluan</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {pengeluaran.map((row, i) => (
                                            <tr key={i}>
                                                <td className="py-3 px-4">{formatTanggalTabel(row.tanggal)}</td>
                                                <td className="py-3 px-4">{row.nama_barang}</td>
                                                <td className="py-3 px-4 text-right">{row.jumlah} {row.satuan}</td>
                                                <td className="py-3 px-4">{row.keperluan ?? '-'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </>
                    )}
                </div>

                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div className="px-4 py-4 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 sm:px-6">
                        <div className="font-bold text-sm text-slate-700">
                            Rekonsiliasi Bulanan {rekonsiliasi.tahun} · {rekonsiliasi.sumber_dana}
                        </div>
                        <form onSubmit={(e) => { e.preventDefault(); terapkanRentang(); }} className="flex w-full flex-wrap items-end gap-2 sm:w-auto">
                            <label htmlFor="rekonsiliasi-bulan-awal" className="flex-1 text-xs font-semibold text-slate-600 sm:flex-none">Bulan awal
                            <select
                                id="rekonsiliasi-bulan-awal"
                                value={pilihBulanAwal}
                                disabled={memuat}
                                onChange={(e) => setPilihBulanAwal(Number(e.target.value))}
                                className="mt-1 min-h-10 w-full px-3 border border-slate-300 rounded-xl bg-white text-sm focus:ring-2 focus:ring-blue-500"
                                aria-label="Bulan awal rekonsiliasi"
                            >
                                {BULAN_LIST.map((nama, i) => (
                                    <option key={nama} value={i + 1}>{nama}</option>
                                ))}
                            </select>
                            </label>
                            <label htmlFor="rekonsiliasi-bulan-akhir" className="flex-1 text-xs font-semibold text-slate-600 sm:flex-none">Bulan akhir
                            <select
                                id="rekonsiliasi-bulan-akhir"
                                value={pilihBulanAkhir}
                                disabled={memuat}
                                onChange={(e) => setPilihBulanAkhir(Number(e.target.value))}
                                className="mt-1 min-h-10 w-full px-3 border border-slate-300 rounded-xl bg-white text-sm focus:ring-2 focus:ring-blue-500"
                                aria-label="Bulan akhir rekonsiliasi"
                            >
                                {BULAN_LIST.map((nama, i) => (
                                    <option key={nama} value={i + 1}>{nama}</option>
                                ))}
                            </select>
                            </label>
                            <button
                                type="submit"
                                disabled={memuat || pilihBulanAwal > pilihBulanAkhir}
                                className="min-h-11 w-full px-4 rounded-xl text-sm font-semibold bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed sm:w-auto"
                            >
                                {memuat ? 'Memuat…' : 'Tampilkan'}
                            </button>
                            {pilihBulanAwal > pilihBulanAkhir && <p role="alert" className="w-full text-sm text-rose-600">Bulan awal tidak boleh melebihi bulan akhir.</p>}
                        </form>
                            {(pilihBulanAwal !== bulanAwal || pilihBulanAkhir !== bulanAkhir) && <p role="status" className="w-full text-xs text-slate-600">Pilihan belum diterapkan. Tabel masih menampilkan {BULAN_LIST[bulanAwal - 1]} sampai {BULAN_LIST[bulanAkhir - 1]} {periode.tahun}.</p>}
                    </div>

                    {rekonsiliasi.anomali.length > 0 && (
                        <div className="px-6 py-4 bg-amber-50 border-b border-amber-200 text-amber-800 text-xs space-y-1">
                            <div className="flex items-center gap-2 font-bold">
                                <AlertTriangle className="w-4 h-4" /> {rekonsiliasi.anomali.length} anomali terdeteksi
                            </div>
                            <details>
                                <summary className="cursor-pointer min-h-10 py-2 font-semibold">Lihat semua anomali</summary>
                                <ul className="list-disc pl-5 space-y-1">{rekonsiliasi.anomali.map((pesan, i) => <li key={i} className="break-words">{pesan}</li>)}</ul>
                            </details>
                        </div>
                    )}

                    {rekonsiliasi.barang.length === 0 && <EmptyState title="Belum Ada Mutasi" description="Belum ada mutasi pada rentang ini. Pilih rentang bulan lain di atas." />}
                    <ul className="md:hidden divide-y divide-slate-100">
                        {rekonsiliasi.barang.map((row) => (
                            <li key={row.barang_id} className="p-4 space-y-3">
                                <div className="font-semibold text-slate-800 break-words">{row.nama_barang} <span className="text-xs font-normal text-slate-500">({row.satuan ?? '-'})</span></div>
                                <div className="flex flex-wrap justify-between gap-3 text-sm"><span>Saldo awal: {row.saldo_awal}</span><strong>Saldo akhir: {row.saldo_akhir}</strong></div>
                                <dl className="space-y-2 text-xs">
                                    {bulanTampil.map((nama, i) => {
                                        const bulan = row.bulan[String(bulanAwal + i)];
                                        return <div key={nama} className="flex flex-wrap justify-between gap-1"><dt className="font-semibold text-slate-700">{nama}</dt><dd className={bulan.tutup < 0 ? 'text-rose-700 font-semibold' : 'text-slate-600'}>Masuk {bulan.masuk} · Keluar {bulan.keluar} · Tutup {bulan.tutup}{bulan.tutup < 0 ? ' (negatif)' : ''}</dd></div>;
                                    })}
                                </dl>
                            </li>
                        ))}
                    </ul>
                    <div className="hidden md:block overflow-x-auto">
                        <table className="w-full min-w-[640px] text-sm">
                            <thead className="bg-slate-50 text-slate-500 uppercase text-xs">
                                <tr>
                                    <th className="text-left py-3 px-4 sticky left-0 bg-slate-50">Barang</th>
                                    <th className="text-right py-3 px-3 whitespace-nowrap">
                                        Buka {BULAN_LIST[bulanAwal - 1]?.slice(0, 3)}
                                    </th>
                                    {bulanTampil.map((nama) => (
                                        <th key={nama} className="text-right py-3 px-3 whitespace-nowrap">{nama.slice(0, 3)}</th>
                                    ))}
                                    <th className="text-right py-3 px-3 whitespace-nowrap">
                                        Tutup {BULAN_LIST[bulanAkhir - 1]?.slice(0, 3)}
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {rekonsiliasi.barang.map((row) => (
                                        <tr key={row.barang_id}>
                                            <td className="py-3 px-4 sticky left-0 bg-white">
                                                {row.nama_barang}
                                                <span className="block text-xs text-slate-500">{row.kode_barang ?? '-'}</span>
                                            </td>
                                            <td className={`py-3 px-3 text-right ${row.saldo_awal < 0 ? 'bg-rose-50 text-rose-700 font-bold' : 'text-slate-500'}`}>
                                                {row.saldo_awal}
                                            </td>
                                            {bulanTampil.map((nama, i) => {
                                                const bulan = row.bulan[String(bulanAwal + i)];
                                                const negatif = bulan.tutup < 0;

                                                return (
                                                    <td
                                                        key={nama}
                                                        className={`py-3 px-3 text-right ${negatif ? 'bg-rose-50 text-rose-700 font-bold' : ''}`}
                                                        aria-label={`${nama}: Buka ${bulan.buka}, Masuk ${bulan.masuk}, Keluar ${bulan.keluar}, Tutup ${bulan.tutup}`}
                                                        title={`Buka ${bulan.buka} + Masuk ${bulan.masuk} − Keluar ${bulan.keluar}`}
                                                    >
                                                        {bulan.tutup}
                                                    </td>
                                                );
                                            })}
                                            <td className="py-3 px-3 text-right font-bold">{row.saldo_akhir}</td>
                                        </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <div className="px-6 py-3 text-xs text-slate-500 border-t border-slate-100">
                        Angka tiap sel = saldo tutup bulan. Kolom Buka adalah saldo buka bulan awal rentang
                        (sudah memuat seluruh mutasi bulan sebelumnya). Sorot merah berarti saldo negatif.
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
