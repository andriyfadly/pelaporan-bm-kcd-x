# Panduan Penggunaan (User Manual)

Panduan operasional sistem Pelaporan Belanja Modal Cabang Dinas Pendidikan Wilayah X.

---

## 1. Peran & Hak Akses

| Peran | Akses Halaman | Kredensial & Scope |
|---|---|---|
| **Operator Sekolah** | Dashboard Sekolah, Data Barang (Buku SPJ), Input Realisasi, Data Realisasi, Cetak Laporan, Ubah Password, **Distribusi BHP (barang, penyedia, divisi, penerimaan, pengajuan, dokumen, laporan; tanpa review/approval)**, **Pencatatan BM** | Username `[npsn]-admin`; password awal diberikan maintainer. Terikat satu sekolah. Wajib ganti password saat login pertama dan setiap 90 hari. |
| **Admin KCD** | Dashboard Wilayah, Master Kode Barang, Acuan Belanja Modal, Rekapan Sekolah, Kelola Pengguna, Cetak Laporan, **Distribusi BHP** | Username `admin_kcd`. Akun `admin` tanpa `sekolah_id`. Memiliki wewenang lintas sekolah dan kunci laporan. |
| **Operator Divisi** | **Distribusi BHP: Pengajuan saja** (buat & submit) | Role khusus BHP. Tanpa akses master, penerimaan, approval, atau cetak. |
| **Bendahara Sekolah** | Dashboard Sekolah, Data Barang (Buku SPJ), Input Realisasi, Data Realisasi, Cetak Laporan, **Distribusi BHP (lihat + pengajuan)**, **Pencatatan BM (inventaris, penyaluran, mutasi, pengembalian)** | Terikat satu sekolah; tanpa approval/cetak BHP. |

---

## 2. Alur Login & Keamanan Password

1. **Login Perdana**:
   - Masuk menggunakan username `[npsn]-admin` dan password awal yang diberikan maintainer. Jangan membagikan password melalui dokumentasi atau chat.
   - Sistem secara otomatis mendeteksi akun baru (`password_changed_at = null`) dan langsung mengarahkan pengguna ke **Dedicated Page Ubah Password** (`/ubah-password`).
2. **Aturan Password Baru**:
   - Wajib memenuhi kriteria rumit: minimal 8 karakter, kombinasi huruf besar, huruf kecil, angka, dan karakter simbol/tanda baca.
   - Tidak boleh sama dengan password saat ini.
3. **Masa Berlaku Berkala**:
   - Password kedaluwarsa setelah 90 hari (3 bulan).
   - Pengguna wajib mengganti password sebelum dapat mengakses kembali modul operasional.

---

## 3. Alur Kerja Operator Sekolah

```text
[1. Buat Dokumen SPK] ──> [2. Alokasikan Realisasi ke Kodering] ──> [3. Pantau Acuan] ──> [4. Kirim Laporan] ──> [5. Cetak 26 Kolom]
```

### Langkah 1: Input Dokumen SPK & Item Barang
1. Masuk ke menu **Buku SPJ / Data Barang** (`/pelaporan-bm/spj`), pilih bulan.
2. Klik tombol **+ Tambah SPJ**, lalu pilih kategori (**Peralatan & Mesin** atau **Buku**).
3. Isi informasi kontrak: No SPK, No SP2D, Sumber Perolehan (BOS Reguler / Kinerja), No Berita Acara (BA) dan Tanggal BA (wajib).
4. Masukkan rincian barang per accordion: cari dari **Katalog Pagu** (mengisi otomatis Kode Barang, Nama Barang, Jenis Aset), lalu lengkapi Merk/Tipe, Satuan, Volume, dan Harga Satuan. Untuk kategori **Buku**, No Sertifikat/Penerbit wajib diisi.
5. Klik **Simpan Realisasi**. Isi form tersimpan otomatis sebagai draft di browser — aman jika halaman ter-refresh, draft hilang setelah tersimpan.

**Alternatif: Import Excel** (hanya sekolah tertentu yang memiliki tombol ini). Klik **Import Excel** di halaman Data Barang, unduh **Template**, isi 12 kolom (No. SP2D, Sumber Perolehan\*, No. SPK/Kwitansi\*, BA NO\*, BA TGL\*, Kode Barang, Merk/Tipe\*, No. Sertifikat/Pabrik/Penerbit, Ukuran/Dimensi Bangunan, Satuan\*, Volume\*, Harga Satuan\* — `*` = wajib; Kode Barang harus ada di katalog), lalu unggah. Import bersifat **all-or-nothing**: bila ada satu baris tidak valid, seluruh impor dibatalkan dan sistem menampilkan nomor baris + alasannya. Baris dengan No. SPK sama otomatis digabung menjadi satu dokumen SPK multi-item.

