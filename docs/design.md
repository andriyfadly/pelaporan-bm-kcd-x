# Design System & Panduan UI/UX — SI DIPTA Beu!

> Semua token di bawah diambil dari implementasi berjalan
> (`resources/js/Layouts/AppLayout.tsx`, komponen `resources/js/Components/`).
> Ikon: `lucide-react`. Tanpa library UI eksternal.

## 1. Prinsip Desain

1. **Peran jelas sejak bingkai**: sidebar berbeda untuk admin vs sekolah;
   pengguna tak pernah menebak haknya.
2. **Satu pola per masalah**: tabel + paginasi + filter yang sama di semua modul.
3. **Konfirmasi sebelum merusak**: hapus/kirim/kunci selalu via dialog.
4. **Jujur soal data kosong**: `EmptyState`, bukan tabel kosong; unduh kosong dicegah.
5. **Terbaca di lapangan**: kontras kuat, target sentuh cukup, responsif
   (sidebar → drawer di mobile).
6. **Satu sumber padding**: `main` di `AppLayout` pemilik padding halaman;
   komponen halaman tidak menambah padding horizontal sendiri.
7. **Anti-slop**: tak ada aksen dekoratif `border-l-4` pada kartu; garis sisi
   hanya untuk penanda menu aktif atau penanda **status baris data** yang
   memang perlu terlihat tanpa scroll horizontal (mis. baris
   "sudah disalurkan" di Buku Penyaluran).

## 2. Token Warna

| Token | Nilai | Pakai |
|-------|-------|-------|
| Primer | `#2563eb` (blue-600) | Menu aktif, tombol utama, link, badge aksi |
| Primer tua | `#1e3a8a` (blue-900) | Logo "SI DIPTA", judul brand |
| Primer muda | `#eff6ff` (blue-50) | Latar menu aktif |
| Aksen | `#f59e0b` (amber-500) | "Beu!" logo (font Yellowtail, miring −3°) |
| Latar app | `#f8fafc` (slate-50) | Background halaman |
| Teks | `slate-900` isi, `slate-500` sekunder, `slate-400` label | Hierarki teks |
| Sukses | `emerald-50/700` | Badge "Akses Sekolah", kekurangan = 0 |
| Bahaya | `red-600` + `red-50` hover | Logout, hapus |
| Header Excel | `DDEBF7` (biru muda) | Header tabel A8:Y9/Z9 file unduhan |

Menu aktif: `bg-[#eff6ff] text-[#2563eb] border-l-4 border-[#2563eb] rounded-l-none`.
Submenu aktif: teks bold + `bg-blue-50/50`.
Header kartu dan tombol utama memakai warna primer biru solid (`bg-blue-600`, hover `bg-blue-700`), bukan gradient.

## 3. Tipografi

- Keluarga: `font-sans` bawaan Tailwind.
- Logo: `font-black text-2xl uppercase tracking-tight` + sub `text-[8px]
  tracking-widest` ("SISTEM DIGITALISASI PELAPORAN ASET").
- Judul halaman: `font-bold text-base text-slate-800`.
- Label seksi: `text-[11px] font-bold uppercase tracking-wider text-slate-400`.
- Isi tabel: `text-sm`; submenu `text-[13.5px]`; meta `text-xs`/`text-[11px]`.

### Tipografi dokumen PDF

Dokumen cetak tidak memakai `text-*` Tailwind; satuannya milimeter dan point.

- Acuan `pencatatan-bm-kcd-x` mencetak sebagian dokumen lewat **TCPDF** (Sensus,
  KIR, kop surat) dan sebagian lewat **HTML browser** (label aset). TCPDF
  mengubah `Npx` menjadi `Npt` (1/72 inci, `pixelsToUnits()` dengan
  `imgscale = 1`), sedangkan DomPDF membaca `px` sebagai 1/96 inci
  (`vendor/dompdf/dompdf/src/Css/Style.php:1126`). Karena itu nilai acuan
  TCPDF **wajib ditulis `pt` dengan angka yang sama** di Blade; menulisnya
  sebagai `px` atau mengalikannya `0.75` membuat teks tercetak 25% lebih kecil.
- Template yang berasal dari HTML browser acuan (label aset) tetap memakai `px`.
- Kontrak ini dijaga `tests/Feature/PencatatanBmParityTest.php`
  (`test_tipografi_pdf_sama_dengan_acuan`), yang mencocokkan nilai `pt` eksak
  untuk Sensus/KIR/kop lalu menggagalkan setiap sisa `font-size` dalam `px`.
