import { Head, useForm, router, Link } from '@inertiajs/react';
import React, { useState, useRef } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import Pagination from '@/Components/Pagination';
import SearchInput from '@/Components/SearchInput';
import EmptyState from '@/Components/EmptyState';
import { Database, Search, Upload, ArrowLeft, Info, AlertCircle } from 'lucide-react';

interface KodeBarangItem {
    id: string;
    kode_barang: string;
    uraian: string;
    kodering_aset: string | null;
    jenis_aset: string | null;
    umur_ekonomis: number;
    satuan: string | null;
    harga_standar: number;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface Props {
    items: {
        data: KodeBarangItem[];
        links: PaginationLink[];
        total: number;
    };
    search: string;
}

export default function Index({ items, search }: Props) {
    const [searchVal, setSearchVal] = useState(search || '');
    const searchTimeout = useRef<ReturnType<typeof setTimeout> | null>(null);

    // Form Import Excel / CSV
    const {
        data: importData,
        setData: setImportData,
        post: postImport,
        processing: importProcessing,
        reset: resetImport,
        errors: importErrors,
    } = useForm({
        file: null as File | null,
    });

    // Live search dengan debounce 250ms
    const handleSearchChange = (val: string) => {
        setSearchVal(val);

        if (searchTimeout.current) {
            clearTimeout(searchTimeout.current);
        }

        searchTimeout.current = setTimeout(() => {
            router.get(
                '/admin/kode-barang',
                { search: val },
                { preserveState: true, replace: true }
            );
        }, 250);
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (searchTimeout.current) {
            clearTimeout(searchTimeout.current);
        }
        router.get('/admin/kode-barang', { search: searchVal }, { preserveState: true });
    };

    const handleImportSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!importData.file) return;

