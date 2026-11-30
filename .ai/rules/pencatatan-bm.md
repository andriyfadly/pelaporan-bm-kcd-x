---
paths:
  - 'app/Http/Controllers/PencatatanBm/**'
  - 'app/Services/PencatatanBm/**'
  - 'resources/js/Pages/PencatatanBm/**'
  - 'resources/js/Layouts/AppLayout.tsx'
  - 'resources/js/Components/SearchInput.tsx'
  - 'resources/js/Utils/dokumen.ts'
---

# Pencatatan BM & Sidebar Conventions

## Rentang Register vs Pemisahan Unit
- **Data Barang Inventaris** (`InventarisController::index`): unit dengan atribut batch barang sama dan nomor register berurutan WAJIB dikelompokkan sebagai **1 baris rentang** (`001-005`, `volume > 1`) via `RentangRegister::potongRun()` & `RentangRegister::dari()`. Mutasi `update()`/`destroy()` menerima opsional `unit_ids` dengan pengecekan tenant (`sekolah_id`) per unit.
- **Buku Penyaluran** (`PenyaluranController::index`): unit WAJIB ditampilkan **terpisah 1 baris = 1 unit** (`nomor_register` tunggal, `volume = 1`) dengan `volume_pengadaan` mengikuti total batch-nya. Header tabel 2 tingkat wajib freeze (`max-h-[70vh] overflow-auto` + `thead` `sticky top-0 z-10`).

## Unduhan PDF & Link Non-Inertia
- Menu/tautan menuju endpoint `->download()` (seperti **Buku Inventaris** di sidebar) WAJIB memakai tag `<a>` native, **bukan** Inertia `<Link>`, agar browser langsung mengunduh berkas tanpa XHR Inertia.
- Unduhan PDF setelah POST Inertia (`bukaPdfDokumen` di `resources/js/Utils/dokumen.ts`) WAJIB memicu klik elemen `<a>` dinamis, **bukan** `window.open(..., '_blank')` yang diblokir popup blocker browser pada callback async.

## Pencarian Server-Side
- Semua input pencarian yang memanggil `router.get()` WAJIB memakai `<SearchInput debounceMs={350} ... />` (local state + debounce) — jangan binding langsung ke prop `filter.search` tanpa debounce karena response XHR lama akan menimpa ketikan user.

## QR Label Publik
- `QrLabelService::unitUrl()` WAJIB mengarah ke route publik `pencatatan-bm.kartu-publik` (`/kartu-barang/{unit}`, di luar middleware `auth`, tanpa signature/expiry agar label fisik permanen tetap valid). View `pencatatan-bm.kartu-publik` hanya boleh menampilkan identitas aset non-sensitif (tanpa NIP pegawai dan tanpa tombol mutasi).

## Sidebar State & Scroll Persistence
- Pada initial load (tanpa state tersimpan di `localStorage` dan di luar `/distribusi-bhp`), section **Distribusi BHP** tidak boleh di-expand default.
- Status expand/collapse tiap section sidebar dipersist di `localStorage` (`sidebar:expanded`), dan posisi scroll sidebar (`scrollTop`) dipersist di `sessionStorage` (`sidebar:scrollTop`) disertai auto-fokus item aktif saat layar kecil.