- Tabel lebar DomPDF tetap memakai lebar kolom persen berjumlah tepat `100%`
  tanpa `table-layout: fixed`; nilai mm acuan dikonversi ke persen dari total
  lebar acuan (320 mm untuk Buku Inventaris), bukan dari lebar kertas.
- **Laporan tabel lebar dipecah per 100 baris** (`PecahBarisPdf`) dan setiap
  tabel setelah yang pertama memakai `page-break-before: always`. DomPDF
  menaikkan memori hampir linear terhadap jumlah sel dalam satu tabel: 559 baris
  butuh 470 MB, 1.500 baris 2,1 GB. Pemecahan menurunkannya ~4× dengan biaya
  ±10% halaman tambahan. Angka dan alasannya di `.ai/rules/pencatatan-bm-pdf.md`.

## 4. Layout

```text
+--------+------------------------------------------------+
| Side   | Header sticky (h-20, blur, judul + sekolah + avatar)|
| bar    +------------------------------------------------+
| w-72 / | Main (p-6 lg:p-10)                             |
| w-20   |  + kartu filter + kartu tabel + Pagination      |
+--------+------------------------------------------------+
```

- Sidebar: fixed, collapsible (`w-72 ↔ w-20`), drawer + overlay di mobile
  (`lg:` breakpoint), tinggi `h-dvh` (bukan `h-screen`, agar tombol Logout tak
  terpotong chrome browser mobile). Grup: "Main Menu" → Dashboard, "Master Data"
  (dropdown), "Reports & Tools" → Laporan (admin) | "Menu Utama User" (sekolah).
- Header: tombol collapse (desktop) / hamburger (mobile), badge sekolah
  truncate `max-w-[260px]`, avatar inisial `bg-[#2563eb]`.
- **Footer app** (di `AppLayout`, bawah `main`, `flex-1` agar menempel dasar
  viewport): copyright "ASET KCD X - DISDIK JABAR" + versi aplikasi
  (`v1.0.0`, naikkan manual saat rilis), `text-[11px] text-slate-400`,
  menumpuk di mobile.
- Kartu: `bg-white rounded-xl border border-slate-200`.
- **Padding halaman hanya dari `main`** (`p-6 lg:p-10`). Wrapper halaman
  `space-y-*` **tanpa** padding horizontal dan **tanpa** `max-w-* mx-auto` —
  konten memenuhi lebar `main` di semua ukuran layar (lebar penuh konsisten
  antar modul, mulai Dashboard, Acuan, Rekapan, Cetak, User, Kode Barang,
  hingga Log Aktivitas).
- BHP memakai padding `main` `p-4 sm:p-6 lg:p-10` agar form di ponsel tetap
  memiliki ruang. Baris form barang ditumpuk sampai `xl`; kartu dashboard
  berubah dari satu kolom ke dua di `sm`, lalu empat di `xl`.
- **Breakpoint grid** (dashboard admin): kartu metrik `sm:grid-cols-3`; dua tabel
  monitoring `xl:grid-cols-2` (di `lg` 1024px dua tabel jadi terlalu sempit).
- **Tabel dalam kartu tinggi tetap**: pembungkus `max-h-[420px] overflow-y-auto
  overflow-x-auto`; tabel `min-w-[440px]` agar sticky `thead` tetap terbaca saat
  di-scroll horizontal di HP.
- **Split form + daftar** (mis. Kode Barang): `xl:grid-cols-12`
  (`xl:col-span-4` form upload/cari, `xl:col-span-8` daftar) — bukan `lg`,
  karena pada 1024px kolom kanan terlalu sempit untuk tabel.
- **Header halaman + aksi**: `flex flex-col md:flex-row justify-between
  items-start md:items-center gap-4` agar tombol turun ke bawah di mobile.
- **`min-w` tabel per halaman** (aturan praktis ± 100–130px per kolom):
  `min-w-[440px]` (3 kolom), `min-w-[640px]` (rekening 5 kolom),
  `min-w-[720px]` (6 kolom), `min-w-[760px]` (log 5 kolom berisi teks panjang),
  `min-w-[900px]` (user 8 kolom), `min-w-[1024px]` (acuan 10 kolom),
  `min-w-[1200px]` (log fisik 15 kolom). Setel sesuai jumlah kolom agar scroll
  horizontal, bukan kolom terkompresi.

## 5. Komponen (`resources/js/Components/`)

