# Peta Legacy, Rute, dan Halaman Pencatatan BM

Referensi tunggal untuk modul **Pencatatan BM (inventaris aset)**: dari mana
kode ini berasal, rute apa yang ada, halaman apa yang dibuka, dan dokumen cetak
apa yang dihasilkan. Menjawab pertanyaan "file legacy mana yang menjadi halaman
ini?" tanpa membuka dua repo.

Kontrak perilaku ada di `docs/parity-pencatatan-bm.md` (matriks kolom/label/aksi
+ selisih yang disengaja). Dokumen ini hanya **peta**: tidak mengulang isi
matriks, tidak menyatakan paritas.

> **Dua repo acuan, peran berbeda.**
> - `../pencatatan-bm-kcd-x/` — **acuan paritas** modul Pencatatan BM (PHP native
>   + mysqli, 40 file). Kolom, label, urutan, dan rumus diambil dari sini.
>   Warna, font layar, dan komponen **tidak** disalin: gaya visual tetap
>   `docs/design.md`. Test `PencatatanBmParityTest` membaca source-nya langsung.
> - `legacy/` — acuan modul **Pelaporan BM** (SPJ, realisasi, rekapan, cetak
>   BM). Tidak mengatur Pencatatan BM; satu-satunya titik sentuh adalah
>   `legacy/ajax_cari_barang.php` sebagai asal endpoint pencarian kode barang.

---

## 1. Ringkasan Angka

| Hal | Jumlah |
|---|---|
| Rute di bawah `/pencatatan-bm` | **54 entri method+URI** (47 path unik — beberapa path punya GET dan PUT/DELETE) |
| Controller | 14 (`app/Http/Controllers/PencatatanBm/`) |
| Service | 9 kelas (`app/Services/PencatatanBm/`): `DokumenInventarisService`, `MutasiInventarisService`, `PendaftaranInventarisService`, `SinkronisasiInventarisService`, `RegisterKronologisService`, `NomorDokumenInventarisService`, `NomorDokumenGuard`, `QrLabelService`, `SyncResult` |
| Halaman Inertia (`resources/js/Pages/PencatatanBm/`) | 14 |
| Template Blade (`resources/views/pencatatan-bm/`) | 11 + 3 partial |
| File acuan (`../pencatatan-bm-kcd-x/*.php`) | 40 |
| File test yang menyentuh modul | 35 (`tests/Feature/Inventaris*` 28, `PencatatanBm*` 4, `KodeBarang*` 3, plus `PdfPenandatanganSourceTest`, `SecurityHardeningTest`) |

Permission: `lihat-pencatatan-bm`, `kelola-inventaris-bm`, `mutasi-inventaris-bm`,
`proses-pengembalian-bm`, `cetak-inventaris-bm`, `sinkronisasi-inventaris-bm`,
plus `kelola-ruang-bm`/`kelola-pegawai-bm`/`kelola-jabatan-bm`/
`kelola-penugasan-pegawai-bm` untuk master data. Matriks per role:
`docs/security.md` §Pencatatan BM.

---

## 2. Rute per Halaman

`GET` yang merender halaman Inertia ditandai **PAGE**; `GET` yang mengirim berkas
ditandai **FILE**; sisanya mutasi/JSON.

### 2.1 Dashboard — `pencatatan-bm.dashboard`

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/pencatatan-bm` | `DashboardController::index` | `lihat-pencatatan-bm` |
| GET | `/pencatatan-bm/statistik` | `DashboardController::statistik` | `lihat-pencatatan-bm` (JSON) |
| GET | `/pencatatan-bm/kondisi/{B,RR,RB,H}` | `DashboardController::rincian` | `lihat-pencatatan-bm` (JSON; `whereIn` kode) |

**Halaman:** `PencatatanBm/Dashboard.tsx` — 5 kartu (`Total Barang (Unit)`,
`Kondisi Baik`, `Rusak Ringan`, `Rusak Berat`, `Barang Hilang`); kartu kondisi
membuka modal rincian 6 kolom.

### 2.2 Konsol Data Barang — `pencatatan-bm.data-barang.*`

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/pencatatan-bm/data-barang` | `DataBarangController::index` | `lihat-pencatatan-bm` |
| PUT | `/pencatatan-bm/data-barang/{unit}` | `DataBarangController::update` | `kelola-inventaris-bm` |

Halaman ini meniru konsol `data_barang.php` acuan: daftar satu baris per
pembelian (7 kolom, urut `id DESC`) dengan modal yang hanya mengubah
`keadaan_perolehan`, `harga_satuan`, dan `keterangan`; hapus memakai tombol yang
sama dengan daftar inventaris (`inventaris.destroy`, soft-delete + renumber).
Acuan tidak menautkan halaman ini dari menu mana pun, jadi sidebar di sini juga
tidak menambah entri.

