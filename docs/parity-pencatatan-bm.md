# Paritas Pencatatan BM dengan Aplikasi Acuan

Modul Pencatatan BM ditiru **persis** dari aplikasi acuan PHP native
(`pencatatan-bm-kcd-x`): kolom tabel, label form, urutan, tombol, modal, dan tata
letak halaman. Dokumen ini adalah matriks paritas per halaman; penyimpangan yang
tidak tercatat di sini adalah bug.

Kontraknya dijaga `tests/Feature/PencatatanBmParityTest.php`. Setiap entri di
data provider test memuat daftar literal yang disalin dari source acuan, jadi
kolom yang hilang, berlebih, atau berpindah urutan langsung gagal.

Sebagian test membaca **source acuan langsung** (`base_path('../pencatatan-bm-kcd-x')`)
alih-alih salinan literal: header tabel Buku Inventaris, header ekspor Rekapan BA,
dan urutan kolom template impor (`xl/sharedStrings.xml` + `xl/worksheets/sheet1.xml`
lewat `ZipArchive`, tanpa `unzip` eksternal). Bila folder acuan tidak ada di mesin
itu, test di-skip dengan `markTestSkipped('Acuan tidak tersedia di mesin ini.')`,
sehingga CI tanpa repo acuan tetap hijau tanpa kehilangan kontrak di mesin
pengembangan.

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
|Restart penyaluran mencatat koreksi, bukan `DELETE`|Acuan menghapus baris `penyaluran`; di sini histori mutasi tidak pernah dihapus (`docs/security.md`), jadi restart mengosongkan lokasi + menulis satu baris `koreksi`. Unit berstatus `dikembalikan` ditolak karena jalurnya lewat menu Pengembalian.|
|Nomor surat BAST/Pakta terisi otomatis|Acuan menyusun nomor di klien dari tanggal; di sini `NomorDokumenInventarisService` menerbitkan serial berurutan yang tidak pernah dipakai ulang, dan nomor tampil di modal sebagai pratinjau read-only.|
|Notifikasi "Belum Disalurkan!" dan galat tampil sebagai banner inline|Acuan memakai dua modal terpisah (`modalNotifBelumSalur`, `modalError`). Teks dan tombol `Mengerti`/`Tutup` sama; banner tidak menutupi tabel dan tidak memblokir fokus keyboard.|
|Opsi bulan pada filter memakai nama bulan (`Maret`)|Acuan mencetak nilai mentah kolom `bulan_perolehan` (`3`). Nama bulan memakai helper bersama `getNamaBulan` (`docs/guidelines.md`), nilai `value` opsi tetap angka sehingga filter server identik.|
|Simpan massal menolak seluruh request bila satu baris sudah ada|Acuan melewati baris duplikat, menyimpan sisanya, lalu memberi tahu baris mana yang dilewati (`buku_salur.php:449-462,1468-1471`). Di sini satu baris yang sudah disalurkan membatalkan transaksi (`PenyaluranController::storeMassal`), supaya tabel tidak pernah setengah tersimpan; pesan galat menyebut unit yang gagal.|
|Paket hanya mengubah cara simpan, bukan tampilan grid|Acuan menyembunyikan baris anggota paket dan menampilkan satu baris rentang register (`buku_salur.php:1279-1300`). Di sini grid tetap 1 baris = 1 unit dan paket hanya menggabungkan simpan menjadi satu rentang di server, sesuai §3 aturan grid; penanda rentang tampil di kolom NO.REG.|
|Rekap Penyaluran PDF mencetak satu baris per penyaluran|Acuan mengelompokkan satu nomor register rentang sebagai satu baris (`001-003`); di sini unit tersalurkan tetap 1 baris = 1 unit, sedangkan unit **belum disalurkan** dicetak sebagai baris blok register seperti acuan (`buku_salur_pdf.php:245-300`). `Vol PENGADAAN` = total batch; nilai sel lain mengikuti acuan, dengan sel kosong di LOKASI/PENERIMA/SATUAN dicetak `-` agar sel tidak tampak rusak.|
|Tombol `SIMPAN DATA` dan `REKAP PENYALURAN PDF` di baris aksi bawah, bukan bar mengambang|Acuan menaruh keduanya di `position: fixed` kanan bawah (`buku_salur.php:618-681`) sehingga menutupi baris terakhir tabel; acuan baru menambal dengan `padding-bottom: 80px`. Di sini keduanya jadi bagian alur halaman setelah tabel, sama-sama terlihat tanpa menutupi data; teks dan urutan tombol tetap.|
|Konfirmasi restart memakai `ConfirmDialog`, umpan balik memakai toast|Acuan memakai `confirm()`/`alert()` browser (`buku_salur.php:1519-1540,2044-2065`) yang tidak bisa di-style, tidak bisa diuji, dan diblokir sebagian browser (akibatnya restart tidak jalan sama sekali). Di sini aksi destruktif lewat `ConfirmDialog` dan hasil simpan lewat toast flash (`resources/js/app.tsx`), sesuai aturan proyek `AGENTS.md`. Teks tombol dan alur tetap sama.|
|Edit penerima menulis baris histori|Acuan menjalankan `UPDATE penyaluran` tanpa jejak (`buku_salur.php:340-380`) sehingga perubahan penerima/lokasi tidak bisa ditelusuri. Di sini `inventaris_mutasi` mencatat satu baris `mutasi` untuk setiap unit yang dipindah (`docs/security.md`); isian modal dan efek yang terlihat pengguna tetap sama.|
|Pakta Integritas diterbitkan per pegawai, bukan per baris barang|Acuan menyimpan `history_fakta` per `nama_barang` + `no_reg` sehingga satu Pakta hanya memuat satu barang (`buku_salur.php:148-241`, `fakta_pdf.php:330-358`). Di sini dokumen diterbitkan per pegawai penerima dan memuat seluruh unit yang dipegangnya pada tanggal itu — satu BAST aktif hanya mendasari satu Pakta (`docs/user-guide.md` §7.8); panel `History FAKTA` karena itu menampilkan dokumen penerima baris tersebut.|
|Dropdown `Lokasi`/`Nama Penerima` memakai `<select>` native, bukan Select2|Acuan menghias dropdown dengan Select2 (`buku_salur.php:1502`). Select2 adalah plugin jQuery yang tidak ada di stack React; `<select>` native tetap bisa dicari dengan mengetik dan terbaca screen reader tanpa dependensi baru. Daftar opsi, urutan, dan label `-- Pilih Lokasi --`/`-- Pilih Penerima --` sama.|
|Blok tanda tangan `Wakasek Sarpras` di Rekap Penyaluran PDF|Acuan (`buku_salur_pdf.php:106`) mematikan footer dan tidak menutup rekap dengan blok tanda tangan. Berkas di sini dicetak untuk ditandatangani, jadi ditutup satu blok `Wakasek Sarpras` (label jabatan, nama, NIP dari snapshot pejabat pada tanggal cetak); tidak ada kolom atau baris data tambahan.|
|Hapus unit menandai `dihapus_manual`, bukan `DELETE`|Acuan menghapus baris `data_barang` + `kondisi_barang_detail` (`import_barang.php:316-327`). FK `inventaris_mutasi.inventaris_unit_id` memakai `restrictOnDelete`, jadi histori tidak boleh hilang (`docs/security.md`). Nomor register **disusun ulang** setelahnya, sehingga yang terlihat pengguna identik: baris hilang, nomor rapat.|
|Nomor register disusun ulang, snapshot dokumen tidak berubah|`RegisterKronologisService` meniru `urutkanUlangRegister()` acuan: nomor dihitung ulang tiap daftar dibuka. Nomor di dokumen lama (`inventaris_dokumen.payload`) dan `no_urut` BAST adalah snapshot saat terbit, persis seperti acuan; label fisik yang sudah tercetak bisa berbeda nomor dari data terbaru.|
|PDF dokumen tersimpan (`unduh`) tetap `attachment`|Dokumen BAST/Pakta/Pengembalian dipicu POST Inertia lewat `bukaPdfDokumen`, dan `window.open`/`target="_blank"` diblokir popup blocker pada callback async (`.ai/rules/pencatatan-bm.md`). Untuk PDF yang dipicu klik tautan GET (`KIR`, Buku Inventaris, Sensus, label unit, Rekap Penyaluran) aplikasi memakai `stream()` + `target="_blank" rel="noopener"`, sama seperti `Output(..., 'I')` acuan.|
|Label aset berupa PDF 21,5×33 cm|Acuan mencetak halaman HTML untuk dialog print browser (`cetak_label.php:229-232`); di sini PDF berukuran kertas tetap agar tata letak 2-up dan skala cetak pasti. Isi label (kode, uraian, register 4 digit, QR) mengikuti acuan.|
|Baris daftar label menampilkan merk inline|Acuan mencetak baris `Merk: …` di atas tiap kotak label (`cetak_label.php:456-458`); di sini merk tampil di baris daftar pemilihan, sedangkan PDF label memuat kode, uraian, register, dan QR. Isi label tetap sama.|
|Ekspor Excel inventaris dihapus|Acuan `import_barang.php` tidak punya ekspor; halaman berakhir pada tabel + paginasi.|
|Daftar inventaris tanpa paginasi|Acuan merender seluruh baris di wadah bergulir 600 px (`import_barang.php:437`); di sini sama, tanpa pager.|
|Feedback sukses memakai toast, bukan modal 2 detik|Acuan menampilkan `modalBerhasil` lalu memuat ulang (`import_barang.php:833-839`). Teks sukses memakai kalimat acuan; mekanisme toast dipakai agar tidak memuat ulang halaman.|
|Impor menolak header tak sesuai dan memvalidasi tiap baris|Acuan tidak memeriksa header (`preview_import.php:43`) dan mengoersi nilai rusak (`intval`, digit-only). Di sini header 9 kolom wajib cocok dan tanggal/volume/harga tidak valid ditolak dengan nomor baris, supaya salah kolom tidak diam-diam tersimpan.|
|Impor dibatasi 1000 baris per berkas|Acuan memproses seluruh berkas dengan `set_time_limit(0)` (`simpan_import.php:11`). Batas ini menjaga satu request tetap di bawah batas waktu PHP.|
|Pembatalan nomor BA tidak mewajibkan alasan|Acuan hanya meminta konfirmasi lalu mengosongkan nomor (`rekapan_ba.php:39-58,370`). Di sini alasan opsional dan tetap dicatat di payload untuk jejak audit bila diisi.|
|Daftar Pengembalian diurutkan dari penyaluran terbaru|Acuan `ORDER BY p.id_penyaluran DESC` (`pengembalian.php:66`); padanannya waktu baris mutasi penyaluran terakhir per unit, lalu nomor register.|
|Tanggal BAST rujukan pada Surat/BA Pengembalian memakai tahun dokumen|Acuan menulis literal contoh `07/2026` (`cetak_pengembalian.php:230,236`); di sini tahun diambil dari tanggal BAST yang dirujuk supaya konsisten dengan dokumen nyata.|
|Impor Excel berhenti di halaman verifikasi|Acuan memisahkan `preview_import.php` (verifikasi wajib bahan/asal/kondisi) dari `simpan_import.php`. Di sini sama: `POST inventaris-import` hanya mem-parse dan menyimpan baris ke session, penulisan terjadi di `POST inventaris-import/simpan` dalam satu transaksi.|

