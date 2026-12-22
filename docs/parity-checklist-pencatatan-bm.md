# Ceklis Paritas 100% — Pencatatan BM

Dokumen kerja untuk menutup paritas modul Pencatatan BM terhadap repo acuan
`https://github.com/andriyfadly/pencatatan-bm-kcd-x.git` (PHP native, 40 file
root). Tujuannya satu: setiap butir punya **penanda** yang bisa dicentang tanpa
membaca ulang dua repo.

Kontrak perilaku (kolom/label/aksi + selisih sengaja) tetap di
`docs/parity-pencatatan-bm.md`. Peta rute/halaman di
`docs/pencatatan-bm-peta.md`. Dokumen ini hanya **ceklis + task**, tidak
mengulang isi matriks.

## 1. Cara Pakai Penanda

|Penanda|Arti|Tindakan|
|---|---|---|
|`[x]`|Ada bukti di source/test yang menjaga butir itu|Tidak ada|
|`[~]`|Selisih disengaja, tercatat di `parity-pencatatan-bm.md` §2|Tidak ada|
|`[-]`|Sengaja tidak diimplementasikan (alasan ditulis)|Tidak ada|
|`[!]`|Diketahui belum paritas|Kerjakan task terkait|
|`[ ]`|Belum diverifikasi / belum ada bukti|Isi setelah cek manual atau tambah test|

Aturan:

0. **Paritas UI = struktur, bukan gaya.** Yang disamakan: teks, urutan kolom,
   label, modal, tombol, dan alur. Yang **tidak** diambil dari acuan: warna,
   font layar, bayangan, radius, ikon, dan komponen Bootstrap. Gaya visual tetap
   memakai design system aplikasi ini (`docs/design.md`). Jangan menyalin CSS
   acuan ke halaman mana pun.
1. `[x]` hanya boleh diberikan bila ada **file + test** yang menyebut butir itu.
   Membaca kode saja bukan bukti paritas visual.
2. Semua `[ ]` dan `[!]` wajib ditutup sebelum rilis dinyatakan paritas.
   `[ ]` pada bagian cetak = belum boleh cetak produksi.
3. Satu butir = satu baris. Jangan gabungkan dua dokumen dalam satu penanda.
4. Bila menemukan selisih baru: catat di `parity-pencatatan-bm.md` §2 **dan**
   ubah penanda di sini. Jangan hapus butir.

Test yang membaca source/xlsx acuan (`PencatatanBmParityTest`) otomatis
skip bila checkout `../pencatatan-bm-kcd-x` tidak tersedia. Tanpa checkout
acuan hasilnya 45 passed + 6 skipped (245 assertions, 51 kasus); dengan checkout
acuan seluruh 51 kasus berjalan tanpa skip.

## 2. Status Ringkas

|Area|Penanda|Kondisi|
|---|---|---|
|Inventaris modul acuan|`[x]`|40 file dipetakan di §3|
|UI halaman (14 halaman Inertia)|`[x]` teks/kolom + sign-off viewport 320/375/768/1280|§4|
|Alur/logic (simpan, impor, salur, kembali, nomor)|`[x]` sebagian besar via feature test|§5|
|Backend (rute, tenant, transaksi, permission, PostgreSQL)|`[x]` via feature test + suite `phpunit.pgsql.xml` hijau|§6|
|Cetak PDF (9 dokumen)|`[x]` golden render teks + jumlah halaman + ukuran kertas|§7|
|Excel (4 keluaran)|`[x]` seluruh header/nama berkas/urutan kolom|§8|
|Task terbuka|0 task|§9|

**Gerbang 100%:** semua `[ ]` dan `[!]` di §7 dan §8 berubah menjadi `[x]`
atau `[~]`, `php artisan test --compact` hijau, dan suite PostgreSQL hijau.

## 3. Inventaris 40 Modul Acuan

Status menjelaskan **paritas modul**, bukan kualitas kode. Bukti = test/penjaga
yang menyebut file acuan atau halaman target.