### 2.3 Data Barang Inventaris — `pencatatan-bm.inventaris.*`

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/pencatatan-bm/inventaris` | `InventarisController::index` | `lihat-pencatatan-bm` |
| GET | `/pencatatan-bm/inventaris/{unit}` | `InventarisController::show` | `lihat-pencatatan-bm` |
| GET | `/pencatatan-bm/inventaris/{unit}/kartu` | `InventarisController::kartu` | `lihat-pencatatan-bm` (FILE, PDF) |
| GET | `/pencatatan-bm/inventaris/register-berikutnya` | `InventarisController::nextRegister` | `kelola-inventaris-bm` (JSON) |
| GET | `/pencatatan-bm/inventaris/cari-kode-barang` | `InventarisController::cariKodeBarang` | `kelola-inventaris-bm` + `throttle:120,1` (JSON) |
| POST | `/pencatatan-bm/inventaris` | `PendaftaranInventarisController::store` | `kelola-inventaris-bm` |
| PUT | `/pencatatan-bm/inventaris/{unit}` | `InventarisController::update` | `kelola-inventaris-bm` |
| PUT | `/pencatatan-bm/inventaris/{unit}/kondisi` | `InventarisController::updateKondisi` | `kelola-inventaris-bm` |
| DELETE | `/pencatatan-bm/inventaris/{unit}` | `InventarisController::destroy` | `kelola-inventaris-bm` |
| POST | `/pencatatan-bm/inventaris/{unit}/foto` | `UnitInventarisController::storeFoto` | `kelola-inventaris-bm` |
| GET | `/pencatatan-bm/foto/{foto}` | `UnitInventarisController::foto` | (FILE, tanpa permission modul) |

**Halaman:** `PencatatanBm/Inventaris/Index.tsx` (10 kolom + modal manual/edit +
modal kondisi terpaginasi 10 unit), `Inventaris/Show.tsx` (detail unit + rentang).

Route order wajib: `/inventaris/register-berikutnya` dan
`/inventaris/cari-kode-barang` **sebelum** `/inventaris/{unit}`, kalau tidak
keduanya tertangkap sebagai `{unit}`.

### 2.3 Impor Inventaris — `pencatatan-bm.inventaris.{import,verifikasi,template}`

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| POST | `/pencatatan-bm/inventaris-import` | `PendaftaranInventarisController::import` | `kelola-inventaris-bm` + `throttle:10,1` |
| GET | `/pencatatan-bm/inventaris-import/verifikasi` | `PendaftaranInventarisController::halamanVerifikasi` | `kelola-inventaris-bm` |
| GET | `/pencatatan-bm/inventaris-import/batalkan` | `PendaftaranInventarisController::batalkanVerifikasi` | `kelola-inventaris-bm` |
| POST | `/pencatatan-bm/inventaris-import/simpan` | `PendaftaranInventarisController::simpanVerifikasi` | `kelola-inventaris-bm` + `throttle:10,1` |
| POST | `/pencatatan-bm/inventaris-import-langsung` | `PendaftaranInventarisController::importLangsung` | `kelola-inventaris-bm` + `throttle:10,1` |
| GET | `/pencatatan-bm/inventaris-template` | `PendaftaranInventarisController::template` | `kelola-inventaris-bm` + `throttle:30,1` (FILE, XLSX) |
| GET | `/pencatatan-bm/inventaris-template-langsung` | `PendaftaranInventarisController::templateLangsung` | `kelola-inventaris-bm` + `throttle:30,1` (FILE, XLSX) |

**Halaman:** `PencatatanBm/Inventaris/Verifikasi.tsx` — verifikasi per item
(`Bahan`, `Asal Perolehan`, `Kondisi Barang` wajib) sebelum menulis.

Alur verifikasi: `POST import` hanya **mem-parse** dan menyimpan baris ke session;
tidak ada baris yang ditulis. Penulisan terjadi di `POST simpan` dalam satu
transaksi.

Jalur kedua (paritas `proses_import_langsung.php`): `POST inventaris-import-langsung`
membaca template 11 kolom (`Sumber Perolehan`, `Bahan`, dst.) dan menulis seluruh
berkas dalam satu transaksi, tanpa halaman verifikasi. Template diunduh dari
`GET inventaris-template-langsung`.

### 2.4 Buku Penyaluran — `pencatatan-bm.penyaluran.*`

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/pencatatan-bm/penyaluran` | `PenyaluranController::index` | `lihat-pencatatan-bm` |
| GET | `/pencatatan-bm/penyaluran/riwayat` | `PenyaluranController::riwayat` | `cetak-inventaris-bm` (JSON) |
| POST | `/pencatatan-bm/penyaluran` | `PenyaluranController::storeMassal` | `mutasi-inventaris-bm` |
| POST | `/pencatatan-bm/penyaluran/reset-massal` | `PenyaluranController::resetMassal` | `mutasi-inventaris-bm` |
| POST | `/pencatatan-bm/penyaluran/penerima-massal` | `PenyaluranController::ubahPenerimaMassal` | `mutasi-inventaris-bm` |
| GET | `/pencatatan-bm/rekap-penyaluran` | `RekapPenyaluranController::unduh` | `cetak-inventaris-bm` (FILE, PDF) |