## 3. Matriks paritas

Status `paritas` berarti seluruh kolom, label, dan aksi acuan sudah ada dan
diuji. `selisih` berarti masih ada pekerjaan; kolom Catatan menyebut apa.

|Halaman|Acuan|Halaman aplikasi|Status|Catatan|
|---|---|---|---|---|
|Dashboard|`index.php:372-465`|`PencatatanBm/Dashboard.tsx`|paritas|Kartu 4 + 1, lima label, modal rincian 6 kolom, tombol `Tutup`.|
|Inventaris|`import_barang.php:484-780`|`PencatatanBm/Inventaris/Index.tsx`|paritas|10 kolom, filter `Tahun` → `Sumber Perolehan` → pencarian, modal manual/edit sesuai urutan acuan, modal kondisi dipaginasi 10 unit dengan tiga opsi B/RR/RB, unggah foto satu per baris (unggahan baru menggantikan yang lama), tombol `Preview & Import`.|
|Import Inventaris|`preview_import.php:150-308`|`PencatatanBm/Inventaris/Verifikasi.tsx`|paritas|Template 9 kolom, progress `{n} dari {N} item siap.`, badge `K:`/`T:`/`Reg:`, field wajib bahan/asal/kondisi, `Item Berikutnya`/`Item Terakhir Telah Dicapai`, `Simpan Ke Inventaris`, `Batalkan`.|
|Buku Penyaluran|`buku_salur.php:849-1112`|`PencatatanBm/Penyaluran/Index.tsx`|paritas|Header dua tingkat, tombol `Dashboard` di kop, kolom centang + tombol `Pilih`/`Paket` (baris tersalur tidak bisa dicentang), draft `localStorage` (`penyaluranDrafts`), pembatas hijau antar tahun + pembatas antar barang, menu `AKSI` (BAST/FAKTA/Edit/Restart), modal BAST/FAKTA dengan `Tanggal` + `History` (nomor, tanggal, nama penerima, dibuat) + unduh PDF lama, kolom `KET` dari histori penyaluran. Rekap PDF: `Vol PENGADAAN` = total batch, nama penerima dinormalkan seperti `formatNamaGelar`.|
|Pengembalian|`pengembalian.php:105-300`|`PencatatanBm/Pengembalian/Index.tsx`|paritas|Modal: metode, satu nomor unit (`Contoh: 009 atau 9`), kondisi, keterangan. Tanpa tanggal.|
|Rekapan BA|`rekapan_ba.php:78-252`|`PencatatanBm/BeritaAcara/Index.tsx`|paritas|9 kolom, modal nomor urut, aksi `Edit No`/`Input No`/`Selesai`, `Export ke Excel (.xlsx)`.|
|Data Pengguna Barang|`data_pengguna.php:68-165`|`PencatatanBm/Pengguna/Index.tsx`|paritas|8 kolom per grup pegawai, urutan pegawai A–Z tanpa peka huruf besar/kecil, modal `Nomor Surat`/`Tanggal Surat`, tombol `Cetak PDF Sensus` (buka tab baru).|
|Labeling|`cetak_label.php:371-430`|`PencatatanBm/Label/Index.tsx`|paritas|`Panel Cetak Label Aset`, filter `Cari Nama Barang / Merk` + `Filter Tahun`, `Cetak Label Terpilih`.|
|Buku Inventaris|`cetak_buku_inventaris.php:214-251`|`PencatatanBm/BukuInventaris/Index.tsx`|paritas|`Tanggal Laporan`, `Tahun Perolehan`, blok `Penanda Tangan`, `GENERATE LAPORAN PDF` (tab baru). PDF: footer `Halaman n/N` dicetak dari PHP setelah render, tinggi baris minimum 10 mm.|
|Kartu Inventaris Ruangan|`kartu_inventaris_ruangan.php:258-345`|`PencatatanBm/Dokumen/Index.tsx`|paritas|Halaman KIR saja: `Lokasi Ruangan`, `Tanggal Cetak`, tiga penanda tangan + PJ ruangan, `GENERATE PDF`. PDF memuat kop instansi + judul `KARTU INVENTARIS RUANGAN (KIR)` dan nama berkas `KIR_{ruang}.pdf`.|
|Struktur Manajemen|`data_kop.php:226-320`|`MasterData/ProfilSekolah/Edit.tsx`|paritas|Kartu identitas, `Alamat & No. Telepon`, email, kota, kode pos, logo, tiga pejabat berwenang (ditulis ke `pegawai` + `penugasan`).|
|Data Pegawai|`data_pegawai.php:371-470`|`MasterData/Pegawai/Index.tsx`|paritas|6 kolom (`NO`,`DAFTAR PEGAWAI`,`NIP`,`GOL./PANGKAT`,`JABATAN`,`AKSI`), form massal dengan `Jabatan` bebas.|
|Data Ruang|`data_ruang.php:321-380`|`MasterData/Ruang/Index.tsx`|paritas|3 kolom (`NO`,`DAFTAR RUANG`,`AKSI`), field `Nama Ruangan`.|
|Kode Sekolah|`kode_sekolah.php:102-175`|`MasterData/KodeSekolah/Index.tsx`|paritas|5 kolom, pencarian nama sekolah/kode sub pengguna, hanya-baca.|
|Sidebar|`index.php:299-340`|`Layouts/AppLayout.tsx`|paritas|Urutan menu dan label acuan; grup `Operasional` terpisah.|