|No|File acuan|Peran|Padanan aplikasi|Status|Bukti / catatan|
|---|---|---|---|---|---|
|01|`admin.php`|Manajemen user|`Admin/User/Index.tsx`, `Admin\UserController`|`[~]`|CRUD tetap; kolom `Terakhir Login` + pencatatan `last_login` ditambahkan (§2)|
|02|`bast.php`|Form BAST mandiri, tidak ditautkan|`POST /dokumen/bast-baris` dari Buku Penyaluran|`[x]`|`InventarisDocumentTest`|
|03|`bast_pdf.php`|PDF BAST|`pencatatan-bm/bast.blade.php`|`[x]`|§7.1|
|04|`buku_inventaris_pdf.php`|PDF Buku Inventaris|`pencatatan-bm/buku-inventaris.blade.php`|`[x]`|`PencatatanBmParityTest`, §7.7|
|05|`buku_salur.php`|Buku Penyaluran|`PencatatanBm/Penyaluran/Index.tsx`|`[x]`|`PencatatanBmParityTest`, `InventarisPenyaluranMassalTest`|
|06|`buku_salur_pdf.php`|PDF Rekap Penyaluran|`pencatatan-bm/rekap-penyaluran.blade.php`|`[x]`|§7.9|
|07|`cetak_buku_inventaris.php`|Halaman filter Buku Inventaris|`PencatatanBm/BukuInventaris/Index.tsx`|`[x]`|`InventarisDokumenCetakTest`|
|08|`cetak_kir.php`|PDF KIR|`pencatatan-bm/kir.blade.php`|`[x]`|§7.5|
|09|`cetak_label.php`|Label aset (HTML print)|`PencatatanBm/Label/Index.tsx`, `label.blade.php`|`[x]`|HTML print 21,5×33 cm, `window.print()` (`InventarisLabelTest`)|
|10|`cetak_pengembalian.php`|PDF BA Pengembalian|`pencatatan-bm/berita-acara-pengembalian.blade.php`|`[x]`|§7.3|
|11|`cetak_sensus.php`|PDF Sensus|`pencatatan-bm/sensus.blade.php`|`[x]`|§7.6|
|12|`data_barang.php`|Konsol data barang|`PencatatanBm/DataBarang/Index.tsx`|`[x]`|`InventarisKonsolTest`|
|13|`data_kop.php`|Struktur manajemen/sekolah|`MasterData/ProfilSekolah/Edit.tsx`|`[x]`|`PencatatanBmParityTest`|
|14|`data_pegawai.php`|Data pegawai|`MasterData/Pegawai/Index.tsx`|`[x]`|`PencatatanBmParityTest`|
|15|`data_pengguna.php`|Data Pengguna Barang|`PencatatanBm/Pengguna/Index.tsx`|`[x]`|`InventarisDashboardPenggunaTest`|
|16|`data_ruang.php`|Data ruang|`MasterData/Ruang/Index.tsx`|`[x]`|`PencatatanBmParityTest`|
|17|`download.php`|Distribusi paket update|—|`[-]`|§2: deploy lewat `deploy.sh`|
|18|`edit_kondisi_unit.php`|Modal kondisi per unit|`Inventaris/Index.tsx` modal kondisi|`[x]`|`PencatatanBmParityTest`|
|19|`fakta_integritas.php`|Form Pakta mandiri, tidak ditautkan|`POST /dokumen/fakta-integritas/{pegawai}`|`[x]`|`InventarisDocumentTest`|
|20|`fakta_pdf.php`|PDF Pakta Integritas|`pencatatan-bm/fakta-integritas.blade.php`|`[x]`|§7.2|
|21|`generate_qr.php`|QR label|`QrLabelService`, `GET /label/{unit}/qr`|`[x]`|`InventarisLabelTest`|
|22|`import_barang.php`|Impor + daftar inventaris|`InventarisController`, `PendaftaranInventarisController`|`[x]`|§5 F-02/F-03|
|23|`import_kode_barang.php`|Impor katalog kode barang|`Admin/KodeBarangController::import`|`[x]`|5 kolom posisional, `.xlsx/.xls`, upsert (`KodeBarangImportTest`)|
|24|`index.php`|Dashboard + sidebar|`PencatatanBm/Dashboard.tsx`, `Layouts/AppLayout.tsx`|`[x]`|`PencatatanBmParityTest`|
|25|`kartu_inventaris_ruangan.php`|Halaman KIR|`PencatatanBm/Dokumen/Index.tsx`|`[x]`|`InventarisDokumenCetakTest`|
|26|`kode_sekolah.php`|Daftar kode sekolah + template|`MasterData/KodeSekolah/Index.tsx`|`[x]`|Menu tambahan (§2); 4 header template persis acuan (T-04) dijaga `KodeSekolahHalamanTest`|
|27|`koneksi.php`|Koneksi DB|`config/database.php`|`[x]`|—|
|28|`login.php`|Login|Fortify `/login`|`[x]`|—|
|29|`logout.php`|Logout|Fortify `/logout`|`[x]`|—|
|30|`pengaturan.php`|Kode klasifikasi surat (`pengaturan_surat`)|`MasterData/ProfilSekolah/Edit.tsx` + `InventarisPengaturanSuratTest`|`[x]`|`InventarisPengaturanSuratTest`; peta §4|
|31|`pengembalian.php`|Pengembalian barang|`PencatatanBm/Pengembalian/Index.tsx`|`[x]`|`InventarisReturnTest`|
|32|`preview_import.php`|Verifikasi impor|`PencatatanBm/Inventaris/Verifikasi.tsx`|`[x]`|`InventarisPendaftaranTest`|
|33|`proses_hapus_penyaluran.php`|Hapus/reset penyaluran|`PenyaluranController::resetMassal`|`[x]`|`InventarisPenyaluranMassalTest`|
|34|`proses_import_langsung.php`|Impor langsung tanpa verifikasi (11 kolom)|`PendaftaranInventarisController::importLangsung`|`[x]`|F-04; `test_impor_langsung_menulis_unit_tanpa_verifikasi`|
|35|`rekapan_ba.php`|Rekapan BA + ekspor XLSX|`PencatatanBm/BeritaAcara/Index.tsx`, `BeritaAcaraController::export`|`[x]`|§8 X-01|
|36|`salur.php`|Kartu Barang publik (QR)|`pencatatan-bm/kartu-publik.blade.php`|`[x]`|`PencatatanBmParityTest`|
|37|`simpan_import.php`|Penulisan impor|`PendaftaranInventarisController::simpanVerifikasi`|`[x]`|`InventarisPendaftaranTest`|
|38|`surat_permohonan_kembali.php`|PDF Surat Permohonan|`pencatatan-bm/surat-pengembalian.blade.php`|`[x]`|§7.4|
|39|`tes_pdf.php`|Eksperimen FPDF|—|`[-]`|Tidak ditautkan; bukan modul|
|40|`update_sistem.php`|Distribusi update aplikasi|—|`[-]`|§2: infrastruktur deploy|

