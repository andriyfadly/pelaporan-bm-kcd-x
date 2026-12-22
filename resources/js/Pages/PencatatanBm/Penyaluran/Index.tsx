import { Head, Link, router, usePage } from '@inertiajs/react';
import { Fragment, useEffect, useMemo, useRef, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import Modal from '@/Components/Modal';
import ConfirmDialog from '@/Components/ConfirmDialog';
import EmptyState from '@/Components/EmptyState';
import SearchInput from '@/Components/SearchInput';
import FieldLabel, { WajibNote } from '@/Components/FieldLabel';
import { bukaPdfDokumen } from '@/Utils/dokumen';
import { formatTanggalTabel, formatTanggalWaktu, getNamaBulan, tanggalHariIni } from '@/Utils/format';
import { Download, FileText, Home, Pencil, Plus, RotateCcw, Save } from 'lucide-react';

interface Baris {
    id: string;
    unit_ids: string[];
    kode_barang: string;
    nama_barang: string | null;
    merk_tipe: string | null;
    kondisi: 'B' | 'RR' | 'RB';
    hari_perolehan: number | null;
    tanggal_perolehan: string | null;
    bulan_perolehan: number | null;
    tahun_perolehan: number;
    volume: number;
    volume_pengadaan: number;
    satuan: string | null;
    harga_satuan: number;
    nomor_register: string;
    ruang_id: string | null;
    pegawai_id: string | null;
    keterangan: string | null;
    sudah_disalurkan: boolean;
    sisa: number;
    sisa_unit_ids: string[];
    pemisah_tahun: boolean;
    pembatas_barang: boolean;
}

interface Opsi {
    id: string;
    nama_ruang?: string;
    nama_lengkap?: string;
}

interface RiwayatDokumen {
    id: string;
    nomor: string | null;
    tanggal: string | null;
    dibuat: string | null;
    nama_penerima: string | null;
}

interface Draft extends Record<string, { ruang_id: string; pegawai_id: string; keterangan: string }> {}

interface Props {
    baris: Baris[];
    ruangList: Opsi[];
    pegawaiList: Opsi[];
    bulanList: number[];
    tahunList: number[];
    filter: { search: string; bulan: string; tahun: string };
    asalList: string[];
    nomorBastBerikutnya: string | null;
    nomorFaktaBerikutnya: string | null;
    nomorDokumenError: Partial<Record<'bast' | 'fakta_integritas', string>>;
    canMutasi: boolean;
    canCetak: boolean;
}

/** Acuan menyimpan draft isian di localStorage (`buku_salur.php:1412-1465`). */
const KUNCI_DRAFT = 'penyaluranDrafts';

/**
 * Acuan mencetak harga dengan `number_format($harga, 2, ",", ".")`:
 * `2.000.000,00` (`buku_salur.php:1037`).
 */
const nominal = (nilai: number) =>
    nilai.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

export default function Index({ baris, ruangList, pegawaiList, bulanList, tahunList, filter, asalList, nomorBastBerikutnya, nomorFaktaBerikutnya, nomorDokumenError, canMutasi, canCetak }: Props) {
    const halaman = usePage<{ auth: { user: { sekolah: { nama_sekolah: string } | null } } }>().props;
    const namaSekolah = halaman.auth.user.sekolah?.nama_sekolah ?? '';

    const [draft, setDraft] = useState<Draft>({});
    const draftDimuat = useRef(false);

    const [modalRekap, setModalRekap] = useState(false);
    const [rekap, setRekap] = useState({
        filter: 'semua',
        tahun: '',
        asal: [] as string[],
    });
    const tanggal = tanggalHariIni();
    const [pending, setPending] = useState<string[]>([]);
    // Paket = beberapa baris unit yang disimpan sebagai SATU baris rentang
    // register (acuan `buatPaket`). Ditampilkan tetap 1 unit per baris.
    const [paket, setPaket] = useState<string[][]>([]);
    // Kolom centang & tombol Paket tersembunyi sampai tombol `Pilih` ditekan,
    // sama seperti `$(".cekRowCol").slideToggle()` di acuan.
    const [modePilih, setModePilih] = useState(false);
    const [menuAksi, setMenuAksi] = useState<string | null>(null);
    const [proses, setProses] = useState(false);
    const [peringatan, setPeringatan] = useState<string | null>(null);
    const [galatModal, setGalatModal] = useState<string | null>(null);
    const [modal, setModal] = useState<{ jenis: 'bast' | 'fakta' | 'edit'; id: string } | null>(null);
    const [modalReset, setModalReset] = useState<Baris | null>(null);
    const [prosesModal, setProsesModal] = useState(false);
    const [editPenerima, setEditPenerima] = useState({ ruang_id: '', pegawai_id: '' });
    const [tanggalDokumen, setTanggalDokumen] = useState(tanggal);
    const [riwayat, setRiwayat] = useState<RiwayatDokumen[]>([]);
    const [riwayatMemuat, setRiwayatMemuat] = useState(false);
    const [cariRuang, setCariRuang] = useState('');
    const [cariPegawai, setCariPegawai] = useState('');
    const ruangCocok = useMemo(() => new Set(ruangList.filter((r) => (r.nama_ruang ?? '').toLocaleLowerCase('id').includes(cariRuang.toLocaleLowerCase('id'))).map((r) => r.id)), [ruangList, cariRuang]);
    const pegawaiCocok = useMemo(() => new Set(pegawaiList.filter((p) => (p.nama_lengkap ?? '').toLocaleLowerCase('id').includes(cariPegawai.toLocaleLowerCase('id'))).map((p) => p.id)), [pegawaiList, cariPegawai]);
    const warnaKondisi = { B: 'bg-emerald-100 text-emerald-800', RR: 'bg-amber-100 text-amber-800', RB: 'bg-red-100 text-red-800' };

    const nilaiBaris = (b: Baris) => ({
        ruang_id: draft[b.id]?.ruang_id ?? b.ruang_id ?? '',
        pegawai_id: draft[b.id]?.pegawai_id ?? b.pegawai_id ?? '',
        keterangan: draft[b.id]?.keterangan ?? b.keterangan ?? '',
    });

    const barisAktif = (id: string) => baris.find((b) => b.id === id) ?? null;

    /**
     * Rentang register paket yang memuat baris ini, mis. `001-003`. Grid tetap
     * 1 baris = 1 unit (aturan `.ai/rules/pencatatan-bm.md`); paket hanya
     * menyatukan cara simpan: satu baris rentang di server, seperti acuan.
     */
    const paketBaris = (b: Baris): string | null => {
        const grup = paket.find((g) => g.includes(b.id));

        if (grup === undefined) {
            return null;
        }

        const nomor = grup
            .map((id) => Number(barisAktif(id)?.nomor_register ?? 0))
            .filter((n) => n > 0)
            .sort((x, y) => x - y);

        return `${String(nomor[0]).padStart(3, '0')}-${String(nomor[nomor.length - 1]).padStart(3, '0')}`;
    };

    // Filter/reload bisa membuang baris; grup paket yang anggotanya hilang
    // dibuang juga supaya tidak menyimpan id mati.
    useEffect(() => {
        const idAda = new Set(baris.map((b) => b.id));
        setPaket((lama) => lama
            .map((grup) => grup.filter((id) => idAda.has(id)))
            .filter((grup) => grup.length > 1));
    }, [baris]);

    const adaPerubahan = useMemo(() => Object.keys(draft).length > 0, [draft]);

    // Acuan mematikan `.cekRow` pada baris yang sudah ada di DB
    // (`buku_salur.php:1229-1232`) dan `checkAll` melompati `.disable-row`
    // (`:1370`); hanya baris yang belum disalurkan yang boleh dicentang.
    const bisaDipilih = useMemo(() => baris.filter((b) => !b.sudah_disalurkan), [baris]);

    // Pulihkan draft setelah mount; jangan menimpa ketikan pengguna di sesi ini.
    useEffect(() => {
        if (draftDimuat.current) {
            return;
        }

        draftDimuat.current = true;

        try {
            const tersimpan = JSON.parse(localStorage.getItem(KUNCI_DRAFT) ?? '{}') as Draft;
            const idAda = new Set(baris.map((b) => b.id));
            const bersih = Object.fromEntries(Object.entries(tersimpan).filter(([id]) => idAda.has(id)));

            setDraft((lama) => ({ ...bersih, ...lama }));
        } catch {
            // Draft rusak bukan alasan memblokir halaman; mulai dari kosong.
        }
    }, [baris]);

    // Debuonce 400 ms: draft dari halaman lain/ID mati dibuang.
    useEffect(() => {
        if (!draftDimuat.current) {
            return;
        }

        const idAda = new Set(baris.map((b) => b.id));
        const tersimpan: Draft = {};

        Object.entries(draft).forEach(([id, nilai]) => {
            if (!idAda.has(id)) {
                return;
            }

            if (nilai.ruang_id || nilai.pegawai_id || nilai.keterangan) {
                tersimpan[id] = nilai;
            }
        });

        const timer = setTimeout(() => {
            localStorage.setItem(KUNCI_DRAFT, JSON.stringify(tersimpan));
        }, 400);

        return () => clearTimeout(timer);
    }, [draft, baris]);

    const setBaris = (b: Baris, patch: Partial<{ ruang_id: string; pegawai_id: string; keterangan: string }>) => {
        setDraft((lama) => ({ ...lama, [b.id]: { ...nilaiBaris(b), ...patch } }));
    };

    const togglePilih = (id: string) => {
        setPending((lama) => (lama.includes(id) ? lama.filter((x) => x !== id) : [...lama, id]));
        setMenuAksi(null);
    };

    const cari = (patch: Record<string, string>) => {
        router.get('/pencatatan-bm/penyaluran', { ...filter, ...patch }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const simpan = () => {
        // Acuan menyimpan hanya baris yang lokasi DAN penerimanya terisi
        // (`buku_salur.php:452`). Baris paket tersimpan sebagai satu rentang.
        const terisi = baris.filter(
            (b) => draft[b.id] !== undefined && nilaiBaris(b).ruang_id !== '' && nilaiBaris(b).pegawai_id !== '',
        );
        const idTerisi = new Set(terisi.map((b) => b.id));
        const sudahDipakai = new Set<string>();

        const payload: {
            unit_ids: string[];
            vol: number;
            ruang_id: string;
            pegawai_id: string;
            keterangan: string | null;
            tanggal: string;
        }[] = [];

        terisi.forEach((b) => {
            if (sudahDipakai.has(b.id)) {
                return;
            }

            const grup = paket.find((g) => g.includes(b.id));

            // Anggota paket disimpan bersama hanya bila seluruh anggotanya
            // terisi; kalau tidak, baris itu tetap disimpan sendiri.
            const anggota = grup !== undefined && grup.every((id) => idTerisi.has(id))
                ? grup
                    .map((id) => barisAktif(id))
                    .filter((x): x is Baris => x !== null && !x.sudah_disalurkan)
                : [b];

            anggota.forEach((x) => sudahDipakai.add(x.id));
            const kepala = anggota[0] ?? b;

            payload.push({
                unit_ids: anggota.flatMap((x) => x.sisa_unit_ids),
                vol: anggota.reduce((total, x) => total + x.sisa, 0),
                ruang_id: nilaiBaris(kepala).ruang_id,
                pegawai_id: nilaiBaris(kepala).pegawai_id,
                keterangan: nilaiBaris(kepala).keterangan || null,
                tanggal,
            });
        });

        if (payload.length === 0) {
            setPeringatan('Tidak ada data untuk disimpan!');
            return;
        }

        setProses(true);
        router.post(
            '/pencatatan-bm/penyaluran',
            { baris: payload },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDraft({});
                    setPaket([]);
                    setPending([]);
                    setPeringatan(null);
                    localStorage.removeItem(KUNCI_DRAFT);
                },
                onError: (errors) => setPeringatan(Object.values(errors)[0] ?? 'Gagal menyimpan penyaluran.'),
                onFinish: () => setProses(false),
            },
        );
    };

    /** Gabungkan baris terpilih menjadi satu paket register (acuan `buatPaket`). */
    const buatPaket = () => {
        const dipilih = pending
            .map((id) => barisAktif(id))
            .filter((b): b is Baris => b !== null && !b.sudah_disalurkan);

        if (dipilih.length < 2) {
            setPeringatan('Pilih minimal 2 baris untuk digabung!');
            return;
        }

        const acuan = dipilih[0];
        const bedaBarang = dipilih.some(
            (b) =>
                b.nama_barang !== acuan.nama_barang ||
                b.merk_tipe !== acuan.merk_tipe ||
                b.kode_barang !== acuan.kode_barang ||
                b.harga_satuan !== acuan.harga_satuan,
        );

        if (bedaBarang) {
            setPeringatan('Nama Barang, Merk/Tipe, Kode Barang, dan Harga Satuan harus sama.');
            return;
        }

        const bedaTujuan = dipilih.some(
            (b) => nilaiBaris(b).pegawai_id !== nilaiBaris(acuan).pegawai_id || nilaiBaris(b).ruang_id !== nilaiBaris(acuan).ruang_id,
        );

        if (bedaTujuan) {
            setPeringatan('Nama Penerima atau Lokasi tidak sama. Samakan dulu sebelum buat paket.');
            return;
        }

        const nomor = dipilih.map((b) => Number(b.nomor_register)).sort((a, b) => a - b);
        const rentang = `${String(nomor[0]).padStart(3, '0')}-${String(nomor[nomor.length - 1]).padStart(3, '0')}`;

        // Baris pertama jadi kepala paket; anggota lain ikut tersimpan dalam
        // satu baris rentang dan disembunyikan dari grid.
        setPaket((lama) => [...lama.filter((grup) => !grup.some((id) => pending.includes(id))), pending]);
        setPending([]);
        setPeringatan(`Paket ${rentang} berhasil dibuat.`);
    };

    const bukaAksi = (jenis: 'bast' | 'fakta' | 'edit', b: Baris) => {
        if (jenis === 'edit' && !b.sudah_disalurkan) {
            setPeringatan('Belum Disalurkan! Silahkan lakukan penyaluran dan "SIMPAN DATA" terlebih dahulu.');
            return;
        }

        setGalatModal(jenis === 'edit' ? null : nomorDokumenError[jenis === 'bast' ? 'bast' : 'fakta_integritas'] ?? null);
        setTanggalDokumen(tanggal);
        setRiwayat([]);

        if (jenis === 'edit') {
            // Acuan membaca nilai dropdown di grid (`buku_salur.php:1994-2006`),
            // termasuk isian draft yang belum disimpan.
            const nilai = nilaiBaris(b);
            setEditPenerima({ ruang_id: nilai.ruang_id, pegawai_id: nilai.pegawai_id });
        } else {
            muatRiwayat(jenis, b);
        }

        setModal({ jenis, id: b.id });
    };

    const muatRiwayat = async (jenis: 'bast' | 'fakta', b: Baris) => {
        setRiwayatMemuat(true);

        try {
            const parameter = new URLSearchParams();
            b.unit_ids.forEach((id) => parameter.append('unit_ids[]', id));
            parameter.set('jenis', jenis === 'bast' ? 'bast' : 'fakta_integritas');

            const res = await fetch(`/pencatatan-bm/penyaluran/riwayat?${parameter.toString()}`, {
                headers: { Accept: 'application/json' },
            });

            if (!res.ok) {
                setGalatModal('Riwayat dokumen gagal dimuat. Tutup dan buka kembali untuk mencoba lagi.');
                return;
            }
            setRiwayat((await res.json()) as RiwayatDokumen[]);
        } catch {
            setGalatModal('Riwayat dokumen gagal dimuat. Periksa koneksi lalu buka kembali.');
        } finally {
            setRiwayatMemuat(false);
        }
    };

    const simpanPenerima = () => {
        if (!modal) {
            return;
        }

        const b = barisAktif(modal.id);
        if (!b) {
            return;
        }

        if (editPenerima.pegawai_id === '') {
            setPeringatan('Pilih penerima dulu!');
            return;
        }

        setProsesModal(true);
        router.post(
            '/pencatatan-bm/penyaluran/penerima-massal',
            {
                unit_ids: b.unit_ids,
                ruang_id: editPenerima.ruang_id || null,
                pegawai_id: editPenerima.pegawai_id,
            },
            {
                preserveScroll: true,
                onSuccess: () => setModal(null),
                onError: (errors) => setPeringatan(Object.values(errors)[0] ?? 'Gagal memperbarui penerima.'),
                onFinish: () => setProsesModal(false),
            },
        );
    };

    const mintaReset = (b: Baris) => {
        if (b.sisa === b.unit_ids.length) {
            setPeringatan('Belum ada unit yang disalurkan pada baris ini.');
            return;
        }

        setModalReset(b);
    };

    const konfirmasiReset = () => {
        if (!modalReset) {
            return;
        }

        setProsesModal(true);
        router.post(
            '/pencatatan-bm/penyaluran/reset-massal',
            { unit_ids: modalReset.unit_ids },
            {
                preserveScroll: true,
                onSuccess: () => setModalReset(null),
                onError: (errors) => setPeringatan(Object.values(errors)[0] ?? 'Gagal merestart penyaluran.'),
                onFinish: () => setProsesModal(false),
            },
        );
    };

    const cetakBast = (id: string) => {
        const b = barisAktif(id);
        if (!b) {
            return;
        }

        setProsesModal(true);
        setGalatModal(null);
        router.post(
            '/pencatatan-bm/dokumen/bast-baris',
            { unit_ids: b.unit_ids, tanggal: tanggalDokumen },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    bukaPdfDokumen(page);
                    setModal(null);
                },
                onError: (errors) => {
                    const pesan = Object.values(errors)[0] ?? 'BAST gagal dibuat.';
                    setGalatModal(pesan);
                    setPeringatan(pesan);
                },
                onFinish: () => setProsesModal(false),
            },
        );
    };

    const cetakFakta = (id: string) => {
        const b = barisAktif(id);
        const pegawaiId = b?.pegawai_id;
        if (!pegawaiId) {
            const pesan = 'Baris ini belum punya penerima, Pakta Integritas tidak bisa dibuat.';
            setGalatModal(pesan);
            setPeringatan(pesan);
            return;
        }

        setProsesModal(true);
        setGalatModal(null);
        router.post(
            `/pencatatan-bm/dokumen/fakta-integritas/${pegawaiId}`,
            { unit_ids: b.unit_ids, tanggal: tanggalDokumen },
            {
                preserveScroll: true,
                onSuccess: (page) => {
                    bukaPdfDokumen(page);
                    setModal(null);
                },
                onError: (errors) => {
                    const pesan = Object.values(errors)[0] ?? 'Fakta Integritas gagal dibuat.';
                    setGalatModal(pesan);
                    setPeringatan(pesan);
                },
                onFinish: () => setProsesModal(false),
            },
        );
    };

    const unduhRiwayat = (dokumen: RiwayatDokumen) => {
        // Tautan `<a>` dinamis: `window.open` diblokir popup blocker pada
        // callback async (`docs` §Unduhan PDF).
        const link = document.createElement('a');
        link.href = `/pencatatan-bm/dokumen/${dokumen.id}/pdf`;
        link.style.display = 'none';
        document.body.appendChild(link);
        link.click();
        link.remove();
    };

    const bukaRekap = () => {
        if (rekap.filter === 'tahun_sumber') {
            if (!rekap.tahun) {
                setPeringatan('Harap pilih Tahun terlebih dahulu!');
                return;
            }

            if (rekap.asal.length === 0) {
                setPeringatan('Harap centang minimal satu Sumber Perolehan!');
                return;
            }
        }

        const params = new URLSearchParams({ filter: rekap.filter });

        if (rekap.filter === 'tahun_sumber') {
            params.set('tahun', rekap.tahun);
            rekap.asal.forEach((a) => params.append('asal[]', a));
        }

        setModalRekap(false);
        window.open(`/pencatatan-bm/rekap-penyaluran?${params.toString()}`, '_blank');
    };

    return (
        <AppLayout>
            <Head title="Buku Penyaluran" />

            <div className="space-y-5">
                <header className="relative text-center">
                    <h1 className="text-xl font-bold text-slate-800">BUKU PENYALURAN BELANJA MODAL</h1>
                    <p className="text-base font-bold text-slate-700">PERALATAN DAN MESIN</p>
                    <p className="text-lg font-bold uppercase text-slate-800">{namaSekolah}</p>
                    {/* Acuan menaruh tombol Dashboard di pojok kanan kop halaman
                        (`buku_salur.php:790-793`). */}
                    <Link
                        href="/pencatatan-bm"
                        className="mt-2 inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-blue-600 px-3 py-2 text-xs font-bold text-white sm:absolute sm:right-0 sm:top-0 sm:mt-0"
                    >
                        <Home className="h-4 w-4" /> Dashboard
                    </Link>
                </header>

                <section className="rounded-2xl border border-slate-200 bg-white p-4">
                    <div className="flex flex-wrap items-end gap-3">
                        <SearchInput
                            id="filterBarang"
                            value={filter.search}
                            onChange={(value) => cari({ search: value })}
                            debounceMs={350}
                            placeholder="Cari nama barang atau merk/tipe..."
                            ariaLabel="Cari barang penyaluran"
                            className="w-full sm:w-72"
                        />
                        <select
                            id="filterBulan"
                            value={filter.bulan}
                            onChange={(e) => cari({ bulan: e.target.value })}
                            aria-label="Filter bulan perolehan"
                            className="min-h-10 rounded-xl border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">-- Semua Bulan --</option>
                            {bulanList.map((b) => (
                                <option key={b} value={b}>{getNamaBulan(b)}</option>
                            ))}
                        </select>
                        <select
                            id="filterTahun"
                            value={filter.tahun}
                            onChange={(e) => cari({ tahun: e.target.value })}
                            aria-label="Filter tahun perolehan"
                            className="min-h-10 rounded-xl border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">-- Semua Tahun --</option>
                            {tahunList.map((t) => (
                                <option key={t} value={t}>{t}</option>
                            ))}
                        </select>
                        <button
                            type="button"
                            id="btnPilihBaris"
                            onClick={() => {
                                setModePilih((lama) => !lama);
                                setPending([]);
                            }}
                            className="min-h-10 rounded-xl border border-amber-300 bg-amber-100 px-3 py-2 text-sm font-semibold text-slate-800"
                        >
                            Pilih
                        </button>
                        {modePilih && (
                            <button
                                type="button"
                                id="buatPaket"
                                onClick={buatPaket}
                                className="min-h-10 rounded-xl bg-blue-600 px-3 py-2 text-sm font-bold text-white"
                            >
                                Paket
                            </button>
                        )}
                        <button
                            type="button"
                            id="btnRefresh"
                            // Acuan menavigasi ke `buku_salur.php` tanpa query
                            // (`buku_salur.php:839`), jadi filter kembali kosong.
                            // Handler `#btnRefresh` di `:1383` tidak terpasang:
                            // tidak ada elemen ber-id itu.
                            onClick={() => router.get('/pencatatan-bm/penyaluran')}
                            className="min-h-10 rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-600"
                        >
                            Refresh Filter
                        </button>
                    </div>
                    <div className="mt-3 grid gap-3 md:grid-cols-2">
                        <FieldLabel label="Cari opsi ruang" htmlFor="cari-opsi-ruang">
                            <SearchInput id="cari-opsi-ruang" value={cariRuang} onChange={setCariRuang} placeholder="Cari nama ruang dalam dropdown" debounceMs={0} />
                        </FieldLabel>
                        <FieldLabel label="Cari opsi penerima" htmlFor="cari-opsi-pegawai">
                            <SearchInput id="cari-opsi-pegawai" value={cariPegawai} onChange={setCariPegawai} placeholder="Cari nama pegawai dalam dropdown" debounceMs={0} />
                        </FieldLabel>
                    </div>
                    <p className="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-600">
                        <span className="inline-block h-3 w-3 rounded-sm bg-emerald-200" aria-hidden="true" />
                        Baris berlatar hijau + badge <span className="rounded bg-emerald-600 px-1.5 py-0.5 font-semibold text-white">Disalurkan</span> berarti unit sudah ditempatkan; lokasi dan penerima terkunci.
                    </p>
                </section>

                {peringatan && (
                    <div className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                        <p>{peringatan}</p>
                        <button type="button" onClick={() => setPeringatan(null)} className="mt-2 text-xs font-bold uppercase">
                            Mengerti
                        </button>
                    </div>
                )}

                <section className="rounded-2xl border border-slate-200 bg-white">
                    {baris.length === 0 ? (
                        <EmptyState title="Belum ada data barang" description="Tambahkan barang lewat menu Inventaris terlebih dahulu." />
                    ) : (
                        <>
                        <ul className="divide-y divide-slate-100 md:hidden">
                            {baris.map((b, index) => {
                                const nilai = nilaiBaris(b);
                                return (
                                    <li
                                        key={b.id}
                                        className={`space-y-3 border-l-4 p-4 ${
                                            b.sudah_disalurkan
                                                ? 'border-l-emerald-600 bg-emerald-100'
                                                : index % 2 === 0
                                                  ? 'border-l-transparent bg-white'
                                                  : 'border-l-transparent bg-slate-50'
                                        }`}
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            {modePilih && (
                                                <input
                                                    type="checkbox"
                                                    checked={pending.includes(b.id)}
                                                    disabled={b.sudah_disalurkan}
                                                    onChange={() => togglePilih(b.id)}
                                                    aria-label={`Pilih baris ${index + 1}`}
                                                    className="mt-1 shrink-0 rounded border-slate-300"
                                                />
                                            )}
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-bold text-slate-800">{b.nama_barang ?? '-'}</p>
                                                <p className="text-xs text-slate-500">{b.merk_tipe ?? '-'} · {b.kode_barang}</p>
                                                {b.sudah_disalurkan && (
                                                    <span className="mt-1 inline-block rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-semibold text-white">
                                                        Sudah Disalurkan
                                                    </span>
                                                )}
                                            </div>
                                            <span className="shrink-0 rounded-full border border-slate-200 px-2 py-0.5 font-mono text-xs text-slate-600">
                                                {b.nomor_register}
                                                <span className={`ml-1 inline-block rounded px-1.5 py-0.5 font-sans font-semibold ${warnaKondisi[b.kondisi]}`} title="Kondisi fisik unit">{b.kondisi}</span>
                                                {paketBaris(b) !== null && <span className="ml-1 text-emerald-700">dalam {paketBaris(b)}</span>}
                                            </span>
                                        </div>

                                        <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                            <dt className="text-slate-500">Tgl / Bln / Thn</dt>
                                            <dd className="text-right text-slate-700">
                                                {b.hari_perolehan ?? '-'} / {b.bulan_perolehan ?? '-'} / {b.tahun_perolehan}
                                            </dd>
                                            <dt className="text-slate-500">Pengadaan</dt>
                                            <dd className="text-right text-slate-700">{b.volume_pengadaan} {b.satuan ?? 'Unit'}</dd>
                                            <dt className="text-slate-500">Harga satuan</dt>
                                            <dd className="text-right text-slate-700">{nominal(b.harga_satuan)}</dd>
                                            <dt className="text-slate-500">Vol Penyaluran</dt>
                                            <dd className="text-right text-slate-700">
                                                {b.volume}
                                            </dd>
                                        </dl>

                                        <div className="grid grid-cols-1 gap-2">
                                            <FieldLabel label="Lokasi" htmlFor={`ruang-mobile-${b.id}`} required>
                                                <select
                                                    id={`ruang-mobile-${b.id}`}
                                                    value={nilai.ruang_id}
                                                    disabled={b.sudah_disalurkan || !canMutasi}
                                                    onChange={(e) => setBaris(b, { ruang_id: e.target.value })}
                                                    aria-label={`Ruang baris ${index + 1}`}
                                                    className="mt-1 min-h-10 w-full rounded-lg border border-slate-300 px-2 py-1 text-xs"
                                                >
                                                    <option value="">-- Pilih Lokasi --</option>
                                                    {ruangList.filter((r) => ruangCocok.has(r.id) || r.id === nilai.ruang_id).map((r) => (
                                                        <option key={r.id} value={r.id}>{r.nama_ruang}</option>
                                                    ))}
                                                </select>
                                            </FieldLabel>
                                            <FieldLabel label="Nama Penerima" htmlFor={`penerima-mobile-${b.id}`} required>
                                                <select
                                                    id={`penerima-mobile-${b.id}`}
                                                    value={nilai.pegawai_id}
                                                    disabled={b.sudah_disalurkan || !canMutasi}
                                                    onChange={(e) => setBaris(b, { pegawai_id: e.target.value })}
                                                    aria-label={`Penerima baris ${index + 1}`}
                                                    className="mt-1 min-h-10 w-full rounded-lg border border-slate-300 px-2 py-1 text-xs uppercase"
                                                >
                                                    <option value="">-- Pilih Penerima --</option>
                                                    {pegawaiList.filter((p) => pegawaiCocok.has(p.id) || p.id === nilai.pegawai_id).map((p) => (
                                                        <option key={p.id} value={p.id}>{(p.nama_lengkap ?? '').toUpperCase()}</option>
                                                    ))}
                                                </select>
                                            </FieldLabel>
                                            <div className="grid grid-cols-2 gap-2">
                                                <label className="block text-xs font-semibold text-slate-600">
                                                    Vol Penyaluran
                                                    <input
                                                        type="number"
                                                        readOnly
                                                        value={b.volume}
                                                        aria-label={`Jumlah disalurkan baris ${index + 1}`}
                                                        placeholder="1"
                                                        className="mt-1 min-h-10 w-full rounded-lg border border-slate-300 bg-slate-50 px-2 py-1 text-center text-xs"
                                                    />
                                                </label>
                                                <label className="block text-xs font-semibold text-slate-600">
                                                    Keterangan
                                                    <input
                                                        value={nilai.keterangan}
                                                        disabled={b.sudah_disalurkan || !canMutasi}
                                                        onChange={(e) => setBaris(b, { keterangan: e.target.value })}
                                                        aria-label={`Keterangan baris ${index + 1}`}
                                                        placeholder="Keterangan"
                                                        className="mt-1 min-h-10 w-full rounded-lg border border-slate-300 px-2 py-1 text-xs"
                                                    />
                                                </label>
                                            </div>
                                        </div>

                                        {(canCetak || canMutasi) && (
                                        <div className="flex flex-wrap items-center gap-1">
                                            {canCetak && (
                                                <>
                                            <button type="button" onClick={() => bukaAksi('bast', b)} aria-label={`BAST baris ${index + 1}`} className={`inline-flex min-h-9 items-center gap-1 rounded-lg border px-2 text-xs font-bold ${b.sudah_disalurkan ? 'border-blue-700 bg-blue-600 text-white hover:bg-blue-700' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100'}`}>
                                                <FileText className="h-4 w-4" /> BAST
                                            </button>
                                            <button type="button" onClick={() => bukaAksi('fakta', b)} aria-label={`Fakta Integritas baris ${index + 1}`} className="inline-flex min-h-9 items-center gap-1 rounded-lg border border-slate-200 px-2 text-xs font-bold text-slate-700">
                                                <Download className="h-4 w-4" /> Fakta
                                            </button>
                                                </>
                                            )}
                                            {canMutasi && (
                                                <>
                                            <button type="button" onClick={() => bukaAksi('edit', b)} aria-label={`Edit penerima baris ${index + 1}`} className="inline-flex min-h-9 items-center gap-1 rounded-lg border border-slate-200 px-2 text-xs font-bold text-slate-700">
                                                <Pencil className="h-4 w-4" /> Edit
                                            </button>
                                            <button type="button" onClick={() => mintaReset(b)} aria-label={`Restart penyaluran baris ${index + 1}`} className="inline-flex min-h-9 items-center gap-1 rounded-lg border border-rose-200 px-2 text-xs font-bold text-rose-600">
                                                <RotateCcw className="h-4 w-4" /> Restart
                                            </button>
                                                </>
                                            )}
                                        </div>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>

                        <div className="hidden md:block max-h-[70vh] overflow-auto">
                        <table className="w-full min-w-[1280px] border border-slate-200 text-left text-xs">
                            <thead className="sticky top-0 z-10 bg-slate-50 text-center align-middle text-xs uppercase text-slate-600">
                                <tr>
                                    <th className="border border-slate-200 px-2 py-2" rowSpan={2}>NO</th>
                                    <th className="border border-slate-200 px-2 py-2" rowSpan={2}>NAMA BARANG</th>
                                    <th className="border border-slate-200 px-2 py-2" rowSpan={2}>MERK/TIPE</th>
                                    <th className="border border-slate-200 px-2 py-2" rowSpan={2}>KODE BARANG</th>
                                    <th className="border border-slate-200 bg-emerald-800 px-2 py-2 text-white" colSpan={6}>PENGADAAN</th>
                                    <th className="border border-slate-200 bg-emerald-800 px-2 py-2 text-white" colSpan={3}>PENYALURAN</th>
                                    {modePilih && (
                                        <th className="border border-slate-200 px-2 py-2" rowSpan={2}>
                                            <input
                                                type="checkbox"
                                                checked={bisaDipilih.length > 0 && pending.length === bisaDipilih.length}
                                                onChange={() => setPending(pending.length === bisaDipilih.length ? [] : bisaDipilih.map((b) => b.id))}
                                                aria-label="Pilih semua baris"
                                            />
                                        </th>
                                    )}
                                    <th className="border border-slate-200 px-2 py-2" rowSpan={2}>NO.REG</th>
                                    <th className="border border-slate-200 px-2 py-2" rowSpan={2}>KET</th>
                                    <th className="border border-slate-200 px-2 py-2" rowSpan={2}>AKSI</th>
                                </tr>
                                <tr>
                                    <th className="border border-slate-200 px-2 py-1">TGL</th>
                                    <th className="border border-slate-200 px-2 py-1">BLN</th>
                                    <th className="border border-slate-200 px-2 py-1">THN</th>
                                    <th className="border border-slate-200 px-2 py-1">VOL</th>
                                    <th className="border border-slate-200 px-2 py-1">SAT</th>
                                    <th className="border border-slate-200 px-2 py-1">HARGA SATUAN</th>
                                    <th className="border border-slate-200 px-2 py-1">RUANG</th>
                                    <th className="border border-slate-200 px-2 py-1">NAMA PENERIMA</th>
                                    <th className="border border-slate-200 px-2 py-1">VOL</th>
                                </tr>
                            </thead>
                            <tbody>
                                {baris.map((b, index) => {
                                    const nilai = nilaiBaris(b);

                                    return (
                                        <Fragment key={b.id}>
                                            {b.pemisah_tahun && (
                                                <tr aria-hidden="true" className="h-1 bg-emerald-600">
                                                    <td colSpan={modePilih ? 17 : 16} className="p-0" />
                                                </tr>
                                            )}
                                            {/* Acuan menebalkan garis bawah baris sebelumnya saat
                                                barang berganti: `border-bottom-barang` hijau
                                                (`buku_salur.php:689,1319-1340`). */}
                                            {b.pembatas_barang && (
                                                <tr aria-hidden="true" className="h-1 bg-emerald-600">
                                                    <td colSpan={modePilih ? 17 : 16} className="p-0" />
                                                </tr>
                                            )}
                                            <tr
                                                className={`text-slate-700 ${
                                                    b.sudah_disalurkan
                                                        ? 'bg-emerald-100'
                                                        : index % 2 === 0
                                                          ? 'bg-white'
                                                          : 'bg-slate-50'
                                                }`}
                                            >
                                                <td className={`border border-slate-100 px-2 py-2 text-center ${b.sudah_disalurkan ? 'border-l-4 border-l-emerald-600 bg-emerald-200/60 font-bold text-emerald-900' : ''}`}>{index + 1}</td>
                                                <td className="border border-slate-100 px-2 py-2">
                                                    {b.nama_barang ?? '-'}
                                                    {b.sudah_disalurkan && (
                                                        <span className="ml-1.5 inline-block rounded-full bg-emerald-100 px-1.5 py-0.5 text-xs font-semibold text-emerald-800">
                                                            Sudah Disalurkan
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="border border-slate-100 px-2 py-2">{b.merk_tipe ?? '-'}</td>
                                                <td className="border border-slate-100 px-2 py-2 font-mono">{b.kode_barang}</td>
                                                <td className="border border-slate-100 px-2 py-2 text-center">{b.hari_perolehan ?? '-'}</td>
                                                <td className="border border-slate-100 px-2 py-2 text-center">{b.bulan_perolehan ?? '-'}</td>
                                                <td className="border border-slate-100 px-2 py-2 text-center">{b.tahun_perolehan}</td>
                                                <td className="border border-slate-100 px-2 py-2 text-center">{b.volume_pengadaan}</td>
                                                <td className="border border-slate-100 px-2 py-2">{b.satuan ?? '-'}</td>
                                                <td className="border border-slate-100 px-2 py-2 whitespace-nowrap text-right">{nominal(b.harga_satuan)}</td>
                                                <td className="border border-slate-100 px-2 py-2">
                                                    <select
                                                        id={`ruang-tabel-${b.id}`}
                                                        value={nilai.ruang_id}
                                                        disabled={b.sudah_disalurkan || !canMutasi}
                                                        onChange={(e) => setBaris(b, { ruang_id: e.target.value })}
                                                        aria-label={`Ruang baris ${index + 1}`}
                                                        className="min-h-9 w-36 rounded-lg border border-slate-300 px-2 py-1 text-xs"
                                                    >
                                                        <option value="">-- Pilih Lokasi --</option>
                                                        {ruangList.filter((r) => ruangCocok.has(r.id) || r.id === nilai.ruang_id).map((r) => (
                                                            <option key={r.id} value={r.id}>{r.nama_ruang}</option>
                                                        ))}
                                                    </select>
                                                </td>
                                                <td className="border border-slate-100 px-2 py-2">
                                                    <select
                                                        id={`penerima-tabel-${b.id}`}
                                                        value={nilai.pegawai_id}
                                                        disabled={b.sudah_disalurkan || !canMutasi}
                                                        onChange={(e) => setBaris(b, { pegawai_id: e.target.value })}
                                                        aria-label={`Penerima baris ${index + 1}`}
                                                        className="min-h-9 w-40 rounded-lg border border-slate-300 px-2 py-1 text-xs uppercase"
                                                    >
                                                        <option value="">-- Pilih Penerima --</option>
                                                        {pegawaiList.filter((p) => pegawaiCocok.has(p.id) || p.id === nilai.pegawai_id).map((p) => (
                                                            <option key={p.id} value={p.id}>{(p.nama_lengkap ?? '').toUpperCase()}</option>
                                                        ))}
                                                    </select>
                                                </td>
                                                <td className="border border-slate-100 px-2 py-2 text-center">
                                                    <input
                                                        type="number"
                                                        readOnly
                                                        value={b.volume}
                                                        aria-label={`Jumlah disalurkan baris ${index + 1}`}
                                                        placeholder="1"
                                                        className="w-14 rounded-lg border border-slate-300 bg-slate-50 px-2 py-1 text-center text-xs"
                                                    />
                                                </td>
                                                {modePilih && (
                                                    <td className="border border-slate-100 px-2 py-2 text-center">
                                                        <input
                                                            type="checkbox"
                                                            checked={pending.includes(b.id)}
                                                            disabled={b.sudah_disalurkan}
                                                            onChange={() => togglePilih(b.id)}
                                                            aria-label={`Pilih baris ${index + 1}`}
                                                            className="rounded border-slate-300"
                                                        />
                                                    </td>
                                                )}
                                                <td className="whitespace-nowrap border border-slate-100 px-2 py-2 font-mono">
                                                    {b.nomor_register}
                                                    <span className={`ml-1 inline-block rounded px-1.5 py-0.5 font-sans font-semibold ${warnaKondisi[b.kondisi]}`} title="Kondisi fisik unit">{b.kondisi}</span>
                                                    {paketBaris(b) !== null && <span className="ml-1 text-emerald-700">({paketBaris(b)})</span>}
                                                    {b.sudah_disalurkan && (
                                                        <span
                                                            className="ml-1 inline-block rounded bg-emerald-600 px-1.5 py-0.5 font-sans font-semibold text-white"
                                                            title="Unit sudah ditempatkan; lokasi dan penerima terkunci"
                                                        >
                                                            Disalurkan
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="border border-slate-100 px-2 py-2">
                                                    <input
                                                        value={nilai.keterangan}
                                                        disabled={b.sudah_disalurkan || !canMutasi}
                                                        onChange={(e) => setBaris(b, { keterangan: e.target.value })}
                                                        aria-label={`Keterangan baris ${index + 1}`}
                                                        placeholder="Keterangan"
                                                        className="min-h-9 w-32 rounded-lg border border-slate-300 px-2 py-1 text-xs"
                                                    />
                                                </td>
                                                <td className="border border-slate-100 px-2 py-2">
                                                    <div className="relative">
                                                        <button
                                                            type="button"
                                                            onClick={() => setMenuAksi(menuAksi === b.id ? null : b.id)}
                                                            aria-label={`Aksi baris ${index + 1}`}
                                                            aria-expanded={menuAksi === b.id}
                                                            className="inline-flex min-h-9 items-center gap-1 rounded-lg border border-slate-300 px-2 text-xs font-bold text-slate-700"
                                                        >
                                                            <Plus className="h-3.5 w-3.5" /> AKSI
                                                        </button>
                                                        {menuAksi === b.id && (
                                                            <div className="absolute right-0 z-20 mt-1 w-32 rounded-lg border border-slate-200 bg-white p-1 shadow-lg">
                                                                {canCetak && (
                                                                    <>
                                                                        <button type="button" onClick={() => { setMenuAksi(null); bukaAksi('bast', b); }} className={`flex min-h-9 w-full items-center gap-1.5 rounded px-2 text-left text-xs font-semibold ${b.sudah_disalurkan ? 'bg-blue-600 text-white hover:bg-blue-700' : 'bg-white text-slate-700 hover:bg-slate-100'}`}>
                                                                            <FileText className="h-3.5 w-3.5" /> BAST
                                                                        </button>
                                                                        <button type="button" onClick={() => { setMenuAksi(null); bukaAksi('fakta', b); }} className="flex min-h-9 w-full items-center gap-1.5 rounded px-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                                                            <Download className="h-3.5 w-3.5" /> FAKTA
                                                                        </button>
                                                                    </>
                                                                )}
                                                                {canMutasi && (
                                                                    <>
                                                                        <button type="button" onClick={() => { setMenuAksi(null); bukaAksi('edit', b); }} className="flex min-h-9 w-full items-center gap-1.5 rounded px-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-100">
                                                                            <Pencil className="h-3.5 w-3.5" /> Edit
                                                                        </button>
                                                                        <button type="button" onClick={() => { setMenuAksi(null); mintaReset(b); }} className="flex min-h-9 w-full items-center gap-1.5 rounded px-2 text-left text-xs font-semibold text-rose-600 hover:bg-rose-50">
                                                                            <RotateCcw className="h-3.5 w-3.5" /> Restart
                                                                        </button>
                                                                    </>
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        </Fragment>
                                    );
                                })}
                            </tbody>
                        </table>
                        </div>
                        </>
                    )}
                </section>

                <section className="flex flex-wrap items-end gap-3 rounded-2xl border border-slate-200 bg-white p-4">
                    <div className="w-full">
                        <WajibNote />
                    </div>
                    {/* Urutan acuan: `REKAP PENYALURAN PDF` lalu `SIMPAN DATA`
                        (`buku_salur.php:1133-1140`, wadah flex-row). */}
                    <button
                        type="button"
                        onClick={() => setModalRekap(true)}
                        className="inline-flex min-h-11 items-center gap-2 rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-700"
                    >
                        <Download className="h-4 w-4" /> REKAP PENYALURAN PDF
                    </button>
                    <button
                        type="button"
                        id="btnSave"
                        onClick={simpan}
                        disabled={proses || !adaPerubahan || !canMutasi}
                        title={canMutasi ? undefined : 'Butuh izin mutasi inventaris'}
                        className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white disabled:opacity-50"
                    >
                        <Save className="h-4 w-4" /> SIMPAN DATA
                    </button>
                </section>
            </div>

            <Modal isOpen={modalRekap} onClose={() => setModalRekap(false)} title="Filter Cetak PDF" maxWidth="md">
                <div className="space-y-3 p-5">
                    <label htmlFor="jenisFilterCetak" className="block text-xs font-semibold uppercase text-slate-500">
                        Pilih Kriteria Cetak
                        <select
                            id="jenisFilterCetak"
                            value={rekap.filter}
                            onChange={(e) => {
                                const jenis = e.target.value;
                                setRekap({ filter: jenis, tahun: '', asal: [] });
                            }}
                            className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="semua">Tampilkan Semua Data</option>
                            <option value="tahun_sumber">Berdasarkan Tahun &amp; Sumber Perolehan</option>
                            <option value="ruang">Berdasarkan Ruang / Lokasi</option>
                        </select>
                    </label>

                    {rekap.filter === 'tahun_sumber' && (
                        <div className="space-y-2">
                            <label htmlFor="valFilterTahun" className="block text-xs font-semibold uppercase text-slate-500">
                                Pilih Tahun
                                <select
                                    id="valFilterTahun"
                                    value={rekap.tahun}
                                    onChange={(e) => setRekap((r) => ({ ...r, tahun: e.target.value, asal: [] }))}
                                    className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                >
                                    <option value="">-- Pilih Tahun --</option>
                                    {tahunList.map((t) => (
                                        <option key={t} value={t}>{t}</option>
                                    ))}
                                </select>
                            </label>

                            {rekap.tahun !== '' && (
                                <fieldset className="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <legend className="text-xs font-semibold uppercase text-slate-500">Pilih Sumber Perolehan</legend>
                                    <label className="mt-2 flex items-center gap-2 border-b border-slate-200 pb-2 text-sm font-bold text-slate-700">
                                        <input
                                            type="checkbox"
                                            checked={asalList.length > 0 && rekap.asal.length === asalList.length}
                                            onChange={(e) => setRekap((r) => ({ ...r, asal: e.target.checked ? [...asalList] : [] }))}
                                        />
                                        Pilih Semua
                                    </label>
                                    {asalList.map((asal) => (
                                        <label key={asal} className="mt-1 flex items-center gap-2 text-sm text-slate-600">
                                            <input
                                                type="checkbox"
                                                checked={rekap.asal.includes(asal)}
                                                onChange={(e) => setRekap((r) => ({
                                                    ...r,
                                                    asal: e.target.checked ? [...r.asal, asal] : r.asal.filter((a) => a !== asal),
                                                }))}
                                            />
                                            {asal}
                                        </label>
                                    ))}
                                </fieldset>
                            )}
                        </div>
                    )}

                    <div className="flex justify-end gap-2">
                        <button type="button" onClick={() => setModalRekap(false)} className="min-h-10 rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold">
                            Batal
                        </button>
                        <button type="button" onClick={bukaRekap} className="min-h-10 rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white">
                            Generate PDF
                        </button>
                    </div>
                </div>
            </Modal>

            <Modal isOpen={modal !== null} onClose={() => setModal(null)} title={modal?.jenis === 'edit' ? 'Edit Nama Penerima' : modal?.jenis === 'fakta' ? 'Generate FAKTA INTEGRITAS' : 'Generate BAST'} maxWidth="lg">
                {modal?.jenis === 'bast' && (
                    <div className="grid grid-cols-1 gap-4 p-5 md:grid-cols-2">
                        <section className="md:border-r md:border-slate-200 md:pr-4">
                            <h2 className="text-sm font-bold text-slate-700">History BAST</h2>
                            <div className="mt-2 max-h-80 space-y-2 overflow-y-auto">
                                {riwayatMemuat && <p className="text-xs text-slate-500">Loading...</p>}
                                {!riwayatMemuat && riwayat.length === 0 && <p className="text-xs text-slate-500">Belum ada history</p>}
                                {riwayat.map((dokumen) => (
                                    <div key={dokumen.id} className="rounded-xl border border-slate-200 p-2 text-xs">
                                        <p className="font-bold text-emerald-700">{dokumen.nomor ?? '-'}</p>
                                        <p>Tanggal: {formatTanggalTabel(dokumen.tanggal)}</p>
                                        <p>Nama Penerima: {dokumen.nama_penerima ?? '-'}</p>
                                        <p className="text-slate-500">Dibuat: {formatTanggalWaktu(dokumen.dibuat)}</p>
                                        <div className="mt-2 text-right">
                                            <button type="button" onClick={() => unduhRiwayat(dokumen)} className="inline-flex min-h-9 items-center gap-1 rounded-lg border border-slate-300 px-2 font-semibold text-slate-700">
                                                <Download className="h-3.5 w-3.5" /> Download
                                            </button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </section>

                        <section className="space-y-3">
                            <FieldLabel label="Nomor Surat" htmlFor="bast-nomor">
                                <input
                                    id="bast-nomor"
                                    readOnly
                                    value={nomorBastBerikutnya ?? '.......'}
                                    placeholder="Otomatis"
                                    className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-sm text-slate-500"
                                />
                            </FieldLabel>
                            <FieldLabel label="Tanggal" htmlFor="bast-tanggal">
                                <input
                                    id="bast-tanggal"
                                    type="date"
                                    value={tanggalDokumen}
                                    onChange={(e) => setTanggalDokumen(e.target.value)}
                                    className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                                />
                            </FieldLabel>
                            <p className="text-sm text-slate-700">Tahun Perolehan: <strong>{barisAktif(modal.id)?.tahun_perolehan}</strong></p>
                        </section>

                        <div className="md:col-span-2">
                            {galatModal && (
                                <p className="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700">
                                    {galatModal}
                                </p>
                            )}
                            <div className="flex justify-end gap-2">
                                <button type="button" onClick={() => setModal(null)} className="min-h-10 rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold">
                                    Tutup
                                </button>
                                <button type="button" disabled={prosesModal || !barisAktif(modal.id)?.sudah_disalurkan || !nomorBastBerikutnya} onClick={() => cetakBast(modal.id)} className="min-h-11 rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">
                                    {prosesModal ? 'Membuat...' : 'Generate PDF'}
                                </button>
                            </div>
                        </div>
                    </div>
                )}

                {modal?.jenis === 'fakta' && (
                    <div className="grid grid-cols-1 gap-4 p-5 md:grid-cols-2">
                        <section className="md:border-r md:border-slate-200 md:pr-4">
                            <h2 className="text-sm font-bold text-slate-700">History FAKTA</h2>
                            <div className="mt-2 max-h-80 space-y-2 overflow-y-auto">
                                {riwayatMemuat && <p className="text-xs text-slate-500">Loading...</p>}
                                {!riwayatMemuat && riwayat.length === 0 && <p className="text-xs text-slate-500">Belum ada history</p>}
                                {riwayat.map((dokumen) => (
                                    <div key={dokumen.id} className="rounded-xl border border-slate-200 p-2 text-xs">
                                        <p className="font-bold text-amber-700">{dokumen.nomor ?? '-'}</p>
                                        <p>Tanggal: {formatTanggalTabel(dokumen.tanggal)}</p>
                                        <p>Nama Penerima: {dokumen.nama_penerima ?? '-'}</p>
                                        <p className="text-slate-500">Dibuat: {formatTanggalWaktu(dokumen.dibuat)}</p>
                                        <div className="mt-2 text-right">
                                            <button type="button" onClick={() => unduhRiwayat(dokumen)} className="inline-flex min-h-9 items-center gap-1 rounded-lg border border-slate-300 px-2 font-semibold text-slate-700">
                                                <Download className="h-3.5 w-3.5" /> Download
                                            </button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </section>

                        <section className="space-y-3">
                            <FieldLabel label="Nomor Surat" htmlFor="fakta-nomor">
                                <input
                                    id="fakta-nomor"
                                    readOnly
                                    value={nomorFaktaBerikutnya ?? '.......'}
                                    placeholder="Otomatis"
                                    className="mt-1 w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-sm text-slate-500"
                                />
                            </FieldLabel>
                            <p className="text-sm text-slate-700">Tahun Perolehan: <strong>{barisAktif(modal.id)?.tahun_perolehan}</strong></p>
                        </section>

                        <div className="md:col-span-2">
                            {galatModal && (
                                <p className="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700">
                                    {galatModal}
                                </p>
                            )}
                            <div className="flex justify-end gap-2">
                                <button type="button" onClick={() => setModal(null)} className="min-h-10 rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold">
                                    Tutup
                                </button>
                                <button type="button" disabled={prosesModal || !barisAktif(modal.id)?.sudah_disalurkan || !nomorFaktaBerikutnya} onClick={() => cetakFakta(modal.id)} className="min-h-11 rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">
                                    {prosesModal ? 'Membuat...' : 'Generate PDF'}
                                </button>
                            </div>
                        </div>
                    </div>
                )}

                {modal?.jenis === 'edit' && (
                    <div className="space-y-3 p-5">
                        <FieldLabel label="Cari penerima" htmlFor="edit-cari-pegawai">
                            <SearchInput id="edit-cari-pegawai" value={cariPegawai} onChange={setCariPegawai} placeholder="Cari nama pegawai" debounceMs={0} />
                        </FieldLabel>
                        <FieldLabel label="Nama Penerima" htmlFor="edit-penerima-pegawai" required>
                            <select
                                id="edit-penerima-pegawai"
                                value={editPenerima.pegawai_id}
                                onChange={(e) => setEditPenerima((lama) => ({ ...lama, pegawai_id: e.target.value }))}
                                className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="">-- Pilih Penerima --</option>
                                {pegawaiList.filter((p) => pegawaiCocok.has(p.id) || p.id === editPenerima.pegawai_id).map((p) => (
                                    <option key={p.id} value={p.id}>{p.nama_lengkap}</option>
                                ))}
                            </select>
                        </FieldLabel>
                        <FieldLabel label="Cari ruang" htmlFor="edit-cari-ruang">
                            <SearchInput id="edit-cari-ruang" value={cariRuang} onChange={setCariRuang} placeholder="Cari nama ruang" debounceMs={0} />
                        </FieldLabel>
                        <FieldLabel label="Ruangan" htmlFor="edit-penerima-ruang">
                            <select
                                id="edit-penerima-ruang"
                                value={editPenerima.ruang_id}
                                onChange={(e) => setEditPenerima((lama) => ({ ...lama, ruang_id: e.target.value }))}
                                className="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="">-- Pilih Ruangan --</option>
                                {ruangList.filter((r) => ruangCocok.has(r.id) || r.id === editPenerima.ruang_id).map((r) => (
                                    <option key={r.id} value={r.id}>{r.nama_ruang}</option>
                                ))}
                            </select>
                        </FieldLabel>
                        <WajibNote />
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => setModal(null)} className="min-h-10 rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold">
                                Batal
                            </button>
                            <button type="button" onClick={simpanPenerima} disabled={prosesModal} className="min-h-10 rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-60">
                                {prosesModal ? 'Menyimpan...' : 'Simpan Perubahan'}
                            </button>
                        </div>
                    </div>
                )}
            </Modal>

            <ConfirmDialog
                isOpen={modalReset !== null}
                title="Restart Penyaluran?"
                message={`Penyaluran ${modalReset?.nama_barang ?? ''} (Reg ${modalReset?.nomor_register ?? ''}) akan dikosongkan dan dicatat sebagai koreksi.`}
                confirmText="Ya, Restart"
                onConfirm={konfirmasiReset}
                onClose={() => { if (!prosesModal) { setModalReset(null); } }}
            />
        </AppLayout>
    );
}
