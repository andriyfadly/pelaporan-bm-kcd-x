import { Link, usePage, router } from '@inertiajs/react';
import React, { useState, useEffect, useLayoutEffect, useRef, ReactNode } from 'react';
import ConfirmDialog from '@/Components/ConfirmDialog';
import {
    LayoutDashboard,
    Database,
    BarChart3,
    FileSpreadsheet,
    ClipboardList,
    LogOut,
    Menu,
    ChevronDown,
    Boxes,
    PackageCheck,
    User as UserIcon,
} from 'lucide-react';
import { X } from 'lucide-react';

interface Props {
    title?: string;
    children: ReactNode;
}

const SIDEBAR_STORAGE_KEY = 'sidebar:expanded';
const SIDEBAR_SCROLL_KEY = 'sidebar:scrollTop';

type SidebarSection =
    | 'master'
    | 'masterDataAset'
    | 'pencatatan'
    | 'laporan'
    | 'realisasiBm'
    | 'bhp'
    | 'bhpBos'
    | 'bhpBopd';

type SidebarExpandedState = Partial<Record<SidebarSection, boolean>>;

function readSidebarExpanded(): SidebarExpandedState {
    try {
        const raw = window.localStorage.getItem(SIDEBAR_STORAGE_KEY);
        if (!raw) return {};
        const parsed: unknown = JSON.parse(raw);
        return typeof parsed === 'object' && parsed !== null ? (parsed as SidebarExpandedState) : {};
    } catch {
        return {};
    }
}

function writeSidebarExpanded(section: SidebarSection, open: boolean): void {
    try {
        const current = readSidebarExpanded();
        window.localStorage.setItem(
            SIDEBAR_STORAGE_KEY,
            JSON.stringify({ ...current, [section]: open }),
        );
    } catch {
        // Abaikan jika localStorage tidak tersedia.
    }
}

function usePersistedSection(section: SidebarSection, isActive: boolean): [boolean, (open: boolean) => void] {
    const [open, setOpenState] = useState<boolean>(() => {
        const saved = readSidebarExpanded()[section];
        return saved !== undefined ? saved || isActive : isActive;
    });

    const setOpen = (next: boolean) => {
        setOpenState(next);
        writeSidebarExpanded(section, next);
    };

    useEffect(() => {
        if (isActive) {
            setOpenState(true);
            writeSidebarExpanded(section, true);
        }
    }, [isActive, section]);

    return [open, setOpen];
}

interface BhpMenuProps {
    currentPath: string;
    collapsed: boolean;
    openBhp: boolean;
    setOpenBhp: (open: boolean) => void;
    permissions: string[];
    periodeQuery: string;
}