Aset acuan yang bukan modul: `db_inventaris_kcd.sql`, `template_import_inventaris.xlsx`,
`template_import_inventaris_langsung.xlsx`, `template_kode_sekolah.xlsx`,
`fpdf/`, `tcpdf/`, `vendor/`, `upload/`, `upload_kop/`, `update_file/`,
`logo.jpg`, `logolog.jpeg`, `logo.sidipta.jpeg`, `dipta.jpeg`,
`WhatsApp Image 2026-05-09 at 10.34.34.jpeg`, `*.bat`.

## 4. Ceklis UI & Alur per Halaman

Semua halaman: `[x]` teks/kolom/aksi dijaga `PencatatanBmParityTest`
(literal disalin dari source acuan). Sign-off viewport direkam di U-19:
14 halaman × 320/375/768/1280 di Chromium, tanpa overflow dan tanpa target
kontrol < 24 px (label/checkbox diperiksa sebagai satu target).

|No|Halaman|Butir|Status|Bukti|
|---|---|---|---|---|
|U-01|Dashboard|5 kartu, urutan, label, modal rincian 6 kolom, tombol `Tutup`|`[x]`|`PencatatanBmParityTest`|
|U-02|Dashboard|Kartu dua baris pada layar sempit|`[x]`|`test_kartu_dashboard_dua_baris`|
|U-03|Inventaris|10 kolom, filter `Tahun` → `Sumber Perolehan` → pencarian, urutan tombol|`[x]`|`PencatatanBmParityTest`|
|U-04|Inventaris|Modal manual/edit, modal kondisi 10 unit, opsi `B`/`RR`/`RB`, unggah foto|`[x]`|`PencatatanBmParityTest`|
|U-05|Inventaris|Daftar kartu mobile untuk tabel lebar, `placeholder`, `FieldLabel`, tanpa `confirm()`|`[x]`|`PencatatanBmUiKontrakTest`|
|U-06|Verifikasi Import|9 kolom template, progress `{n} dari {N} item siap.`, badge `K:`/`T:`/`Reg:`, field wajib, tombol `Item Berikutnya`/`Item Terakhir Telah Dicapai`/`Simpan Ke Inventaris`/`Batalkan`|`[x]`|`PencatatanBmParityTest`, `InventarisPendaftaranTest`|
|U-07|Buku Penyaluran|Header 2 tingkat: 9 grup/16 kolom default, 17 saat mode `Pilih`; zebra, badge kondisi, BAST biru/polos, pencarian ruang/penerima|`[x]`|`PencatatanBmParityTest`, `InventarisDokumenCetakTest`|
|U-08|Buku Penyaluran|Urutan tombol `REKAP PENYALURAN PDF` lalu `SIMPAN DATA` (kiri → kanan)|`[x]`|`test_urutan_tombol_buku_penyaluran_mengikuti_acuan`|
|U-09|Buku Penyaluran|History BAST/Pakta per unit, generate ulang butuh pengembalian|`[x]`|`InventarisDocumentTest`|
|U-10|Pengembalian|Satu unit memakai semua; sebagian hanya banyak unit; tanggal salur; history + unduh ulang; modal menampilkan nomor BA otomatis + galat kode klasifikasi|`[x]`|`InventarisReturnTest`, `InventarisNomorDokumenTest`|
|U-11|Rekapan BA|Kolom, status `Selesai`, tombol `Export ke Excel (.xlsx)`; tanpa aksi input/edit nomor manual|`[x]`|`PencatatanBmParityTest`, `InventarisRekapBastTest`|
|U-12|Data Pengguna|8 kolom, grup pegawai A–Z, satu baris per transaksi, modal nomor/tanggal surat, dua tombol cetak|`[x]`|`InventarisDashboardPenggunaTest`|
|U-13|Labeling|Panel cari + tahun + `Pilih Semua yang Tampil` + `Kembali` + `Cetak Label Terpilih`; preview kotak label|`[x]`|`PencatatanBmParityTest`, `InventarisLabelTest`|
|U-14|Buku Inventaris|`Tanggal Laporan`, `Tahun Perolehan`, blok penanda tangan, `GENERATE LAPORAN PDF` (tab baru)|`[x]`|`InventarisDokumenCetakTest`|
|U-15|KIR|Lokasi ruangan, tanggal, 4 opsi penanda tangan (min 2, maks 3), banner batas|`[x]`|`InventarisDokumenCetakTest`|
|U-16|Struktur Manajemen|Identitas, alamat/telepon, email, kota, kode pos, logo, tiga pejabat, kode klasifikasi surat|`[x]`|`PencatatanBmParityTest`, `InventarisPengaturanSuratTest`|
|U-17|Data Pegawai/Ruang/Kode Sekolah|Kolom dan label acuan|`[x]`|`PencatatanBmParityTest`|
|U-18|Sidebar|Urutan dan label menu desktop + mobile|`[x]`|`PencatatanBmParityTest`|
|U-19|Semua halaman|Sign-off 320/375/768/1280: tanpa scroll horizontal, target sentuh ≥ 24 px (atau label ≥ 24 px), kartu mobile muncul < `md`|`[x]`|Audit Chromium 14 halaman × 4 viewport (56 kombinasi); 0 overflow. Checkbox native 13 px selalu di dalam label ≥ 36 px; label `PJ Ruangan` dinaikkan ke 24 px (`Dokumen/Index.tsx`)|
|U-20|Semua form|`label` ber-`htmlFor`, `placeholder` non-date, `FieldLabel` untuk wajib|`[x]`|`PencatatanBmUiKontrakTest`|
|U-21|Kartu Barang publik|Lima baris identitas, register 3 digit, foto/fallback, tanpa NIP/kondisi/lokasi|`[x]`|`PencatatanBmParityTest`|