**Halaman:** `PencatatanBm/Penyaluran/Index.tsx` — header 2 tingkat 11 kolom,
grid **1 baris = 1 unit**, draft `localStorage` (`penyaluranDrafts`).
Badge kondisi fisik (`B`, `RR`, `RB`) tampil di samping No.Reg pada tabel dan kartu ponsel.
**Blade:** `pencatatan-bm/rekap-penyaluran.blade.php`.

Satu unit gagal → seluruh request rollback (bukan "lewati baris" seperti acuan;
tercatat `docs/parity-pencatatan-bm.md` §2).

### 2.5 Mutasi — `pencatatan-bm.mutasi.*`

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/pencatatan-bm/mutasi` | `MutasiController::index` | `lihat-pencatatan-bm` |
| POST | `/pencatatan-bm/mutasi/{unit}` | `MutasiController::store` | `mutasi-inventaris-bm` |

**Halaman:** `PencatatanBm/Mutasi/Index.tsx`. Tidak ada padanan di acuan
(fitur aplikasi ini; §2).

### 2.6 Pengembalian — `pencatatan-bm.pengembalian.*`

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/pencatatan-bm/pengembalian` | `PengembalianController::index` | `lihat-pencatatan-bm` |
| POST | `/pencatatan-bm/pengembalian` | `PengembalianController::store` | `proses-pengembalian-bm` |

**Halaman:** `PencatatanBm/Pengembalian/Index.tsx` — 9 kolom dengan tanggal salur;
metode sebagian hanya untuk banyak unit, history per unit fisik dan unduh ulang BA.
Modal **Generate BA Pengembalian** menampilkan nomor BA otomatis (read-only) dan
pesan galat bila kode klasifikasi surat belum diisi (prop `nomorPengembalianError`).

### 2.7 Data Pengguna Barang — `pencatatan-bm.pengguna.index`

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/pencatatan-bm/pengguna` | `DataPenggunaController::index` | `lihat-pencatatan-bm` |

**Halaman:** `PencatatanBm/Pengguna/Index.tsx` — 8 kolom, **satu baris per
transaksi penyaluran** (bukan per unit). Grup per pegawai, register rentang,
`VOL` = ukuran batch, `Waktu Penyaluran` dari BAST yang memuat unit itu.

### 2.8 Dokumen — `pencatatan-bm.dokumen.*`

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/pencatatan-bm/dokumen` | `DokumenInventarisController::index` | `cetak-inventaris-bm` |
| GET | `/pencatatan-bm/dokumen/kir` | `DokumenInventarisController::kir` | `cetak-inventaris-bm` (FILE, inline) |
| GET | `/pencatatan-bm/dokumen/sensus` | `DokumenInventarisController::sensus` | `cetak-inventaris-bm` (FILE, inline) |
| GET | `/pencatatan-bm/dokumen/{dokumen}/pdf` | `DokumenInventarisController::pdf` | `cetak-inventaris-bm` (FILE, attachment) |
| POST | `/pencatatan-bm/dokumen/bast-baris` | `DokumenInventarisController::bastBaris` | `cetak-inventaris-bm` |
| POST | `/pencatatan-bm/dokumen/fakta-integritas/{pegawai}` | `DokumenInventarisController::faktaIntegritas` | `cetak-inventaris-bm` |
| POST | `/pencatatan-bm/dokumen/surat-pengembalian-pegawai/{pegawai}` | `DokumenInventarisController::suratPengembalianPegawai` | `cetak-inventaris-bm` (FILE, inline) |
| GET | `/pencatatan-bm/penomoran/{bast,fakta_integritas,pengembalian}` | `PenomoranController::pratinjau` | `cetak-inventaris-bm` (JSON) |

**Halaman:** `PencatatanBm/Dokumen/Index.tsx` — KIR per ruang (4 penanda tangan,
maks 3, minimal 2), dengan nama pejabat dan kondisi fisik terbaru.