| Komponen | Props inti | Aturan pakai |
|----------|-----------|--------------|
| `Pagination` | `links`, `total?` | Selalu di bawah tabel; sembunyi bila ≤ 3 link; target sentuh 36px, wrap |
| `PeriodeFilter` | `path`, `periode`, `sumberDana`, `extra?` | Pemilih bulan/tahun laporan; full-width di mobile; mempertahankan tahun yang sedang dipilih dan posisi scroll; kontrol nonaktif selama pemuatan |
| `SearchInput` | `value`, `onChange`, `placeholder?`, `className?`, `ariaLabel?`, `debounceMs?` | Ikon Search + tombol clear + `aria-label` (fallback ke placeholder); gunakan `debounceMs={350}` untuk pencarian server-side (`router.get`) agar ketikan tidak tertimpa response XHR lama |
| `EmptyState` | `title?`, `description?`, `icon?`, `action?` | Data kosong / filter tak cocok; `action` untuk tombol ajakan (mis. "Tambah Barang Pertama") |
| `Modal` | `isOpen`, `onClose`, `title`, `maxWidth?`, `fullScreen?`, `closeDisabled?` | Form tambah/edit; `role="dialog"` + `aria-modal` + `aria-labelledby`, focus trap, focus restore, ESC, scroll lock; `onClose` disimpan di ref agar `useEffect` hanya bergantung pada `[isOpen]` (tidak mencuri fokus saat mengetik), fokus awal mengarah ke input aktif pertama di body modal (bukan tombol `X`). `maxWidth` = `sm`/`md`/`lg` (default)/`xl`/`2xl`/`3xl`/`4xl`; form dua kolom (Input/Edit Inventaris) memakai `4xl` agar field tidak terlipat |
| `ConfirmDialog` | `title`, `message`, `confirmText`, `isDestructive` | Hapus, kirim laporan, kunci, ACC, buka kunci, logout |
| `StatusBadge` | status | `draft`/`menunggu_approval`/`disetujui`/kunci |
| `FieldLabel` | `label`, `required?`, `htmlFor?`, `className?`, `children` | Pembungkus `<label>` + tanda `*` wajib; export `WajibNote` untuk keterangan `* wajib diisi` (§5, "Field wajib") |
| `CardStat` | label, nilai, ikon, `color?`, `subtext?` | Kartu metrik dashboard; padding `p-4` di mobile, `sm:p-5` di atasnya |
| `SekolahFilter` | `options`, `value` | Select sekolah native untuk admin KCD (target `min-h-10`, `aria` lewat `<label htmlFor>`); mengembalikan `null` bila daftar opsi kosong, sehingga otomatis tidak tampil bagi operator sekolah |

> **Wajib pakai komponen ini, jangan reinvent.** Halaman baru yang butuh modal,
> konfirmasi hapus, search box, atau empty state harus mengimpor dari
> `resources/js/Components/`. Dilarang `window.confirm()` (pakai
> `ConfirmDialog`), modal `fixed inset-0` ad-hoc (pakai `Modal`, yang sudah
> menangani ESC + scroll lock + fokus), atau input search manual (pakai
> `SearchInput`, tombol clear gratis).

### Konvensi kontrol form

- **Select**: `bg-white` eksplisit + `focus:ring-2 focus:ring-blue-500`.
- **Teks di atas latar berwarna** (§2): pakai shade teks dari hue latar (mis.
  `bg-blue-50` → `text-blue-900`/`text-blue-800`), bukan `text-slate-*` —
  slate di atas biru terlihat pudar dan gagal kontras.
- **Kotak info/panduan**: border penuh (`border border-{hue}-200`) + tint latar;
  jangan `border-l-4` dekoratif (lihat §1 butir 7).
- **Penanda status baris data** (mis. "sudah disalurkan" di Buku Penyaluran):
  boleh memakai aksen kiri `border-l-4` **hanya** bila statusnya harus terbaca
  tanpa scroll horizontal. Wajib disertai tint latar + badge teks, karena garis
  saja tidak terbaca screen reader.

#### Placeholder input

Setiap `<input>` dan `<textarea>` **non-date wajib punya `placeholder`**, walau
sudah punya `<label>`: label menyebut *apa* yang diisi, placeholder menunjukkan
*format atau batas* nilainya. Kontrak ini dijaga
`tests/Feature/PencatatanBmUiKontrakTest.php`
(`test_semua_input_non_tanggal_punya_placeholder`), yang memindai source seluruh
halaman `resources/js/Pages/PencatatanBm/` dan mengumpulkan pelanggaran sebagai
`berkas:baris`.

