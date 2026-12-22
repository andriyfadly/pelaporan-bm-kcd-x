# Panduan Pengembang & Aturan Kerja (Developer Guidelines)

Dokumen ini memuat standar kerja teknis, konvensi kode, penulisan dokumentasi, serta tata cara pengujian untuk proyek Sistem Pelaporan Belanja Modal KCD Wilayah X.

---

## 1. Aturan Penulisan Path & Dokumentasi Markdown (PENTING)

> [!CAUTION]
> **DILARANG KERAS MENGGUNAKAN ABSOLUTE PATH**
> Dalam membuat, mengubah, atau menyusun file dokumentasi (`docs/`) maupun file markdown lainnya (`.md` seperti `AGENTS.md`, `README.md`, dsb.), developer dan AI Agent **DILARANG KERAS** menyisipkan absolute path sistem lokal (contoh terlarang: `/Users/username/...`, `/home/user/...`, atau `C:\...`).
> 
> **Wajib Menggunakan Relative Path:**
> Selalu gunakan relative path yang dihitung dari root direktori proyek atau relative terhadap file dokumen saat ini:
> - Tepat: `docs/index.md`, `app/Http/Controllers/PelaporanBm/DashboardController.php`, `resources/js/Pages/PelaporanBm/Spj/Index.tsx`
> - Salah: `/Users/username/pelaporan-bm/docs/index.md`

---

## 2. Standar Format Kode & Linting

### PHP (Laravel Pint)
- Setiap kali mengubah file PHP, jalankan formatter Laravel Pint:
  ```bash
  vendor/bin/pint --format agent
  ```
- Selalu patuhi standar PSR-12, deklarasikan strict return types, serta manfaatkan constructor property promotion PHP 8.4.

### PHP (Larastan)
- Analisis statis wajib bersih sebelum commit — tidak ada baseline, tidak ada aba-aba `ignoreErrors`:
  ```bash
  composer analyse
  ```
- Level 5, mencakup `app/`, `database/`, dan `tests/`. Menambah kolom atau relasi model berarti menambah `@property` / `@return` di model — lihat `.ai/rules/models.md`.

### TypeScript & React Best Practices
- Selalu periksa type correctness sebelum commit:
  ```bash
  npx tsc --noEmit
  ```
  dan build bundel:
  ```bash
  npx vite build
  ```
- **Strict Typing**: Deklarasikan tipe eksplisit untuk props, state, dan return values. Dilarang menggunakan `any`; gunakan generics, discriminating union, atau `unknown` (contoh: `usePage<{ auth?: {...} }>()`, bukan `usePage<any>()`).
- **Shared Contracts**: Definisikan interface bersama untuk data entitas (misal: `SpjItem`, `AcuanItem`, `Sekolah`) dan ekspor untuk konsistensi antar-komponen.
- **Helper bersama**: Nama bulan (`BULAN_LIST`, `getNamaBulan`) dan format rupiah (`formatRupiah`) dari `resources/js/Utils/format.ts` — dilarang mendefinisikan ulang `bulanNames` lokal di halaman.

---

## 3. Prinsip SOLID & Clean Architecture

- **Single Responsibility (SRP)**: Setiap controller, model, dan komponen React hanya bertanggung jawab atas satu fungsi logis. Hindari komponen raksasa dengan memecah UI ke sub-komponen terfokus.
- **Open/Closed (OCP)**: Utamakan komposisi daripada modifikasi kode inti yang sudah stabil.
- **Liskov Substitution (LSP)**: Pastikan setiap variasi komponen atau turunan kelas mematuhi kontrak antarmuka dasarnya.
- **Interface Segregation (ISP)**: Buat interface props yang ramping dan spesifik untuk kebutuhan komponen pemanggil.
- **Dependency Inversion (DIP)**: Manfaatkan dependency injection via Laravel service container dan React component props.

---

## 4. Clean Code & DRY (Don't Repeat Yourself)