### Langkah 2: Alokasikan Realisasi ke Kodering
1. Buka menu **Input Realisasi** (`/pelaporan-bm/input-realisasi`), pilih bulan.
2. Pada kodering yang belum terpenuhi, klik tombol **+** lalu centang item SPJ yang masuk kodering tersebut.
3. Simpan — item tercatat di tabel realisasi dan tampil di menu **Data Realisasi** (`/pelaporan-bm/realisasi`). Total alokasi tidak boleh melebihi sisa anggaran kodering.

### Langkah 3: Pantau Target Acuan Kodering
1. Pada halaman **Input Realisasi**, periksa kolom **Realisasi** dan **Kekurangan** per kodering rekening belanja modal (klik kode rekening untuk melihat daftar uraiannya).
2. Kekurangan berwarna hijau berarti kodering sudah balance; gunakan tombol **Edit** untuk mengubah alokasi.

### Langkah 4: Kirim & Cetak Laporan Bulanan
1. Ketika total kekurangan = Rp 0, klik **Kirim Laporan** di panel bawah Input Realisasi (konfirmasi lalu status berubah `menunggu_approval` dan data terkunci).
2. Setelah disetujui Admin KCD, buka menu **Cetak Laporan** (`/pelaporan-bm/cetak`), pilih bulan, lalu unduh format resmi Excel 26 kolom.
3. Menu **Data Realisasi** juga menyediakan unduhan **Laporan XLSX** sesuai filter dan **Template Isian** Excel.

---

## 4. Alur Kerja Admin KCD

### Langkah 1: Unggah Target Acuan Anggaran
1. Buka menu **Acuan Belanja Modal** (`/pelaporan-bm/acuan`).
2. Masukkan pagu per kodering per sekolah secara manual atau gunakan tombol **Import Excel**.

### Langkah 2: Monitoring Wilayah di Dashboard
1. Buka **Dashboard** (`/dashboard`).
2. Filter periode bulan dan tahun anggaran.
3. Pantau sekolah yang **Selesai Lapor** vs **Belum Lapor**.

### Langkah 3: Verifikasi & Gembok Laporan Sekolah
1. Buka menu **Rekapan Sekolah** (`/pelaporan-bm/rekapan`).
2. Pilih bulan; daftar menampilkan sekolah yang memiliki target acuan pada bulan tersebut, diurutkan TUNTAS dulu lalu alfabetis. Gunakan kotak SUDAH SELESAI / BELUM SELESAI atau pencarian nama/NPSN untuk menyaring.
3. Klik **Lihat** untuk membuka rincian dua tab: REKENING ACUAN (acuan vs realisasi per kodering, badge SESUAI/BELUM SESUAI) dan INPUT REALISASI (log fisik barang yang dialokasikan operator ke rekening acuan).
4. Pada laporan berstatus **Wait ACC**, klik **ACC** untuk menyetujui (terkunci otomatis), atau **Buka Edit** untuk mengembalikan status ke draft agar operator dapat mengisi ulang (tanpa menghapus data).

---

## 5. Log Aktivitas (Super Admin & Admin KCD)
Menu **Log Aktivitas** (`/admin/log-aktivitas`) terlihat untuk role `super_admin`
dan `admin_kcd`. Berisi jejak audit sistem: pembuatan/ubah/hapus data
(SPJ, realisasi, acuan, kode barang, user, kunci laporan), login/logout,
ganti password, kirim & verifikasi laporan, import, dan unduhan.
Aktivitas yang dilakukan `super_admin` hanya terlihat oleh super_admin sendiri.

1. Buka menu **Log Aktivitas** di grup Master Data.
2. Saring dengan filter: aksi (event), entitas, sekolah, rentang tanggal,
   atau kata kunci ringkasan.
3. Klik **Lihat perubahan** pada baris untuk membuka diff sebelum/sesudah
   (before/after) perubahan data.

---

## 6. Panduan Distribusi BHP

Modul ini mengelola **Barang Habis Pakai** dengan sumber dana **BOS** atau
**BOPD**. Aturan utama: pilih sumber dana lebih dulu, karena stok dan laporan
BOS dan BOPD **tidak pernah tercampur**.

Menu BHP di sidebar menampilkan grup **Distribusi BHP BOS** dan
**Distribusi BHP BOPD**. Dokumen dikelompokkan dalam **Dokumen Penyaluran**
dan **Buku & Dokumen Laporan** yang dapat dibuka sesuai kebutuhan. Pemilih dana
di bawah header menunjukkan dana aktif. Pergantian dana pada laporan mempertahankan
bulan/tahun, tetapi tidak membawa pilihan barang dari dana sebelumnya.
Menu mobile dapat ditutup lewat tombol tutup atau Escape dan menutup setelah
Anda berpindah halaman.

Dashboard BHP menampilkan statistik BOS/BOPD terpisah. Gunakan pintasan
**Ajukan Barang**, **Review Pengajuan**, **Catat Penerimaan**, atau
**Lihat Stok** sesuai tugas; pintasan yang tidak diizinkan tidak ditampilkan.

