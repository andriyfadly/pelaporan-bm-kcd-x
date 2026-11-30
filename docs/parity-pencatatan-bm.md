# Paritas Pencatatan BM dengan Aplikasi Acuan

Modul Pencatatan BM ditiru **persis** dari aplikasi acuan PHP native
(`pencatatan-bm-kcd-x`): kolom tabel, label form, urutan, tombol, modal, dan tata
letak halaman. Dokumen ini adalah matriks paritas per halaman; penyimpangan yang
tidak tercatat di sini adalah bug.

Kontraknya dijaga `tests/Feature/PencatatanBmParityTest.php`. Setiap entri di
data provider test memuat daftar literal yang disalin dari source acuan, jadi
kolom yang hilang, berlebih, atau berpindah urutan langsung gagal.

## 1. Aturan

1. Setiap kolom, label, tombol, dan modal acuan wajib ada dengan **teks dan
   urutan persis** (termasuk singkatan seperti `MERK/TIPE`, `Tgl`, `Thn`).
2. Elemen yang hanya ada di aplikasi ini dihapus, kecuali pengecualian di §2.
3. Perilaku server mengikuti hasil acuan, tetapi scope `sekolah_id` dan
   validasi server tetap dijalankan (`docs/security.md`).

## 2. Selisih yang disengaja

|Selisih|Alasan|
|---|---|
|Pemilih sekolah (`isAdminPicker`) di halaman cetak|Akun lintas sekolah tanpa `sekolah_id` butuh cara memilih tenant; tanpa ini admin_kcd tidak bisa mencetak. `docs/security.md` mewajibkan scope `sekolah_id`.|
|Grup sidebar "Operasional" (Mutasi, Sinkronisasi)|Fitur aplikasi ini yang tidak ada di acuan (alur SPJ → inventaris). Tidak mengubah halaman paritas mana pun.|
|Kontrol pemilih `<select>`/`type="date"` tanpa placeholder|Atribut `placeholder` diabaikan browser untuk kontrol itu (`docs/design.md` §5).|
|Tombol "Isi No Urut di BA" tidak dirender|Nomor BAST terbit otomatis saat dokumen dibuat, jadi `no_urut_surat` di acuan (yang diisi manual di Rekapan BA) tidak pernah kosong di sini.|
|Kolom `Kode Klasifikasi Surat` di Struktur Manajemen|Dibutuhkan penomoran otomatis BAST/Pakta/Pengembalian yang di acuan di-hardcode. Tanpa kolom ini nomor dokumen tidak bisa disusun.|
|Jabatan pada Data Pegawai disimpan sebagai penugasan|Acuan menyimpan `jabatan` sebagai teks bebas; di sini tabel `master_data_pegawai` sudah dinormalisasi (`2026_10_27_000007`). Input acuan tetap ada, hasilnya penugasan aktif.|
|Tabel Inventaris tanpa seleksi massal|Acuan tidak punya centang massal di `import_barang.php`; perubahan kondisi dilakukan per baris lewat `EDIT KONDISI BARANG PER UNIT`.|
|`Semester` di Buku Inventaris dihapus|Acuan (`cetak_buku_inventaris.php`) hanya punya `Tanggal Laporan` dan `Tahun Perolehan`.|

## 3. Matriks paritas

Status `paritas` berarti seluruh kolom, label, dan aksi acuan sudah ada dan
diuji. `selisih` berarti masih ada pekerjaan; kolom Catatan menyebut apa.

|Halaman|Acuan|Halaman aplikasi|Status|Catatan|
|---|---|---|---|---|
|Dashboard|`index.php:372-465`|`PencatatanBm/Dashboard.tsx`|paritas|Kartu 4 + 1, lima label, modal rincian 6 kolom, tombol `Tutup`.|
|Inventaris|`import_barang.php:484-780`|`PencatatanBm/Inventaris/Index.tsx`|paritas|10 kolom, modal manual/edit sesuai urutan acuan, unggah foto di modal manual, unggah foto per baris.|
|Buku Penyaluran|`buku_salur.php:849-1112`|`PencatatanBm/Penyaluran/Index.tsx`|paritas|Header dua tingkat, kolom centang, pembatas hijau antar tahun, menu `AKSI` (BAST/FAKTA/Edit/Restart).|
|Pengembalian|`pengembalian.php:105-300`|`PencatatanBm/Pengembalian/Index.tsx`|paritas|Modal: metode, satu nomor unit (`Contoh: 009 atau 9`), kondisi, keterangan. Tanpa tanggal.|
|Rekapan BA|`rekapan_ba.php:78-252`|`PencatatanBm/BeritaAcara/Index.tsx`|paritas|9 kolom, modal nomor urut, aksi `Edit No`/`Input No`/`Selesai`, `Export ke Excel (.xlsx)`.|
|Data Pengguna Barang|`data_pengguna.php:68-165`|`PencatatanBm/Pengguna/Index.tsx`|paritas|8 kolom per grup pegawai, modal `Nomor Surat`/`Tanggal Surat`, tombol `Cetak PDF Sensus`.|
|Labeling|`cetak_label.php:371-430`|`PencatatanBm/Label/Index.tsx`|paritas|`Panel Cetak Label Aset`, filter `Cari Nama Barang / Merk` + `Filter Tahun`, `Cetak Label Terpilih`.|
|Buku Inventaris|`cetak_buku_inventaris.php:214-251`|`PencatatanBm/BukuInventaris/Index.tsx`|paritas|`Tanggal Laporan`, `Tahun Perolehan`, blok `Penanda Tangan`, `GENERATE LAPORAN PDF`.|
|Kartu Inventaris Ruangan|`kartu_inventaris_ruangan.php:258-345`|`PencatatanBm/Dokumen/Index.tsx`|paritas|Halaman KIR saja: `Lokasi Ruangan`, `Tanggal Cetak`, tiga penanda tangan + PJ ruangan, `GENERATE PDF`.|
|Struktur Manajemen|`data_kop.php:226-320`|`MasterData/ProfilSekolah/Edit.tsx`|paritas|Kartu identitas, `Alamat & No. Telepon`, email, kota, kode pos, logo, tiga pejabat berwenang (ditulis ke `pegawai` + `penugasan`).|
|Data Pegawai|`data_pegawai.php:371-470`|`MasterData/Pegawai/Index.tsx`|paritas|6 kolom (`NO`,`DAFTAR PEGAWAI`,`NIP`,`GOL./PANGKAT`,`JABATAN`,`AKSI`), form massal dengan `Jabatan` bebas.|
|Data Ruang|`data_ruang.php:321-380`|`MasterData/Ruang/Index.tsx`|paritas|3 kolom (`NO`,`DAFTAR RUANG`,`AKSI`), field `Nama Ruangan`.|
|Kode Sekolah|`kode_sekolah.php:102-175`|`MasterData/KodeSekolah/Index.tsx`|paritas|5 kolom, pencarian nama sekolah/kode sub pengguna, hanya-baca.|
|Sidebar|`index.php:299-340`|`Layouts/AppLayout.tsx`|paritas|Urutan menu dan label acuan; grup `Operasional` terpisah.|