Route order: `/dokumen/{dokumen}/pdf` **paling akhir** di grup dokumen, setelah
`/dokumen/kir`, `/dokumen/sensus`, `/dokumen/buku-inventaris`.

### 2.9 Buku Inventaris (halaman filter + PDF)

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/pencatatan-bm/buku-inventaris` | `DokumenInventarisController::halamanBukuInventaris` | `cetak-inventaris-bm` |
| GET | `/pencatatan-bm/dokumen/buku-inventaris` | `DokumenInventarisController::bukuInventaris` | `cetak-inventaris-bm` (FILE, inline) |

**Halaman:** `PencatatanBm/BukuInventaris/Index.tsx` (`Tanggal Laporan`, `Tahun
Perolehan`, preview `Kepala Sekolah`, tombol `GENERATE LAPORAN PDF` sebagai
`<a target="_blank">`, bukan Inertia `<Link>`).

**PDF:** F4 landscape dengan 18 kolom. Tabel dimulai setelah identitas sekolah,
judul kolom berulang di halaman lanjutan, harga rata kiri seperti acuan, dan
nomor halaman `Halaman n/N` tercetak di tengah bagian bawah.

### 2.10 Labeling — `pencatatan-bm.label.*`

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/pencatatan-bm/label` | `UnitInventarisController::halaman` | `cetak-inventaris-bm` |
| POST | `/pencatatan-bm/label-cetak` | `UnitInventarisController::cetakMassal` | `cetak-inventaris-bm` (HTML print 2-up) |
| GET | `/pencatatan-bm/label/{unit}/pdf` | `UnitInventarisController::label` | `cetak-inventaris-bm` (HTML print) |
| GET | `/pencatatan-bm/label/{unit}/qr` | `UnitInventarisController::qr` | `cetak-inventaris-bm` (FILE, SVG) |

**Halaman:** `PencatatanBm/Label/Index.tsx` — panel cari + filter tahun +
`Pilih Semua yang Tampil` + `Kembali` + `Cetak Label Terpilih`.

### 2.11 Rekapan BA — `pencatatan-bm.berita-acara.*`

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/pencatatan-bm/berita-acara` | `BeritaAcaraController::index` | `cetak-inventaris-bm` |
| GET | `/pencatatan-bm/berita-acara/export` | `BeritaAcaraController::export` | `cetak-inventaris-bm` + `throttle:30,1` (FILE, XLSX) |
| PUT | `/pencatatan-bm/berita-acara/{dokumen}` | `BeritaAcaraController::update` | `cetak-inventaris-bm` |
| DELETE | `/pencatatan-bm/berita-acara/{dokumen}` | `BeritaAcaraController::destroy` | `cetak-inventaris-bm` |

**Halaman:** `PencatatanBm/BeritaAcara/Index.tsx` — 9 kolom, status `Selesai`
(nomor surat terbit otomatis; endpoint koreksi/batal tetap tersedia untuk audit
tetapi sengaja tidak dipanggil UI).

### 2.12 Sinkronisasi — `pencatatan-bm.sinkronisasi.*`

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/pencatatan-bm/sinkronisasi` | `SyncController::index` | `sinkronisasi-inventaris-bm` |
| POST | `/pencatatan-bm/sinkronisasi` | `SyncController::store` | `sinkronisasi-inventaris-bm` + `throttle:10,1` |

**Halaman:** `PencatatanBm/Sinkronisasi/Index.tsx`. Hanya `super_admin`
(seed). Tidak ada padanan acuan (§2).

### 2.13 Publik — Kartu Barang (di luar `/pencatatan-bm`, tanpa login)

| Method | Path | Controller::method | Middleware |
|---|---|---|---|
| GET | `/kartu-barang/{unit}` | `InventarisController::kartuPublik` | `throttle:60,1`, **tanpa `auth`** |

**Blade:** `pencatatan-bm/kartu-publik.blade.php`. Tujuan pindai QR label
fisik; unit `dihapus_manual`/`dihapus_koreksi` → 404. Tidak memuat NIP, nama
penerima, atau data penyaluran.

---

## 3. Dokumen Cetak (Blade + Service)

Semua PDF dibuat `DokumenInventarisService` (DomPDF). Kolom `Kertas` =
`F4 = [0,0,609.45,935.43]`, `F4_LANDSCAPE = [0,0,935.43,609.45]`.

