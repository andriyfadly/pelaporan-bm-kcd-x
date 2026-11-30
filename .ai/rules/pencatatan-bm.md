---
paths:
  - 'app/Http/Controllers/PencatatanBm/**'
  - 'app/Services/PencatatanBm/**'
  - 'resources/js/Pages/PencatatanBm/**'
  - 'resources/js/Layouts/AppLayout.tsx'
  - 'resources/js/Components/SearchInput.tsx'
  - 'resources/js/Utils/dokumen.ts'
  - 'resources/js/Utils/format.ts'
---

# Pencatatan BM & Sidebar Conventions

## Rentang Register vs Pemisahan Unit
- **Data Barang Inventaris** (`InventarisController::index`): unit dengan atribut batch barang sama dan nomor register berurutan WAJIB dikelompokkan sebagai **1 baris rentang** (`001-005`, `volume > 1`) via `RentangRegister::potongRun()` & `RentangRegister::dari()`. Mutasi `update()`/`destroy()` menerima opsional `unit_ids` dengan pengecekan tenant (`sekolah_id`) per unit.
- **Detail Unit Inventaris** (`InventarisController::show` & `updateKondisi`): bila unit berada dalam rentang berurutan (`unitRentang.length > 1`), **Ubah Kondisi / Penempatan** WAJIB menampilkan dan menyimpan seluruh detail unit dalam rentang tersebut (`items[]` dalam transaksi + cek tenant/Gate per unit; unit belum disalurkan tidak diubah `ruang_id`/`pegawai_id`).
- **Buku Penyaluran** (`PenyaluranController::index`): unit WAJIB ditampilkan **terpisah 1 baris = 1 unit** (`nomor_register` tunggal, `volume = 1`) dengan `volume_pengadaan` mengikuti total batch-nya. Header tabel 2 tingkat wajib freeze (`max-h-[70vh] overflow-auto` + `thead` `sticky top-0 z-10`).

## Format Tanggal & Input UI
- Jangan tampilkan string ISO mentah (`2026-11-30T00:00:00.000000Z`) di UI. Gunakan helper di `resources/js/Utils/format.ts` (berbasis tanggal kalender UTC agar tidak bergeser zona waktu): `formatTanggalIndonesia()` (`30 November 2026`), `formatTanggalLengkap()` (`Senin, 30 November 2026`), atau `formatTanggalTabel()` (`30-11-2026`).
- Input berkas (`<input type="file">`) WAJIB diberi border, background, dan utilitas `file:*` agar tidak tampil polos tanpa tombol pada Tailwind v4 preflight.

## Unduhan PDF & Link Non-Inertia
- Menu sidebar **Buku Inventaris** mengarah ke halaman filter `/pencatatan-bm/buku-inventaris` (paritas `cetak_buku_inventaris.php`: Tanggal Laporan, Tahun Perolehan distinct DESC, Semester, preview Kepala Sekolah), bukan langsung mengunduh PDF.
- Tautan langsung menuju endpoint `->download()` (seperti tombol **Generate Laporan PDF** di `/pencatatan-bm/buku-inventaris`) WAJIB memakai tag `<a>` native, **bukan** Inertia `<Link>`, agar browser langsung mengunduh berkas tanpa XHR Inertia.
- Unduhan PDF setelah POST Inertia (`bukaPdfDokumen` di `resources/js/Utils/dokumen.ts`) WAJIB memicu klik elemen `<a>` dinamis, **bukan** `window.open(..., '_blank')` yang diblokir popup blocker browser pada callback async.

## Pencarian Server-Side
- Semua input pencarian yang memanggil `router.get()` WAJIB memakai `<SearchInput debounceMs={350} ... />` (local state + debounce) — jangan binding langsung ke prop `filter.search` tanpa debounce karena response XHR lama akan menimpa ketikan user.

## QR Label Publik
- `QrLabelService::unitUrl()` WAJIB mengarah ke route publik `pencatatan-bm.kartu-publik` (`/kartu-barang/{unit}`, di luar middleware `auth`, tanpa signature/expiry agar label fisik permanen tetap valid). View `pencatatan-bm.kartu-publik` hanya boleh menampilkan identitas aset non-sensitif (tanpa NIP pegawai dan tanpa tombol mutasi).

## Sidebar State & Scroll Persistence
- Tiap domain utama di sidebar memiliki sidebar title masing-masing (**Realisasi BM** pada tampilan sekolah yang membungkus Data Barang/Input Realisasi/Data Realisasi, **Distribusi BHP**, dan **Pencatatan BM**).
- Pada initial load (tanpa state tersimpan di `localStorage` dan di luar `/distribusi-bhp`), section **Distribusi BHP** tidak boleh di-expand default.
- Status expand/collapse tiap section sidebar (`master`, `masterDataAset`, `pencatatan`, `laporan`, `realisasiBm`, `bhp`, `bhpBos`, `bhpBopd`) dipersist di `localStorage` (`sidebar:expanded`), tiap wrapper section diberi `data-sidebar-section="expanded"` dan `data-sidebar-active="true"`, serta pada perpindahan halaman (`usePage().url`), refresh, atau pembukaan drawer mobile, sidebar otomatis menggulir ke section aktif yang expand (`useLayoutEffect` + `requestAnimationFrame`).