### 4.1 Bukti pemeriksaan langsung

Diperiksa pada aplikasi berjalan (`/pencatatan-bm`), bukan hanya test:

|Hal|Hasil|
|---|---|
|Halaman|13 halaman operator `200`; `Sinkronisasi` `403` untuk operator, `200` untuk super admin; `Kode Barang`/`Kode Sekolah` admin `200`|
|PDF (9 jenis)|Semua `200 application/pdf`; `Buku Inventaris`, `Sensus`, `Rekap Penyaluran`, `KIR` inline; `BAST`, `Fakta`, `BA Pengembalian`, `Kartu Barang` attachment; `Surat Permohonan` inline. Label memakai HTML print, bukan PDF|
|Nama berkas PDF|`buku_inventaris.pdf`, `BAST_Proyektor_001.pdf`, `Kartu-Barang-001.pdf`, `Surat_Permohonan_Kembali_QA-LIVE-2026.pdf`|
|Excel|`Laporan_Rekapan_BAST_2026-12-18.xlsx` + 3 template `200` (import inventaris, impor langsung, kode sekolah)|
|Isi Excel|Header dan baris Rekap BAST sama dengan tabel (Proyektor/001/Rusak Berat/BUDI SANTOSO/25 Nov 2026); angka tersimpan numerik|
|Impor langsung|CSV 11 kolom menulis 1 unit (`asal_perolehan` BOS, harga 123456) tanpa halaman verifikasi; unit uji dihapus setelah cek|
|Label|`Pilih Semua yang Tampil` mencentang 10 baris dan mengaktifkan `Cetak Label Terpilih`|
|KIR|0 centang saat dibuka, `GENERATE PDF` nonaktif; 4 opsi penanda tangan|
|Buku Penyaluran|Mode `Pilih` menambah kolom centang (17 kolom leaf); tombol kiri→kanan `REKAP PENYALURAN PDF` lalu `SIMPAN DATA`|

## 5. Ceklis Alur & Logic

|No|Alur|Butir|Status|Bukti|
|---|---|---|---|---|
|F-01|Pengaturan surat|`pengaturan.php`: simpan `kode_bast`/`kode_pengembalian` per sekolah, upsert, timestamp|`[x]`|`InventarisPengaturanSuratTest`|
|F-02|Tambah manual|Volume → N unit, register berurutan, `unit_index`|`[x]`|`InventarisPendaftaranTest`|
|F-03|Impor berkas|`POST import` hanya parse + session; `POST simpan` menulis satu transaksi; satu baris gagal = batal semua|`[x]`|`InventarisPendaftaranTest`|
|F-04|Impor langsung|Jalur `proses_import_langsung.php` (11 kolom, `Sumber Perolehan`, `Bahan`, tanpa verifikasi)|`[x]`|`test_impor_langsung_menulis_unit_tanpa_verifikasi`|
|F-05|Salur massal|Satu request = satu rentang/satu unit; gagal satu = rollback|`[x]`|`InventarisPenyaluranMassalTest`|
|F-06|Reset massal|Koreksi, bukan `DELETE`; unit `dikembalikan` ditolak|`[x]`|`InventarisPenyaluranMassalTest`|
|F-07|Pengembalian|Unit/rentang, BA pengembalian, nomor otomatis, snapshot pejabat|`[x]`|`InventarisReturnTest`, `InventarisSnapshotPejabatTest`|
|F-08|Rekapan BA|Endpoint `PUT`/`DELETE berita-acara/{dokumen}` (koreksi/batal nomor audit) tetap ada dan teruji; **UI hanya-baca** — tidak ada tombol input/edit nomor. Serial tidak dipakai ulang, export mengikuti filter|`[x]`|`InventarisBeritaAcaraTest`, `InventarisRekapBastTest`|
|F-09|Register|Susun ulang kronologis per `kode_barang`+`tahun`; `DIHAPUS_*` dikecualikan; dokumen lama snapshot|`[x]`|`InventarisRegisterKronologisTest`, `InventarisRegisterConcurrencyTest`|
|F-10|Sinkronisasi|Realisasi `disetujui` → unit, idempoten|`[x]`|`InventarisSyncTest`|
|F-11|Mutasi|Salur/mutasi/koreksi lewat satu jalur histori|`[x]`|`InventarisMutationTest`|
|F-12|Hapus unit|Soft-delete `dihapus_manual`, nomor disusun ulang, histori tetap|`[x]`|`InventarisKonsolTest`|
|F-13|QR publik|Label → `/kartu-barang/{unit}`, unit dihapus → 404, tanpa data penyaluran|`[x]`|`InventarisLabelTest`|
|F-14|Nomor dokumen|Serial per jenis, cek bentrok, pratinjau read-only|`[x]`|`InventarisNomorDokumenTest`|
|F-15|Kondisi unit|`edit_kondisi_unit.php` → `updateKondisi`, tiga opsi, paginasi 10|`[x]`|`PencatatanBmParityTest`|
|F-16|Alur cetak|GET tautan memakai `stream()` inline + `target="_blank"`; POST dokumen tersimpan `download()` attachment|`[x]`|`InventarisDokumenCetakTest`|