| Blade | Service method | Kertas | Cara kirim | Dipicu dari |
|---|---|---|---|---|
| `pencatatan-bm.kir` | `kirRuang()` | F4 landscape | `stream()` inline | `GET /dokumen/kir` |
| `pencatatan-bm.sensus` | `sensus()` | F4 landscape | `stream()` inline | `GET /dokumen/sensus` |
| `pencatatan-bm.buku-inventaris` | `bukuInventaris()` | F4 landscape | `stream()` inline | `GET /dokumen/buku-inventaris` |
| `pencatatan-bm.bast` | `bastBaris()` | F4 | `download()` | `POST /dokumen/bast-baris` dari Buku Penyaluran |
| `pencatatan-bm.fakta-integritas` | `faktaIntegritas()` | F4 | `download()` | `POST /dokumen/fakta-integritas/{pegawai}` |
| `pencatatan-bm.berita-acara-pengembalian` | `pengembalian()` | F4 | `download()` | `POST /pengembalian` |
| `pencatatan-bm.surat-pengembalian` | `suratPengembalian()` | F4 | **`stream()` inline** | `POST /dokumen/surat-pengembalian-pegawai/{pegawai}` |
| `pencatatan-bm.label` | `labelUnit()` / `labelMassal()` | 21,5×33 cm | HTML + `window.print()` | `GET /label/{unit}/pdf`, `POST /label-cetak` |
| `pencatatan-bm.rekap-penyaluran` | `RekapPenyaluranController::unduh` | F4 landscape | `stream()` | `GET /rekap-penyaluran` |
| `pencatatan-bm.kartu-barang` (`kartu-barang.blade.php`) | `InventarisController::kartu` | F4 | `download()` | `GET /inventaris/{unit}/kartu` |
| `pencatatan-bm.kartu-publik` | (Blade HTML biasa) | — | HTML | `GET /kartu-barang/{unit}` |

Label memakai HTML yang dicetak lewat `window.print()` (`cetak_label.php:352`),
termasuk saat massal; tidak ada berkas PDF label lagi.

Partial bersama: `partials/kop.blade.php` (kop 6 dokumen, 14/10 pt),
`partials/gaya.blade.php` (gaya dokumen bernarasi, Times 11 pt, `p { margin: 0 }`),
`partials/ttd.blade.php` (blok tanda tangan).

Aturan satuan/typografi: `docs/design.md` §3 Tipografi dokumen PDF. Ringkasnya —
nilai acuan TCPDF ditulis `pt` dengan angka yang sama; label aset tetap `px`
karena acuannya HTML browser.

---

## 4. Pemetaan File Acuan → Halaman Target

"Dipakai" = menu/halaman yang dijangkau pengguna. "Pendukung" = dipanggil halaman
lain (include/modal/endpoint) dan tidak punya halaman sendiri.