### 6.1 Istilah Stok

| Angka | Arti |
|---|---|
| **Fisik** | Total barang yang sudah diterima |
| **Terpakai** | Jumlah yang sudah disetujui/disalurkan |
| **Reservasi** | Jumlah pada pengajuan yang sudah disubmit tapi belum diputus |
| **Tersedia** | Fisik − Terpakai − Reservasi (tidak pernah negatif) |

### 6.2 Menyiapkan Master Data (Admin/Operator Sekolah)

1. **Kode Rekening** (`/distribusi-bhp/{bos|bopd}/master/kode-rekening`): Admin
   menyiapkan kode per sumber dana. Saat memasangkan kode barang pada daftar,
   simpan pilihan atau batalkan sebelum berpindah halaman paginasi.
2. **Barang** (`/distribusi-bhp/{bos|bopd}/master/barang`) — pilih kode rekening, isi nama,
   satuan, dan harga satuan. **Kode Barang/NUSP di-generate otomatis** dari kode barang kode
   rekening (format `{kode_barang}.{urut:3}`, mis. `1.1.7.01.01.001`) — kode rekening wajib
   sudah memiliki Kode Barang. Tabel menampilkan NUSP, satuan, harga terakhir (jumlah varian
   harga), dan kode rekening. Tombol **Kelola Harga** membuka halaman untuk menambah/mengubah/
   menghapus varian harga; **Edit** dan **Hapus** mengelola data barangnya (barang yang masih
   dipakai penerimaan/pengajuan tidak dapat dihapus). Halaman ini juga punya kartu statistik
   dan export CSV.
   Mengubah kode rekening saat Edit akan menghasilkan NUSP baru saat disimpan;
   periksa petunjuk pada form sebelum menyimpan.
   **Import Excel**: unduh template (kolom: Kode Rekening, Nama Barang, Satuan, Harga Satuan),
   isi, lalu unggah. Kode Barang/NUSP di-generate otomatis; nama barang sama dengan harga
   berbeda menambah varian harga, nama & harga sama persis ditolak (duplikat). Import bersifat
   **all-or-nothing** (satu baris tidak valid membatalkan seluruh impor;
   maksimal 1.000 baris dan 10 MB). Pilih berkas, lalu **Periksa Berkas** untuk
   melihat nilai yang dibaca, aksi setiap baris, dan kesalahan bernomor baris
   Excel. Pratinjau belum menyimpan data. **Simpan Impor BOS/BOPD** hanya aktif
   bila seluruh baris valid; server memeriksa ulang berkas asli sebelum menyimpan.
   Bila gagal, file tetap dipilih; perbaiki berkas lalu unggah kembali.
3. **Penyedia** (`/distribusi-bhp/penyedia`) — data rekanan/supplier (berlaku lintas sumber dana).
4. **Penugasan Pegawai** (`/master-data/penugasan`, menu Master Data sekolah — di luar menu BHP) — data penandatangan
   dokumen: **Kepala Sekolah**, **Wakasek Sarpras**, dan **Pembantu
   Pengurus Barang**. Isi nama, pangkat/golongan, NIP, jenis jabatan
   (definitif/Plt./Plh.), dan masa jabatan. **Wajib lengkap ketiga jabatan
   sebelum pengajuan dapat disetujui.** Riwayat pejabat lama tetap tersimpan;
   menambah pejabat aktif otomatis menutup masa jabatan pejabat sebelumnya.
5. **Divisi & Operator** (`/distribusi-bhp/divisi`) — buat divisi sekaligus akun
   operatornya (username otomatis `{npsn}-{suffix}`). Tiap kartu divisi punya
   tombol **Edit Divisi** dan **Hapus Divisi**; penghapusan juga menghapus
   seluruh akun operatornya dan ditolak bila divisi masih memiliki pengajuan.
   Preview username lengkap tampil saat suffix diketik. Bagian **Akun Operator**
   memiliki **Reset Password** serta **Nonaktifkan/Aktifkan** yang hanya mengubah
   akun. Penonaktifan menghentikan sesi login tanpa menghapus divisi atau pengajuan.
   Password baru minimal 8 karakter, huruf besar/kecil, angka, dan simbol.
   Password awal dan password hasil reset wajib diganti saat login berikutnya.
   Membatalkan dialog reset membersihkan isian password; jangan gunakan akun bersama.

   **Koordinator Divisi**: pilih dari daftar pegawai sekolah pada modal
   Tambah/Edit. Server mencatatnya sebagai penugasan jabatan
   `koordinator_divisi` untuk divisi itu (masuk riwayat **Penugasan Pegawai**),
   sehingga nama/NIP tidak disalin ke data divisi. Satu divisi hanya punya satu
   koordinator aktif, tetapi sekolah boleh punya koordinator di setiap divisi.
   Koordinator inilah yang **menandatangani Nota Permintaan** sebagai
   `Pemohon`. Mengosongkan pilihan mengakhiri masa jabatan; riwayatnya tetap
   tersimpan dan dokumen lama tidak berubah.