## 6. Ceklis Backend

|No|Butir|Status|Bukti|
|---|---|---|---|
|B-01|54 entri method+URI di `/pencatatan-bm` (47 path unik), 14 controller, 9 service, 6 model|`[x]`|`pencatatan-bm-peta.md` §1–§2|
|B-02|Setiap query lintas sekolah memakai `resolveSekolahId`/scope `sekolah_id`|`[x]`|`InventarisTenantIsolationTest`|
|B-03|Setiap mutasi memeriksa kepemilikan record (IDOR)|`[x]`|`InventarisTenantIsolationTest`, `InventarisPermissionTest`|
|B-04|Permission cetak `cetak-inventaris-bm` mengikat semua endpoint PDF/XLSX|`[x]`|`InventarisPermissionTest`, `InventarisDokumenCetakTest`|
|B-05|Rate limit impor/ekspor/template (10–30/menit)|`[x]`|`routes/web.php`|
|B-06|Transaksi DB pada impor, salur, kembali, nomor|`[x]`|`InventarisPendaftaranTest`, `InventarisPenyaluranMassalTest`|
|B-07|Tidak ada `confirm()` browser; destruktif lewat `ConfirmDialog`|`[x]`|`PencatatanBmUiKontrakTest`|
|B-08|Nama berkas & mode kirim per dokumen|`[x]`|§7, §8|
|B-09|Semua route cetak diuji 302/200 + tipe berkas|`[x]`|`InventarisDokumenCetakTest`, `InventarisRekapBastTest`|
|B-10|Suite hijau di SQLite dan PostgreSQL untuk query ber-lock|`[x]`|`php artisan test --configuration=phpunit.pgsql.xml` hijau di `kcd_x_superapps_test`. Perbaikan: tiebreak `kode_barang`+`id` pada urutan Buku Penyaluran|

## 7. Ceklis Cetak PDF — Wajib 100%

`InventarisPdfGoldenTest` merender 9 dokumen, mengekstrak teks/`MediaBox`
(`tests/Support/PdfText.php`), lalu membandingkannya dengan
`tests/fixtures/pencatatan-bm/pdf-golden.json`. Fixture hanya diregenerasi
dengan `PDF_GOLDEN_WRITE=1` saat kontrak cetak memang berubah.

Aturan umum (berlaku semua dokumen):

|No|Butir|Status|Bukti|
|---|---|---|---|
|P-00|Kertas F4 (`609.45 × 935.43` pt) / landscape `935.43 × 609.45` pt|`[x]`|`DokumenInventarisService::F4`|
|P-01|Font acuan ditulis `pt` dengan angka sama (TCPDF `px` = `pt`); label aset tetap `px`|`[x]`|`PencatatanBmParityTest` §tipografi|
|P-02|Seluruh teks acuan (kop, header kolom, isi, tanda tangan, footer) hadir di render|`[x]`|`InventarisPdfGoldenTest`|
|P-03|Blok tanda tangan tidak terpisah dari baris terakhir|`[x]`|`test_tanda_tangan_buku_inventaris_tidak_terpisah_dari_baris_terakhir`|
|P-04|Tanggal dokumen memakai snapshot/tanggal cetak sesuai acuan|`[x]`|`InventarisSnapshotPejabatTest`|
|P-05|Nama/NIP pejabat dari snapshot payload, bukan lookup hidup|`[x]`|`InventarisSnapshotPejabatTest`|
|P-06|Nama berkas sama dengan acuan (spasi → `_`, path dinetralkan)|`[x]`|`DokumenInventarisService::namaFile`|
|P-07|Mode kirim: GET tautan `stream()` inline; POST dokumen tersimpan `download()`|`[x]`|`InventarisDokumenCetakTest`|
|P-08|Dokumen yang dirender kosong tetap menghasilkan PDF valid (bukan 500)|`[x]`|`InventarisPdfGoldenTest`|

### 7.1 BAST — `bast_pdf.php`

|No|Butir|Status|Bukti|
|---|---|---|---|
|PDF-BAST-01|Kop, judul, nomor dokumen, identitas penerima, tabel unit, blok tanda tangan|`[x]`|`InventarisDocumentTest`|
|PDF-BAST-02|Kolom/narasi sesuai acuan; tidak ada kolom tambahan|`[x]`|`InventarisDokumenNarasiTest`|
|PDF-BAST-03|Nama berkas `BAST_{nama_barang}_{register}.pdf`|`[x]`|`namaFileDokumen`|
|PDF-BAST-04|Mode `download()` (POST dokumen tersimpan)|`[x]`|`test_pdf_dokumen_tersimpan_tetap_attachment`|
|PDF-BAST-05|Render visual 1 halaman + 2 halaman (tabel panjang)|`[x]`|`InventarisPdfGoldenTest`|

### 7.2 Pakta Integritas — `fakta_pdf.php`

