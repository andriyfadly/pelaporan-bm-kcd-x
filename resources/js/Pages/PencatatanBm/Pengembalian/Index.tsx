import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@/Components/EmptyState';
import Modal from '@/Components/Modal';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import { bukaPdfDokumen } from '@/Utils/dokumen';
import { formatTanggalWaktu, tanggalHariIni } from '@/Utils/format';
import { FileText, Undo2 } from 'lucide-react';

interface UnitRegister {
    id: string;
    nomor_register: string;
}

interface Baris {
    unit_ids: string[];
    pembelian_id: string;
    tanggal_salur: string | null;
    unit_registers: UnitRegister[];
    kode_barang: string;
    nama_barang: string | null;
    merk_tipe: string | null;
    tahun_perolehan: number;
    nomor_register: string;
    volume: number;
    satuan: string | null;
    harga_satuan: number;
    ruang: string | null;
    pegawai: string | null;
    pegawai_id: string | null;
    nomor_bast_terakhir: string | null;
}

interface Riwayat {
    id: string;
    unit_id: string;
    pembelian_id: string;
    tanggal_salur: string | null;
    tanggal: string | null;
    waktu: string | null;
    kode_barang: string | null;
    nomor_register: string | null;
    nama_barang: string | null;
    merk_tipe: string | null;
    tahun_perolehan: number | null;
    asal_pegawai: string | null;
    asal_ruang: string | null;
    volume: number;
    kondisi_akhir: string | null;
    keterangan: string | null;
    dokumen_id: string | null;
    nomor: string | null;
}

interface Props {
    baris: Baris[];
    riwayatRingkas: Riwayat[];
    riwayat: Riwayat[];
    kondisiList: Record<string, string>;
    nomorPengembalianBerikutnya: string | null;
    nomorPengembalianError: string | null;
    canProsesPengembalian: boolean;
}

const KONDISI_KEMBALI: [string, string][] = [
    ['B', 'B (Baik)'],
    ['RR', 'RR (Rusak Ringan)'],
    ['RB', 'RB (Rusak Berat)'],
];

const BULAN_SINGKAT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

const tanggalSingkat = (nilai: string | null): string => {
    if (!nilai) {
        return '-';
    }
    const [tahun, bulan, hari] = nilai.slice(0, 10).split('-');
    return `${Number(hari)} ${BULAN_SINGKAT[Number(bulan) - 1]} ${tahun}`;
};

/** Format acuan riwayat: `25 Nov 2026 - 09:15 WIB` (zona Asia/Jakarta). */
const waktuWib = (nilai: string | null): string => formatTanggalWaktu(nilai);

const rupiah = (nilai: number): string =>
    new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(nilai);