| Isi placeholder | Contoh | Pakai untuk |
|---|---|---|
| Contoh nilai | `Contoh: Lenovo ThinkPad`, `Contoh: 9000000` | teks/nominal yang bentuknya tidak jelas dari label |
| Batas nilai | `1–500`, `1–12` | input `number` dengan `min`/`max` |
| Pilihan yang lazim | `BOS / APBN / Hibah`, `Unit` | input teks bebas yang domainnya sempit |
| Petunjuk singkat | `Jumlah unit`, `Catatan (opsional)` | kolom tabel/kartu yang sempit, label sudah di header |
| `Otomatis` | input `readOnly` | nilai dari server (nomor register, nomor surat, kode BAST) |

Gaya teks: huruf kecil, singkat, tanpa titik akhir. Jangan mengulang label
(`placeholder="Keterangan"` pada field berlabel Keterangan tidak menambah
informasi) dan jangan memakai placeholder sebagai nilai default — nilai awal
tetap dari state, placeholder hilang begitu pengguna mengetik.

Yang **tidak** diberi placeholder, karena browser mengabaikan atributnya:

- `<select>` — tidak ada placeholder di HTML; menambah `<option value="">` palsu
  mengubah nilai yang dikirim ke server.
- `<input type="date">` (dan tipe picker lain) — Chromium/Safari/Firefox tidak
  merender placeholder di dalam kontrol tanggal.
- `type="checkbox"`, `type="radio"` — teksnya sudah ada di `<label>` pembungkus
  atau `aria-label`.
- `type="file"` — yang tampil nama berkas, bukan placeholder; beri `aria-label`
  dan utilitas `file:*` (§8).
- `type="hidden"` — tidak terlihat pengguna.

Tidak ada kelas warna placeholder khusus di repo; jangan menambahkannya.

#### Field wajib

Field yang divalidasi `required` di backend ditandai lewat komponen
`FieldLabel` (`resources/js/Components/FieldLabel.tsx`), bukan teks ` *` yang
ditempel ke label:

```tsx
<FieldLabel label="Volume" required htmlFor="input-volume">
    <input id="input-volume" type="number" min={1} max={500} placeholder="1–500" />
</FieldLabel>
```

- Asterisk dirender `<span className="text-rose-500" aria-hidden="true">`:
  `aria-hidden` mencegah screen reader membacanya sebagai karakter liar, dan
  sinyal wajib tetap datang dari pesan error per field yang sudah dirender.
- `text-rose-500` (bukan `text-rose-600` milik pesan error) — sama dengan
  penanda wajib di halaman cetak Pelaporan BM.
- Satu `<WajibNote />` per form menjelaskan arti tanda: `* wajib diisi`.
- **Field bersyarat tidak diberi asterisk**, cukup teks petunjuk (contoh Mutasi:
  `Pilih salah satu: Ruang Tujuan atau Penanggung Jawab.`), karena asterisk akan
  menyatakan wajib pada field yang justru boleh kosong.
- Jangan menambah atribut `required`/`aria-required` HTML pada kontrol yang
  belum punya: itu mengubah perilaku validasi browser, bukan hanya tampilan.

Dijaga `tests/Feature/PencatatanBmUiKontrakTest.php`
(`test_penanda_wajib_memakai_komponen_field_label`,
`test_halaman_berform_wajib_memakai_field_label`).

## 5a. Favicon, Ikon Aplikasi & Web Manifest

Aset brand diturunkan dari satu master: `public/images/logolog.jpeg` (1600×1600,
JPEG sRGB). Semua ikon digenerate dengan **ImageMagick** (`magick` CLI — mesin
yang sama dengan ekstensi PHP Imagick, yang belum aktif di mesin dev).

| Aset | Path | Ukuran |
|------|------|--------|
| Favicon multi-res | `public/favicon.ico` | 16/32/48/64 |
| Favicon PNG | `public/favicon-16x16.png`, `public/favicon-32x32.png` | 16, 32 |
| Apple touch icon | `public/icons/apple-touch-icon.png` | 180 |
| PWA icons | `public/icons/icon-{72,96,144,192,384,512}.png` | 72–512 |
| Windows tile | `public/icons/mstile-150x150.png` | 150 |
| Web manifest | `public/site.webmanifest` | — |

- Wajib punya `192` & `512` dengan `purpose: any`; `512` tambahan
  `purpose: maskable` untuk Android adaptive icon.