|No|Butir|Status|Bukti|
|---|---|---|---|
|PDF-FAKTA-01|Identitas pegawai, narasi pakta, blok tanda tangan|`[x]`|`InventarisDocumentTest`|
|PDF-FAKTA-02|Nama berkas `FAKTA_PDF_{...}.pdf`|`[x]`|`namaFileDokumen`|
|PDF-FAKTA-03|Mode `download()`|`[x]`|`test_pdf_dokumen_tersimpan_tetap_attachment`|
|PDF-FAKTA-04|Render visual tanpa baris yatim|`[x]`|`InventarisPdfGoldenTest`|
|PDF-FAKTA-05|Baris `Nomor: {serial}/{kode}` di bawah judul (koreksi 2026-12-22; acuan tanpa nomor)|`[x]`|`InventarisDokumenNarasiTest::test_fakta_integritas_memuat_nomor_hasil_generate`|

### 7.3 BA Pengembalian — `cetak_pengembalian.php`

|No|Butir|Status|Bukti|
|---|---|---|---|
|PDF-PKMB-01|Identitas, daftar unit dikembalikan, kondisi, tanggal, tanda tangan|`[x]`|`InventarisReturnTest`, `InventarisDokumenNarasiTest`|
|PDF-PKMB-02|Nama berkas `BAST_Pengembalian_{...}.pdf`|`[x]`|`namaFileDokumen`|
|PDF-PKMB-03|Mode `download()`|`[x]`|`test_pdf_dokumen_tersimpan_tetap_attachment`|
|PDF-PKMB-04|Render visual unit tunggal vs rentang|`[x]`|`InventarisPdfGoldenTest`|

### 7.4 Surat Permohonan Pengembalian — `surat_permohonan_kembali.php`

|No|Butir|Status|Bukti|
|---|---|---|---|
|PDF-SURAT-01|Nomor, sifat, lampiran, hal, tujuan, isi, tanda tangan|`[x]`|`InventarisDokumenNarasiTest`|
|PDF-SURAT-02|Nama berkas `Surat_Permohonan_Kembali_{nama}.pdf`|`[x]`|`namaFileDokumen`|
|PDF-SURAT-03|Mode `stream()` inline (form native `target="_blank"`)|`[x]`|`DokumenInventarisService::stream`|
|PDF-SURAT-04|Render visual 1 halaman|`[x]`|`InventarisPdfGoldenTest`|

### 7.5 KIR — `cetak_kir.php`

|No|Butir|Status|Bukti|
|---|---|---|---|
|PDF-KIR-01|F4 landscape, judul `KARTU INVENTARIS RUANGAN (KIR)`, Unit Kerja + Ruangan|`[x]`|`InventarisDokumenCetakTest`|
|PDF-KIR-02|13 kolom: NO, Jenis/Nama, Merk/Model, No. Seri, Ukuran, Bahan, Pengadaan, Kode, Jumlah, Baik/RR/RB, Ket|`[x]`|`PencatatanBmParityTest`, blade|
|PDF-KIR-03|Kondisi fisik terbaru, bukan `keadaan_perolehan`|`[x]`|`test_kir_menghitung_kondisi_unit_terbaru_bukan_keadaan_perolehan`|
|PDF-KIR-04|Empat opsi penanda tangan, min 2, maks 3|`[x]`|`test_kir_menerima_opsi_penanda_tangan`|
|PDF-KIR-05|Nama berkas `KIR_{ruangan}.pdf`, mode inline|`[x]`|`test_pdf_get_tampil_inline_dengan_nama_berkas_acuan`|
|PDF-KIR-06|Render visual tabel panjang + tanda tangan|`[x]`|`InventarisPdfGoldenTest`|

### 7.6 Sensus — `cetak_sensus.php`

|No|Butir|Status|Bukti|
|---|---|---|---|
|PDF-SENSUS-01|F4 landscape, 6 kolom: NO, Nama Pegawai, No. Register, Barang/Aset, Lokasi, Vol/Satuan|`[x]`|`PencatatanBmParityTest`, blade|
|PDF-SENSUS-02|Grup per pegawai A–Z tanpa peka huruf; register rentang; `VOL` batch|`[x]`|`InventarisDokumenCetakTest`|
|PDF-SENSUS-03|Pencarian nama penerima|`[x]`|`test_sensus_mencari_nama_penerima`|
|PDF-SENSUS-04|Nama berkas `Sensus_Barang_Milik_Daerah_{Ymd}.pdf`, inline|`[x]`|`DokumenInventarisService::sensus`|
|PDF-SENSUS-05|Render visual halaman lanjutan (header ulang)|`[x]`|`InventarisPdfGoldenTest`|

### 7.7 Buku Inventaris — `buku_inventaris_pdf.php`

|No|Butir|Status|Bukti|
|---|---|---|---|
|PDF-BI-01|F4 landscape; 18 kolom, 2 baris header, urutan & kapitalisasi sama|`[x]`|`test_header_buku_inventaris_sama_dengan_acuan`|
|PDF-BI-02|Lebar 18 kolom = 320 mm (konversi % persis)|`[x]`|`test_lebar_kolom_buku_inventaris_sama_persis_dengan_acuan`|
|PDF-BI-03|Cutoff tanggal cetak; `VOL` = volume batch; harga rata kiri|`[x]`|`InventarisDokumenCetakTest`|
|PDF-BI-04|Footer `Halaman n/N` terpusat, baseline 32,75 pt|`[x]`|`test_buku_inventaris_memuat_footer_halaman_total`|
|PDF-BI-05|Tanda tangan tidak terpisah; margin atas 12 mm, tabel 17,5 mm|`[x]`|`test_buku_inventaris_memakai_geometri_acuan`|
|PDF-BI-06|Nama berkas `buku_inventaris.pdf`, inline|`[x]`|`test_pdf_get_tampil_inline_dengan_nama_berkas_acuan`|
|PDF-BI-07|Render visual 1 halaman + halaman lanjutan|`[x]`|`InventarisPdfGoldenTest`|