/** Menu navigasi domain Distribusi BHP, dengan dua grup terpisah per sumber dana. */
function BhpHtmlMenu({ currentPath, collapsed, openBhp, setOpenBhp, permissions, periodeQuery }: BhpMenuProps) {
    const [openBhpBos, setOpenBhpBos] = usePersistedSection('bhpBos', currentPath.startsWith('/distribusi-bhp/bos/'));
    const [openBhpBopd, setOpenBhpBopd] = usePersistedSection('bhpBopd', currentPath.startsWith('/distribusi-bhp/bopd/'));
    const canMaster = permissions.includes('kelola-master-bhp');
    const canTerima = permissions.includes('kelola-penerimaan-bhp');
    const canPengajuan = permissions.includes('kelola-pengajuan-bhp');
    const canReview = permissions.includes('review-pengajuan-bhp');
    const canDivisi = permissions.includes('kelola-divisi-bhp');
    const canKelolaPenyedia = permissions.includes('kelola-penyedia-bhp');
    const canKelolaBarang = permissions.includes('kelola-barang-bhp');
    // Halaman daftar dokumen (BAST/BAP/buku/stok opname) hanya read-only dan
    // dijaga `lihat-distribusi-bhp` di routes/web.php. Memakai `cetak-dokumen-bhp`
    // di sidebar menyembunyikannya dari bendahara sekolah yang memang boleh
    // membukanya.
    const canLihat = permissions.includes('lihat-distribusi-bhp');

    const isBhpActive = currentPath.startsWith('/distribusi-bhp');

    const itemClass = (active: boolean) =>
        `block min-h-11 px-3 py-3 text-sm rounded-lg transition ${
            active
                ? 'text-[#2563eb] font-bold bg-blue-50/50'
                : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
        }`;

    const subNavClass = (active: boolean) =>
        `block min-h-11 px-3 py-3 text-sm rounded-lg transition ${
            active
                ? 'text-[#2563eb] font-bold bg-blue-50/50'
                : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
        }`;

    const section = (sumberDana: string, openSection: boolean, setOpenSection: (v: boolean) => void) => {
        const prefix = `/distribusi-bhp/${sumberDana}`;
        const isBos = sumberDana === 'bos';
        const label = `Distribusi BHP ${isBos ? 'BOS' : 'BOPD'}`;
        const isActive = currentPath.startsWith(prefix);
        const prefixSlash = prefix + '/';
        const laporanHref = (path: string): string => `${prefix}/laporan${path}${periodeQuery}`;

        return (
            <div
                key={sumberDana}
                data-sidebar-section={openSection ? 'expanded' : undefined}
                data-sidebar-active={isActive ? 'true' : undefined}
                className="pt-1"
            >
                <button
                    type="button"
                    onClick={() => setOpenSection(!openSection)}
                    aria-expanded={openSection}
                    aria-controls={`nav-bhp-${sumberDana}`}
                    className={`w-full flex items-center justify-between px-3 py-2 rounded-lg text-sm font-bold transition cursor-pointer ${
                        isActive ? 'text-[#2563eb] bg-blue-50/50' : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50'
                    }`}
                >
                    <span className="uppercase tracking-wider">{label}</span>
                    <ChevronDown className={`w-3.5 h-3.5 transition-transform duration-200 ${openSection ? 'rotate-180' : ''}`} />
                </button>

                {openSection && (
                    <div id={`nav-bhp-${sumberDana}`} className="pl-2 space-y-0.5 pt-0.5">
                    {/* Saldo Awal */}
                    {canTerima && (
                        <Link href={`${prefix}/saldo-awal`} className={itemClass(currentPath.startsWith(`${prefix}/saldo-awal`))}>
                            Saldo Awal
                        </Link>
                    )}
                    {/* Kode Rekening */}
                    {canMaster && (
                        <Link href={`${prefix}/master/kode-rekening`} className={itemClass(currentPath.startsWith(`${prefix}/master/kode-rekening`))}>
                            Kode Rekening
                        </Link>
                    )}
                    {/* Data Barang */}
                    {canKelolaBarang && (
                        <Link href={`${prefix}/master/barang`} className={itemClass(currentPath.startsWith(`${prefix}/master/barang`))}>
                            Data Barang
                        </Link>
                    )}
                    {/* Distribusi Barang group */}
                    <PageGroupTitle title="Distribusi Barang" />
                    {canTerima && (
                        <Link href={`${prefix}/penerimaan/lunas-bayar`} className={subNavClass(currentPath.startsWith(`${prefix}/penerimaan/lunas-bayar`))}>
                            Lunas Bayar
                        </Link>
                    )}
                    {canTerima && (
                        <Link href={`${prefix}/penerimaan`} className={subNavClass(currentPath === `${prefix}/penerimaan` || currentPath.startsWith(`${prefix}/penerimaan?`))}>
                            Penerimaan Barang
                        </Link>
                    )}
                    {canPengajuan && (
                        <Link href={`${prefix}/pengajuan`} className={subNavClass(currentPath === `${prefix}/pengajuan`)}>
                            Pengajuan / Nota Permintaan
                        </Link>
                    )}
                    {canReview && (
                        <Link href={`${prefix}/review-pengajuan`} className={subNavClass(currentPath.startsWith(`${prefix}/review-pengajuan`))}>
                            Review Pengajuan
                        </Link>
                    )}
                    {/* Penyaluran group */}
                    <PageGroupTitle title="Penyaluran" />
                    <details open={['/laporan/surat-permintaan-barang', '/laporan/surat-perintah-penyaluran', '/laporan/berita-acara-serah-terima', '/laporan/bast-internal'].some((path) => currentPath === prefix + path)}>
                    <summary className="min-h-11 cursor-pointer px-3 py-3 text-sm font-semibold text-slate-700">Dokumen Penyaluran</summary>
                    {canLihat && (
                        <Link href={laporanHref('/surat-permintaan-barang')} className={subNavClass(currentPath.startsWith(`${prefix}/laporan/surat-permintaan-barang`))}>
                            Surat Permintaan Barang
                        </Link>
                    )}
                    {canLihat && (
                        <Link href={laporanHref('/surat-perintah-penyaluran')} className={subNavClass(currentPath.startsWith(`${prefix}/laporan/surat-perintah-penyaluran`))}>
                            Surat Perintah Penyaluran
                        </Link>
                    )}
                    {canLihat && (
                        <Link href={laporanHref('/berita-acara-serah-terima')} className={subNavClass(currentPath.startsWith(`${prefix}/laporan/berita-acara-serah-terima`) || currentPath === `${prefix}/laporan/bast-internal`)}>
                            Berita Acara Serah Terima
                        </Link>
                    )}
                    </details>
                    {/* Laporan group */}
                    <PageGroupTitle title="Laporan" />
                    {canLihat && (
                        <Link href={laporanHref('')} className={subNavClass(currentPath === `${prefix}/laporan`)}>
                            Laporan Stok
                        </Link>
                    )}
                    <details open={['/laporan/buku-penerimaan', '/laporan/buku-pengeluaran', '/laporan/kartu-persediaan', '/laporan/buku-penyaluran', '/laporan/stok-opname', '/laporan/berita-acara-pemeriksaan'].some((path) => currentPath === prefix + path)}>
                    <summary className="min-h-11 cursor-pointer px-3 py-3 text-sm font-semibold text-slate-700">Buku & Dokumen Laporan</summary>
                    {canLihat && (
                        <Link href={laporanHref('/berita-acara-pemeriksaan')} className={subNavClass(currentPath.startsWith(`${prefix}/laporan/berita-acara-pemeriksaan`))}>
                            Berita Acara Pemeriksaan
                        </Link>
                    )}
                    {canLihat && (
                        <Link href={laporanHref('/buku-pengeluaran')} className={subNavClass(currentPath.startsWith(`${prefix}/laporan/buku-pengeluaran`))}>
                            Buku Pengeluaran
                        </Link>
                    )}
                    {canLihat && (
                        <Link href={laporanHref('/buku-penerimaan')} className={subNavClass(currentPath.startsWith(`${prefix}/laporan/buku-penerimaan`))}>
                            Buku Penerimaan
                        </Link>
                    )}
                    {canLihat && (
                        <Link href={laporanHref('/buku-penyaluran')} className={subNavClass(currentPath.startsWith(`${prefix}/laporan/buku-penyaluran`))}>
                            Buku Penyaluran
                        </Link>
                    )}
                    {canLihat && (
                        <Link href={laporanHref('/kartu-persediaan')} className={subNavClass(currentPath.startsWith(`${prefix}/laporan/kartu-persediaan`))}>
                            Kartu Persediaan
                        </Link>
                    )}
                    {canLihat && (
                        <Link href={laporanHref('/stok-opname')} className={subNavClass(currentPath.startsWith(`${prefix}/laporan/stok-opname`))}>
                            Stok Opname
                        </Link>
                    )}
                    </details>
                </div>
                )}
            </div>
        );
    };

    const isSumberDanaBhp = (path: string) => {
        if (!path.startsWith('/distribusi-bhp')) return false;
        // paths with bos/bopd prefix
        if (path.match(/^\/distribusi-bhp\/(bos|bopd)\//)) return true;
        // current flat paths
        return ['/distribusi-bhp/dashboard', '/distribusi-bhp/settings', '/distribusi-bhp/divisi'].some(p => path.startsWith(p));
    };

    return (
        <div
            data-sidebar-section={openBhp ? 'expanded' : undefined}
            data-sidebar-active={isBhpActive ? 'true' : undefined}
            className="pt-4"
        >
            {!collapsed && (
                <div className="text-xs font-bold text-slate-500 uppercase tracking-wider px-3 pb-2">
                    Distribusi BHP
                </div>
            )}
            <button
                type="button"
                onClick={() => setOpenBhp(!openBhp)}
                aria-expanded={openBhp}
                aria-controls="nav-bhp"
                className={`w-full flex items-center justify-between px-3.5 py-3 rounded-xl text-sm font-semibold transition cursor-pointer ${
                    isBhpActive ? 'text-[#2563eb] bg-blue-50/30' : 'text-slate-500 hover:bg-blue-50/50 hover:text-[#2563eb]'
                }`}
                title={collapsed ? 'Distribusi BHP' : undefined}
            >
                <div className="flex items-center gap-3">
                    <Boxes className="w-5 h-5 shrink-0" />
                    {!collapsed && <span>Distribusi BHP</span>}
                </div>
                {!collapsed && (
                    <ChevronDown className={`w-4 h-4 transition-transform duration-200 ${openBhp ? 'rotate-180' : ''}`} />
                )}
            </button>

            {!collapsed && openBhp && (
                <div id="nav-bhp" className="pl-5 ml-6 border-l border-slate-200 my-1 space-y-1">
                    <Link href="/distribusi-bhp/dashboard" className={itemClass(currentPath.startsWith('/distribusi-bhp/dashboard'))}>
                        Dashboard BHP
                    </Link>
                    {canDivisi && (
                        <Link href="/distribusi-bhp/divisi" className={itemClass(currentPath.startsWith('/distribusi-bhp/divisi'))}>
                            Divisi
                        </Link>
                    )}
                    {canKelolaPenyedia && (
                        <Link href="/distribusi-bhp/penyedia" className={itemClass(currentPath.startsWith('/distribusi-bhp/penyedia'))}>
                            Penyedia
                        </Link>
                    )}
                    {canMaster && (
                        <Link href="/distribusi-bhp/settings" className={itemClass(currentPath.startsWith('/distribusi-bhp/settings'))}>
                            Settings BHP
                        </Link>
                    )}
                    {section('bos', openBhpBos, setOpenBhpBos)}
                    {section('bopd', openBhpBopd, setOpenBhpBopd)}

                </div>
            )}
        </div>
    );
}

function PageGroupTitle({ title }: { title: string }) {
    return (
        <div className="px-1 pt-2 pb-1 text-xs font-bold uppercase tracking-wide text-slate-600">
            {title}
        </div>
    );
}

export default function AppLayout({ title = 'Dashboard', children }: Props) {
    const [collapsed, setCollapsed] = useState(false);
    const [mobileOpen, setMobileOpen] = useState(false);
    const [showLogoutConfirm, setShowLogoutConfirm] = useState(false);
    const page = usePage<{ auth: { user: { id: string; name: string; sekolah_id: string | null; roles: string[]; permissions: string[]; sekolah?: { nama_sekolah: string } | null } | null }; periode?: { tahun: number; bulan: number } | number; sumberDana?: string }>();
    const { auth } = page.props;

    const user = auth?.user;
    const sekolah = user?.sekolah;
    const namaSekolahTampil = sekolah?.nama_sekolah || 'Dinas / Administrator';

    const currentPath = (page.url || window.location.pathname).split('?')[0];
    const isBhpPage = currentPath.startsWith('/distribusi-bhp');
    const appliedPeriode = typeof page.props.periode === 'object' && page.props.periode !== null ? page.props.periode : null;
    const urlQuery = new URLSearchParams(page.url.split('?')[1] ?? '');
    const reportYear = appliedPeriode?.tahun ?? Number(urlQuery.get('tahun'));
    const reportMonth = appliedPeriode?.bulan ?? Number(urlQuery.get('bulan'));
    const reportQuery = Number.isInteger(reportYear) && reportYear >= 2000 && reportYear <= 2100 && Number.isInteger(reportMonth) && reportMonth >= 1 && reportMonth <= 12 ? `?tahun=${reportYear}&bulan=${reportMonth}` : '';
    const activeDana = currentPath.match(/^\/distribusi-bhp\/(bos|bopd)\//)?.[1];
    const safeFundPaths = ['/saldo-awal', '/master/kode-rekening', '/master/barang', '/pengajuan', '/review-pengajuan', '/penerimaan', '/penerimaan/lunas-bayar', '/laporan', '/laporan/kartu-persediaan', '/laporan/buku-penerimaan', '/laporan/buku-pengeluaran', '/laporan/bast-internal', '/laporan/berita-acara-pemeriksaan', '/laporan/buku-penyaluran', '/laporan/stok-opname', '/laporan/surat-permintaan-barang', '/laporan/surat-perintah-penyaluran', '/laporan/berita-acara-serah-terima'];
    const activeFundSuffix = activeDana ? currentPath.slice(`/distribusi-bhp/${activeDana}`.length) : '';
    const fundSwitchSuffix = safeFundPaths.includes(activeFundSuffix) ? activeFundSuffix : '/pengajuan';
    const fundSwitchQuery = fundSwitchSuffix.startsWith('/laporan') ? reportQuery : fundSwitchSuffix === '/saldo-awal' && typeof page.props.periode === 'number' ? `?periode=${page.props.periode}` : '';
    const mobileButtonRef = useRef<HTMLButtonElement>(null);
    const sidebarRef = useRef<HTMLElement>(null);
    const contentRef = useRef<HTMLDivElement>(null);
    const [desktop, setDesktop] = useState<boolean>(() => window.matchMedia('(min-width: 1024px)').matches);
    useEffect(() => {
        if (isBhpPage) setMobileOpen(false);
    }, [currentPath, isBhpPage]);

    const roles: string[] = user?.roles || [];
    const permissions: string[] = user?.permissions || [];
    const isAdmin = roles.includes('admin_kcd') || roles.includes('super_admin') || !user?.sekolah_id;
    const isSuperAdmin = roles.includes('super_admin');

    const canBhp = permissions.includes('lihat-distribusi-bhp');
    const canMasterData = permissions.includes('kelola-master-data-sekolah');
    const canPencatatan = permissions.includes('lihat-pencatatan-bm');
    const canRuang = permissions.includes('kelola-ruang-bm');
    const canPegawai = permissions.includes('kelola-pegawai-bm');
    const canJabatan = permissions.includes('kelola-jabatan-bm');
    const canPenugasan = permissions.includes('kelola-penugasan-pegawai-bm');
    const canSyncInventaris = permissions.includes('sinkronisasi-inventaris-bm');
    const canCetakInventaris = permissions.includes('cetak-inventaris-bm');
    const canMutasiInventaris = permissions.includes('mutasi-inventaris-bm');
    const canPengembalianInventaris = permissions.includes('proses-pengembalian-bm');
    const isMasterActive =
        currentPath.startsWith('/admin/kode-barang') ||
        currentPath.startsWith('/pelaporan-bm/acuan') ||
        currentPath.startsWith('/pelaporan-bm/rekapan') ||
        currentPath.startsWith('/admin/user');

    const isMasterDataActive = currentPath.startsWith('/master-data');
    const isPencatatanActive = currentPath.startsWith('/pencatatan-bm');
    const isLaporanActive = currentPath.startsWith('/pelaporan-bm/cetak');
    const isBhpActive = currentPath.startsWith('/distribusi-bhp');
    const isRealisasiBmActive =
        currentPath.startsWith('/pelaporan-bm/spj') ||
        currentPath.startsWith('/pelaporan-bm/input-realisasi') ||
        currentPath.startsWith('/pelaporan-bm/realisasi');

    const [openBhp, setOpenBhp] = usePersistedSection('bhp', isBhpActive);
    const [openMaster, setOpenMaster] = usePersistedSection('master', isMasterActive);
    const [openMasterDataAset, setOpenMasterDataAset] = usePersistedSection('masterDataAset', isMasterDataActive);
    const [openPencatatan, setOpenPencatatan] = usePersistedSection('pencatatan', isPencatatanActive);
    const [openLaporan, setOpenLaporan] = usePersistedSection('laporan', isLaporanActive);
    const [openRealisasiBm, setOpenRealisasiBm] = usePersistedSection('realisasiBm', isRealisasiBmActive);

    // Sidebar bersifat akordeon: membuka satu seksi utama menutup seksi utama lain.
    const toggleSection = (section: SidebarSection, open: boolean): void => {
        const sections: Array<[SidebarSection, boolean, (value: boolean) => void]> = [
            ['bhp', openBhp, setOpenBhp],
            ['master', openMaster, setOpenMaster],
            ['masterDataAset', openMasterDataAset, setOpenMasterDataAset],
            ['pencatatan', openPencatatan, setOpenPencatatan],
            ['laporan', openLaporan, setOpenLaporan],
            ['realisasiBm', openRealisasiBm, setOpenRealisasiBm],
        ];
        for (const [key, isOpen, setter] of sections) {
            if (key === section) setter(open);
            else if (open && isOpen) setter(false);
        }
    };

    useEffect(() => {
        if (isBhpActive) toggleSection('bhp', true);
        else if (isMasterActive) toggleSection('master', true);
        else if (isMasterDataActive) toggleSection('masterDataAset', true);
        else if (isPencatatanActive) toggleSection('pencatatan', true);
        else if (isLaporanActive) toggleSection('laporan', true);
        else if (isRealisasiBmActive) toggleSection('realisasiBm', true);
        // Hanya bereaksi saat berpindah halaman, bukan saat render biasa.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [currentPath]);

    const sidebarNavRef = useRef<HTMLDivElement>(null);

    useLayoutEffect(() => {
        const nav = sidebarNavRef.current;
        if (!nav) return;

        const scrollToActive = () => {
            const navRect = nav.getBoundingClientRect();
            if (navRect.height === 0) return;

            const links = Array.from(nav.querySelectorAll<HTMLAnchorElement>('a[href]'));
            let activeLink: HTMLAnchorElement | null = null;
            let bestLen = -1;

            for (const link of links) {
                const href = link.getAttribute('href') || '';
                if (!href.startsWith('/')) continue;
                const path = href.split('?')[0];
                const matched =
                    currentPath === path ||
                    (path !== '/' && currentPath.startsWith(`${path}/`));
                if (matched && path.length > bestLen) {
                    bestLen = path.length;
                    activeLink = link;
                }
            }

            // Prioritaskan section aktif terdalam yang sedang expand (mis. BHP BOS di dalam BHP,
            // atau Pencatatan BM) agar pada layar kecil tidak perlu scroll manual ke bawah.
            const activeSections = Array.from(
                nav.querySelectorAll<HTMLElement>('[data-sidebar-section="expanded"][data-sidebar-active="true"]'),
            );
            const activeSection = activeSections[activeSections.length - 1] ?? null;

            if (activeSection) {
                const sectionRect = activeSection.getBoundingClientRect();
                let nextScrollTop = nav.scrollTop + (sectionRect.top - navRect.top) - 8;

                if (activeLink) {
                    const linkRect = activeLink.getBoundingClientRect();
                    const linkTopInNav = nav.scrollTop + (linkRect.top - navRect.top);
                    const linkBottomInNav = linkTopInNav + linkRect.height;
                    if (linkBottomInNav > nextScrollTop + navRect.height - 16) {
                        nextScrollTop = linkTopInNav - navRect.height / 2 + linkRect.height / 2;
                    }
                }

                nav.scrollTop = Math.max(0, nextScrollTop);
                return;
            }

            try {
                const saved = window.sessionStorage.getItem(SIDEBAR_SCROLL_KEY);
                if (saved !== null) {
                    const top = Number(saved);
                    if (Number.isFinite(top)) {
                        nav.scrollTop = top;
                    }
                }
            } catch {
                // Abaikan jika sessionStorage tidak tersedia.
            }

            if (activeLink) {
                const linkRect = activeLink.getBoundingClientRect();
                const outOfView = linkRect.top < navRect.top || linkRect.bottom > navRect.bottom;
                if (outOfView) {
                    nav.scrollTop = Math.max(
                        0,
                        nav.scrollTop + (linkRect.top - navRect.top) - navRect.height / 2 + linkRect.height / 2,
                    );
                }
            }
        };

        scrollToActive();
        const frameId = window.requestAnimationFrame(scrollToActive);
        return () => window.cancelAnimationFrame(frameId);
    }, [currentPath, mobileOpen]);

    useEffect(() => {
        const media = window.matchMedia('(min-width: 1024px)');
        const change = (): void => { setDesktop(media.matches); setMobileOpen(false); };
        media.addEventListener('change', change);
        return () => media.removeEventListener('change', change);
    }, []);

    useEffect(() => {
        if (!mobileOpen || desktop) return;
        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        if (contentRef.current) contentRef.current.inert = true;
        sidebarRef.current?.querySelector<HTMLElement>('button')?.focus();
        const keyboard = (event: KeyboardEvent): void => {
            if (document.querySelector('[role="dialog"]')) return;
            if (event.key === 'Escape') { event.preventDefault(); setMobileOpen(false); }
            if (event.key !== 'Tab') return;
            const controls = Array.from(sidebarRef.current?.querySelectorAll<HTMLElement>('a[href], button, summary') ?? []).filter((element) => element.getClientRects().length > 0);
            const first = controls[0];
            const last = controls.at(-1);
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
        };
        document.addEventListener('keydown', keyboard);
        return () => {
            document.removeEventListener('keydown', keyboard);
            document.body.style.overflow = previousOverflow;
            if (contentRef.current) contentRef.current.inert = false;
            mobileButtonRef.current?.focus();
        };
    }, [mobileOpen, desktop]);

    return (
        <div data-bhp-ui={isBhpPage ? 'true' : undefined} className="min-h-screen bg-[#f8fafc] text-slate-900 font-sans flex">
            {mobileOpen && (
                <button type="button" aria-label="Tutup menu navigasi" onClick={() => setMobileOpen(false)} tabIndex={-1} className="fixed inset-0 z-40 bg-black/40 lg:hidden" />
            )}

            {/* Sidebar */}
            <aside
                id="app-sidebar"
                ref={sidebarRef}
                inert={!desktop && !mobileOpen}
                aria-label="Navigasi utama"
                className={`fixed top-0 left-0 h-dvh bg-white border-r border-slate-200 z-50 flex flex-col transition-all duration-300 ${collapsed ? 'w-20' : 'w-72'
                    } ${mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'}`}
            >
                <div className="pt-8 pb-5 px-5 flex flex-col items-center justify-center text-center border-b border-slate-100">
                    {mobileOpen && <button type="button" aria-label="Tutup menu navigasi" onClick={() => setMobileOpen(false)} className="absolute right-3 top-3 inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-slate-700 hover:bg-slate-100 lg:hidden"><X className="size-5" /></button>}
                    {!collapsed ? (
                        <>
                            <div className="leading-tight">
                                <span className="block font-black text-2xl text-[#1e3a8a] tracking-tight uppercase">
                                    SI DIPTA
                                </span>
                                <span
                                    className="block text-3xl text-[#f59e0b] -mt-1 ml-6 rotate-[-3deg]"
                                    style={{ fontFamily: "'Yellowtail', cursive" }}
                                >
                                    Beu!
                                </span>
                            </div>
                            <span className="text-[8px] text-slate-400 font-bold uppercase tracking-widest mt-1">
                                SISTEM DIGITALISASI PELAPORAN ASET
                            </span>
                        </>
                    ) : (
                        <span className="font-black text-xl text-[#1e3a8a]">SD</span>
                    )}
                </div>

                <div
                    ref={sidebarNavRef}
                    onScroll={(e) => {
                        try {
                            window.sessionStorage.setItem(SIDEBAR_SCROLL_KEY, String(e.currentTarget.scrollTop));
                        } catch {
                            // Abaikan jika sessionStorage tidak tersedia.
                        }
                    }}
                    className="p-3 flex-1 overflow-y-auto space-y-1"
                >
                    {isAdmin ? (
                        <>
                            {!collapsed && (
                                <div className="text-[11px] font-bold text-slate-400 uppercase tracking-wider px-3 py-2">
                                    Main Menu
                                </div>
                            )}
                            <Link
                                href="/dashboard"
                                className={`flex items-center gap-3 px-3.5 py-3 rounded-xl text-sm font-semibold transition ${currentPath === '/dashboard'
                                        ? 'bg-[#eff6ff] text-[#2563eb] border-l-4 border-[#2563eb] rounded-l-none'
                                        : 'text-slate-500 hover:bg-blue-50/50 hover:text-[#2563eb]'
                                    }`}
                                title={collapsed ? 'Dashboard' : undefined}
                            >
                                <LayoutDashboard className="w-5 h-5 shrink-0" />
                                {!collapsed && <span>Dashboard</span>}
                            </Link>

                            {/* Master Data Dropdown */}
                            <div
                                data-sidebar-section={openMaster ? 'expanded' : undefined}
                                data-sidebar-active={isMasterActive ? 'true' : undefined}
                            >
                                <button
                                    type="button"
                                    onClick={() => toggleSection('master', !openMaster)}
                                    aria-expanded={openMaster}
                                    aria-controls="nav-master"
                                    className={`w-full flex items-center justify-between px-3.5 py-3 rounded-xl text-sm font-semibold transition cursor-pointer ${isMasterActive
                                            ? 'text-[#2563eb] bg-blue-50/30'
                                            : 'text-slate-500 hover:bg-blue-50/50 hover:text-[#2563eb]'
                                        }`}
                                    title={collapsed ? 'Master Data' : undefined}
                                >
                                    <div className="flex items-center gap-3">
                                        <Database className="w-5 h-5 shrink-0" />
                                        {!collapsed && <span>Master Data</span>}
                                    </div>
                                    {!collapsed && (
                                        <ChevronDown
                                            className={`w-4 h-4 transition-transform duration-200 ${openMaster ? 'rotate-180' : ''
                                                }`}
                                        />
                                    )}
                                </button>

                                {(!collapsed && openMaster) && (
                                    <div id="nav-master" className="pl-5 ml-6 border-l border-slate-200 my-1 space-y-1">
                                        <Link
                                            href="/admin/kode-barang"
                                            className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/admin/kode-barang')
                                                    ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                    : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                }`}
                                        >
                                            Kode Barang
                                        </Link>
                                        <Link
                                            href="/pelaporan-bm/acuan"
                                            className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pelaporan-bm/acuan')
                                                    ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                    : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                }`}
                                        >
                                            Input Acuan
                                        </Link>
                                        <Link
                                            href="/pelaporan-bm/rekapan"
                                            className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pelaporan-bm/rekapan')
                                                    ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                    : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                }`}
                                        >
                                            Data Kendali Realisasi
                                        </Link>
                                        <Link
                                            href="/admin/user"
                                            className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/admin/user')
                                                    ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                    : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                }`}
                                        >
                                            Kelola Users
                                        </Link>
                                    </div>
                                )}
                            </div>

                            {isAdmin && (
                                <>
                                    {!collapsed && (
                                        <div className="text-[11px] font-bold text-slate-400 uppercase tracking-wider px-3 pt-4 pb-2">
                                            Monitoring
                                        </div>
                                    )}

                                    <Link
                                        href="/admin/log-aktivitas"
                                        className={`flex items-center gap-3 px-3.5 py-3 rounded-xl text-sm font-semibold transition ${currentPath.startsWith('/admin/log-aktivitas')
                                                ? 'bg-[#eff6ff] text-[#2563eb] border-l-4 border-[#2563eb] rounded-l-none'
                                                : 'text-slate-500 hover:bg-blue-50/50 hover:text-[#2563eb]'
                                            }`}
                                        title={collapsed ? 'Log Aktivitas' : undefined}
                                    >
                                        <ClipboardList className="w-5 h-5 shrink-0" />
                                        {!collapsed && <span>Log Aktivitas</span>}
                                    </Link>

                                    {isSuperAdmin && (
                                        <a
                                            href="/admin/log-error"
                                            className="flex items-center gap-3 px-3.5 py-3 rounded-xl text-sm font-semibold transition text-slate-500 hover:bg-blue-50/50 hover:text-[#2563eb]"
                                            title={collapsed ? 'Log Error' : undefined}
                                        >
                                            <FileSpreadsheet className="w-5 h-5 shrink-0" />
                                            {!collapsed && <span>Log Error</span>}
                                        </a>
                                    )}
                                </>
                            )}

                            {!collapsed && (
                                <div className="text-[11px] font-bold text-slate-400 uppercase tracking-wider px-3 pt-4 pb-2">
                                    Reports & Tools
                                </div>
                            )}

                            {/* Laporan Dropdown */}
                            <div
                                data-sidebar-section={openLaporan ? 'expanded' : undefined}
                                data-sidebar-active={isLaporanActive ? 'true' : undefined}
                            >
                                <button
                                    type="button"
                                    onClick={() => toggleSection('laporan', !openLaporan)}
                                    aria-expanded={openLaporan}
                                    aria-controls="nav-laporan"
                                    className={`w-full flex items-center justify-between px-3.5 py-3 rounded-xl text-sm font-semibold transition cursor-pointer ${isLaporanActive
                                            ? 'text-[#2563eb] bg-blue-50/30'
                                            : 'text-slate-500 hover:bg-blue-50/50 hover:text-[#2563eb]'
                                        }`}
                                    title={collapsed ? 'Laporan' : undefined}
                                >
                                    <div className="flex items-center gap-3">
                                        <BarChart3 className="w-5 h-5 shrink-0" />
                                        {!collapsed && <span>Laporan</span>}
                                    </div>
                                    {!collapsed && (
                                        <ChevronDown
                                            className={`w-4 h-4 transition-transform duration-200 ${openLaporan ? 'rotate-180' : ''
                                                }`}
                                        />
                                    )}
                                </button>

                                {(!collapsed && openLaporan) && (
                                    <div id="nav-laporan" className="pl-5 ml-6 border-l border-slate-200 my-1 space-y-1">
                                        <Link
                                            href="/pelaporan-bm/cetak"
                                            className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pelaporan-bm/cetak')
                                                    ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                    : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                }`}
                                        >
                                            Cetak Laporan
                                        </Link>
                                    </div>
                                )}
                            </div>

                            {canBhp && <BhpHtmlMenu currentPath={currentPath} collapsed={collapsed} openBhp={openBhp} setOpenBhp={(open) => toggleSection('bhp', open)} permissions={permissions} periodeQuery={reportQuery} />}

                            {canPencatatan && (
                                <div
                                    data-sidebar-section={openPencatatan ? 'expanded' : undefined}
                                    data-sidebar-active={isPencatatanActive ? 'true' : undefined}
                                    className="pt-4"
                                >
                                    {!collapsed && (
                                        <div className="text-xs font-bold text-slate-500 uppercase tracking-wider px-3 pb-2">
                                            Pencatatan BM
                                        </div>
                                    )}
                                    <button
                                        type="button"
                                        onClick={() => toggleSection('pencatatan', !openPencatatan)}
                                        aria-expanded={openPencatatan}
                                        aria-controls="nav-pencatatan"
                                        className={`w-full flex items-center justify-between px-3.5 py-3 rounded-xl text-sm font-semibold transition cursor-pointer ${isPencatatanActive
                                                ? 'text-[#2563eb] bg-blue-50/30'
                                                : 'text-slate-500 hover:bg-blue-50/50 hover:text-[#2563eb]'
                                            }`}
                                        title={collapsed ? 'Pencatatan BM' : undefined}
                                    >
                                        <div className="flex items-center gap-3">
                                            <Boxes className="w-5 h-5 shrink-0" />
                                            {!collapsed && <span>Pencatatan BM</span>}
                                        </div>
                                        {!collapsed && (
                                            <ChevronDown
                                                className={`w-4 h-4 transition-transform duration-200 ${openPencatatan ? 'rotate-180' : ''}`}
                                            />
                                        )}
                                    </button>

                                    {(!collapsed && openPencatatan) && (
                                        // Urutan menu mengikuti sidebar acuan (`index.php:299-340`).
                                        <div id="nav-pencatatan" className="pl-5 ml-6 border-l border-slate-200 my-1 space-y-1">
                                            <Link
                                                href="/pencatatan-bm"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath === '/pencatatan-bm'
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Dashboard
                                            </Link>

                                            {!collapsed && (
                                                <p className="px-3 pt-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                                    Master Data
                                                </p>
                                            )}
                                            {canMasterData && (
                                                <Link
                                                    href="/master-data/profil-sekolah"
                                                    className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/master-data/profil-sekolah')
                                                            ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                            : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                        }`}
                                                >
                                                    Struktur Manajemen
                                                </Link>
                                            )}
                                            {canPegawai && (
                                                <Link
                                                    href="/master-data/pegawai"
                                                    className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/master-data/pegawai')
                                                            ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                            : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                        }`}
                                                >
                                                    Data Pegawai
                                                </Link>
                                            )}
                                            {canRuang && (
                                                <Link
                                                    href="/master-data/ruang"
                                                    className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/master-data/ruang')
                                                            ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                            : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                        }`}
                                                >
                                                    Data Ruang
                                                </Link>
                                            )}
                                            <Link
                                                href="/pencatatan-bm/inventaris"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/inventaris')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Data Import Barang
                                            </Link>
                                            {canMasterData && (
                                                <Link
                                                    href="/master-data/kode-sekolah"
                                                    className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/master-data/kode-sekolah')
                                                            ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                            : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                        }`}
                                                >
                                                    Kode Sekolah
                                                </Link>
                                            )}

                                            {!collapsed && (
                                                <p className="px-3 pt-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                                    Reports &amp; Tools
                                                </p>
                                            )}
                                            {canCetakInventaris && (
                                            <Link
                                                href="/pencatatan-bm/buku-inventaris"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath === '/pencatatan-bm/buku-inventaris'
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Buku Inventaris
                                            </Link>
                                            )}
                                            <Link
                                                href="/pencatatan-bm/penyaluran"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/penyaluran')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Buku Penyaluran
                                            </Link>
                                            {canCetakInventaris && (
                                            <Link
                                                href="/pencatatan-bm/label"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/label')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Labeling
                                            </Link>
                                            )}
                                            {canCetakInventaris && (
                                            <Link
                                                href="/pencatatan-bm/dokumen"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath === '/pencatatan-bm/dokumen'
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Kartu Inventaris Ruangan
                                            </Link>
                                            )}
                                            <Link
                                                href="/pencatatan-bm/pengguna"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/pengguna')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Data Pengguna Barang
                                            </Link>

                                            <Link
                                                href="/pencatatan-bm/berita-acara"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/berita-acara')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Rekapan BA
                                            </Link>
                                            <Link
                                                href="/pencatatan-bm/pengembalian"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/pengembalian')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Pengembalian Barang
                                            </Link>

                                            {(canMutasiInventaris || canSyncInventaris) && !collapsed && (
                                                <p className="px-3 pt-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                                    Operasional
                                                </p>
                                            )}
                                            {canMutasiInventaris && (
                                            <Link
                                                href="/pencatatan-bm/mutasi"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/mutasi')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Mutasi
                                            </Link>
                                            )}
                                            {canSyncInventaris && (
                                            <Link
                                                href="/pencatatan-bm/sinkronisasi"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/sinkronisasi')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Sinkronisasi
                                            </Link>
                                            )}
                                        </div>
                                    )}
                                </div>
                            )}

                            {canMasterData && (
                                <Link
                                    href="/master-data/profil-sekolah"
                                    className={`flex items-center gap-3 px-3.5 py-3 rounded-xl text-sm font-semibold transition ${isMasterDataActive
                                            ? 'bg-[#eff6ff] text-[#2563eb] border-l-4 border-[#2563eb] rounded-l-none'
                                            : 'text-slate-500 hover:bg-blue-50/50 hover:text-[#2563eb]'
                                        }`}
                                    title={collapsed ? 'Profil Sekolah' : undefined}
                                >
                                    <UserIcon className="w-5 h-5 shrink-0" />
                                    {!collapsed && <span>Profil Sekolah</span>}
                                </Link>
                            )}
                        </>
                    ) : (
                        <>
                            {!collapsed && (
                                <div className="text-[11px] font-bold text-slate-400 uppercase tracking-wider px-3 py-2">
                                    Menu Utama User
                                </div>
                            )}
                            <Link
                                href="/dashboard"
                                className={`flex items-center gap-3 px-3.5 py-3 rounded-xl text-sm font-semibold transition ${currentPath === '/dashboard'
                                        ? 'bg-[#eff6ff] text-[#2563eb] border-l-4 border-[#2563eb] rounded-l-none'
                                        : 'text-slate-500 hover:bg-blue-50/50 hover:text-[#2563eb]'
                                    }`}
                                title={collapsed ? 'Dashboard' : undefined}
                            >
                                <LayoutDashboard className="w-5 h-5 shrink-0" />
                                {!collapsed && <span>Dashboard</span>}
                            </Link>

                            <div
                                data-sidebar-section={openRealisasiBm ? 'expanded' : undefined}
                                data-sidebar-active={isRealisasiBmActive ? 'true' : undefined}
                                className="pt-4"
                            >
                                {!collapsed && (
                                    <div className="text-xs font-bold text-slate-500 uppercase tracking-wider px-3 pb-2">
                                        Realisasi BM
                                    </div>
                                )}
                                <button
                                    type="button"
                                    onClick={() => toggleSection('realisasiBm', !openRealisasiBm)}
                                    aria-expanded={openRealisasiBm}
                                    aria-controls="nav-realisasi-bm"
                                    className={`w-full flex items-center justify-between px-3.5 py-3 rounded-xl text-sm font-semibold transition cursor-pointer ${isRealisasiBmActive
                                            ? 'text-[#2563eb] bg-blue-50/30'
                                            : 'text-slate-500 hover:bg-blue-50/50 hover:text-[#2563eb]'
                                        }`}
                                    title={collapsed ? 'Realisasi BM' : undefined}
                                >
                                    <div className="flex items-center gap-3">
                                        <ClipboardList className="w-5 h-5 shrink-0" />
                                        {!collapsed && <span>Realisasi BM</span>}
                                    </div>
                                    {!collapsed && (
                                        <ChevronDown
                                            className={`w-4 h-4 transition-transform duration-200 ${openRealisasiBm ? 'rotate-180' : ''}`}
                                        />
                                    )}
                                </button>

                                {(!collapsed && openRealisasiBm) && (
                                    <div id="nav-realisasi-bm" className="pl-5 ml-6 border-l border-slate-200 my-1 space-y-1">
                                        <Link
                                            href="/pelaporan-bm/spj/pilih-bulan"
                                            className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pelaporan-bm/spj')
                                                    ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                    : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                }`}
                                        >
                                            Data Barang
                                        </Link>
                                        <Link
                                            href="/pelaporan-bm/input-realisasi/pilih-bulan"
                                            className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pelaporan-bm/input-realisasi')
                                                    ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                    : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                }`}
                                        >
                                            Input Realisasi
                                        </Link>
                                        <Link
                                            href="/pelaporan-bm/realisasi"
                                            className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pelaporan-bm/realisasi')
                                                    ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                    : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                }`}
                                        >
                                            Data Realisasi
                                        </Link>
                                    </div>
                                )}
                            </div>

                            {canBhp && <BhpHtmlMenu currentPath={currentPath} collapsed={collapsed} openBhp={openBhp} setOpenBhp={(open) => toggleSection('bhp', open)} permissions={permissions} periodeQuery={reportQuery} />}

                            {canPencatatan && (
                                <div
                                    data-sidebar-section={openPencatatan ? 'expanded' : undefined}
                                    data-sidebar-active={isPencatatanActive ? 'true' : undefined}
                                    className="pt-4"
                                >
                                    {!collapsed && (
                                        <div className="text-xs font-bold text-slate-500 uppercase tracking-wider px-3 pb-2">
                                            Pencatatan BM
                                        </div>
                                    )}
                                    <button
                                        type="button"
                                        onClick={() => toggleSection('pencatatan', !openPencatatan)}
                                        aria-expanded={openPencatatan}
                                        aria-controls="nav-pencatatan-user"
                                        className={`w-full flex items-center justify-between px-3.5 py-3 rounded-xl text-sm font-semibold transition cursor-pointer ${isPencatatanActive
                                                ? 'text-[#2563eb] bg-blue-50/30'
                                                : 'text-slate-500 hover:bg-blue-50/50 hover:text-[#2563eb]'
                                            }`}
                                        title={collapsed ? 'Pencatatan BM' : undefined}
                                    >
                                        <div className="flex items-center gap-3">
                                            <Boxes className="w-5 h-5 shrink-0" />
                                            {!collapsed && <span>Pencatatan BM</span>}
                                        </div>
                                        {!collapsed && (
                                            <ChevronDown
                                                className={`w-4 h-4 transition-transform duration-200 ${openPencatatan ? 'rotate-180' : ''}`}
                                            />
                                        )}
                                    </button>

                                    {(!collapsed && openPencatatan) && (
                                        <div id="nav-pencatatan-user" className="pl-5 ml-6 border-l border-slate-200 my-1 space-y-1">
                                            <Link
                                                href="/pencatatan-bm"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath === '/pencatatan-bm'
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Dashboard
                                            </Link>
                                            <Link
                                                href="/pencatatan-bm/inventaris"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/inventaris')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Data Import Barang
                                            </Link>
                                            {canCetakInventaris && (
                                            <Link
                                                href="/pencatatan-bm/buku-inventaris"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath === '/pencatatan-bm/buku-inventaris'
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Buku Inventaris
                                            </Link>
                                            )}
                                            <Link
                                                href="/pencatatan-bm/penyaluran"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/penyaluran')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Buku Penyaluran
                                            </Link>
                                            {canCetakInventaris && (
                                            <Link
                                                href="/pencatatan-bm/label"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/label')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Labeling
                                            </Link>
                                            )}
                                            {canCetakInventaris && (
                                            <Link
                                                href="/pencatatan-bm/dokumen"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath === '/pencatatan-bm/dokumen'
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Kartu Inventaris Ruangan
                                            </Link>
                                            )}
                                            <Link
                                                href="/pencatatan-bm/pengguna"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/pengguna')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Data Pengguna Barang
                                            </Link>
                                                                                        {canCetakInventaris && (
                                            <Link
                                                href="/pencatatan-bm/berita-acara"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/berita-acara')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Rekapan BA
                                            </Link>
                                            )}
                                            {canPengembalianInventaris && (
                                            <Link
                                                href="/pencatatan-bm/pengembalian"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/pengembalian')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Pengembalian Barang
                                            </Link>
                                            )}
                                            {canMutasiInventaris && (
                                            <Link
                                                href="/pencatatan-bm/mutasi"
                                                className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/pencatatan-bm/mutasi')
                                                        ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                        : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                    }`}
                                            >
                                                Mutasi
                                            </Link>
                                            )}
                                        </div>
                                    )}
                                </div>
                            )}

                            {(canRuang || canPegawai || canJabatan || canPenugasan || canMasterData) && (
                                <div
                                    data-sidebar-section={openMasterDataAset ? 'expanded' : undefined}
                                    data-sidebar-active={isMasterDataActive ? 'true' : undefined}
                                >
                                    <button
                                        type="button"
                                        onClick={() => toggleSection('masterDataAset', !openMasterDataAset)}
                                        aria-expanded={openMasterDataAset}
                                        aria-controls="nav-master-data-aset"
                                        className={`w-full flex items-center justify-between px-3.5 py-3 rounded-xl text-sm font-semibold transition cursor-pointer ${isMasterDataActive
                                                ? 'text-[#2563eb] bg-blue-50/30'
                                                : 'text-slate-500 hover:bg-blue-50/50 hover:text-[#2563eb]'
                                            }`}
                                        title={collapsed ? 'Master Data' : undefined}
                                    >
                                        <div className="flex items-center gap-3">
                                            <Database className="w-5 h-5 shrink-0" />
                                            {!collapsed && <span>Master Data</span>}
                                        </div>
                                        {!collapsed && (
                                            <ChevronDown
                                                className={`w-4 h-4 transition-transform duration-200 ${openMasterDataAset ? 'rotate-180' : ''}`}
                                            />
                                        )}
                                    </button>

                                    {(!collapsed && openMasterDataAset) && (
                                        <div id="nav-master-data-aset" className="pl-5 ml-6 border-l border-slate-200 my-1 space-y-1">
                                            {canRuang && (
                                                <Link
                                                    href="/master-data/ruang"
                                                    className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/master-data/ruang')
                                                            ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                            : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                        }`}
                                                >
                                                    Ruang
                                                </Link>
                                            )}
                                            {canPegawai && (
                                                <Link
                                                    href="/master-data/pegawai"
                                                    className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/master-data/pegawai')
                                                            ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                            : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                        }`}
                                                >
                                                    Pegawai
                                                </Link>
                                            )}
                                            {canJabatan && (
                                                <Link
                                                    href="/master-data/jabatan"
                                                    className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/master-data/jabatan')
                                                            ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                            : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                        }`}
                                                >
                                                    Jabatan
                                                </Link>
                                            )}
                                            {canPenugasan && (
                                                <Link
                                                    href="/master-data/penugasan"
                                                    className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/master-data/penugasan')
                                                            ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                            : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                        }`}
                                                >
                                                    Penugasan Pegawai
                                                </Link>
                                            )}
                                            {canMasterData && (
                                                <Link
                                                    href="/master-data/profil-sekolah"
                                                    className={`block px-3 py-2 text-[13.5px] rounded-lg transition ${currentPath.startsWith('/master-data/profil-sekolah')
                                                            ? 'text-[#2563eb] font-bold bg-blue-50/50'
                                                            : 'text-slate-500 hover:text-[#2563eb] hover:bg-slate-50 font-medium'
                                                        }`}
                                                >
                                                    Profil Sekolah
                                                </Link>
                                            )}
                                        </div>
                                    )}
                                </div>
                            )}
                        </>
                    )}
                </div>

                <div className="p-3 border-t border-slate-100">
                    <button
                        type="button"
                        onClick={() => { setMobileOpen(false); setShowLogoutConfirm(true); }}
                        className="w-full flex items-center gap-3 px-3.5 py-3 rounded-xl text-sm font-semibold text-red-600 hover:bg-red-50 transition cursor-pointer"
                        title={collapsed ? 'Logout' : undefined}
                    >
                        <LogOut className="w-5 h-5 shrink-0" />
                        {!collapsed && <span>Logout</span>}
                    </button>
                </div>
            </aside>

            {/* Main Content Area */}
            <div
                ref={contentRef}
                className={`flex-1 min-w-0 flex flex-col transition-all duration-300 ${collapsed ? 'lg:ml-20' : 'lg:ml-72'
                    }`}
            >
                <header className="sticky top-0 h-20 bg-white/90 backdrop-blur-md border-b border-slate-200 px-6 lg:px-10 flex items-center justify-between z-30">
                    <div className="flex items-center gap-4">
                        <button
                            type="button"
                            onClick={() => setCollapsed(!collapsed)}
                            aria-label={collapsed ? 'Perbesar sidebar' : 'Perkecil sidebar'}
                            aria-expanded={!collapsed}
                            aria-controls="app-sidebar"
                            className="hidden lg:flex p-2.5 bg-slate-100 hover:bg-slate-200 rounded-lg text-slate-600 cursor-pointer"
                        >
                            <Menu className="w-5 h-5" />
                        </button>
                        <button
                            type="button"
                            ref={mobileButtonRef}
                            onClick={() => { setCollapsed(false); setMobileOpen(!mobileOpen); }}
                            aria-label="Buka menu navigasi"
                            aria-expanded={mobileOpen}
                            aria-controls="app-sidebar"
                            className="lg:hidden p-2.5 bg-slate-100 hover:bg-slate-200 rounded-lg text-slate-600 cursor-pointer"
                        >
                            <Menu className="w-5 h-5" />
                        </button>

                        <div>
                            <h2 className="font-bold text-base text-slate-800 leading-tight">{title}</h2>
                        </div>
                    </div>

                    <div className="flex items-center gap-3">
                        <div className="text-right hidden sm:block">
                            <h3 className="font-bold text-xs text-slate-800 max-w-[260px] truncate">
                                {namaSekolahTampil}
                            </h3>
                        </div>

                        <div className="w-10 h-10 rounded-full bg-[#2563eb] text-white flex items-center justify-center font-bold text-sm shadow-sm">
                            {user?.name ? user.name[0].toUpperCase() : <UserIcon className="w-5 h-5" />}
                        </div>
                    </div>
                </header>
                {isBhpPage && activeDana && <nav aria-label="Sumber dana aktif" className="flex flex-wrap items-center gap-2 border-b border-slate-200 bg-white px-4 py-2 sm:px-6 lg:px-10">
                    <span className="mr-2 text-xs font-semibold text-slate-600">Sumber Dana</span>
                    {['bos', 'bopd'].map((dana) => <Link key={dana} href={dana === activeDana ? page.url : `/distribusi-bhp/${dana}${fundSwitchSuffix}${fundSwitchQuery}`} aria-current={activeDana === dana ? 'page' : undefined} className={`inline-flex min-h-11 items-center rounded-lg border px-4 text-sm font-semibold ${activeDana === dana ? 'border-blue-600 bg-blue-50 text-blue-700' : 'border-slate-300 text-slate-700 hover:bg-slate-50'}`}>{dana.toUpperCase()}</Link>)}
                    <span className="text-xs text-slate-500">{activeDana.toUpperCase()} aktif{appliedPeriode ? ` · ${appliedPeriode.bulan}/${appliedPeriode.tahun}` : ''}</span>
                </nav>}

                <main className={`${isBhpPage ? 'p-4 sm:p-6 lg:p-10' : 'p-6 lg:p-10'} flex-1 min-w-0`}>
                    {children}
                </main>

                <footer className="px-6 lg:px-10 py-4 border-t border-slate-200 text-[11px] text-slate-400 flex flex-col sm:flex-row items-center justify-between gap-1">
                    <span>
                        &copy; {new Date().getFullYear()} ASET KCD X - DISDIK JABAR
                    </span>
                    <span className="font-mono">v1.0.0</span>
                </footer>
            </div>

            <ConfirmDialog
                isOpen={showLogoutConfirm}
                onClose={() => setShowLogoutConfirm(false)}
                onConfirm={() => router.post('/logout')}
                title="Konfirmasi Keluar"
                message="Apakah Anda yakin ingin keluar dari sistem?"
                confirmText="Ya, Keluar"
                isDestructive={true}
            />
        </div>
    );
}