- **DRY (Don't Repeat Yourself)**: Sentralisasi logika kalkulasi (penjumlahan nominal, periksa status gembok, format rupiah) ke dalam helper, trait, atau custom hook. Hindari duplikasi kode antar-halaman.
- **Early Returns & Guard Clauses**: Gunakan guard clauses di awal fungsi/method untuk mereduksi nested if-else yang dalam.
- **Penamaan Deskriptif**: Gunakan nama variabel dan fungsi yang mencerminkan intensi (`isReportLocked`, `calculateShortage()`). Hindari singkatan ambigu.

---

## 5. Standar UI Halaman (Konsistensi Antar Modul)

Standar ini hasil audit UI seluruh halaman (Dashboard, Acuan, Rekapan, Cetak, Kode Barang, User, Log Aktivitas). Detail token & pola: `docs/design.md`.

1. **Komponen bersama wajib**: `Modal`, `ConfirmDialog`, `SearchInput`, `EmptyState`, `Pagination` dari `resources/js/Components/`. Dilarang modal ad-hoc `fixed inset-0`, `window.confirm()`/`alert()`, input search manual, atau sel kosong italic.
2. **Konfirmasi destruktif**: hapus/kunci/buka kunci/ACC selalu `ConfirmDialog`; aksi konstruktif (ACC) pakai `isDestructive={false}`.
3. **Guard diri-sendiri di UI**: tombol hapus/nonaktifkan disembunyikan untuk akun yang sedang login (validasi backend tetap ada).
4. **Lebar konten penuh**: wrapper halaman tanpa `max-w-* mx-auto`; padding hanya dari `main`.
5. **Aksesibilitas**: widget filter clickable = `<button aria-pressed>`; toggle expand-baris = `aria-expanded`; kontrol filter tanpa label visual = `aria-label`; tombol ikon = `aria-label`; setiap `<label>` punya `htmlFor` yang cocok dengan `id` input. **Teks** yang dibaca minimal `slate-500` (kontras 4.76:1); `slate-400` hanya untuk glyph/ikon dekoratif. Ukuran teks minimum `text-xs` (12px) — jangan `text-[11px]`.
6. **Tabel responsif**: tabel **5 kolom atau lebih** tidak boleh hanya `overflow-x-auto` (kolom aksi di ujung kanan tak terlihat). Wajib dua tampilan: daftar kartu `<ul className="md:hidden">` + tabel `<div className="hidden md:block overflow-x-auto">`. Kontrak ini dijaga `tests/Feature/BhpUiKontrakTest.php`; menambah halaman riwayat baru berarti menambah entri di data provider test itu.
7. **Target sentuh**: submit utama `min-h-11` (44px), tombol aksi/navigasi `min-h-10` (40px), aksi di dalam baris tabel `min-h-9` (36px). Tidak ada tombol < 24px.
8. **Tabel kosong**: render `<EmptyState>` (boleh dengan `action`), bukan baris `<td>Belum ada data</td>` di dalam tabel.
9. **Placeholder input**: setiap `<input>`/`<textarea>` non-date wajib punya `placeholder` berisi petunjuk format/batas nilai (mis. `Contoh: Lenovo ThinkPad`, `1–500`, `BOS / APBN / Hibah`), dan `Otomatis` untuk input `readOnly` bernilai dari server. Label tetap wajib; placeholder bukan pengganti label dan bukan nilai default. Dikecualikan: `select`, `date`, `checkbox`, `radio`, `file`, `hidden` — browser tidak merendernya. Detail: `docs/design.md` §5. Penjaga regresi: `tests/Feature/PencatatanBmUiKontrakTest.php`.
10. **Field wajib**: field yang divalidasi `required` di backend ditandai `FieldLabel ... required` (`resources/js/Components/FieldLabel.tsx`), bukan teks ` *` di dalam label, dan setiap form memuat satu `<WajibNote />`. Field bersyarat (`required_without`/`requiredIf`) tidak diberi asterisk — beri teks petunjuk. Detail: `docs/design.md` §5. Penjaga regresi: `tests/Feature/PencatatanBmUiKontrakTest.php`.

---

## 6. Standar Pengujian (Testing & Code Coverage)

- **Target Coverage**: Line coverage &ge; 80% per file dan total, di-enforce via gate `composer test-coverage` (gagal bila di bawah minimum). Status terakhir (2026-12-22): **96.5% total, semua file ≥ 80%**.
- **Uji file terkait saat iterasi**: saat memperbaiki revisi, jalankan hanya file test yang tersentuh (`php artisan test --compact tests/Feature/<Nama>Test.php`) atau satu kasus (`--filter=nama`). Suite penuh dan `composer test-coverage` dijalankan **sekali sebelum commit/merge**, bukan tiap perubahan — keduanya butuh ±5 dan ±10 menit. Bila proses dihentikan (SIGTERM/exit 143), hasilnya bukan lulus: ulangi file terkait.
- **Menjalankan Tes**:
  ```bash
  # Cepat (tanpa coverage) — pakai ini saat iterasi harian
  composer test

  # Gate coverage penuh (driver Xdebug/PCOV + --min=80) — wajib lulus sebelum merge
  composer test-coverage
  ```
  atau menjalankan file spesifik:
  ```bash
  php artisan test tests/Feature/PelaporanBmTest.php
  php artisan test --filter=test_multi_item_spk_and_input_realisasi_workflow
  ```
- **Struktur Test**:
  - `tests/Feature/`: alur HTTP end-to-end per modul (SPJ & Input Realisasi, Kode Barang + import XLSX, User Management, Password Expiry, Rekapan & Kunci, isolasi tenant, filter log aktivitas, edge-case index/export).
  - `tests/Unit/`: Fortify actions, relasi model, Gate super_admin & rate limiter.
- **Prinsip**: Gunakan database SQLite in-memory (sudah disetel di `phpunit.xml`). Untuk test feature, seed `PeranDanHakAksesSeeder` lalu buat user via `User::create` + `assignRole` mengikuti pola test existing. Untuk impor katalog kode barang, buat `.xlsx` in-test dengan `PhpSpreadsheet\Writer\Xlsx`. Untuk import CSV lain gunakan `UploadedFile::fake()->createWithContent()`; xlsx parser native (Acuan) tetap dibuat via `ZipArchive`.
- **Logika bergantung waktu**: jangan mengandalkan `date('n')`/jam sistem di test. Ekstrak perhitungan ke helper kecil ber-argumen opsional (contoh: `AcuanController::defaultBulan(?int)`, `DashboardController::bulanLapor(?int)`) lalu uji deterministik via reflection. Untuk cabang murni privat (parser, formatter), uji memakai `ReflectionMethod` alih-alih memaksa jalur HTTP.

---

## 7. Konvensi Alur Modul & Kontrol Akses (RBAC)

1. **Pemisahan Role**:
   - Operator Sekolah (`user` terikat `sekolah_id`): Hanya dapat melihat dan memanipulasi data sekolahnya sendiri. Tidak diizinkan mengakses data sekolah lain.
   - Admin KCD (`admin` tanpa `sekolah_id`): Memiliki akses pemantauan wilayah, rekapitulasi, penguncian/approval laporan, dan manajemen master data.
2. **Integritas Belanja Modal**:
    - Item barang SPJ yang dimasukkan ke laporan cetak dan rekapitulasi realisasi adalah yang memiliki row di `pelaporan_bm_realisasi` (status realisasi di-derive, tanpa kolom flag).
   - Cetak laporan harus melalui validasi pre-flight (`/pelaporan-bm/cetak/check`) untuk memastikan tidak mencetak data kosong.
   - Perubahan data pada bulan yang telah berstatus `disetujui` atau dikunci oleh KCD harus diblokir demi akuntabilitas audit.
3. **Standar Keamanan Autentikasi**:
   - Autentikasi menggunakan `username` unik tanpa dependensi email.
   - Password baru wajib rumit (`Password::min(8)->letters()->mixedCase()->numbers()->symbols()`).
   - Rotasi password wajib dilakukan tiap 90 hari melalui dedicated page `/ubah-password` yang diproteksi middleware `EnsurePasswordNotExpired`.

## 8. Batas Domain BM vs BHP (WAJIB)

BM (Belanja Modal) dan BHP (Barang Habis Pakai) adalah **domain berbeda** dalam
satu aplikasi. Lihat `docs/requirements/domain-boundaries.md`.

**Naming yang wajib dipatuhi:**

```text
App\Models\PelaporanBm\*        ↔  App\Models\DistribusiBhp\*
App\Http\Controllers\PelaporanBm\*  ↔  App\Http\Controllers\DistribusiBhp\*
resources/js/Pages/PelaporanBm/*    ↔  resources/js/Pages/DistribusiBhp/*
/pelaporan-bm/*                 ↔  /distribusi-bhp/*
preset tabel pelaporan_bm_*     ↔  preset tabel bhp_*
permission *-bm                 ↔  permission *-bhp
```

**Larangan (diuji oleh `BhpDomainBoundaryTest`):**

- Jangan menambahkan kolom/relasi BHP (mis. `stok_tereservasi`) ke model BM.
- Jangan memakai model BM (`Realisasi`, `Acuan`, `Spj`) untuk perhitungan BHP.
- Jangan memakai nomor/dokumen BHP untuk SPJ BM dan sebaliknya.
- Jangan memakai `status_kirim` BM sebagai status pengajuan BHP.
- Permission BM tidak otomatis memberi permission BHP, dan sebaliknya.

**Aturan implementasi BHP:**

- Semua mutasi stok **wajib** lewat `StokService` (jangan `update` jumlah stok langsung).
- Sumber dana (`BOS`/`BOPD`) wajib menjadi filter pada query stok/laporan.
- Operasi approve + generate dokumen dibungkus satu transaction; gunakan
  `StokService::applyApprove` (yang tidak membuka transaction sendiri) bila
  perlu digabung dengan langkah lain.
- Endpoint mutasi wajib dijaga middleware `permission:*-bhp`, dan aksi ber-tenant
  memanggil `resolveSekolahId` + cek kepemilikan record.
- Dokumen baru cukup ditambah sebagai `jenis` di tabel dokumen per dana
  (`bhp_{bos,bopd}_dokumen`); jangan membuat tabel baru per jenis dokumen
  kecuali ada alasan kuat.
- Tabel BHP dipisah fisik per sumber dana (`bhp_bos_*`/`bhp_bopd_*`); sumber
  dana implisit dari nama tabel. Selalu resolve tabel/binding lewat
  `App\Support\DistribusiBhp\SumberDana` (`tabel()`, `existsRule()`, `dengan()`)
  dan trait `HasSumberDanaTable` — jangan hardcode nama tabel.
- Endpoint yang menerima `sumber_dana` mengandalkan middleware
  `sumber-dana-bhp` (fail-closed: invalid → 422). Bila menetapkan konteks dana
  di service, pakai `SumberDana::dengan()` (restore otomatis), bukan
  `setAktif()` permanen.
- Validasi `exists` untuk record BHP wajib lewat `SumberDana::existsRule()`,
  bukan `exists:bhp_barang,id`. Nama tabel literal selalu menunjuk satu dana
  saja (default BOS), sehingga halaman BOPD menolak id yang sah dengan pesan
  "selected id is invalid". Penjaga: `BhpAksiPrefixSumberDanaTest`.
- Halaman BHP wajib memposting/mengirim ke route ber-prefix
  `/distribusi-bhp/{bos|bopd}/...`. Route flat memakai sumber dana aktif
  request, bukan sumber dana record.

### Alur pengajuan BHP: satu tombol, tanpa draft server

- Operator mengisi barang lalu langsung **Ajukan Pengajuan**; tidak ada tombol
  "Simpan Draft" dan tidak ada draft yang disimpan ke database.
- Isian diautosave ke `localStorage` per sumber dana, dipulihkan saat halaman
  dibuka lagi, dan hanya dihapus setelah `flash.success` diterima.
- `PengajuanController::store()` membuat pengajuan **dan** memanggil
  `StokService::submit()` dalam satu `DB::transaction`; stok kurang membatalkan
  seluruh transaksi dan dikirim sebagai `flash.error`.
- `index()` menyembunyikan `status = draft` dari riwayat. Jangan menghidupkan
  kembali alur draft tanpa membongkar autosave — dua mekanisme itu bertabrakan.