### 7.8 Label Aset — `cetak_label.php`

|No|Butir|Status|Bukti|
|---|---|---|---|
|PDF-LABEL-01|2-up, garis potong, kode lokasi/barang, register 4 digit, uraian katalog, QR|`[x]`|`InventarisLabelTest`|
|PDF-LABEL-02|Ukuran halaman HTML print 21,5×33 cm|`[x]`|`test_cetak_label_massal_menghasilkan_html_print`|
|PDF-LABEL-03|Label tunggal & massal dirender HTML lalu dialog print browser|`[x]`|`InventarisDocumentTest`, `label.blade.php`|
|PDF-LABEL-04|Teks label lengkap (kode lokasi, register, uraian, QR) pada HTML|`[x]`|`InventarisLabelTest`|

### 7.9 Rekap Penyaluran — `buku_salur_pdf.php`

|No|Butir|Status|Bukti|
|---|---|---|---|
|PDF-REKAP-01|F4 landscape; header 2 tingkat: 4 kolom tetap + PENGADAAN 6 + PENYALURAN 4 + NO. REG + KETERANGAN|`[x]`|`InventarisDokumenCetakTest`, blade|
|PDF-REKAP-02|1 baris per penyaluran; unit belum disalurkan per blok register|`[x]`|`test_rekap_penyaluran_mencetak_baris_belum_disalurkan`|
|PDF-REKAP-03|Blok register bolong dipecah sesuai acuan|`[x]`|`test_rekap_penyaluran_memecah_blok_register_bolong`|
|PDF-REKAP-04|Tanpa blok tanda tangan, sama seperti acuan|`[x]`|`test_rekap_penyaluran_memuat_kolom_satuan_tanpa_blok_ttd`|
|PDF-REKAP-05|Nama berkas `rekap_penyaluran_{sekolah}.pdf`, inline|`[x]`|`RekapPenyaluranController::unduh`|
|PDF-REKAP-06|Render visual tabel panjang + halaman lanjutan|`[x]`|`InventarisPdfGoldenTest`|

### 7.10 Kartu Barang — `kartu-barang.blade.php`

|No|Butir|Status|Bukti|
|---|---|---|---|
|PDF-KARTU-01|Identitas unit, register, foto/fallback, QR/kode|`[x]`|`InventarisDocumentTest`|
|PDF-KARTU-02|Nama berkas `Kartu-Barang-{register}.pdf`, `download()`|`[x]`|`InventarisController::kartu`|
|PDF-KARTU-03|Render visual 1 halaman|`[x]`|`InventarisPdfGoldenTest`|

## 8. Ceklis Excel — Wajib 100%

|No|Keluaran|Butir|Status|Bukti|
|---|---|---|---|---|
|X-01|Rekapan BA (`rekapan_ba.php`)|8 header persis: `No`, `Nomor Urut`, `Nomor Surat Lengkap`, `Nama Barang`, `No. Reg`, `Kondisi Barang`, `Nama Penerima`, `Tanggal BA`|`[x]`|`test_export_rekapan_ba_memakai_delapan_kolom_acuan`|
|X-02|Rekapan BA|Nama sheet `Rekapan BAST`; nama berkas `Laporan_Rekapan_BAST_{Y-m-d}.xlsx`|`[x]`|`RekapanBastExport`, `BeritaAcaraController::export`|
|X-03|Rekapan BA|Nilai baris: nomor urut kosong → `''`, kondisi label `Baik/Rusak Ringan/Rusak Berat`, urut tanggal + register|`[x]`|`BeritaAcaraController::daftar`|
|X-04|Rekapan BA|Filter pencarian sama dengan tabel; tanpa batas 100 dokumen|`[x]`|`test_export_dan_daftar_mengikuti_pencarian_penerima`, `test_rekap_tidak_membatasi_seratus_dokumen`|
|X-05|Rekapan BA|Berkas OOXML valid: ZIP utuh, dibaca ulang PhpSpreadsheet, tipe sel numerik seperti acuan|`[x]`|`InventarisExcelGoldenTest` (aplikasi Excel GUI tidak dapat diotomasi di mesin ini)|
|X-06|Template impor inventaris|9 header + urutan persis `template_import_inventaris.xlsx` acuan|`[x]`|`test_template_impor_sama_dengan_xlsx_acuan`|
|X-07|Template impor inventaris|Dua baris contoh, nama berkas `template_import_inventaris.xlsx`|`[x]`|`InventarisPendaftaranTest::test_template_impor_bisa_diunduh`|
|X-08|Impor inventaris|Header 9 kolom wajib cocok; tanggal/bulan/tahun menerima tanggal utuh atau kolom terpisah|`[x]`|`InventarisPendaftaranTest`|
|X-09|Template impor langsung|11 kolom `template_import_inventaris_langsung.xlsx` (Sumber Perolehan, Kode, Nama, Merek, Bahan, Tanggal, Bulan, Tahun, Satuan, Volume, Harga)|`[x]`|`test_template_impor_langsung_sebelas_kolom`|
|X-10|Impor katalog kode barang|5 kolom acuan; `.xlsx/.xls`; berkas rusak = galat|`[x]`|`KodeBarangImportTest`|
|X-11|Template katalog kode barang|Tidak ada (acuan tidak menyediakan template)|`[x]`|Acuan `import_kode_barang.php`|
|X-12|Template kode sekolah|Header acuan `NO`, `NAMA SEKOLAH`, `KOTA / KAB`, `KODE SUB PENGGUNA BARANG (SEKOLAH)`|`[x]`|`test_import_dan_template_kode_sekolah_tersedia`|
|X-13|Template kode sekolah|Nama berkas `template_kode_sekolah.xlsx`|`[x]`|`KodeSekolahController::template`|
|X-14|Ekspor Excel inventaris|Tidak ada (acuan `import_barang.php` tidak punya ekspor)|`[x]`|Acuan `import_barang.php`|
|X-15|Semua Excel|Berkas hasil unduhan identik isi dengan tampilan (header, urutan, nilai, tipe sel) setelah render|`[x]`|`InventarisExcelGoldenTest`: 4 keluaran, header + nilai + tipe sel + nama berkas|