- `theme_color: #2563eb` (primer, §2) dan `background_color: #f8fafc` (latar app).
- `<head>` (`resources/views/app.blade.php`) memuat semua `<link>` favicon,
  `<link rel="manifest">`, `theme-color`, dan meta MS Tile.

**Regenerate** (bila master logo berubah):

```bash
SRC=public/images/logolog.jpeg
magick "$SRC" -resize 512x512 public/icons/icon-512.png
magick "$SRC" -resize 192x192 public/icons/icon-192.png
magick "$SRC" -resize 180x180 public/icons/apple-touch-icon.png
magick "$SRC" -resize 32x32  public/favicon-32x32.png
magick "$SRC" -resize 16x16  public/favicon-16x16.png
magick "$SRC" -define icon:auto-resize=16,32,48,64 public/favicon.ico
```

> Catatan: agar bisa generate via PHP, pasang ekstensi Imagick
> (`brew install php-imagick` / `pecl install imagick`) lalu restart Valet.

## 6. Pola UX per Modul

- **Pilih bulan dulu**: SPJ & Input Realisasi selalu lewat `PilihBulan`
  (pilihan terakhir diingat localStorage).
- **Form SPK**: sticky badge kategori, 3 seksi (dokumen → item accordion),
  live search katalog (debounce), draft autosave
  `draft_spj_barang_{sekolah}_{bulan}`, datalist history merk/sertifikat/satuan.
- **Alokasi realisasi**: checkbox item SPJ → simpan; edit via uncheck;
  tolak melebihi sisa dengan pesan nominal rupiah.
- **Kirim laporan**: tombol aktif hanya saat kekurangan = 0 → ConfirmDialog →
  flash success + status berubah.
- **Cetak/unduh**: pre-flight check → modal progres → file; kosong → modal
  alert + cegah unduh (cookie `download_status`).
- **Viewer log**: filter 6 dimensi, diff JSON dalam `<details>`,
  waktu `toLocaleString('id-ID')`.
- **Flash**: `success` hijau / `error` merah dari session, tampil tiap redirect.
- BHP memilih sumber dana lewat grup sidebar BOS/BOPD. Dashboard menampilkan
  statistik terpisah dan pintasan sesuai izin pengguna; Settings memiliki
  pemilih sumber dana sendiri. Penyedia dan divisi dipakai bersama lintas dana,
  tetapi penyedia tetap dimiliki per sekolah. Halaman master menampilkan
  `SekolahFilter` (select native, target 40px) untuk admin KCD; komponen yang
  sama tidak dirender untuk operator sekolah karena daftar opsinya kosong.
  Pemilih dana di bawah header menunjukkan dana aktif dan mempertahankan periode
  saat berganti laporan tanpa membawa UUID barang lintas dana. Sidebar memakai
  kelompok dokumen yang dapat dibuka; drawer mobile mendukung Escape dan fokus.
- Pengajuan memakai satu tombol **Ajukan Pengajuan** dengan konfirmasi.
  Isian disimpan di perangkat per sumber dana, hanya dibersihkan setelah
  berhasil. Error per baris tampil dekat isian; stok kurang mempertahankan
  seluruh form. Penyimpanan perangkat yang gagal diberi peringatan.
- Pemilihan barang pengajuan memakai modal fullscreen multi-pilih dengan
  pencarian nama/NUSP: katalog kiri, pilihan kanan; header dan tombol penerapan
  tetap terlihat sementara daftar di-scroll. Pada ponsel berganti tampilan
  Katalog/Terpilih. Tambahkan ke Pengajuan hanya menerapkan pilihan ke form
  utama. Jumlah/keperluan tetap diedit di form utama; batal tidak mengubahnya.
  Barang yang sudah ditambahkan atau stoknya kosong tidak dapat dipilih.
- Penerimaan memakai pemilih multi-barang fullscreen dengan pencarian nama/NUSP.
  Batal tidak mengubah form, barang tanpa stok boleh dipilih. Jumlah/harga tetap
  di form utama, subtotal dan total nilai terlihat sebelum simpan.
- Review memakai dialog fullscreen: jumlah permintaan/reservasi, keperluan,
  jumlah disetujui, dan aksi Sesuai Permintaan/Tidak Disetujui per barang.
  Footer keputusan tetap terlihat. ConfirmDialog menampilkan ringkasan jumlah
  dan 7 jenis dokumen transaksi; loading indeterminate mengikuti request server,
  bukan persentase buatan. Kontrol nonaktif selama pemrosesan.
  Batal mempertahankan jumlah/catatan; error membuka kembali review. Setelah
  sukses ada tautan Lihat Dokumen. Stok Opname tetap terpisah per periode.