### 6.3 Mencatat Penerimaan Barang

1. Buka **Penerimaan Barang** (`/distribusi-bhp/{bos|bopd}/penerimaan`) pada
   grup sumber dana yang benar.
2. Isi No. BAST, Tanggal BAST, dan Penyedia. Klik **Pilih Barang** untuk memilih
   beberapa barang sekaligus dengan pencarian nama/NUSP. Pada ponsel gunakan
   **Katalog/Terpilih**, lalu **Tambahkan ke Penerimaan**. Batal tidak mengubah
   daftar utama. Barang tanpa stok tetap boleh dipilih karena ini barang masuk.
   Isi jumlah dan harga satuan di form utama. Subtotal serta **Total Nilai
   Penerimaan** tampil dalam rupiah. Kesalahan ditampilkan dekat isian;
   kegagalan tidak menghapus form. **Simpan Penerimaan** menambah stok sekolah.
   Tanggal BAST menentukan bulan stok masuk.
   Bila belum dibayar, kosongkan **No. Kwitansi dan Tanggal Pembayaran**.
   Bila salah satunya diisi, yang lain wajib ikut diisi.
3. Untuk posisi persediaan awal 1 Januari, gunakan **Saldo Awal**, bukan
   Penerimaan Barang. Pilih tahun, lalu isi barang, jumlah, dan harga satuan.
4. **Lunas Bayar** (`/distribusi-bhp/{bos|bopd}/penerimaan/lunas-bayar`) menampilkan
   penerimaan yang **barangnya sudah datang tetapi transaksi keuangannya belum
   terjadi** (kwitansi masih kosong). Tombol **Tandai Bayar** mengisi No. Kwitansi
   dan Tanggal Pembayaran; setelah itu baris keluar dari daftar.
   Pembayaran yang jatuh setelah bulan penerimaan tetap membuat bulan
   penerimaannya bertanda “Lunas Bayar”, dan barisnya tidak berpindah bulan.

> **Stok selalu milik satu sekolah.** Tidak ada stok bersama antar sekolah —
> penerimaan yang Anda catat hanya menambah stok sekolah Anda sendiri.

Menambah barang baru ke periode saldo awal yang **sudah punya data** akan
menambahkan barang itu ke periode tersebut; hanya barang yang sudah terdaftar
di periode itu yang ditolak sebagai duplikat.

Halaman **Saldo Awal BHP** (`/distribusi-bhp/{bos|bopd}/saldo-awal`)
menyediakan tambah manual atau import Excel. Pilih tahun dan berkas lalu
**Periksa Berkas untuk Tahun …**. Pratinjau menampilkan dana, tahun, nilai sel,
dan kesalahan dengan nomor baris Excel asli. **Simpan Saldo Awal …** hanya aktif
untuk pratinjau valid; server memeriksa ulang sebelum menyimpan secara atomik.
Gunakan template .xlsx/.xls, maksimal 10 MB dan 2.000 baris. Satu baris tidak
valid membatalkan seluruh impor; file tetap dipilih saat gagal atau batal.
Hapus satu baris hanya menghapus barang itu; barang lain pada periode yang sama
tetap ada. Barang yang dipakai pengajuan aktif tidak dapat dihapus.

### 6.4 Membuat & Mengajukan Pengajuan

1. Buka **Pengajuan / Nota Permintaan** (`/distribusi-bhp/{bos|bopd}/pengajuan`, menu sidebar
   di sub-grup **Distribusi Barang**). Sumber dana sudah ditentukan oleh grup
   BOS/BOPD yang dipilih.
2. Isi tanggal, lalu klik **+ Tambah Barang** untuk membuka pemilih fullscreen.
   Cari nama barang atau NUSP dan centang beberapa barang di katalog;
   pilihan tampil di panel Barang Terpilih.
   Pada ponsel, gunakan tombol **Katalog** / **Terpilih** untuk berganti tampilan.
   Barang yang sudah masuk pengajuan ditandai dan tidak bisa ditambahkan lagi;
   stok kosong tetap terlihat tetapi tidak bisa dipilih.
   Klik **Tambahkan ke Pengajuan**, lalu isi jumlah dan keperluan di halaman
   utama. Langkah ini belum mengirim pengajuan atau mereservasi stok.
   **Batal**, Escape, atau menutup dialog tidak mengubah daftar utama.
   Anda dapat membuka pemilih lagi untuk menambah barang lain, atau menghapus
   barang dari daftar utama. Peringatan muncul bila jumlah melebihi stok.
