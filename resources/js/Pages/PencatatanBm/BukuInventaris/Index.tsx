import { Head, router } from '@inertiajs/react';
import React, { useState } from 'react';
import { Calendar, CalendarRange, FileDown, Layers, Printer, UserCheck } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { tanggalHariIni } from '@/Utils/format';

interface KepalaSekolah {
    nama: string;
    nip: string | null;
}

interface SekolahRingkas {
    id: string;
    nama_sekolah: string;
}

interface Props {
    tahunList: number[];
    kepalaSekolah: KepalaSekolah | null;
    labelKepalaSekolah: string;
    sekolahList: SekolahRingkas[];
    selectedSekolahId: string | null;
    canCetak: boolean;
}

export default function Index({
    tahunList,
    kepalaSekolah,
    labelKepalaSekolah,
    sekolahList,
    selectedSekolahId,
    canCetak,
}: Props) {
    const [tanggal, setTanggal] = useState<string>(() => tanggalHariIni());
    const [tahun, setTahun] = useState<string>('');
    const [semester, setSemester] = useState<string>('');

    const isAdminPicker = sekolahList.length > 0;
    const siapCetak = Boolean(tanggal) && (!isAdminPicker || Boolean(selectedSekolahId));

    const handlePilihSekolah = (sekolahId: string) => {
        setTahun('');
        router.get(
            '/pencatatan-bm/buku-inventaris',
            sekolahId ? { sekolah_id: sekolahId } : {},
            { preserveState: true, replace: true },
        );
    };

    const buildPdfUrl = (): string => {
        const params = new URLSearchParams();
        if (tanggal) {
            params.set('tanggal', tanggal);
        }
        if (tahun) {
            params.set('tahun', tahun);
        }
        if (semester) {
            params.set('semester', semester);
        }
        if (isAdminPicker && selectedSekolahId) {
            params.set('sekolah_id', selectedSekolahId);
        }

        return `/pencatatan-bm/dokumen/buku-inventaris?${params.toString()}`;
    };

    return (
        <AppLayout title="Buku Inventaris">
            <Head title="Buku Inventaris — Pencatatan BM" />

            <div className="mx-auto max-w-xl py-2">
                <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                    <div className="flex items-center gap-4 bg-gradient-to-r from-[#0b2e5e] via-[#094a6e] to-[#0b7a8c] px-6 py-5 text-white">
                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl border border-white/20 bg-white/15">
                            <Printer className="h-6 w-6" />
                        </div>
                        <div className="h-10 w-px bg-white/40" aria-hidden="true" />
                        <div>
                            <h1 className="text-lg font-extrabold tracking-tight">Buku Inventaris</h1>
                            <p className="text-xs font-medium text-sky-100">Cetak laporan aset sekolah</p>
                        </div>
                    </div>

                    <div className="space-y-4 p-6">
                        {isAdminPicker && (
                            <div className="space-y-1.5">
                                <label
                                    htmlFor="buku-sekolah"
                                    className="block text-xs font-bold uppercase tracking-wide text-slate-600"
                                >
                                    Sekolah
                                </label>
                                <select
                                    id="buku-sekolah"
                                    value={selectedSekolahId ?? ''}
                                    onChange={(e) => handlePilihSekolah(e.target.value)}
                                    className="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                >
                                    <option value="">-- Pilih Sekolah --</option>
                                    {sekolahList.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.nama_sekolah}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        )}

                        <div className="flex items-end gap-3">
                            <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-700">
                                <Calendar className="h-5 w-5" />
                            </div>
                            <div className="min-w-0 flex-1 space-y-1">
                                <label
                                    htmlFor="buku-tanggal"
                                    className="block text-xs font-bold uppercase tracking-wide text-slate-600"
                                >
                                    Tanggal Laporan
                                </label>
                                <input
                                    id="buku-tanggal"
                                    type="date"
                                    required
                                    value={tanggal}
                                    onChange={(e) => setTanggal(e.target.value)}
                                    className="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                />
                            </div>
                        </div>

                        <div className="flex items-end gap-3">
                            <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-700">
                                <Layers className="h-5 w-5" />
                            </div>
                            <div className="min-w-0 flex-1 space-y-1">
                                <label
                                    htmlFor="buku-tahun"
                                    className="block text-xs font-bold uppercase tracking-wide text-slate-600"
                                >
                                    Tahun Perolehan
                                </label>
                                <select
                                    id="buku-tahun"
                                    value={tahun}
                                    onChange={(e) => setTahun(e.target.value)}
                                    className="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                >
                                    <option value="">-- Semua Tahun --</option>
                                    {tahunList.map((t) => (
                                        <option key={t} value={String(t)}>
                                            {t}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        <div className="flex items-end gap-3">
                            <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-700">
                                <CalendarRange className="h-5 w-5" />
                            </div>
                            <div className="min-w-0 flex-1 space-y-1">
                                <label
                                    htmlFor="buku-semester"
                                    className="block text-xs font-bold uppercase tracking-wide text-slate-600"
                                >
                                    Semester
                                </label>
                                <select
                                    id="buku-semester"
                                    value={semester}
                                    onChange={(e) => setSemester(e.target.value)}
                                    className="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                                >
                                    <option value="">-- Semua Semester (Jan - Des) --</option>
                                    <option value="1">Semester 1 (Januari - Juni)</option>
                                    <option value="2">Semester 2 (Juli - Desember)</option>
                                </select>
                            </div>
                        </div>

                        <div className="rounded-xl border border-slate-200 bg-slate-50 p-4">
                            <div className="mb-2 flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-slate-600">
                                <UserCheck className="h-4 w-4 text-blue-700" />
                                <span>Penanda Tangan</span>
                            </div>
                            <div className="space-y-0.5 pl-6">
                                <p className="text-xs font-semibold text-slate-500">{labelKepalaSekolah}</p>
                                <p className="text-sm font-bold text-slate-800">
                                    {kepalaSekolah?.nama || 'Nama Belum Diatur'}
                                </p>
                                <p className="text-xs font-medium text-slate-600">
                                    NIP. {kepalaSekolah?.nip || '-'}
                                </p>
                            </div>
                        </div>

                        {canCetak && (
                            siapCetak ? (
                                <a
                                    href={buildPdfUrl()}
                                    className="flex min-h-11 w-full items-center justify-center gap-3 rounded-xl bg-gradient-to-r from-[#0b2e5e] to-[#0b7a8c] px-5 py-3 text-sm font-extrabold tracking-wide text-white shadow-sm transition hover:brightness-105 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2"
                                >
                                    <FileDown className="h-5 w-5" />
                                    <span>GENERATE LAPORAN PDF</span>
                                </a>
                            ) : (
                                <button
                                    type="button"
                                    disabled
                                    className="flex min-h-11 w-full cursor-not-allowed items-center justify-center gap-3 rounded-xl bg-slate-200 px-5 py-3 text-sm font-extrabold tracking-wide text-slate-500"
                                >
                                    <FileDown className="h-5 w-5" />
                                    <span>PILIH SEKOLAH &amp; TANGGAL TERLEBIH DAHULU</span>
                                </button>
                            )
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