- Dokumen memisahkan daftar siap unduh dari **Stok Opname Periode**. Arsip
  punya filter periode/semua periode dan `SekolahFilter` untuk admin; Stok
  Opname mandiri dibuat dari arsip dengan tanggal hari kerja. Dokumen transaksi
  lama yang belum tersedia tetap dapat dilengkapi tanpa menimpa yang sudah ada. **Unduh Semua PDF (ZIP)** menampilkan proses selama respons server,
  menolak klik berulang, dan mempertahankan halaman bila unduhan gagal.
  Satu PDF tetap memakai tautan native; ZIP diterima sebagai berkas, bukan respons
  Inertia. Pengguna baca-saja tidak mendapat aksi cetak/pembuatan.
- Kartu persediaan memakai form pilih barang yang dapat dikirim dengan Enter.
  Bila pilihan belum diterapkan, petunjuk menyebut barang yang masih menjadi
  sumber data dan unduhan. Filter periode mempertahankan barang yang sudah
  diterapkan; Tampilkan menerapkan pilihan baru. Ringkasan dan unduhan mengikuti data.
- **BHP — laporan stok**: kolom Fisik/Terpakai/Reservasi/Tersedia plus
  **Nilai (Rp)** dari sisa layer FIFO; harga satuannya = nilai / fisik nyata.
  Di bawah `md` angka yang sama tampil sebagai daftar kartu; rekonsiliasi
  default mengikuti bulan laporan.
- Rekonsiliasi menolak rentang bulan awal setelah bulan akhir. Daftar mobile
  menampilkan masuk, keluar, dan saldo tutup per bulan; anomali dapat dibuka
  seluruhnya melalui kontrol `details`.
- Import barang dan saldo awal memakai **Periksa Berkas → pratinjau → Simpan**.
  Pratinjau menampilkan dana/tahun, nilai sel, aksi, dan seluruh kesalahan dengan
  nomor baris Excel asli. Pratinjau tidak menyimpan data; berkas asli diperiksa
  ulang saat simpan atomik. File/pesan dipertahankan saat gagal, reset hanya sukses.
- Kode rekening menampilkan pilihan batch yang belum disimpan beserta aksi
  Simpan/Batalkan; paginasi nonaktif sampai pilihan disimpan atau dibatalkan.
  Mengganti kode barang pada form tambah tidak menghapus isian kode dan nama.
- Settings membedakan format default wajib dari override per jenis opsional.
  Data form mengikuti sumber dana yang dipilih; perpindahan dana nonaktif
  selama penyimpanan.

## 7. Format Data Tampilan

- Rupiah: `Rp 4.500.000` (`toLocaleString('id-ID')`, 0 desimal).
- Tanggal tabel: `d/m/Y`; input: `date` ISO; waktu log: lokal id-ID.
- Kota: `KABUPATEN X` / `KOTA X` (helper `formatKotaKab`, dipakai juga di Excel).
- Status kirim: `draft` (abu) → `menunggu_approval` (kuning) → `disetujui` (hijau);
  gembok visual saat `status_kunci`.

## 8. Aksesibilitas & Responsif

### Target sentuh

- Aksi utama ≥ 44px. Menu sidebar `py-3`; tombol ikon header (hamburger,
  collapse) `p-2.5` (≈40px) + ikon `w-5 h-5` — naik dari `p-2`.
- Tombol ikon **wajib** punya `aria-label` (mis. "Buka menu navigasi",
  "Perkecil sidebar"); jangan andalkan ikon saja.
- Pada halaman BHP, tombol, input non-checkbox/radio, select, dan tautan
  navigasi memiliki tinggi minimum 44px. Kontrol mempunyai outline fokus
  keyboard; animasi/transisi berhenti saat `prefers-reduced-motion: reduce`.
  Drawer mobile menutup setelah berpindah halaman BHP.

### State & ARIA

- Toggle drawer/hamburger: `aria-expanded={mobileOpen}` +
  `aria-controls="app-sidebar"`; `<aside id="app-sidebar">`.
- Dropdown sidebar (**Master Data**, **Laporan**, **Realisasi BM**,
  **Distribusi BHP**, **Pencatatan BM**): `aria-expanded` + `aria-controls` pada
  tombol, `id` pada panel, sidebar title pada tiap domain (**Realisasi BM**,
  **Distribusi BHP**, **Pencatatan BM**), serta `data-sidebar-section="expanded"`
  dan `data-sidebar-active="true"` pada wrapper agar sidebar otomatis menggulir
  ke section aktif yang expand saat pindah halaman, refresh, atau membuka drawer
  mobile. Pada tampilan sekolah, menu **Data Barang**, **Input Realisasi**, dan
  **Data Realisasi** dikelompokkan dalam collapse **Realisasi BM**.