3. Klik **Ajukan Pengajuan**, periksa konfirmasi, lalu pilih **Ya, Ajukan**.
   Tidak ada langkah draft terpisah. Sistem memeriksa stok Tersedia dan,
   bila cukup, membuat pengajuan sekaligus mereservasi jumlah tersebut.
   Bila stok tidak cukup, seluruh transaksi dibatalkan, pesan sisa stok
   ditampilkan, dan isian tetap ada untuk diperbaiki.
   Harga satuan tiap barang diisi otomatis dari **harga master terakhir**
   sebagai perkiraan. Saat pengajuan disetujui, nilainya dihitung ulang dengan
   **FIFO** (stok tertua keluar lebih dulu); nilai itulah yang tercetak di
   Buku Pengeluaran dan Buku Penyaluran, dan tidak berubah saat harga master
   diperbarui.
4. Isian yang belum terkirim disimpan otomatis di perangkat, terpisah untuk
   BOS/BOPD, dan dipulihkan saat halaman dibuka ulang. Isian dibersihkan setelah
   berhasil dikirim. Bila muncul peringatan penyimpanan perangkat tidak
   tersedia, jangan tinggalkan halaman sebelum pengajuan berhasil.
5. Riwayat menampilkan pengajuan yang sudah diajukan beserta statusnya:
   **Menunggu Review**, **Disetujui**, atau **Ditolak**. Pengajuan yang sudah
   diajukan tidak bisa diedit — perubahan dilakukan lewat Reject lalu buat
   pengajuan baru.
   Gunakan Detail untuk membaca keputusan dan alasan penolakan. Tombol
   Dokumen pada riwayat tersedia setelah pengajuan Disetujui.

### 6.5 Review & Approval (Admin)

1. Buka **Review Pengajuan** (`/distribusi-bhp/{bos|bopd}/review-pengajuan`),
   **menu sidebar terpisah** dari Pengajuan/Nota Permintaan. Pilih pengajuan
   berstatus `submitted`.
2. Klik **Review** untuk membuka pemeriksaan fullscreen. Setiap barang
   menampilkan permintaan, reservasi, dan keperluan. Isi jumlah disetujui,
   maksimal jumlah diminta; gunakan **Sesuai Permintaan** atau **Tidak
   Disetujui** (0) untuk keputusan cepat per barang. Catatan persetujuan
   opsional; alasan penolakan wajib. Ringkasan menunjukkan jumlah barang
   diterima dan jumlah yang dikoreksi.
   Pilih **Setujui Pengajuan** atau **Tolak Pengajuan**, lalu periksa ringkasan
   jumlah sebelum konfirmasi. Batal mempertahankan isian; kesalahan server
   mengembalikan Anda ke pemeriksaan dengan jumlah/catatan tetap ada.
3. Approval ditolak bila pejabat penandatangan (kepala sekolah, wakasek
   sarpras, pembantu pengurus barang) belum lengkap pada tanggal pengajuan;
   halaman review menampilkan peringatannya.
4. Setelah konfirmasi persetujuan, indikator loading tampil selama server
   memperbarui stok dan membuat **7 dokumen transaksi**: Nota Permintaan,
   Surat Permintaan, Surat Perintah Penyaluran, BAST, BAP, Buku Pengeluaran,
   dan Buku Penyaluran. Nomor serta snapshot pejabat/buku disimpan dalam satu
   transaksi; kegagalan membatalkan seluruh persetujuan. Tunggu hingga selesai,
   lalu gunakan **Lihat Dokumen**. PDF dirender saat diunduh, bukan saat approval.
   Stok Opname tetap dibuat terpisah sesuai periode dan aturan hari kerja.

### 6.6 Mencetak Dokumen

1. Dari riwayat pengajuan Disetujui, buka **Dokumen**. Daftar dokumen per jenis
   juga memiliki tautan ke pengajuannya, terpisah dari tombol unduhan.
2. **Unduh PDF** mengambil satu dokumen; **Unduh Semua PDF (ZIP)** mengambil
   arsip berisi satu PDF per dokumen, bukan PDF gabungan. Tiap dokumen tetap
   menggunakan kertas dan orientasinya sendiri (Surat Permintaan landscape,
   Stok Opname F4). Tombol unduh hanya tampil bila Anda memiliki izin cetak.
   Saat ZIP disiapkan, tombol nonaktif dan indikator mengikuti respons server.
   Setelah berkas diterima, browser memulai unduhan. Bila gagal, pesan tampil
   dan unduhan dapat dicoba kembali tanpa menghapus dokumen.
   Kop surat hanya ada pada dokumen yang memang berkop: Nota Permintaan,
   Surat Penyaluran, BAST, BAP, dan Stok Opname. Surat Permintaan dan tiga buku
   besar (Pengeluaran, Penerimaan, Penyaluran) sengaja tanpa kop, mengikuti
   template baku.
