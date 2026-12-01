---
paths:
  - 'app/Http/Controllers/PencatatanBm/**'
  - 'app/Services/PencatatanBm/**'
  - 'resources/js/Pages/PencatatanBm/**'
  - 'resources/js/Layouts/AppLayout.tsx'
  - 'resources/js/Components/Modal.tsx'
  - 'resources/js/Components/SearchInput.tsx'
  - 'resources/views/pencatatan-bm/**'
  - 'resources/js/Utils/dokumen.ts'
  - 'resources/js/Utils/format.ts'
---

# Pencatatan BM & Sidebar Conventions

## Rentang Register vs Pemisahan Unit
- **Data Barang Inventaris** (`InventarisController::index`): unit dengan atribut batch barang sama dan nomor register berurutan WAJIB dikelompokkan sebagai **1 baris rentang** (`001-005`, `volume > 1`) via `RentangRegister::potongRun()` & `RentangRegister::dari()`. Mutasi `update()`/`destroy()` menerima opsional `unit_ids` dengan pengecekan tenant (`sekolah_id`) per unit.
- **Detail Unit Inventaris** (`InventarisController::show` & `updateKondisi`): bila unit berada dalam rentang berurutan (`unitRentang.length > 1`), **Ubah Kondisi / Penempatan** WAJIB menampilkan dan menyimpan seluruh detail unit dalam rentang tersebut (`items[]` dalam transaksi + cek tenant/Gate per unit; unit belum disalurkan tidak diubah `ruang_id`/`pegawai_id`).
- **Buku Penyaluran** (`PenyaluranController::index`): unit WAJIB ditampilkan **terpisah 1 baris = 1 unit** (`nomor_register` tunggal, `volume = 1`) dengan `volume_pengadaan` mengikuti total batch-nya. Header tabel 2 tingkat wajib freeze (`max-h-[70vh] overflow-auto` + `thead` `sticky top-0 z-10`). Kolom centang + tombol `Pilih`/`Paket` hanya tampil setelah `Pilih` ditekan; Paket mengelompokkan **simpan** menjadi satu baris rentang register di server tanpa mengubah grid (tetap 1 baris = 1 unit). Simpan massal **wajib ruang dan pegawai** (`buku_salur.php:452`); draft isian disimpan di `localStorage` kunci `penyaluranDrafts` (debounce 400 ms, dibersihkan setelah simpan sukses). Riwayat BAST/FAKTA per baris dilayani `GET /pencatatan-bm/penyaluran/riwayat` dan hanya membaca dokumen `sekolah_id` pengguna.

## Format Tanggal & Input UI
- Jangan tampilkan string ISO mentah (`2026-11-30T00:00:00.000000Z`) di UI. Gunakan helper di `resources/js/Utils/format.ts` (berbasis tanggal kalender UTC agar tidak bergeser zona waktu): `formatTanggalIndonesia()` (`30 November 2026`), `formatTanggalLengkap()` (`Senin, 30 November 2026`), atau `formatTanggalTabel()` (`30-11-2026`).
- Input berkas (`<input type="file">`) WAJIB diberi border, background, dan utilitas `file:*` agar tidak tampil polos tanpa tombol pada Tailwind v4 preflight.
- Setiap `<input>`/`<textarea>` non-date di halaman Pencatatan BM WAJIB punya `placeholder` berisi petunjuk format/batas nilai (`Contoh: Lenovo ThinkPad`, `1–500`, `BOS / APBN / Hibah`); input `readOnly` bernilai dari server memakai `Otomatis`. `<label>` tetap wajib dan tidak digantikan placeholder. Dikecualikan: `select`, `date`, `checkbox`, `radio`, `file`, `hidden`. Dijaga `tests/Feature/PencatatanBmUiKontrakTest::test_semua_input_non_tanggal_punya_placeholder`.
- Field yang divalidasi `required` di request/controller Pencatatan BM WAJIB ditandai `FieldLabel ... required` (`resources/js/Components/FieldLabel.tsx`), dan setiap form memuat satu `<WajibNote />`. Dilarang menulis ` *` di dalam teks label. Field bersyarat (`required_without:ruang_id` / `required_without:pegawai_id` pada `MutasiRequest`, radio mode Pengembalian) TIDAK diberi asterisk — beri teks petunjuk seperti `Pilih salah satu: Ruang Tujuan atau Penanggung Jawab.` Dijaga `tests/Feature/PencatatanBmUiKontrakTest::test_penanda_wajib_memakai_komponen_field_label` & `::test_halaman_berform_wajib_memakai_field_label`.