        postImport('/admin/kode-barang/import', {
            forceFormData: true,
            onSuccess: () => {
                resetImport();
            },
        });
    };

    return (
        <AppLayout title="Master Kode Barang">
            <Head title="Master Kode Barang | SINVENTARIS" />

            <div className="space-y-6">
                {/* Header disesuaikan dengan legacy kode_barang.php */}
                <div className="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 bg-white p-6 rounded-2xl shadow-sm border border-slate-200">
                    <div>
                        <div className="flex items-center gap-3">
                            <Database className="w-7 h-7 text-blue-600" />
                            <div>
                                <h1 className="text-2xl font-bold text-slate-800">
                                    Master Kode Barang
                                </h1>
                                <p className="text-xs text-slate-500 font-medium mt-0.5">
                                    Kelola dan import data referensi barang inventaris
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Link
                            href="/dashboard"
                            className="inline-flex items-center gap-2 px-3.5 py-2 border border-slate-300 text-slate-700 rounded-xl text-xs font-semibold hover:bg-slate-50 transition"
                        >
                            <ArrowLeft className="w-4 h-4" /> Dashboard
                        </Link>
                    </div>
                </div>

                {/* Grid layout 2 kolom persis legacy: col-lg-4 & col-lg-8 */}
                <div className="grid grid-cols-1 xl:grid-cols-12 gap-6">
                    {/* Kolom Kiri: Upload Form & Pencarian Cepat */}
                    <div className="xl:col-span-4 space-y-6">
                        {/* Card Upload File */}
                        <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                            <h2 className="text-sm font-bold text-slate-800 flex items-center gap-2 mb-4">
                                <Upload className="w-4 h-4 text-blue-600" />
                                Upload File Excel
                            </h2>

                            <form onSubmit={handleImportSubmit} className="space-y-4">
                                <div>
                                    <input
                                        type="file"
                                        accept=".xlsx,.xls"
                                        onChange={(e) => setImportData('file', e.target.files ? e.target.files[0] : null)}
                                        className="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 border border-slate-200 rounded-xl p-1.5 focus:outline-none"
                                        required
                                    />
                                    {importErrors.file && (
                                        <p className="text-red-500 text-xs mt-1">{importErrors.file}</p>
                                    )}
                                </div>

                                <button
                                    type="submit"
                                    disabled={importProcessing || !importData.file}
                                    className="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-blue-600 text-white rounded-xl text-xs font-bold hover:bg-blue-700 transition shadow-sm cursor-pointer disabled:opacity-50"
                                >
                                    <Upload className="w-4 h-4" />
                                    {importProcessing ? 'Memproses Berkas...' : 'Import Sekarang'}
                                </button>
                            </form>

                            {/* Panduan Import Box */}
                            <div className="mt-4 p-3.5 bg-blue-50 border border-blue-200 rounded-xl text-xs text-blue-900 space-y-2">
                                <div className="font-bold flex items-center gap-1.5 text-blue-900">
                                    <Info className="w-3.5 h-3.5 text-blue-600 shrink-0" />
                                    Panduan Import:
                                </div>
                                <ul className="list-disc pl-4 space-y-1 text-[11px] text-blue-800">
                                    <li>Gunakan file format <strong>.xlsx</strong> atau <strong>.xls</strong></li>
                                    <li>Baris pertama adalah <strong>Header</strong></li>
                                    <li>Kolom: Kode, Uraian, Kodering Aset, Jenis Aset, Umur Ekonomis</li>
                                    <li>Sistem menggunakan <strong>Upsert</strong> (Jika kode sama, data akan diupdate)</li>
                                </ul>
                            </div>
                        </div>

                        {/* Card Pencarian Cepat */}
                        <div className="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                            <h2 className="text-sm font-bold text-slate-800 flex items-center gap-2 mb-3">
                                <Search className="w-4 h-4 text-emerald-600" />
                                Pencarian Cepat
                            </h2>
                            <form onSubmit={handleSearchSubmit}>
                                <SearchInput
                                    value={searchVal}
                                    onChange={handleSearchChange}
                                    placeholder="Cari Kode atau Nama Barang..."
                                />
                            </form>
                            <p className="text-[11px] text-slate-400 mt-2">
                                Filter real-time berdasarkan kode, nama barang, kodering, atau jenis aset.
                            </p>
                        </div>
                    </div>

                    {/* Kolom Kanan: Daftar Referensi Kode */}
                    <div className="xl:col-span-8">
                        <div className="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
                            {/* Card Header */}
                            <div className="p-4 border-b border-slate-100 flex justify-between items-center bg-white">
                                <h3 className="font-bold text-sm text-slate-800">
                                    Daftar Referensi Kode
                                </h3>
                                <div className="flex items-center gap-2">
                                    <span className="text-xs text-slate-500">
                                        Total: <strong className="text-slate-800">{items.total}</strong>
                                    </span>
                                    <span className="px-2.5 py-1 bg-blue-50 text-blue-700 rounded-full text-[10px] font-bold tracking-wide uppercase">
                                        Real-time Table
                                    </span>
                                </div>
                            </div>

                            {/* Table */}
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[720px] text-left text-xs">
                                    <thead className="bg-slate-50 text-slate-600 uppercase font-bold tracking-wider border-b border-slate-200 text-[11px]">
                                        <tr>
                                            <th className="p-3.5">Kode Barang</th>
                                            <th className="p-3.5">Nama Barang (Uraian)</th>
                                            <th className="p-3.5">Kodering Aset</th>
                                            <th className="p-3.5">Jenis Aset</th>
                                            <th className="p-3.5 text-center">Umur</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {items.data.length === 0 ? (
                                            <tr>
                                                <td colSpan={5}>
                                                    {searchVal ? (
                                                        <EmptyState
                                                            icon={<AlertCircle className="w-10 h-10 text-rose-300" />}
                                                            title={`Data '${searchVal}' tidak ditemukan`}
                                                            description="Coba kata kunci lain atau periksa ejaan kode barang."
                                                        />
                                                    ) : (
                                                        <EmptyState title="Belum ada data tersedia" description="Tambahkan kode secara manual atau import berkas Excel/CSV." />
                                                    )}
                                                </td>
                                            </tr>
                                        ) : (
                                            items.data.map((item) => (
                                                <tr key={item.id} className="hover:bg-slate-50/80 transition">
                                                    <td className="p-3.5 font-mono font-bold text-blue-600">
                                                        {item.kode_barang}
                                                    </td>
                                                    <td className="p-3.5 text-slate-900 font-medium">
                                                        {item.uraian}
                                                    </td>
                                                    <td className="p-3.5">
                                                        {item.kodering_aset ? (
                                                            <span className="px-2 py-0.5 bg-slate-100 text-slate-700 border border-slate-200 rounded text-[11px] font-mono">
                                                                {item.kodering_aset}
                                                            </span>
                                                        ) : (
                                                            <span className="text-slate-400">-</span>
                                                        )}
                                                    </td>
                                                    <td className="p-3.5 text-slate-600">
                                                        {item.jenis_aset || '-'}
                                                    </td>
                                                    <td className="p-3.5 text-center font-mono text-slate-700">
                                                        {item.umur_ekonomis ?? 0}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>

                            {/* Pagination Controls */}
                            {items.links && (
                                <div className="p-3 border-t border-slate-100 bg-white">
                                    <Pagination links={items.links} total={items.total} />
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>

        </AppLayout>
    );
}