3. Bagian **Stok Opname Periode** terpisah dari daftar dokumen siap unduh.
   Pemegang izin cetak membuat opname langsung dari arsip **Stok Opname**
   (menu Laporan) tanpa memilih pengajuan: isi tanggal pemeriksaan lalu tekan
   **Buat Stok Opname**. Tombol pada pengajuan disetujui tetap tersedia untuk
   pengajuan lama.
   Untuk pengajuan lama, **Lengkapi Dokumen Transaksi Lama** hanya menampilkan
   dokumen yang belum dibuat, tanpa menimpa dokumen yang sudah ada.
   Tanggal titimangsa opsional; kosong memakai tanggal pengajuan, tanggal lampau
   memakai snapshot periode tersebut. Kegagalan mempertahankan tanggal dan pesan.
   Snapshot stok opname/buku hanya memuat data sekolah pengajuan.
   Stok Opname dibatasi **satu per sekolah, sumber dana, dan bulan** dan wajib
   bertanggal **hari kerja**: Sabtu, Minggu, dan libur nasional ditolak dengan
   pesan yang menyebutkan hari kerja terakhir bulan itu. Permintaan ulang pada
   bulan yang sama mengembalikan dokumen yang sudah ada, bukan membuat duplikat.
   Cuti bersama tetap dianggap hari kerja.
4. Operator divisi hanya dapat membuka dokumen pengajuan divisinya sendiri;
   dokumen divisi lain ditolak (403).

> **Format tanggal.** Seluruh tanggal pada dokumen cetak memakai bahasa
> Indonesia (`30 Juni 2026`, `Selasa`), sedangkan kolom tanggal pada tabel buku
> memakai `dd-mm-yyyy` (`30-06-2026`) mengikuti template baku.

### 6.7 Melihat Laporan

1. Buka **Laporan Stok** (`/distribusi-bhp/{bos|bopd}/laporan`), pilih sumber dana BOS/BOPD (lewat grup sidebar).
   Tabel menampilkan Fisik, Terpakai, Reservasi, Tersedia, dan **Nilai (Rp)**.
   Nilai persediaan = nilai sisa layer **FIFO** yang belum terpakai sampai
   akhir periode; harga satuannya = nilai / fisik nyata (fallback harga master
   bila layer lama tidak bernilai). Reservasi belum mengurangi nilai karena
   barangnya belum keluar gudang. Di ponsel angka yang sama tampil sebagai
   kartu per barang.
2. Sub-grup **Laporan** di sidebar menyediakan halaman read-only per jenis:
   - **BAST Internal**: dokumen BAST (`jenis=bast`)
   - **Berita Acara Pemeriksaan**: dokumen BAP
   - **Buku Pengeluaran**: item yang sudah disetujui, lengkap dengan harga
     satuan dan nilai total dari snapshot FIFO saat approval
   - **Buku Penerimaan**: rekap barang masuk per bulan (tanggal, BAST,
     nota/invoice, penyedia, barang, jumlah, harga, nilai) + tombol cetak PDF
   - **Buku Penyaluran**: dokumen penyaluran
   - **Kartu Persediaan**: mutasi masuk/keluar dengan saldo berjalan
   - **Stok Opname**: arsip dokumen stok opname; pembuatan opname mandiri dan
     filter periode ada di halaman ini
3. **Rekonsiliasi bulanan** di halaman yang sama otomatis menampilkan rentang
   **bulan laporan yang dipilih**, sehingga kolom **Tutup** sepadan dengan
   angka stok di atasnya. Untuk beberapa bulan, pilih bulan awal dan akhir,
   lalu tekan **Tampilkan**. Bulan awal tidak boleh setelah bulan akhir.
   Daftar mobile menampilkan masuk, keluar, dan saldo tutup; bila ada anomali,
   gunakan **Lihat semua anomali** untuk membaca seluruh keterangannya.
4. Pada **Kartu Persediaan**, pilih barang lalu tekan **Tampilkan** atau Enter.
   Bila pilihan barang belum diterapkan, petunjuk menyebut barang yang masih
   menjadi sumber tabel dan unduhan. Filter bulan/tahun mempertahankan barang
   yang sudah diterapkan; pilihan barang baru diterapkan lewat **Tampilkan**.
   Data tetap mengikuti sumber dana halaman.
5. **Unduh Excel** tersedia sesuai izin cetak dan data untuk stok, buku
   pengeluaran, buku penerimaan, dan kartu persediaan. Daftar dokumen per jenis
   dapat difilter bulan/tahun atau **Semua periode**; admin KCD memilih sekolah
   lebih dulu. Tombol PDF mengunduh dokumen yang dipilih.

> **Batas tanggal.** Semua laporan berhenti di **hari ini** bila tanpa periode.
> Penerimaan atau pengajuan yang bertanggal di masa depan belum menambah stok
> dan belum masuk buku sampai tanggalnya tiba.

> Catatan peran: `operator_divisi` hanya dapat membuat dan mensubmit pengajuan
> divisinya; review, approval, master, dan cetak dikerjakan role sekolah/admin
> yang berwenang (`docs/security.md` §1). Dashboard operator divisi menampilkan
> statistik pengajuan divisinya saja.