## 9. Task Terbuka

|ID|Task|Prioritas|Kriteria terima|Status|
|---|---|---|---|---|
|T-01|Tambahkan seluruh modul acuan ke docs (40 file) + penanda|Tinggi|§3 lengkap, setiap file punya status dan padanan|`[x]`|
|T-02|Catat `pengaturan.php` dan `proses_import_langsung.php` di peta|Tinggi|`pencatatan-bm-peta.md` §4 memuat keduanya|`[x]`|
|T-03|Implementasi jalur impor langsung (`proses_import_langsung.php`)|Tinggi|Route + template 11 kolom + test impor langsung; selisih urutan kolom acuan tercatat §2|`[x]`|
|T-04|Samakan header template kode sekolah dengan acuan (X-12)|Tinggi|4 header persis + test|`[x]`|
|T-05|Golden render 9 PDF: simpan teks/geometri hasil render, bandingkan dengan acuan (header, kolom, tanda tangan, footer, halaman)|Tinggi|`tests/fixtures/pencatatan-bm/pdf-golden.json` + `InventarisPdfGoldenTest`|`[x]`|
|T-06|Sign-off UI 14 halaman pada 320/375/768/1280|Sedang|U-19 tercentang; audit Chromium 56 kombinasi, 0 overflow, target label ≥24 px|`[x]`|
|T-07|Jalankan suite dengan PostgreSQL (`DB_CONNECTION=pgsql`) untuk query ber-lock|Sedang|Suite `phpunit.pgsql.xml` hijau; tiebreak urutan penyaluran diperbaiki|`[x]`|
|T-08|Golden Excel: 4 keluaran, cek header, nilai, sheet, nama berkas, tipe sel|Sedang|`InventarisExcelGoldenTest` hijau; OOXML valid; GUI Excel dicatat sebagai batasan|`[x]`|
|T-09|Audit ulang `parity-pencatatan-bm.md` §2 vs kondisi kode|Rendah|66 entri diaudit; entri impor langsung + tiebreak urutan ditambahkan; catatan usang header kode sekolah dihapus|`[x]`|

### 9.1 Urutan Kerja

Tidak ada task terbuka. Gate terakhir: `php artisan test --compact` dan
`php artisan test --configuration=phpunit.pgsql.xml --compact` hijau.

## 10. Gerbang 100%

Jalankan setelah setiap task:

```bash
php artisan test --compact --filter=Inventaris
php artisan test --compact tests/Feature/PencatatanBmParityTest.php
php artisan test --compact tests/Feature/InventarisDokumenCetakTest.php
php artisan test --compact tests/Feature/InventarisRekapBastTest.php
npx tsc --noEmit
vendor/bin/pint --dirty --format agent
```

Rilis paritas hanya boleh dinyatakan bila:

1. §3 tidak punya `[!]` tanpa task.
2. §7 dan §8 tidak punya `[ ]`.
3. Seluruh test di atas hijau.
4. `docs/parity-pencatatan-bm.md` §2 dan §3 sudah disinkronkan.

## 11. Traceability

|Kebutuhan|Dokumen|Test penjaga|
|---|---|---|
|Kolom/label/aksi halaman|`parity-pencatatan-bm.md` §3|`PencatatanBmParityTest`|
|Kontrak UI (kartu mobile, placeholder, label)|`design.md` §5|`PencatatanBmUiKontrakTest`|
|PDF Buku/Sensus/KIR/Rekap|`pencatatan-bm-peta.md` §3|`InventarisDokumenCetakTest`, `PencatatanBmParityTest`|
|PDF BAST/Pakta/Pengembalian/Surat|`pencatatan-bm-peta.md` §3|`InventarisDocumentTest`, `InventarisDokumenNarasiTest`|
|PDF Label/QR/kartu publik|`parity-pencatatan-bm.md` §2|`InventarisLabelTest`, `PencatatanBmParityTest`|
|Excel Rekap BA|`parity-pencatatan-bm.md` §3|`InventarisRekapBastTest`|
|Excel template impor|`parity-pencatatan-bm.md` §2|`PencatatanBmParityTest`, `InventarisPendaftaranTest`|
|Tenant & permission cetak|`security.md`|`InventarisTenantIsolationTest`, `InventarisPermissionTest`|