| File acuan (`../pencatatan-bm-kcd-x/`) | Peran | Target |
|---|---|---|
| `index.php` | Dashboard + sidebar | `PencatatanBm/Dashboard.tsx`, `Layouts/AppLayout.tsx` (nav `nav-pencatatan`, `nav-pencatatan-user`) |
| `import_barang.php` | Data Barang Inventaris | `PencatatanBm/Inventaris/Index.tsx`, `InventarisController` |
| `edit_kondisi_unit.php` | Modal kondisi per unit (pendukung) | `Inventaris/Index.tsx` modal `EDIT KONDISI BARANG PER UNIT`, `InventarisController::updateKondisi` |
| `preview_import.php` | Verifikasi impor | `PencatatanBm/Inventaris/Verifikasi.tsx`, `PendaftaranInventarisController::halamanVerifikasi` |
| `simpan_import.php` | Penulisan impor (pendukung) | `PendaftaranInventarisController::simpanVerifikasi` |
| `buku_salur.php` | Buku Penyaluran | `PencatatanBm/Penyaluran/Index.tsx`, `PenyaluranController` |
| `buku_salur_pdf.php` | Rekap Penyaluran PDF | `pencatatan-bm/rekap-penyaluran.blade.php` |
| `pengaturan.php` | Kode klasifikasi surat (`pengaturan_surat`) | Kolom `Kode Klasifikasi Surat` di `MasterData/ProfilSekolah/Edit.tsx`; `InventarisPengaturanSuratTest` |
| `pengembalian.php` | Pengembalian | `PencatatanBm/Pengembalian/Index.tsx`, `PengembalianController` |
| `cetak_pengembalian.php` | PDF BA Pengembalian (pendukung) | `pencatatan-bm/berita-acara-pengembalian.blade.php` |
| `data_pengguna.php` | Data Pengguna Barang | `PencatatanBm/Pengguna/Index.tsx`, `DataPenggunaController` |
| `surat_permohonan_kembali.php` | PDF Surat Permohonan (pendukung) | `pencatatan-bm/surat-pengembalian.blade.php` |
| `rekapan_ba.php` | Rekapan BA | `PencatatanBm/BeritaAcara/Index.tsx`, `BeritaAcaraController` |
| `cetak_buku_inventaris.php` | Halaman filter Buku Inventaris | `PencatatanBm/BukuInventaris/Index.tsx` |
| `buku_inventaris_pdf.php` | PDF Buku Inventaris | `pencatatan-bm/buku-inventaris.blade.php` |
| `kartu_inventaris_ruangan.php` | Halaman KIR | `PencatatanBm/Dokumen/Index.tsx` |
| `cetak_kir.php` | PDF KIR | `pencatatan-bm/kir.blade.php` |
| `cetak_sensus.php` | PDF Sensus | `pencatatan-bm/sensus.blade.php` |
| `cetak_label.php` | Labeling | `PencatatanBm/Label/Index.tsx`, `pencatatan-bm/label.blade.php` |
| `generate_qr.php` | QR label (pendukung) | `QrLabelService`, `GET /label/{unit}/qr` |
| `salur.php` | Kartu Barang publik (tujuan QR) | `pencatatan-bm/kartu-publik.blade.php` |
| `bast.php` | Form BAST mandiri, **tidak ditautkan** | Tercakup `POST /dokumen/bast-baris` dari Buku Penyaluran |
| `fakta_integritas.php` | Form Pakta mandiri, **tidak ditautkan** | Tercakup `POST /dokumen/fakta-integritas` |
| `bast_pdf.php` | PDF BAST | `pencatatan-bm/bast.blade.php` |
| `fakta_pdf.php` | PDF Pakta Integritas | `pencatatan-bm/fakta-integritas.blade.php` |
| `data_kop.php` | Struktur Manajemen | `MasterData/ProfilSekolah/Edit.tsx` |
| `data_pegawai.php` | Data Pegawai | `MasterData/Pegawai/Index.tsx` |
| `data_ruang.php` | Data Ruang | `MasterData/Ruang/Index.tsx` |
| `kode_sekolah.php` | Kode Sekolah (tanpa menu di acuan) | `MasterData/KodeSekolah/Index.tsx` |
| `import_kode_barang.php` | Impor katalog kode barang | `Admin/KodeBarangController::import` |
| `admin.php` | Manajemen user | `Admin/User/Index.tsx` |
| `login.php`, `logout.php`, `koneksi.php` | Auth & koneksi | Fortify (`/login`, `/logout`), `config/database.php` |
| `update_sistem.php`, `download.php` | Distribusi update aplikasi | **tidak diimplementasikan** (§2) |
| `proses_hapus_penyaluran.php` | Endpoint hapus penyaluran (pendukung) | `PenyaluranController::resetMassal` |
| `proses_import_langsung.php` | Jalur impor langsung tanpa verifikasi (11 kolom) | `PendaftaranInventarisController::importLangsung`, `templateLangsung`; halaman `PencatatanBm/Inventaris/Index.tsx` |
| `tes_pdf.php` | Eksperimen FPDF, tidak ditautkan | Tidak perlu paritas |

### 4.1 File `legacy/` yang menyentuh Pencatatan BM

`legacy/` adalah acuan **Pelaporan BM**, bukan modul ini. Hanya satu titik sentuh:

| File legacy | Peran di Pencatatan BM |
|---|---|
| `legacy/ajax_cari_barang.php` | Asal perilaku `GET /pencatatan-bm/inventaris/cari-kode-barang` — kode leaf saja, `ILIKE` + escape wildcard, limit 100. Katalog diisi `KodeBarangSeeder`. |
| `legacy/tambah_buku_spj.php`, `legacy/data_barang_input.php` | Sumber data unit: realisasi `disetujui` dibentuk menjadi unit oleh `SinkronisasiInventarisService` (`realisasi_id`, `unit_index`). |

---

## 5. Model & Konstanta

Enam model di `app/Models/PencatatanBm/`. Kamus kolom lengkap ada di
`docs/database.md` §6; tabel ini hanya memetakan **kelas → tabel fisik → konstanta**
yang dipakai kode dan dokumen.