- Seksi utama sidebar bersifat akordeon: membuka satu seksi menutup seksi utama
  lain yang sedang terbuka (termasuk saat pindah domain). Sub-grup BOS/BOPD di
  dalam Distribusi BHP tetap dapat terbuka bersamaan.
- Input berkas (`<input type="file">`): wajib beri border, background, dan
  utilitas `file:*` agar tombol pilih berkas terlihat jelas di Tailwind v4.
- Tampilan tanggal: jangan tampilkan ISO mentah; pakai helper
  `resources/js/Utils/format.ts` (`formatTanggalIndonesia`, `formatTanggalLengkap`,
  `formatTanggalTabel`, `formatTanggalWaktu`).
- Saat drawer mobile terbuka, scroll body dikunci (`document.body.style.overflow
  = 'hidden'`, reset di cleanup `useEffect`).
- `title` tooltip saat sidebar collapsed (ikon saja).
- Dialog: tutup via tombol + overlay; konfirmasi destruktif berwarna merah.
- **Widget/filter yang bisa diklik = tombol, bukan `div onClick`** — wajib
  `<button type="button">` + `aria-pressed` saat bersifat toggle (contoh:
  widget filter TUNTAS/BELUM di Rekapan). Supaya bisa dijangkau keyboard dan
  status filter terbaca screen reader.
- **Toggle expand-baris tabel** (+/− rincian): `aria-expanded` +
  `aria-label` deskriptif (mis. "Lihat rincian uraian 5.2.3"), target sentuh
  minimal `w-6 h-6`.
- **Kontrol filter tanpa label visual** (select, `input type="date"`):
  wajib `aria-label` eksplisit (contoh: Log Aktivitas — "Filter aksi",
  "Tanggal mulai").
- **Toggle password** (mata terbuka/tertutup): `aria-label` dinamis +
  `aria-pressed={showPassword}`.
- **Guard aksi pada diri sendiri di level UI**: tombol destruktif (hapus,
  nonaktifkan) disembunyikan untuk akun yang sedang login — jangan andalkan
  `alert()` setelah klik; validasi backend tetap wajib.
- Placeholder/glyph redup minimal `text-slate-400` (slate-300 di atas putih
  hanya 2:1, gagal AA).
- **Placeholder input**: wajib pada setiap `<input>`/`<textarea>` non-date
  (§5, "Placeholder input") — petunjuk format/batas nilai, bukan pengganti
  `<label>` dan bukan nilai default. `select`, `date`, `checkbox`, `radio`,
  `file`, dan `hidden` dikecualikan karena browser tidak merendernya.