## Unduhan PDF & Link Non-Inertia
- Menu sidebar **Buku Inventaris** mengarah ke halaman filter `/pencatatan-bm/buku-inventaris` (paritas `cetak_buku_inventaris.php`: Tanggal Laporan, Tahun Perolehan distinct DESC, Semester, preview Kepala Sekolah), bukan langsung mengunduh PDF.
- Template PDF tabel lebar di DomPDF (seperti 18 kolom `resources/views/pencatatan-bm/buku-inventaris.blade.php` pada F4 landscape `330×215mm`, `Helvetica 7.5pt`) WAJIB memakai `width: 100%` tanpa `table-layout: fixed` dan lebar kolom dalam persen yang berjumlah tepat `100%` — `table-layout: fixed` membuat DomPDF membagi semua kolom sama lebar, sedangkan satuan `mm` menyebabkan padding/border meluber dan memotong kolom kanan.
- Tautan langsung menuju endpoint `->download()` (seperti tombol **Generate Laporan PDF** di `/pencatatan-bm/buku-inventaris`) WAJIB memakai tag `<a>` native, **bukan** Inertia `<Link>`, agar browser langsung mengunduh berkas tanpa XHR Inertia.
- Unduhan PDF setelah POST Inertia (`bukaPdfDokumen` di `resources/js/Utils/dokumen.ts`) WAJIB memicu klik elemen `<a>` dinamis, **bukan** `window.open(..., '_blank')` yang diblokir popup blocker browser pada callback async.

## Modal Fokus & Stabilitas Input
- Di `resources/js/Components/Modal.tsx`, simpan `onClose` pada `useRef` sehingga `useEffect` pengelolaan keyboard/fokus hanya bergantung pada `[isOpen]` (jangan masukkan `onClose` ke dependency array karena parent re-render tiap ketikan akan memicu ulang efek dan mencuri fokus input).
- Fokus awal saat modal terbuka WAJIB menargetkan input/select/textarea aktif pertama di dalam `bodyRef` (skip `readonly`/`disabled`/`hidden`), bukan tombol `X` (Tutup dialog) di header modal.

## Pencarian Server-Side
- Semua input pencarian yang memanggil `router.get()` WAJIB memakai `<SearchInput debounceMs={350} ... />` (local state + debounce) — jangan binding langsung ke prop `filter.search` tanpa debounce karena response XHR lama akan menimpa ketikan user.
- Pencarian referensi kode/nama barang pada modal Input Manual & Edit Inventaris WAJIB melalui `GET /pencatatan-bm/inventaris/cari-kode-barang` (`InventarisController::cariKodeBarang`, hanya kode leaf `master_data_kode_barang` tanpa induk/`%..%`/`%.`), menggunakan debounce + `AbortController`, dan mengisi otomatis `kode_barang`, `nama_barang`, `satuan` (bila kosong), serta pratinjau nomor register.
- Endpoint itu **hanya** membaca `master_data_kode_barang`; tidak ada fallback ke tabel `kode_barang` legacy. Katalog diisi `KodeBarangSeeder` dari `database/data/kode_barang.sql.gz` (12.938 baris, idempoten). Environment tanpa katalog = autocomplete selalu kosong, jadi setelah deploy/perbaikan seeder jalankan `php artisan db:seed --class=KodeBarangSeeder` di environment tersebut.

## QR Label Publik
- `QrLabelService::unitUrl()` WAJIB mengarah ke route publik `pencatatan-bm.kartu-publik` (`/kartu-barang/{unit}`, di luar middleware `auth`, tanpa signature/expiry agar label fisik permanen tetap valid). View `pencatatan-bm.kartu-publik` hanya boleh menampilkan identitas aset non-sensitif (tanpa NIP pegawai dan tanpa tombol mutasi).

## Sidebar State & Scroll Persistence
- Tiap domain utama di sidebar memiliki sidebar title masing-masing (**Realisasi BM** pada tampilan sekolah yang membungkus Data Barang/Input Realisasi/Data Realisasi, **Distribusi BHP**, dan **Pencatatan BM**).
- Pada initial load (tanpa state tersimpan di `localStorage` dan di luar `/distribusi-bhp`), section **Distribusi BHP** tidak boleh di-expand default.
- Status expand/collapse tiap section sidebar (`master`, `masterDataAset`, `pencatatan`, `laporan`, `realisasiBm`, `bhp`, `bhpBos`, `bhpBopd`) dipersist di `localStorage` (`sidebar:expanded`), tiap wrapper section diberi `data-sidebar-section="expanded"` dan `data-sidebar-active="true"`, serta pada perpindahan halaman (`usePage().url`), refresh, atau pembukaan drawer mobile, sidebar otomatis menggulir ke section aktif yang expand (`useLayoutEffect` + `requestAnimationFrame`).
