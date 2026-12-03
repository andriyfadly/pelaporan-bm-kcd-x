import { Head, router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import Modal from '@/Components/Modal';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import { formatAngka, formatRupiah } from '@/Utils/format';
import { ListTree, Pencil, Trash2 } from 'lucide-react';

interface BarisPembelian {
    id: string;
    unit_ids: string[];
    nama_barang: string | null;
    kode_barang: string;
    merk_tipe: string | null;
    volume: number;
    satuan: string | null;
    harga_satuan: string;
    keadaan_perolehan: string | null;
    keterangan: string | null;
    foto_terbaru: { id: string } | null;
}

interface Props {
    baris: BarisPembelian[];
    keadaanList: Record<string, string>;
    canKelola: boolean;
}

const WARNA_KEADAAN = (kode: string | null): string => {
    if (kode === 'B') {
        return 'bg-emerald-100 text-emerald-800';
    }
    if (kode === 'KB') {
        return 'bg-amber-100 text-amber-800';
    }
    return 'bg-rose-100 text-rose-800';
};

export default function Index({ baris, keadaanList, canKelola }: Props) {
    const [edit, setEdit] = useState<BarisPembelian | null>(null);
    const [keadaan, setKeadaan] = useState('');
    const [harga, setHarga] = useState(0);
    const [keterangan, setKeterangan] = useState('');
    const [hapus, setHapus] = useState<BarisPembelian | null>(null);

    const bukaEdit = (item: BarisPembelian) => {
        setEdit(item);
        setKeadaan(item.keadaan_perolehan ?? 'B');
        setHarga(Number(item.harga_satuan));
        setKeterangan(item.keterangan ?? '');
    };

    const tutupEdit = () => {
        setEdit(null);
        setKeadaan('');
        setHarga(0);
        setKeterangan('');
    };

    const simpan = (e: FormEvent) => {
        e.preventDefault();

        if (!edit) {
            return;
        }

        router.put(
            `/pencatatan-bm/data-barang/${edit.id}`,
            {
                unit_ids: edit.unit_ids,
                keadaan_perolehan: keadaan,
                harga_satuan: harga,
                keterangan,
            },
            { preserveScroll: true, onSuccess: tutupEdit },
        );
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

    return (
        <AppLayout>
            <Head title="Data Barang Inventaris" />

            <div className="space-y-5">
                <header>
                    <h1 className="text-xl font-bold text-slate-800">Daftar Inventaris</h1>
                    <p className="text-sm text-slate-500">
                        Satu baris mewakili satu pembelian. Hanya keadaan barang, harga satuan, dan keterangan yang bisa diubah.
                    </p>
                </header>

                {baris.length === 0 ? (
                    <EmptyState
                        title="Belum ada data barang"
                        description="Data muncul setelah barang diinput manual, diimpor, atau disinkronkan dari realisasi."
                        icon={<ListTree className="h-12 w-12 text-slate-300" />}
                    />
                ) : (
                    <>
                    {/* Tabel 7 kolom: layar kecil memakai daftar kartu. */}
                    <ul className="divide-y divide-slate-100 rounded-2xl border border-slate-200 bg-white md:hidden">
                        {baris.map((item) => (
                            <li key={item.id} className="space-y-2 p-4">
                                <div className="flex items-start justify-between gap-2">
                                    <span className="font-bold text-slate-800">{item.nama_barang ?? '-'}</span>
                                    <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${WARNA_KEADAAN(item.keadaan_perolehan)}`}>
                                        {item.keadaan_perolehan ?? '-'}
                                    </span>
                                </div>
                                <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                    <dt className="text-slate-500">Kode</dt>
                                    <dd className="text-right font-mono text-slate-700">{item.kode_barang}</dd>
                                    <dt className="text-slate-500">Merk</dt>
                                    <dd className="text-right text-slate-700">{item.merk_tipe ?? '-'}</dd>
                                    <dt className="text-slate-500">Volume</dt>
                                    <dd className="text-right text-slate-700">{item.volume} {item.satuan ?? 'Unit'}</dd>
                                    <dt className="text-slate-500">Harga</dt>
                                    <dd className="text-right text-slate-700">{formatRupiah(item.harga_satuan)}</dd>
                                </dl>
                                {canKelola && (
                                    <div className="flex justify-end gap-1">
                                        <button
                                            type="button"
                                            onClick={() => bukaEdit(item)}
                                            className="inline-flex min-h-9 items-center justify-center rounded-lg border border-blue-200 px-3 text-xs font-bold text-blue-700"
                                        >
                                            Ubah
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setHapus(item)}
                                            className="inline-flex min-h-9 items-center justify-center rounded-lg border border-rose-200 px-3 text-xs font-bold text-rose-700"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>

                    <section className="hidden md:block overflow-hidden rounded-2xl border border-slate-200 bg-white">
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[860px] text-sm">
                                <thead>
                                    <tr className="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-500">
                                        <th className="px-4 py-3">No</th>
                                        <th className="px-4 py-3">Foto</th>
                                        <th className="px-4 py-3">Info Barang</th>
                                        <th className="px-4 py-3">Merk</th>
                                        <th className="px-4 py-3">Harga Satuan</th>
                                        <th className="px-4 py-3">Kondisi</th>
                                        {canKelola && <th className="px-4 py-3 text-center">Aksi</th>}
                                    </tr>
                                </thead>
                                <tbody>
                                    {baris.map((item, index) => (
                                        <tr key={item.id} className="border-b border-slate-50 last:border-0">
                                            <td className="px-4 py-3 text-slate-500">{index + 1}</td>
                                            <td className="px-4 py-3">
                                                {item.foto_terbaru ? (
                                                    <img
                                                        src={`/pencatatan-bm/foto/${item.foto_terbaru.id}`}
                                                        alt={`Foto ${item.nama_barang ?? item.kode_barang}`}
                                                        className="h-12 w-12 rounded-lg object-cover"
                                                    />
                                                ) : (
                                                    <span className="inline-flex h-12 w-12 items-center justify-center rounded-lg bg-slate-100 text-xs text-slate-500">
                                                        -
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="font-bold text-slate-800">{item.nama_barang ?? '-'}</p>
                                                <p className="text-xs text-slate-500">
                                                    {item.kode_barang} · {item.volume} {item.satuan ?? 'Unit'}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-slate-600">{item.merk_tipe ?? '-'}</td>
                                            <td className="px-4 py-3 text-slate-600">{formatRupiah(item.harga_satuan)}</td>
                                            <td className="px-4 py-3">
                                                <span className={`rounded-full px-2 py-0.5 text-xs font-bold ${WARNA_KEADAAN(item.keadaan_perolehan)}`}>
                                                    {item.keadaan_perolehan ?? '-'}
                                                </span>
                                            </td>
                                            {canKelola && (
                                                <td className="px-4 py-3">
                                                    <div className="flex justify-center gap-1">
                                                        <button
                                                            type="button"
                                                            onClick={() => bukaEdit(item)}
                                                            aria-label={`Ubah keadaan barang ${item.nama_barang ?? item.kode_barang}`}
                                                            className="inline-flex min-h-9 items-center justify-center rounded-lg border border-blue-200 px-2 text-blue-700"
                                                        >
                                                            <Pencil className="h-3.5 w-3.5" />
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={() => setHapus(item)}
                                                            aria-label={`Hapus barang ${item.nama_barang ?? item.kode_barang}`}
                                                            className="inline-flex min-h-9 items-center justify-center rounded-lg border border-rose-200 px-2 text-rose-700"
                                                        >
                                                            <Trash2 className="h-3.5 w-3.5" />
                                                        </button>
                                                    </div>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                    </>
                )}
            </div>

            <Modal isOpen={edit !== null} onClose={tutupEdit} title="Update Data Barang">
                <form onSubmit={simpan} className="space-y-3">
                    <WajibNote />
                    <p className="text-sm text-slate-500">
                        <strong>{edit?.nama_barang ?? '-'}</strong> · {edit?.kode_barang} · Register {edit?.volume} unit
                    </p>

                    <FieldLabel htmlFor="console-keadaan" label="Keadaan Barang" required>
                        <select
                            id="console-keadaan"
                            value={keadaan}
                            onChange={(e) => setKeadaan(e.target.value)}
                            className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                        >
                            {Object.entries(keadaanList).map(([kode, label]) => (
                                <option key={kode} value={kode}>{`${kode} (${label})`}</option>
                            ))}
                        </select>
                    </FieldLabel>

                    <FieldLabel htmlFor="console-harga" label="Harga Satuan (Rp)" required>
                        <input
                            id="console-harga"
                            type="text"
                            inputMode="numeric"
                            required
                            placeholder="Contoh: 9.000.000"
                            value={formatAngka(harga)}
                            onChange={(e) => setHarga(Number(e.target.value.replace(/[^0-9]/g, '') || 0))}
                            className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                        />
                    </FieldLabel>

                    <label htmlFor="console-keterangan" className="block text-xs font-semibold text-slate-600">
                        Keterangan
                        <textarea
                            id="console-keterangan"
                            value={keterangan}
                            onChange={(e) => setKeterangan(e.target.value)}
                            rows={2}
                            placeholder="Catatan tambahan"
                            className="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"
                        />
                    </label>

                    <div className="flex justify-end gap-2 pt-2">
                        <button type="button" onClick={tutupEdit} className="min-h-10 rounded-xl px-4 text-xs font-bold text-slate-600 hover:bg-slate-100">
                            Batal
                        </button>
                        <button type="submit" className="min-h-10 rounded-xl bg-blue-600 px-4 text-xs font-bold text-white">
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </Modal>

            <ConfirmDialog
                isOpen={hapus !== null}
                onClose={() => setHapus(null)}
                onConfirm={konfirmasiHapus}
                title="Hapus Data Barang"
                message={`Hapus ${hapus?.volume ?? 0} unit ${hapus?.nama_barang ?? ''}? Nomor register akan dirapatkan.`}
                confirmText="Hapus"
            />
        </AppLayout>
    );
}