| Model | Tabel | Konstanta |
|---|---|---|
| `InventarisUnit` | `inventaris_unit` | `KONDISI` (`B`/`RR`/`RB`/`H`), `KONDISI_FORM` (tanpa `H`), `KONDISI_BELUM_DISET` (`-`), `STATUS_AKTIF`, `STATUS_DIKEMBALIKAN`, `STATUS_DIHAPUS_KOREKSI`, `STATUS_DIHAPUS_MANUAL` |
| `Dokumen` | `inventaris_dokumen` | `JENIS` (`bast`, `fakta_integritas`, `pengembalian`, `surat_pengembalian`), `LABEL_JENIS` |
| `Mutasi` | `inventaris_mutasi` | `JENIS` (`penyaluran`, `mutasi`, `pengembalian`, `koreksi`) |
| `Foto` | `inventaris_foto` | — |
| `InventarisRegisterSequence` | `inventaris_register_sequences` | — (`next_number` per `(sekolah_id, kode_barang, tahun)`) |
| `SyncLog` | `inventaris_sync_logs` | status `berjalan`/`sukses`/`gagal` (kolom) |

Model `Master/{Sekolah,KodeBarang,Pegawai,Ruang,Jabatan,PenugasanPegawai}` dipakai
bersama modul lain (bukan milik domain ini); halaman pengelolaannya di
`/master-data`.

## 5. Service & Titik Keputusan

| Service (`app/Services/PencatatanBm/`) | Metode kunci | Tanggung jawab / dipakai oleh |
|---|---|---|
| `DokumenInventarisService` | `kirRuang`, `bukuInventaris`, `sensus`, `labelUnit`, `labelMassal`, `simpan`, `simpanPengembalianBanyak`, `unduh`, `stream`, `unduhFoto`, `petaBastAktif`, `payloadPengembalianBanyak`, `pejabat`, `labelPenandatangan` | Render PDF dan HTML label, nomor dokumen, footer `Halaman n/N`, snapshot payload. Dipakai `DokumenInventarisController`, `RekapPenyaluranController`, `UnitInventarisController`, `MutasiInventarisService` |
| `MutasiInventarisService` | `salurkan`, `mutasikan`, `koreksi`, `kembalikanBanyak` | Satu jalur tulis histori `inventaris_mutasi`. Dipakai `PenyaluranController`, `MutasiController`, `PengembalianController`, `InventarisController` |
| `PendaftaranInventarisService` | `daftarkan` | Buat N unit dari satu entri manual/impor (alokasi register, `volume`, `unit_index`). Dipakai `PendaftaranInventarisController`, `SinkronisasiInventarisService` |
| `SinkronisasiInventarisService` | `syncPeriode`, `syncRealisasi` | Bentuk unit dari realisasi `disetujui`, idempoten (`SyncResult`). Dipakai `SyncController`, `PengembalianController` |
| `RegisterKronologisService` | `susunUlang` | Susun ulang nomor register: `kode_barang`, `tahun`, `bulan`, `tanggal`, `created_at`, `id`; `DIHAPUS_*` dikecualikan. Dipakai `InventarisController` (index/update/destroy), `PendaftaranInventarisController` |
| `NomorDokumenInventarisService` | `berikutnya`, `pratinjau` | Serial dokumen per jenis, tidak pernah dipakai ulang |
| `NomorDokumenGuard` | `pastikanTersedia` | Cek nomor belum terpakai sebelum dokumen disimpan |
| `QrLabelService` | `unitUrl`, `svg`, `snapshotUnit`, `snapshotMutasi` | URL `/kartu-barang/{unit}` + SVG QR; snapshot payload dokumen |
| `SyncResult` | `adaPerubahan` | Nilai balik ringkasan sinkronisasi |

Helper bersama: `app/Support/RentangRegister.php` (`dari`, `potongRun`) — satu
sumber format `001-004`; `app/Support/PencatatanBm/KelompokPengadaan.php`
(`kunci`) — satu sumber identitas batch (`VOL`).

---

## 6. Test yang Menjaga Modul