- **Field wajib**: tanda `*` hanya lewat `FieldLabel required`, satu
  `<WajibNote />` per form; field bersyarat cukup teks petunjuk (§5, "Field
  wajib").

### Responsif

- **Tabel 5 kolom atau lebih**: jangan hanya `overflow-x-auto`. Wajib dua
  tampilan — daftar kartu `<ul className="md:hidden divide-y">` untuk ponsel dan
  tabel di dalam `<div className="hidden md:block overflow-x-auto">`. Alasannya
  praktis: kolom aksi ada di ujung kanan, jadi di ponsel pengguna harus menggeser
  tabel ke samping untuk menemukan tombol. Pola ini dipakai seluruh modul
  Distribusi BHP dan dijaga `BhpUiKontrakTest`.
- Tabel **8+ kolom** (Buku Penerimaan, rekonsiliasi bulanan) tetap scroll
  horizontal di desktop karena memadatkan kolom lebih buruk, tetapi tetap wajib
  punya ringkasan/daftar mobile.
- Grid tidak boleh turun ke kolom terlalu sempit: pakai breakpoint `sm`/`xl`
  sesuai §4, bukan `md`/`lg` yang memadatkan konten.
- Split form+daftar memakai `xl:` (§4); header halaman menumpuk di mobile
  (`flex-col md:flex-row`).
- Panel status dengan `min-w-[240px]` hanya di `md:` ke atas; di mobile
  `w-full`.
- Aksi ikon-only di dalam tabel: `aria-label` deskriptif (mis.
  `` `Hapus kode ${item.kode_barang}` ``) + `title`; target sentuh `min-h-9`.
- Kontras teks primer ≥ 4.5:1 di atas putih (slate-500 ke atas untuk teks kecil);
  teks di atas tint berwarna pakai shade hue yang sama (§5).

### Ukuran teks & kontras

| Elemen | Nilai |
|---|---|
| Submit utama / aksi utama | `min-h-11` (44px) |
| Tombol aksi, navigasi, paginator | `min-h-10` (40px) |
| Aksi di dalam baris tabel | `min-h-9` (36px) |
| Ukuran teks minimum | `text-xs` (12px) |
| Teks sekunder yang dibaca | `text-slate-500` (4.76:1 pada putih) |
| Ikon/glyph dekoratif | `text-slate-400` boleh |

`text-slate-400` sebagai **warna teks** hanya mencapai 2.56:1 dan gagal WCAG AA.
Dulu dipakai untuk heading seksi, satuan barang, dan keterangan tabel; semuanya
sudah dinaikkan ke `slate-500`. Jangan turunkan lagi saat mengubah halaman.

## 9. Yang Belum / Batasan Diketahui

- Mode gelap belum ada (seluruh token terang).
- Notifikasi: toast Sonner (`<Toaster richColors position="top-right" closeButton>`) dipicu dari `flash.success`/`flash.error` via event `router.on('success')` di `app.tsx` — tampil sekali per kunjungan, tanpa notifikasi real-time.
- Bahasa tunggal Indonesia; format angka/tanggal id-ID hardcode.
- Avatar = inisial huruf (tanpa foto profil).
- PDF: DomPDF hanya mendukung satu margin `@page` (tanpa `@page :first` dan
  tanpa counter `pages` bawaan). Acuan Buku Inventaris memakai header tabel
  55 mm di halaman pertama dan 26 mm di halaman lanjutan
  (`buku_inventaris_pdf.php:145,220`). Di sini margin atas 12 mm, judul ditarik
  -2 mm, dan tabel diberi jarak 17,5 mm sehingga judul mulai 10 mm dan header
  tabel 55 mm; header halaman lanjutan mulai 12 mm. Footer `Halaman n/N`
  digambar lewat `page_script()` setelah `render()`, sekitar 10 mm dari tepi
  bawah. Batas renderer yang tersisa hanya pemindahan baris terakhir, bukan
  pilihan desain; detail di `docs/parity-pencatatan-bm.md` §2.

## 10. Checklist Desain untuk Kontributor

- [ ] Warna baru? Pakai token tabel §2 (jangan hex bebas).
- [ ] Halaman tabel baru? Kartu filter + tabel + `Pagination` + `EmptyState`.
- [ ] Modal / konfirmasi / search / empty state? Impor komponen §5, jangan tulis ulang.
- [ ] Aksi merusak? Wajib `ConfirmDialog` (`isDestructive` untuk hapus).
- [ ] Menu baru? Tambah di grup yang tepat + state aktif `currentPath`.
- [ ] Padding horizontal hanya di `main`; wrapper halaman tanpa `p-*` dan
      tanpa `max-w-* mx-auto` sendiri (konten lebar penuh, §4).
- [ ] Tabel 5+ kolom? Beri `min-w` skala §4 di dalam `overflow-x-auto`.
- [ ] Split form+daftar? Pakai `xl:grid-cols-12`, bukan `lg`.
- [ ] Widget/filter clickable? `<button>` + `aria-pressed` (bukan `div onClick`).
- [ ] Toggle expand-baris? `aria-expanded` + `aria-label`.
- [ ] Filter tanpa label visual (select/date)? `aria-label` eksplisit.
- [ ] Input/textarea baru? Beri `placeholder` petunjuk format/batas nilai
      (`Otomatis` untuk `readOnly` dari server); `select`/`date`/`checkbox`/
      `radio`/`file`/`hidden` dikecualikan (§5).
- [ ] Tombol ikon baru? Beri `aria-label` + `title`; toggle dropdown beri `aria-expanded`.
- [ ] Teks di atas tint berwarna? Pakai shade hue yang sama, bukan `slate-*`.
- [ ] Teks/glyph redup minimal `slate-400` (bukan `slate-300`).
- [ ] Kartu metrik tanpa `border-l-4` dekoratif (pakai border penuh / warna teks).
- [ ] Penanda status baris (jika ada) memakai aksen kiri **+** tint + badge teks, bukan garis saja.
- [ ] `npx tsc --noEmit` hijau; tanpa `any` (aturan `docs/guidelines.md`).