### 6.8 Format nomor dokumen (Admin)

1. Buka **Settings BHP** (`/distribusi-bhp/settings`). Admin KCD memilih
   **Sekolah** lebih dulu pada pemilih di atas form; operator sekolah otomatis
   memakai sekolahnya. Lalu pilih BOS atau BOPD.
2. Isi format default. Format per jenis boleh kosong untuk mengikuti default.
   Setiap format yang diisi wajib memuat `{urut:1}`, `{urut:2}`, `{urut:3}`,
   atau `{urut:4}`; angka menentukan jumlah digit nomor urut.
3. Gunakan placeholder yang dijelaskan pada form, lalu tekan **Simpan Format
   BOS/BOPD**. Format disimpan terpisah per dana dan per sekolah, sehingga
   perubahan di satu sekolah tidak memengaruhi sekolah lain. Data penandatangan
   tetap dikelola melalui Master Data / Penugasan Pegawai.

> **Master per sekolah.** Halaman Master Barang, Kode Rekening, dan Penyedia
> hanya menampilkan data sekolah Anda. Admin KCD memilih sekolah pada pemilih
> **Sekolah** sebelum menambah atau mengubah data. Barang, kode rekening, dan
> penyedia milik sekolah lain tidak terlihat dan tidak dapat diubah lewat tautan
> langsung.

---

## 7. Panduan Pencatatan BM (Inventaris Aset)

Modul ini mencatat aset yang sudah dibelanjakan menjadi unit inventaris per
register, lalu menelusuri ke mana barang itu disalurkan.

### 7.1 Dari mana unit inventaris berasal

Ada dua jalur, keduanya bermuara ke daftar **Inventaris**:

1. **Sinkronisasi realisasi** — setelah laporan bulanan disetujui Admin KCD,
   admin menjalankan **Sinkronisasi** (`/pencatatan-bm/sinkronisasi`) untuk
   periode tersebut. Satu baris realisasi dengan volume N menjadi N unit.
2. **Tambah/impor sendiri** — di halaman **Inventaris** klik **Tambah Barang**
   untuk satu barang, atau unggah berkas Excel/CSV pada form yang sama.

### 7.2 Menambah barang manual

1. Buka **Pencatatan BM → Inventaris**, klik **Tambah Barang**.
2. Isi **Kode Barang** (bebas; kalau ada di master kode barang, nama/jenis/
   satuan terisi otomatis), **Nama Barang**, **Merek/Tipe**, **Tanggal
   Perolehan** (wajib), **Volume**, **Satuan**, **Harga Satuan**, **Asal
   Perolehan**, dan **Kondisi**.
3. Klik **Simpan**. Volume 3 menghasilkan tiga unit dengan register berurutan.

Setiap kolom menampilkan petunjuk abu-abu di dalam kotak isian, mis. `Contoh:
Lenovo ThinkPad` pada Merek/Tipe, `1–500` pada Volume, dan `Otomatis` pada
kolom yang terisi sendiri oleh sistem (nomor register, nomor surat). Petunjuk
itu hilang begitu kolom mulai diketik dan **bukan** nilai bawaan — kolom yang
wajib tetap harus diisi sendiri. Kolom tanggal tidak punya petunjuk karena
memakai pemilih tanggal bawaan browser.

Kolom yang **wajib diisi** diberi tanda bintang merah di belakang labelnya, dan
di atas form ada keterangan `* wajib diisi`. Pada form **Mutasi**, Ruang Tujuan
dan Penanggung Jawab tidak bertanda bintang karena cukup salah satu yang diisi
— keterangan di bawah kedua kolom itu menyebutkannya.

### 7.3 Impor Excel/CSV

1. Pada form yang sama, klik **Unduh template** untuk mendapat berkas acuan.
2. Isi kolom: Kode Barang, Nama Barang, Merek/Tipe, Tanggal, Bulan, Tahun,
   Satuan, Volume, Harga Satuan, Asal Perolehan. Tahun perolehan **wajib**.
3. Pilih berkas lalu klik **Impor**. Impor bersifat all-or-nothing: satu baris
   gagal membatalkan seluruh berkas, jadi tidak ada register yang terbit untuk
   data yang batal.

### 7.4 Nomor register

- Format tiga digit: `001`, `002`, dst.
- **Diulang dari 001 setiap tahun perolehan.** Barang tahun 2025 dan 2026
  masing-masing mulai dari `001`, jadi register selalu dibaca bersama tahunnya.
- Nomor yang sudah terbit tidak pernah dipakai ulang.

### 7.5 Penyaluran — penempatan pertama

1. Buka **Pencatatan BM → Buku Penyaluran**. Satu baris mewakili satu unit fisik.
2. Cari barang, pegawai, atau ruang; pencarian opsi membantu memilih lokasi
   dan penerima pada dropdown. Lokasi dan penerima wajib diisi.