| File (`tests/Feature/`) | Menjaga |
|---|---|
| `PencatatanBmParityTest` | Kolom/label/aksi vs acuan, lebar kolom mm, tipografi PDF, sidebar desktop+mobile, urutan tombol, kartu publik |
| `PencatatanBmHttpFlowTest` | Alur HTTP halaman, tambah/ubah unit, validasi, penyaluran |
| `PencatatanBmTanggalFormTest` | Tidak ada `toISOString()` di halaman; semua form pakai `tanggalHariIni()` |
| `PencatatanBmUiKontrakTest` | Tabel lebar punya daftar kartu mobile, paginator, `placeholder`, `FieldLabel`, tanpa `confirm()` |
| `InventarisDokumenCetakTest` | PDF Buku Inventaris/Sensus/KIR: status, cutoff, grouping, footer, inline vs attachment |
| `InventarisPdfGoldenTest` | Golden render 9 PDF (teks, jumlah halaman, `MediaBox`) vs `tests/fixtures/pencatatan-bm/pdf-golden.json`; dokumen tanpa data tetap valid |
| `InventarisExcelGoldenTest` | Golden 4 keluaran Excel: header, nilai, tipe sel numerik, nama sheet/berkas (Rekapan BAST + 3 template) |
| `InventarisDocumentTest` | BAST/Pakta/Pengembalian: nomor, snapshot, QR, kartu |
| `InventarisDokumenNarasiTest` | Isi narasi dokumen bernarasi |
| `InventarisKonsolTest` | Edit/hapus/hapus semua + pratinjau register |
| `InventarisPendaftaranTest` | Tambah manual (volume→N unit), impor all-or-nothing, template |
| `InventarisRegisterKronologisTest` | Renumber kronologis per kode+tahun |
| `InventarisRegisterConcurrencyTest` | Dua proses tidak mendapat nomor sama (`lockForUpdate`) |
| `InventarisMutationTest` | Mutasi: salurkan, mutasikan, koreksi |
| `InventarisPenyaluranMassalTest` | Simpan massal + reset massal |
| `InventarisReturnTest` | Pengembalian unit/rentang |
| `InventarisBeritaAcaraTest` | Rekapan BA: isi/ubah/batalkan nomor |
| `InventarisRekapBastTest` | Rekap BAST PDF |
| `InventarisNomorDokumenTest` | Serial nomor dokumen per jenis |
| `InventarisPengaturanSuratTest` | Kode klasifikasi surat |
| `InventarisModelTest` | Relasi + konstanta status/kondisi |
| `InventarisTenantIsolationTest` | Isolasi `sekolah_id` lintas endpoint |
| `InventarisPermissionTest` | Matriks permission per role |
| `InventarisSnapshotPejabatTest` | Pejabat pada tanggal dokumen |
| `InventarisLabelTest` | Label + QR + URL publik |
| `InventarisDashboardPenggunaTest` | Kartu dashboard & Data Pengguna |
| `InventarisHalamanTest` | Halaman Inertia & props controller |
| `InventarisParityGuardTest` | Penjaga deviasi tercatat §2 |
| `InventarisCabangTest` / `InventarisCorrectionTest` / `InventarisReviewFixTest` / `InventarisSyncTest` | Cabang logika, koreksi sumber, perbaikan review, sinkronisasi |
| `KodeBarangImportTest` | Impor katalog: 5 kolom, `.xlsx/.xls`, upsert, berkas rusak |
| `KodeBarangTest` / `KodeBarangSeederTest` | CRUD katalog + seeder 12.938 baris (`database/data/kode_barang.sql.gz`, setelah dedup kode) |
| `PdfPenandatanganSourceTest` | Sumber tunggal penandatangan PDF |
| `SecurityHardeningTest` | Cross-tenant, rate limit, akun tanpa sekolah |

Perintah cek cepat modul ini:

```bash
php artisan test --compact tests/Feature/PencatatanBmParityTest.php
php artisan test --compact --filter=Inventaris
```

---

## 7. Cara Menambah Halaman Baru

1. Route di `routes/web.php` blok `pencatatan-bm`, dengan permission modul.
2. Controller di `app/Http/Controllers/PencatatanBm/` (nama kelas berakhiran
   `Controller`, satu tanggung jawab).
3. Halaman Inertia di `resources/js/Pages/PencatatanBm/<Nama>/Index.tsx`;
   jangan lupa daftar kartu mobile bila tabel ≥ 5 kolom dan `placeholder` untuk
   input non-date (`PencatatanBmUiKontrakTest` memindai source).
4. Bila ada tabel/cetak: tambahkan entri di `docs/parity-pencatatan-bm.md` §3 dan
   test literal di `PencatatanBmParityTest`.
5. Bila ada PDF: blade di `resources/views/pencatatan-bm/`, pakai
   `partials/kop` + `partials/gaya` bila dokumen bernarasi, dan tulis ukuran
   font sebagai `pt` (aturan `docs/design.md` §3).
6. Bila menyentuh `sekolah_id`: baca `docs/security.md` dan skill
   `tenant-isolation` lebih dulu.

---

## 8. Referensi Silang

| Butuh | Baca |
|---|---|
| Kontrak paritas + selisih sengaja | `docs/parity-pencatatan-bm.md` |
| Alur fungsional & fitur per halaman | `docs/modules.md` §7 |
| Tabel & kolom database | `docs/database.md` §6 |
| Daftar rute + payload | `docs/api.md` §3 |
| RBAC & isolasi tenant | `docs/security.md` |
| Tipografi PDF & komponen UI | `docs/design.md` §3, §5 |
| Panduan operator | `docs/user-guide.md` §7 |
| Konvensi kode modul | `.ai/rules/pencatatan-bm.md` |
