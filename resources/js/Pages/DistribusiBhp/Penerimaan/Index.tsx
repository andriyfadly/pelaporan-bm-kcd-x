import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import Pagination from '@/Components/Pagination';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import Modal from '@/Components/Modal';
import SearchInput from '@/Components/SearchInput';
import { useMemo, useState } from 'react';
import { Trash2 } from 'lucide-react';
import { formatRupiah, formatTanggalTabel } from '@/Utils/format';

interface PenerimaanItem {
    id: string;
    no_nota_invoice: string | null;
    no_bast: string | null;
    tanggal_bast: string | null;
    sumber_dana: string;
    is_saldo_awal: boolean;
    periode_tahun: number | null;
    penyedia?: { nama: string } | null;
    details: { id: string; jumlah: number; barang?: { nama_barang: string } | null }[];
}

interface Paginated<T> {
    data: T[];
    links: { url: string | null; label: string; active: boolean }[];
    total: number;
}

interface Baris {
    barang_id: string;
    jumlah: number | string;
    harga_satuan: number | string;
}


export default function Index({
    items,
    sumberDana,
    barang,
    penyedia,
}: {
    items: Paginated<PenerimaanItem>;
    sumberDana: string;
    barang: { id: string; kode_barang: string | null; nama_barang: string; satuan: string | null }[];
    penyedia: { id: string; nama: string }[];
}) {
    const [rows, setRows] = useState<Baris[]>([]);
    const [pemilihTerbuka, setPemilihTerbuka] = useState<boolean>(false);
    const [pilihanBarang, setPilihanBarang] = useState<string[]>([]);
    const [pencarianBarang, setPencarianBarang] = useState<string>('');
    const [tampilanPemilih, setTampilanPemilih] = useState<'katalog' | 'terpilih'>('katalog');
    const barangById = useMemo(() => new Map(barang.map((item) => [item.id, item])), [barang]);
    const sudahDitambahkan = useMemo(() => new Set(rows.map((row) => row.barang_id)), [rows]);
    const barangTerpilih = useMemo(() => new Set(pilihanBarang), [pilihanBarang]);
    const katalog = useMemo(() => {
        const query = pencarianBarang.trim().toLocaleLowerCase('id-ID');
        return query ? barang.filter((item) => `${item.nama_barang} ${item.kode_barang ?? ''}`.toLocaleLowerCase('id-ID').includes(query)) : barang;
    }, [barang, pencarianBarang]);
    const jumlahValid = (row: Baris): boolean => row.jumlah !== '' && Number.isInteger(Number(row.jumlah)) && Number(row.jumlah) > 0;
    const hargaValid = (row: Baris): boolean => row.harga_satuan !== '' && Number.isInteger(Number(row.harga_satuan)) && Number(row.harga_satuan) >= 0;
    const nilaiValid = rows.every((row) => jumlahValid(row) && hargaValid(row));
    const totalNilai = nilaiValid ? rows.reduce((total, row) => total + Number(row.jumlah) * Number(row.harga_satuan), 0) : null;
    const [hapus, setHapus] = useState<PenerimaanItem | null>(null);

    const form = useForm({
        sumber_dana: sumberDana,
        no_nota_invoice: '',
        no_bast: '',
        // Tanggal efektif stok masuk. Wajib untuk penerimaan biasa supaya
        // laporan periode tidak bergantung pada tanggal input.
        tanggal_bast: '',
        no_kwitansi: '',
        // Kosong = barang sudah datang, transaksi keuangan belum terjadi
        // ("Lunas Bayar"). Kalau diisi, tanggal pembayaran wajib ikut.
        tanggal_pembayaran: '',
        penyedia_id: '',
        tanggal_titimangsa: '',
        details: rows,
    });

    const updateRow = (index: number, patch: Partial<Baris>) => {
        setRows((prev) => prev.map((row, i) => (i === index ? { ...row, ...patch } : row)));
    };

    const bukaPemilih = (): void => {
        setPilihanBarang([]);
        setPencarianBarang('');
        setTampilanPemilih('katalog');
        setPemilihTerbuka(true);
    };

    const tambahkanPilihan = (): void => {
        const baru = pilihanBarang.filter((id) => barangById.has(id) && !sudahDitambahkan.has(id));
        setRows((prev) => [...prev, ...baru.map((id): Baris => ({ barang_id: id, jumlah: 1, harga_satuan: '' }))]);
        form.clearErrors();
        setPemilihTerbuka(false);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (form.processing || rows.length === 0 || !nilaiValid) return;
        form.transform((data) => ({ ...data, details: rows }));
        form.post(`/distribusi-bhp/${sumberDana.toLowerCase()}/penerimaan`, {
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = page.props.flash;
                if (flash && typeof flash === 'object' && 'success' in flash && flash.success) {
                    setRows([]);
                    form.reset();
                }
            },
        });
    };

    const konfirmasiHapus = () => {
        if (!hapus) return;
        router.delete(`/distribusi-bhp/${sumberDana.toLowerCase()}/penerimaan/${hapus.id}`, { preserveScroll: true });
    };

    const fieldError = (key: string) => {
        const pesan = (form.errors as Record<string, string | undefined>)[key];

        return pesan ? <p role="alert" className="text-xs text-rose-600">{pesan}</p> : null;
    };

    return (
        <AppLayout title="Penerimaan BHP">
            <Head title="Penerimaan BHP" />

            <div className="space-y-6">
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <h1 className="text-lg font-bold text-slate-900">Penerimaan Barang BHP ({sumberDana})</h1>
                    <Link
                        href={`/distribusi-bhp/${sumberDana.toLowerCase()}/penerimaan/lunas-bayar`}
                        className="inline-flex min-h-11 items-center text-sm font-semibold text-blue-600 hover:text-blue-700"
                    >
                        Catat Pembayaran
                    </Link>
                </div>

                <form onSubmit={submit} className="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm space-y-5 sm:p-6">
                    <WajibNote />
                    <p className="text-sm text-slate-600">Catat barang yang sudah diterima. Tanggal BAST menentukan bulan stok masuk.</p>
                    {(barang.length === 0 || penyedia.length === 0) && <p className="text-sm text-amber-800">Lengkapi Data Barang dan Penyedia sebelum mencatat penerimaan.</p>}
                    <div className="space-y-4">
                        <h2 className="text-xs font-bold uppercase tracking-wider text-slate-500">
                            Dokumen Penerimaan
                        </h2>
                        <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
                        <div>
                            <FieldLabel htmlFor="no-bast" label="No. BAST" required>{null}</FieldLabel>
                            <input id="no-bast" placeholder="cth. 123/BAST/2026" value={form.data.no_bast} onChange={(e) => form.setData('no_bast', e.target.value)} className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {fieldError('no_bast')}
                        </div>
                        <div>
                            <FieldLabel htmlFor="tanggal-bast" label="Tanggal BAST" required>{null}</FieldLabel>
                            <input id="tanggal-bast" type="date" value={form.data.tanggal_bast} onChange={(e) => form.setData('tanggal_bast', e.target.value)} className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {fieldError('tanggal_bast')}
                        </div>
                        <div>
                            <FieldLabel htmlFor="penyedia" label="Penyedia" required>{null}</FieldLabel>
                            <select id="penyedia" value={form.data.penyedia_id} onChange={(e) => form.setData('penyedia_id', e.target.value)} className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm">
                                <option value="">Pilih penyedia…</option>
                                {penyedia.map((p) => <option key={p.id} value={p.id}>{p.nama}</option>)}
                            </select>
                            {fieldError('penyedia_id')}
                            {penyedia.length === 0 && (
                                <p className="text-xs text-amber-800 mt-1">
                                    Belum ada penyedia. Tambahkan dulu di menu <strong>Penyedia</strong>.
                                </p>
                            )}
                        </div>
                        <div>
                            <label htmlFor="no-nota" className="block text-xs font-semibold text-slate-500 mb-1">No. Nota / Invoice</label>
                            <input id="no-nota" placeholder="Opsional" value={form.data.no_nota_invoice} onChange={(e) => form.setData('no_nota_invoice', e.target.value)} className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {fieldError('no_nota_invoice')}
                        </div>
                        <div>
                            <label htmlFor="no-kwitansi" className="block text-xs font-semibold text-slate-500 mb-1">No. Kwitansi</label>
                            <input id="no-kwitansi" placeholder="Kosongkan bila belum dibayar" value={form.data.no_kwitansi} onChange={(e) => form.setData('no_kwitansi', e.target.value)} className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {fieldError('no_kwitansi')}
                        </div>
                        <div>
                            <label htmlFor="tanggal-pembayaran" className="block text-xs font-semibold text-slate-500 mb-1">Tanggal Pembayaran</label>
                            <input id="tanggal-pembayaran" type="date" value={form.data.tanggal_pembayaran} onChange={(e) => form.setData('tanggal_pembayaran', e.target.value)} className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {fieldError('tanggal_pembayaran')}
                        </div>
                        <div>
                            <label htmlFor="tanggal-titimangsa" className="block text-xs font-semibold text-slate-500 mb-1">Tanggal Titimangsa</label>
                            <input id="tanggal-titimangsa" type="date" value={form.data.tanggal_titimangsa} onChange={(e) => form.setData('tanggal_titimangsa', e.target.value)} className="w-full px-3 py-2 border border-slate-300 rounded-xl text-sm" />
                            {fieldError('tanggal_titimangsa')}
                        </div>
                    </div>
                        <p className="text-xs text-slate-500">
                            Belum dibayar? Kosongkan No. Kwitansi dan Tanggal Pembayaran. Isi keduanya melalui <strong>Lunas Bayar</strong> setelah pembayaran terjadi.
                        </p>
                    </div>

                    <div className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-sm font-bold text-slate-800">Barang Masuk ({rows.length})</h2>
                            <button type="button" onClick={bukaPemilih} disabled={form.processing || barang.length === 0} className="inline-flex min-h-11 items-center rounded-xl border border-blue-200 px-3 text-sm font-semibold text-blue-700 hover:bg-blue-50 disabled:opacity-50">Pilih Barang</button>
                        </div>
                        {rows.length === 0 && <EmptyState title="Belum Ada Barang Dipilih" description="Pilih beberapa barang sekaligus, lalu isi jumlah dan harga penerimaannya. Barang tanpa stok tetap dapat dipilih." />}
                        {rows.map((row, index) => {
                            const item = barangById.get(row.barang_id);
                            return (
                                <div key={row.barang_id} className="grid grid-cols-1 gap-3 rounded-xl border border-slate-200 p-3 xl:grid-cols-12 xl:items-start">
                                    <div className="min-w-0 xl:col-span-5">
                                        <h3 className="break-words text-sm font-semibold text-slate-800">{item?.nama_barang}</h3>
                                        <p className="mt-1 break-all text-xs text-slate-500">NUSP: {item?.kode_barang ?? '-'} · Satuan: {item?.satuan ?? '-'}</p>
                                        {fieldError(`details.${index}.barang_id`)}
                                    </div>
                                    <div className="xl:col-span-2">
                                        <FieldLabel htmlFor={`penerimaan-jumlah-${index}`} label="Jumlah" required>{null}</FieldLabel>
                                        <input id={`penerimaan-jumlah-${index}`} aria-label={`Jumlah ${item?.nama_barang}`} type="number" min={1} step={1} placeholder="Minimal 1" value={row.jumlah} disabled={form.processing} onChange={(e) => updateRow(index, { jumlah: e.target.value })} className="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm" />
                                        {fieldError(`details.${index}.jumlah`)}
                                    </div>
                                    <div className="xl:col-span-3">
                                        <FieldLabel htmlFor={`penerimaan-harga-${index}`} label="Harga Satuan (Rp)" required>{null}</FieldLabel>
                                        <input id={`penerimaan-harga-${index}`} aria-label={`Harga satuan ${item?.nama_barang}`} type="number" min={0} step={1} placeholder="Contoh: 25000" value={row.harga_satuan} disabled={form.processing} onChange={(e) => updateRow(index, { harga_satuan: e.target.value })} className="min-h-11 w-full rounded-xl border border-slate-300 px-3 text-sm" />
                                        {fieldError(`details.${index}.harga_satuan`)}
                                        <p className="mt-1 text-xs text-slate-500">Subtotal: {jumlahValid(row) && hargaValid(row) ? formatRupiah(Number(row.jumlah) * Number(row.harga_satuan)) : 'Isi jumlah dan harga yang valid'}</p>
                                    </div>
                                    <div className="xl:col-span-2 xl:pt-5">
                                        <button type="button" disabled={form.processing} onClick={() => { setRows((prev) => prev.filter((_, i) => i !== index)); form.clearErrors(); }} aria-label={`Hapus barang ${item?.nama_barang}`} className="inline-flex min-h-11 w-full items-center justify-center rounded-xl border border-rose-200 px-3 text-sm font-semibold text-rose-700 hover:bg-rose-50 disabled:opacity-50">Hapus</button>
                                    </div>
                                </div>
                            );
                        })}
                    </div>

                    {fieldError('details')}
                    <div role="status" className="flex flex-wrap items-baseline justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <span className="text-sm font-semibold text-slate-700">Total Nilai Penerimaan · {rows.length} barang</span>
                        <strong className="text-lg text-slate-900">{totalNilai !== null ? formatRupiah(totalNilai) : 'Lengkapi jumlah dan harga'}</strong>
                    </div>

                    <button
                        type="submit"
                        disabled={form.processing || rows.length === 0 || !nilaiValid || barang.length === 0 || penyedia.length === 0}
                        className="min-h-11 w-full px-4 bg-blue-600 text-white rounded-xl text-sm font-bold disabled:opacity-50 sm:w-auto"
                    >
                        {form.processing ? 'Menyimpan…' : 'Simpan Penerimaan'}
                    </button>
                </form>

                <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                    <div className="px-4 py-4 border-b border-slate-200 sm:px-6">
                        <h2 className="font-bold text-sm text-slate-700">Riwayat Penerimaan</h2>
                    </div>

                    {/* Mobile: 7 kolom tidak mungkin dibaca di ponsel tanpa geser
                        sana-sini; tampilkan ringkasan + aksi hapus saja. */}
                    {items.data.length === 0 ? (
                        <EmptyState
                            title="Belum Ada Penerimaan"
                            description={`Belum ada barang masuk untuk sumber dana ${sumberDana}.`}
                        />
                    ) : (
                        <>
                            <ul className="md:hidden divide-y divide-slate-100">
                                {items.data.map((item) => (
                                    <li key={item.id} className="p-4 space-y-2">
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <div className="font-semibold text-slate-800 break-words">
                                                    {item.no_bast ?? '(tanpa BAST)'}
                                                </div>
                                                <div className="text-xs text-slate-500">
                                                    {formatTanggalTabel(item.tanggal_bast)} · {item.details.length} item
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                onClick={() => setHapus(item)}
                                                aria-label={`Hapus penerimaan ${item.no_bast ?? ''}`}
                                                className="inline-flex min-h-10 shrink-0 items-center gap-1 px-3 rounded-xl text-sm font-semibold text-rose-600 border border-rose-200"
                                            >
                                                <Trash2 className="w-4 h-4" /> Hapus
                                            </button>
                                        </div>
                                        <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                            <dt className="text-slate-500">Penyedia</dt>
                                            <dd className="text-right text-slate-700">{item.penyedia?.nama ?? '-'}</dd>
                                            <dt className="text-slate-500">No. Nota</dt>
                                            <dd className="text-right text-slate-700">{item.no_nota_invoice ?? '-'}</dd>
                                            <dt className="text-slate-500">Saldo Awal</dt>
                                            <dd className="text-right text-slate-700">
                                                {item.is_saldo_awal ? `Ya (${item.periode_tahun ?? '-'})` : 'Tidak'}
                                            </dd>
                                        </dl>
                                    </li>
                                ))}
                            </ul>

                            <div className="hidden md:block overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-slate-50 text-slate-500 uppercase text-xs">
                                        <tr>
                                            <th className="text-left py-3 px-4">No. BAST</th>
                                            <th className="text-left py-3 px-4">Tanggal BAST</th>
                                            <th className="text-left py-3 px-4">No. Nota</th>
                                            <th className="text-left py-3 px-4">Penyedia</th>
                                            <th className="text-left py-3 px-4">Saldo Awal</th>
                                            <th className="text-left py-3 px-4">Jumlah Item</th>
                                            <th className="text-center py-3 px-4">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {items.data.map((item) => (
                                            <tr key={item.id}>
                                                <td className="py-3 px-4">{item.no_bast ?? '-'}</td>
                                                <td className="py-3 px-4 whitespace-nowrap">{formatTanggalTabel(item.tanggal_bast)}</td>
                                                <td className="py-3 px-4">{item.no_nota_invoice ?? '-'}</td>
                                                <td className="py-3 px-4">{item.penyedia?.nama ?? '-'}</td>
                                                <td className="py-3 px-4">{item.is_saldo_awal ? `Ya (${item.periode_tahun ?? '-'})` : 'Tidak'}</td>
                                                <td className="py-3 px-4">{item.details.length}</td>
                                                <td className="py-3 px-4 text-center">
                                                    <button
                                                        type="button"
                                                        onClick={() => setHapus(item)}
                                                        className="inline-flex min-h-9 items-center gap-1 px-3 rounded-lg text-sm font-semibold text-rose-600 hover:bg-rose-50"
                                                    >
                                                        <Trash2 className="w-4 h-4" /> Hapus
                                                    </button>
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

                <Modal isOpen={pemilihTerbuka} onClose={() => setPemilihTerbuka(false)} title={`Pilih Barang Penerimaan (${sumberDana})`} fullScreen>
                    <div className="flex h-full min-h-0 flex-col gap-3">
                        <p className="shrink-0 text-xs text-slate-500">Pilih beberapa barang. Jumlah dan harga diisi di form penerimaan; pilihan belum menambah stok.</p>
                        <div className="grid shrink-0 grid-cols-2 gap-2 md:hidden" aria-label="Tampilan pemilih penerimaan">
                            <button type="button" aria-pressed={tampilanPemilih === 'katalog'} aria-controls="katalog-penerimaan" onClick={() => setTampilanPemilih('katalog')} className={`min-h-11 rounded-xl border px-3 text-sm font-semibold ${tampilanPemilih === 'katalog' ? 'border-blue-600 bg-blue-50 text-blue-700' : 'border-slate-300 text-slate-700 hover:bg-slate-50'}`}>Katalog</button>
                            <button type="button" aria-pressed={tampilanPemilih === 'terpilih'} aria-controls="pilihan-penerimaan" onClick={() => setTampilanPemilih('terpilih')} className={`min-h-11 rounded-xl border px-3 text-sm font-semibold ${tampilanPemilih === 'terpilih' ? 'border-blue-600 bg-blue-50 text-blue-700' : 'border-slate-300 text-slate-700 hover:bg-slate-50'}`}>Terpilih ({pilihanBarang.length})</button>
                        </div>
                        <div className="grid min-h-0 flex-1 gap-4 md:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                            <section id="katalog-penerimaan" aria-label="Katalog barang penerimaan" className={`min-h-0 min-w-0 flex-col gap-3 ${tampilanPemilih === 'katalog' ? 'flex' : 'hidden md:flex'}`}>
                                <div className="shrink-0">
                                    <label htmlFor="cari-barang-penerimaan" className="mb-1 block text-xs font-semibold text-slate-700">Cari nama barang atau NUSP</label>
                                    <SearchInput id="cari-barang-penerimaan" value={pencarianBarang} onChange={setPencarianBarang} placeholder="Contoh: kertas atau 1.1.7" />
                                    <p role="status" className="mt-1 text-xs text-slate-500">{katalog.length} barang ditemukan</p>
                                </div>
                                <ul className="min-h-0 flex-1 divide-y divide-slate-200 overflow-y-auto rounded-xl border border-slate-200">
                                    {katalog.length === 0 && <li><EmptyState title="Barang Tidak Ditemukan" description="Coba nama barang atau NUSP lain." /></li>}
                                    {katalog.map((item) => {
                                        const sudahAda = sudahDitambahkan.has(item.id);
                                        return <li key={item.id}>
                                            <label htmlFor={`terima-pilih-${item.id}`} className={`flex min-h-11 items-start gap-3 p-3 ${sudahAda ? 'cursor-not-allowed bg-slate-50' : 'cursor-pointer hover:bg-blue-50'}`}>
                                                <input id={`terima-pilih-${item.id}`} type="checkbox" checked={sudahAda || barangTerpilih.has(item.id)} disabled={sudahAda} onChange={(e) => setPilihanBarang((prev) => e.target.checked ? [...prev, item.id] : prev.filter((id) => id !== item.id))} className="mt-1 size-5 shrink-0 accent-blue-600" />
                                                <span className="min-w-0 space-y-1"><span className="block break-words text-sm font-semibold text-slate-800">{item.nama_barang}</span><span className="block break-all text-xs text-slate-500">NUSP: {item.kode_barang ?? '-'} · {item.satuan ?? '-'}</span>{sudahAda && <span className="block text-xs font-semibold text-blue-700">Sudah ditambahkan ke penerimaan</span>}</span>
                                            </label>
                                        </li>;
                                    })}
                                </ul>
                            </section>
                            <section id="pilihan-penerimaan" aria-label="Barang penerimaan terpilih" className={`min-h-0 min-w-0 flex-col gap-3 md:border-l md:border-slate-200 md:pl-4 ${tampilanPemilih === 'terpilih' ? 'flex' : 'hidden md:flex'}`}>
                                <h4 role="status" className="shrink-0 text-sm font-bold text-slate-700">Barang Terpilih ({pilihanBarang.length})</h4>
                                <ul className="min-h-0 flex-1 divide-y divide-slate-200 overflow-y-auto">
                                    {pilihanBarang.length === 0 && <li><EmptyState title="Belum Ada Pilihan" description="Centang barang di katalog. Pilihan tetap ada saat mencari barang lain." /></li>}
                                    {pilihanBarang.map((id) => <li key={id} className="flex items-start justify-between gap-2 py-3"><div className="min-w-0 flex-1"><p className="break-words text-sm font-semibold text-slate-800">{barangById.get(id)?.nama_barang}</p><p className="mt-1 break-all text-xs text-slate-500">NUSP: {barangById.get(id)?.kode_barang ?? '-'}</p></div><button type="button" onClick={() => setPilihanBarang((prev) => prev.filter((value) => value !== id))} aria-label={`Hapus pilihan ${barangById.get(id)?.nama_barang}`} className="min-h-11 rounded-lg px-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Hapus</button></li>)}
                                </ul>
                            </section>
                        </div>
                        <div className="flex shrink-0 flex-wrap justify-end gap-2 border-t border-slate-200 pt-3">
                            <button type="button" onClick={() => setPemilihTerbuka(false)} className="min-h-11 rounded-xl border border-slate-300 px-4 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                            <button type="button" onClick={tambahkanPilihan} disabled={pilihanBarang.length === 0} className="min-h-11 flex-1 rounded-xl bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50 sm:flex-none">Tambahkan ke Penerimaan ({pilihanBarang.length})</button>
                        </div>
                    </div>
                </Modal>

                <ConfirmDialog
                    isOpen={hapus !== null}
                    onClose={() => setHapus(null)}
                    onConfirm={konfirmasiHapus}
                    title="Hapus Penerimaan"
                    message={
                        hapus?.is_saldo_awal
                            ? `Saldo awal periode ${hapus?.periode_tahun ?? '-'} akan dihapus seluruhnya. Lanjutkan?`
                            : `Penerimaan ${hapus?.no_bast ?? ''} akan dihapus dan stok fisik berkurang. Penghapusan ditolak bila stok sudah terpakai atau direservasi.`
                    }
                    confirmText="Hapus"
                />
            </div>
        </AppLayout>
    );
}