export default function Index({ baris, riwayatRingkas, riwayat, kondisiList, nomorPengembalianBerikutnya, nomorPengembalianError, canProsesPengembalian }: Props) {
    const [target, setTarget] = useState<Baris | null>(null);
    const [mode, setMode] = useState<'semua' | 'sebagian'>('semua');
    const [unitReg, setUnitReg] = useState('');
    const [kondisi, setKondisi] = useState('B');
    const [keterangan, setKeterangan] = useState('');
    const [galat, setGalat] = useState<string | null>(null);
    const [prosesModal, setProsesModal] = useState(false);
    const [cari, setCari] = useState('');
    const [riwayatTerbuka, setRiwayatTerbuka] = useState(false);
    const [riwayatPenuh, setRiwayatPenuh] = useState(false);
    const [cariRiwayat, setCariRiwayat] = useState('');
    const [konteksRiwayat, setKonteksRiwayat] = useState<Baris | null>(null);

    const daftar = baris.filter((unit) => {
        const kunci = `${unit.nama_barang ?? ''} ${unit.merk_tipe ?? ''} ${unit.pegawai ?? ''} ${unit.ruang ?? ''} ${unit.nomor_register}`.toLowerCase();
        return kunci.includes(cari.toLowerCase());
    });

    const riwayatKonteks = konteksRiwayat
        ? riwayat.filter((item) => item.pembelian_id === konteksRiwayat.pembelian_id || konteksRiwayat.unit_ids.includes(item.unit_id))
        : riwayat;
    const riwayatTampil = (riwayatPenuh ? riwayatKonteks : (konteksRiwayat ? riwayatKonteks.slice(0, 5) : riwayatRingkas)).filter((item) => {
        const kunci = `${item.nama_barang ?? ''} ${item.merk_tipe ?? ''} ${item.nomor_register ?? ''} ${item.nomor ?? ''} ${item.asal_pegawai ?? ''}`.toLowerCase();
        return kunci.includes(cariRiwayat.toLowerCase());
    });

    const bukaRiwayat = (penuh: boolean, unit: Baris | null = null) => {
        setKonteksRiwayat(unit);
        setRiwayatTerbuka(true);
        setRiwayatPenuh(penuh);
        setCariRiwayat('');
    };

    const tutupRiwayat = () => {
        setRiwayatTerbuka(false);
        setRiwayatPenuh(false);
        setCariRiwayat('');
    };

    const bukaModal = (unit: Baris) => {
        setTarget(unit);
        setMode('semua');
        setUnitReg('');
        setKondisi('B');
        setKeterangan('');
        setGalat(null);
    };

    /**
     * Unit yang ikut dikembalikan. Acuan hanya punya satu kolom nomor unit
     * (`Contoh: 009 atau 9`), jadi mode "sebagian" memilih tepat satu unit.
     */
    const unitTerpilih = (): string[] | null => {
        if (!target) {
            return null;
        }

        if (target.unit_ids.length === 1 || mode === 'semua') {
            return target.unit_ids;
        }

        const nomor = unitReg.replace(/^0+/, '');

        if (!/^[0-9]{1,10}$/.test(unitReg) || nomor === '') {
            setGalat('Nomor unit harus diisi dengan angka yang valid!');
            return null;
        }

        const cocok = target.unit_registers.find((u) => u.nomor_register.replace(/^0+/, '') === nomor);

        if (!cocok) {
            setGalat(`Nomor unit ${unitReg} tidak ada pada paket ${target.nomor_register}!`);
            return null;
        }

        return [cocok.id];
    };

    const proses = () => {
        const unitIds = unitTerpilih();

        if (!unitIds || unitIds.length === 0) {
            return;
        }

        setGalat(null);
        setProsesModal(true);
        router.post(
            '/pencatatan-bm/pengembalian',
            { unit_ids: unitIds, kondisi, unit_reg: mode === 'sebagian' ? unitReg : null, keterangan: keterangan || null },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    bukaPdfDokumen(page);
                    setTarget(null);
                    setKondisi('B');
                    setUnitReg('');
                    setKeterangan('');
                },
                onError: (errors) => setGalat(Object.values(errors)[0] ?? 'Gagal memproses pengembalian.'),
                onFinish: () => setProsesModal(false),
            },
        );
    };

    return (
        <AppLayout>
            <Head title="Pengembalian Barang" />

            <div className="space-y-5">
                <header className="flex flex-wrap items-start gap-3">
                    <div className="mr-auto">
                        <h1 className="text-xl font-bold text-slate-800">Pengembalian Barang</h1>
                        <p className="text-sm text-slate-500">Kelola pengembalian barang inventaris yang telah disalurkan</p>
                        <p className="text-xs text-slate-500">Tanggal Pengembalian: {tanggalSingkat(tanggalHariIni())}</p>
                    </div>
                    <button
                        type="button"
                        onClick={() => bukaRiwayat(false)}
                        className="inline-flex min-h-10 items-center gap-2 rounded-full border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50"
                    >
                        <FileText className="h-4 w-4" /> History Pengembalian
                    </button>
                </header>

                <section className="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                    <div className="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
                        <h2 className="mr-auto font-bold text-slate-800">Barang Sedang Disalurkan</h2>
                        <input
                            value={cari}
                            onChange={(e) => setCari(e.target.value)}
                            placeholder="Cari barang, merk, pegawai, atau ruang..."
                            className="min-h-10 w-full rounded-xl border border-slate-300 px-3 text-sm sm:w-80"
                        />
                    </div>

                    {daftar.length === 0 ? (
                        <EmptyState
                            title={baris.length === 0 ? 'Tidak ada data barang yang sedang disalurkan.' : 'Data tidak ditemukan berdasarkan kata kunci tersebut.'}
                            description="Barang muncul di sini setelah disalurkan lewat Buku Penyaluran dan BAST-nya terbit."
                        />
                    ) : (
                        <>
                            <ul className="divide-y divide-slate-100 md:hidden">
                                {daftar.map((unit, index) => (
                                    <li key={`${unit.kode_barang}-${unit.nomor_register}-${unit.pegawai_id ?? 'tanpa'}`} className="p-4">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <p className="font-semibold text-slate-800">{unit.nama_barang ?? '-'}</p>
                                                <p className="font-mono text-xs text-slate-500">{unit.kode_barang} · Reg: {unit.nomor_register}</p>
                                            </div>
                                            <span className="text-xs text-slate-500">#{index + 1}</span>
                                        </div>
                                        <dl className="mt-2 grid grid-cols-2 gap-1 text-xs text-slate-600">
                                            <dt className="text-slate-500">Merk &amp; Tipe</dt>
                                            <dd>{unit.merk_tipe ?? '-'}</dd>
                                            <dt className="text-slate-500">Thn Pengadaan</dt>
                                            <dd>{unit.tahun_perolehan}</dd>
                                            <dt className="text-slate-500">Penerima</dt>
                                            <dd>{unit.pegawai ?? '-'}</dd>
                                            <dt className="text-slate-500">Lokasi</dt>
                                            <dd>{unit.ruang ?? '-'}</dd>
                                            <dt className="text-slate-500">Vol Salur</dt>
                                            <dd>{unit.volume} {unit.satuan ?? 'Unit'}</dd>
                                            <dt className="text-slate-500">Harga Satuan</dt>
                                            <dd>{rupiah(unit.harga_satuan)}</dd>
                                            <dt className="text-slate-500">Tanggal Salur</dt>
                                            <dd>{tanggalSingkat(unit.tanggal_salur)}</dd>
                                            <dt className="text-slate-500">BAST</dt>
                                            <dd>{unit.nomor_bast_terakhir ?? '-'}</dd>
                                        </dl>
                                        <button
                                            type="button"
                                            onClick={() => bukaRiwayat(true, unit)}
                                            className="mt-3 min-h-10 w-full rounded-lg border border-slate-300 px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-blue-600"
                                        >
                                            History Barang
                                        </button>
                                        {canProsesPengembalian && (
                                            <button
                                                type="button"
                                                onClick={() => bukaModal(unit)}
                                                className="mt-3 inline-flex min-h-10 w-full items-center justify-center gap-1 rounded-lg bg-rose-600 px-3 text-xs font-bold text-white"
                                            >
                                                <Undo2 className="h-3.5 w-3.5" /> Kembalikan
                                            </button>
                                        )}
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full min-w-[1000px] text-sm">
                                    <thead>
                                        <tr className="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-500">
                                            <th className="px-4 py-3">No</th>
                                            <th className="px-4 py-3">Kode / No. Reg</th>
                                            <th className="px-4 py-3">Nama Barang</th>
                                            <th className="px-4 py-3">Merk &amp; Tipe</th>
                                            <th className="px-4 py-3">Thn Pengadaan</th>
                                            <th className="px-4 py-3">Penerima &amp; Lokasi</th>
                                            <th className="px-4 py-3">Vol Salur</th>
                                            <th className="px-4 py-3 text-right">Harga Satuan</th>
                                            <th className="px-4 py-3 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {daftar.map((unit, index) => (
                                            <tr key={`${unit.kode_barang}-${unit.nomor_register}-${unit.pegawai_id ?? 'tanpa'}`} className="border-b border-slate-50 last:border-0">
                                                <td className="px-4 py-3 text-slate-500">{index + 1}</td>
                                                <td className="px-4 py-3">
                                                    <p className="font-mono text-xs font-bold text-slate-700">{unit.kode_barang}</p>
                                                    <p className="text-xs text-slate-500">Reg: {unit.nomor_register}</p>
                                                </td>
                                                <td className="px-4 py-3 font-semibold text-slate-700">{unit.nama_barang ?? '-'}</td>
                                                <td className="px-4 py-3 text-slate-600">{unit.merk_tipe ?? '-'}</td>
                                                <td className="px-4 py-3 text-slate-600">{unit.tahun_perolehan}</td>
                                                <td className="px-4 py-3 text-slate-600">
                                                    <p>{unit.pegawai ?? '-'}</p>
                                                    <p className="text-xs text-slate-500">{unit.ruang ?? '-'}</p>
                                                    <p className="text-xs text-slate-500">Tanggal Salur: {tanggalSingkat(unit.tanggal_salur)}</p>
                                                </td>
                                                <td className="px-4 py-3 text-slate-600">{unit.volume} {unit.satuan ?? 'Unit'}</td>
                                                <td className="whitespace-nowrap px-4 py-3 text-right text-slate-600">{rupiah(unit.harga_satuan)}</td>
                                                <td className="px-4 py-3 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() => bukaRiwayat(true, unit)}
                                                        className="mb-2 inline-flex min-h-9 items-center rounded-lg border border-slate-300 px-3 text-xs font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-blue-600"
                                                    >
                                                        History Barang
                                                    </button>
                                                    {canProsesPengembalian ? (
                                                        <button
                                                            type="button"
                                                            onClick={() => bukaModal(unit)}
                                                            className="inline-flex min-h-9 items-center gap-1 rounded-lg bg-rose-600 px-3 py-1.5 text-xs font-bold text-white"
                                                        >
                                                            <Undo2 className="h-3.5 w-3.5" /> Kembalikan
                                                        </button>
                                                    ) : (
                                                        <span className="text-xs text-slate-500">-</span>
                                                    )}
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

            <Modal
                isOpen={riwayatTerbuka}
                onClose={tutupRiwayat}
                title={konteksRiwayat ? `History Barang: ${konteksRiwayat.nama_barang ?? '-'} (Reg: ${konteksRiwayat.nomor_register})` : (riwayatPenuh ? 'Riwayat Lengkap Pengembalian Barang' : 'History Pengembalian (Terbaru)')}
                maxWidth="3xl"
            >
                <div className="space-y-4">
                    {riwayatPenuh && (
                        <FieldLabel label="Cari riwayat barang" htmlFor="cari-riwayat-barang">
                            <input
                                id="cari-riwayat-barang"
                                value={cariRiwayat}
                                onChange={(e) => setCariRiwayat(e.target.value)}
                                placeholder="Cari nomor surat, barang, atau penerima..."
                                className="min-h-10 w-full rounded-xl border border-slate-300 px-3 text-sm"
                            />
                        </FieldLabel>
                    )}

                    {riwayatTampil.length === 0 ? (
                        <EmptyState
                            title="Tidak ditemukan adanya riwayat data pengembalian barang BMD."
                            description="Riwayat tercatat otomatis saat pengembalian diproses."
                        />
                    ) : (
                        <>
                            <ul className="divide-y divide-slate-100 md:hidden">
                                {riwayatTampil.map((item) => (
                                    <li key={item.id} className="py-3">
                                        <div className="flex items-start justify-between gap-2">
                                            <span className="font-mono text-xs font-bold text-blue-700">{item.nomor ?? item.kode_barang ?? '-'}</span>
                                            <span className="text-xs text-slate-500">{riwayatPenuh ? waktuWib(item.waktu) : tanggalSingkat(item.tanggal)}</span>
                                        </div>
                                        <p className="mt-1 font-semibold text-slate-800">
                                            {item.nama_barang ?? '-'} <span className="font-normal text-slate-500">(Reg: {item.nomor_register ?? '-'})</span>
                                        </p>
                                        <p className="text-xs text-slate-500">Thn Pengadaan: {item.tahun_perolehan ?? '-'}</p>
                                        <p className="text-xs text-slate-500">Penerima: {item.asal_pegawai ?? '-'}</p>
                                        <p className="text-xs text-slate-500">Lokasi: {item.asal_ruang ?? '-'}</p>
                                        <p className="text-xs text-slate-500">Tanggal Salur: {tanggalSingkat(item.tanggal_salur)}</p>
                                        <p className="text-xs text-slate-500">Kondisi: {kondisiList[item.kondisi_akhir ?? ''] ?? '-'} · {item.keterangan ?? '-'}</p>
                                        {item.dokumen_id && (
                                            <a
                                                href={`/pencatatan-bm/dokumen/${item.dokumen_id}/pdf`}
                                                className="mt-2 inline-flex min-h-9 items-center gap-1 rounded-lg border border-slate-200 px-3 text-xs font-bold text-slate-700"
                                            >
                                                <FileText className="h-3.5 w-3.5" /> Cetak BA
                                            </a>
                                        )}
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full min-w-[720px] text-sm">
                                    <thead>
                                        <tr className="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-500">
                                            {riwayatPenuh && <th className="px-3 py-2">No</th>}
                                            <th className="px-3 py-2">{riwayatPenuh ? 'Tanggal Kembali' : 'Tanggal'}</th>
                                            <th className="px-3 py-2">Tanggal Salur</th>
                                            <th className="px-3 py-2">Kode / No. Reg</th>
                                            <th className="px-3 py-2">Nama Barang</th>
                                            {riwayatPenuh && <th className="px-3 py-2">Merk &amp; Tipe</th>}
                                            <th className="px-3 py-2">Thn Pengadaan</th>
                                            <th className="px-3 py-2">Eks Penerima</th>
                                            <th className="px-3 py-2">Volume</th>
                                            <th className="px-3 py-2">Kondisi / Keterangan</th>
                                            <th className="px-3 py-2 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {riwayatTampil.map((item, index) => (
                                            <tr key={item.id} className="border-b border-slate-50 last:border-0">
                                                {riwayatPenuh && <td className="px-3 py-2 text-slate-500">{index + 1}</td>}
                                                <td className="whitespace-nowrap px-3 py-2 text-slate-600">
                                                    {riwayatPenuh ? waktuWib(item.waktu) : tanggalSingkat(item.tanggal)}
                                                </td>
                                                <td className="whitespace-nowrap px-3 py-2 text-slate-600">{tanggalSingkat(item.tanggal_salur)}</td>
                                                <td className="px-3 py-2">
                                                    <p className="font-mono text-xs text-slate-700">{item.kode_barang ?? '-'}</p>
                                                    <p className="text-xs text-slate-500">Reg: {item.nomor_register ?? '-'}</p>
                                                </td>
                                                <td className="px-3 py-2 text-slate-700">{item.nama_barang ?? '-'}</td>
                                                {riwayatPenuh && <td className="px-3 py-2 text-slate-600">{item.merk_tipe ?? '-'}</td>}
                                                <td className="px-3 py-2 text-slate-600">{item.tahun_perolehan ?? '-'}</td>
                                                <td className="px-3 py-2 text-slate-600">{item.asal_pegawai ?? '-'}</td>
                                                <td className="px-3 py-2 text-slate-600">{item.volume}</td>
                                                <td className="px-3 py-2 text-slate-600">
                                                    <p>{kondisiList[item.kondisi_akhir ?? ''] ?? '-'}</p>
                                                    <p className="text-xs">{item.keterangan ?? '-'}</p>
                                                </td>
                                                <td className="px-3 py-2 text-right">
                                                    {item.dokumen_id ? (
                                                        <a
                                                            href={`/pencatatan-bm/dokumen/${item.dokumen_id}/pdf`}
                                                            className="inline-flex min-h-9 items-center gap-1 rounded-lg border border-slate-200 px-3 text-xs font-bold text-slate-700 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-blue-600"
                                                        >
                                                            <FileText className="h-3.5 w-3.5" /> Cetak BA
                                                        </a>
                                                    ) : (
                                                        <span className="text-xs text-slate-500">-</span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {!riwayatPenuh && (
                                <button
                                    type="button"
                                    onClick={() => setRiwayatPenuh(true)}
                                    className="min-h-10 w-full rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                                >
                                    Lihat Riwayat Lengkap
                                </button>
                            )}
                        </>
                    )}
                </div>
            </Modal>

            {target && (
                <Modal
                    isOpen
                    onClose={() => { if (!prosesModal) { setTarget(null); } }}
                    title="Generate BA Pengembalian"
                >
                    <div className="space-y-3">
                        <p className="text-sm text-slate-500">
                            Sistem akan memproses berkas PDF serta memperbarui status penyaluran aktif untuk barang:
                            <strong className="text-slate-700"> {target.nama_barang ?? '-'}</strong>
                            <span className="block text-xs text-slate-500">
                                Penerima {target.pegawai ?? '-'} · {target.ruang ?? '-'}
                                · Tanggal Salur: {tanggalSingkat(target.tanggal_salur)}
                            </span>
                        </p>

                        <FieldLabel label="Nomor Berita Acara (Otomatis)" htmlFor="modal-nomor-pengembalian">
                            <input
                                id="modal-nomor-pengembalian"
                                readOnly
                                value={nomorPengembalianBerikutnya ?? ''}
                                placeholder="Otomatis"
                                aria-describedby={nomorPengembalianError ? 'modal-nomor-pengembalian-galat' : undefined}
                                className={`mt-1 w-full rounded-xl border px-3 py-2 font-mono text-sm ${
                                    nomorPengembalianError
                                        ? 'border-rose-300 bg-rose-50 text-rose-700'
                                        : 'border-slate-200 bg-slate-50 text-slate-500'
                                }`}
                            />
                        </FieldLabel>
                        {nomorPengembalianError ? (
                            <p
                                id="modal-nomor-pengembalian-galat"
                                role="alert"
                                className="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700"
                            >
                                {nomorPengembalianError}
                            </p>
                        ) : (
                            <p className="text-xs text-slate-500">
                                Nomor ini diterbitkan otomatis saat Anda menekan Cetak &amp; Proses. Serial tidak pernah dipakai ulang.
                            </p>
                        )}

                        <div className="mt-4 space-y-3">
                            <WajibNote />

                            {target.unit_ids.length > 1 ? (
                            <div>
                                <label htmlFor="modal-jenis-kembali" className="block text-xs font-bold text-slate-600">
                                    Metode Pengembalian:
                                </label>
                                <select
                                    id="modal-jenis-kembali"
                                    value={mode}
                                    onChange={(e) => setMode(e.target.value as 'semua' | 'sebagian')}
                                    className="mt-1 min-h-10 w-full rounded-xl border border-slate-300 px-3 text-sm"
                                >
                                    <option value="semua">Kembalikan Semua Unit Sekaligus</option>
                                    <option value="sebagian">Kembalikan Sebagian Unit Saja (Spesifik)</option>
                                </select>
                                <p className="mt-1 text-xs text-slate-500">
                                    Wajib berada di dalam rentang: {target?.nomor_register}
                                </p>
                            </div>
                            ) : null}

                            {target.unit_ids.length > 1 && mode === 'sebagian' && (
                                <div>
                                    <label htmlFor="modal-reg-spesifik" className="block text-xs font-bold text-rose-600">
                                        Ketik No. Unit Yang Rusak/Kembali:
                                    </label>
                                    <input
                                        id="modal-reg-spesifik"
                                        type="text"
                                        inputMode="numeric"
                                        maxLength={10}
                                        value={unitReg}
                                        onChange={(e) => setUnitReg(e.target.value)}
                                        placeholder="Contoh: 009 atau 9"
                                        className="mt-1 min-h-10 w-full rounded-xl border border-slate-300 px-3 text-sm"
                                    />
                                </div>
                            )}

                            <FieldLabel htmlFor="modal-kondisi-kembali" label="Kondisi Barang Saat Dikembalikan:" required className="block text-xs font-bold text-slate-600">
                                <select
                                    id="modal-kondisi-kembali"
                                    value={kondisi}
                                    onChange={(e) => setKondisi(e.target.value)}
                                    className="mt-1 min-h-10 w-full rounded-xl border border-slate-300 px-3 text-sm"
                                >
                                    {KONDISI_KEMBALI.map(([kode, label]) => (
                                        <option key={kode} value={kode}>{label}</option>
                                    ))}
                                </select>
                            </FieldLabel>

                            <div>
                                <label htmlFor="modal-keterangan-kembali" className="block text-xs font-bold text-slate-600">
                                    Keterangan Tambahan:
                                </label>
                                <textarea
                                    id="modal-keterangan-kembali"
                                    value={keterangan}
                                    onChange={(e) => setKeterangan(e.target.value)}
                                    rows={2}
                                    placeholder="Tuliskan keterangan (misal: layar pecah, kabel hilang)..."
                                    className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                            </div>

                            {galat && (
                                <p className="rounded-xl bg-red-50 px-3 py-2 text-xs font-semibold text-red-700" role="alert">
                                    {galat}
                                </p>
                            )}
                        </div>

                        <div className="mt-5 flex justify-end gap-2">
                            <button
                                type="button"
                                onClick={() => setTarget(null)}
                                disabled={prosesModal}
                                className="min-h-10 rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-600 disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                onClick={proses}
                                disabled={prosesModal || !nomorPengembalianBerikutnya}
                                className="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-blue-600 px-4 text-sm font-bold text-white disabled:opacity-60"
                            >
                                <FileText className="h-4 w-4" /> {prosesModal ? 'Memproses...' : 'Cetak & Proses'}
                            </button>
                        </div>
                    </div>
                </Modal>
            )}
        </AppLayout>
    );
}