3. Klik **SIMPAN DATA**. Baris tetap terlihat, kondisi ditandai hijau (Baik),
   kuning (Rusak Ringan), atau merah (Rusak Berat); tombol BAST berubah biru.

### 7.6 Mutasi — pindah dari lokasi pertama

1. Buka **Pencatatan BM → Mutasi**, klik **Mutasi Unit**.
2. Pilih unit yang **sudah disalurkan**, lalu isi ruang tujuan **atau**
   penanggung jawab tujuan (minimal salah satu).
3. Untuk mengoreksi kondisi saja tanpa memindahkan barang, gunakan halaman
   **detail unit** — bukan mutasi.

### 7.7 Pengembalian

1. Pastikan unit punya **BAST bernomor aktif** yang sesuai penerima dan ruangnya.
2. Buka **Pengembalian Barang**. Tanggal salur ditampilkan pada setiap barang.
3. Barang satu unit langsung memakai pengembalian semua. Untuk banyak unit,
   pilih semua atau sebagian dengan nomor register, lalu isi kondisi dan catatan.
4. Klik **Cetak & Proses**. Pengembalian dicatat pada hari ini, tidak boleh
   mundur atau mendahului penyaluran. Unit kembali ke gudang dan dapat disalurkan lagi.
5. **History Barang** menampilkan riwayat per unit; **Cetak BA** mengunduh ulang
   dokumen yang sama, termasuk tahun pengadaan dan catatan pengembalian.

### 7.8 Dokumen, label, dan BAST

- **Detail unit** menyediakan perubahan kondisi, unggah foto, Cetak Label (HTML print), dan QR.
  Pembuatan BAST dan Pakta Integritas hanya melalui **Buku Penyaluran**.
- **Alur BAST & Pakta Integritas**:
  1. Simpan penyaluran dengan lokasi dan penerima.
  2. Buka **BAST**, periksa tahun perolehan, nomor klasifikasi, dan tanggal,
     lalu **Generate PDF**. Isi kode klasifikasi di Struktur Manajemen bila belum ada.
  3. Buka **FAKTA** untuk Pakta barang tersebut. Riwayat kedua dokumen tersedia
     per unit, termasuk penitipan sebelumnya, dan PDF lama dapat diunduh ulang.
  4. BAST/Pakta baru tidak dapat dibuat untuk penitipan yang sama. Barang harus
     benar-benar dikembalikan dan disalurkan lagi; Edit, Restart, atau pembatalan
     nomor bukan pengganti pengembalian.
- **Berita Acara** (`/pencatatan-bm/berita-acara`) untuk mengoreksi atau
  membatalkan nomor BAST. Nomor yang masih aktif tidak boleh duplikat; nomor
  yang sudah dibatalkan boleh dipakai lagi.
- **Buku Inventaris** (`/pencatatan-bm/buku-inventaris`) membuka form filter
  cetak Buku Inventaris: pilih **Tanggal Laporan** dan **Tahun Perolehan** (atau
  Semua Tahun), periksa preview penanda tangan **Kepala Sekolah**, lalu klik
  **Generate Laporan PDF**. Berkas terbuka di tab baru dengan footer
  `Halaman n/N`. Barang yang tanggal perolehannya sesudah **Tanggal Laporan**
  tidak ikut tercetak, dan barang berstatus **dikembalikan** tetap muncul.
- **Dokumen** (`/pencatatan-bm/dokumen`) mendaftar dokumen tersimpan dan
  menyediakan cetak langsung: KIR per ruang, Buku Inventaris per tahun, dan
  Sensus Aset per tahun.
- **Data Pengguna Barang** (`/pencatatan-bm/pengguna`) menampilkan satu baris per
  transaksi penyaluran: nomor register sebagai rentang (`001-004`), `VOL` sebesar
  jumlah unit batch, tanggal pengadaan, `Keterangan` dari histori penyaluran,
  serta **Waktu Penyaluran** dari BAST yang memuat unit tersebut. Dari sini
  pegawai pemegang aset bisa dicetak Sensus PDF-nya atau dimintakan Surat
  Permohonan Pengembalian.
- Tanggal dokumen bisa diisi mundur; penandatangan mengikuti pejabat yang
  menjabat pada tanggal tersebut.

### 7.9 Impor Excel

Template impor berisi 9 kolom (`Kode Barang`, `Nama Barang`, `Merek / Type`,
`Tanggal`, `Bulan Perolehan`, `Tahun Perolehan`, `Satuan`, `Volume`,
`Harga Satuan`). Setelah berkas diunggah lewat tombol **Preview & Import**,
aplikasi membuka halaman verifikasi per item: operator wajib mengisi `Bahan`,
`Asal Perolehan`, dan `Kondisi Barang` sebelum menekan **Simpan Ke Inventaris**.
Tidak ada impor yang langsung menulis tanpa verifikasi.
