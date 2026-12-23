# Alur & Modul Fungsional Per Role

Sistem Pelaporan Belanja Modal KCD Wilayah X membagi akses fungsional ke dalam
tiga kelompok: **Super Admin**, **Admin KCD**, dan **Operator/Bendahara
Sekolah**, ditambah role khusus **Operator Divisi** untuk Distribusi BHP.

---

## 1. Modul Dashboard (`/dashboard`)

- **Admin KCD**:
  - Filter bulan (1-12) dan tahun.
  - Target = sekolah yang memiliki data acuan di bulan+tahun terpilih (paritas `legacy/index_admin.php`). Bulan tanpa acuan → target 0, **tanpa fallback** ke semua sekolah.
  - "Sudah Realisasi" hanya dihitung dari `Realisasi` final (bukan `Spj` katalog draft), difilter bulan+tahun (`YEAR(ba_tgl/created_at)`).
  - Tabel Sekolah Sudah Realisasi vs Sekolah Belum Realisasi.
  - Aksi langsung Kunci / Buka Gembok Laporan sekolah.
- **Operator Sekolah**:
  - Banner Status Laporan Bulan Lalu (SELESAI / BELUM SELESAI).
  - 4 Kartu Metrik: Target Acuan Bulan Berjalan, Total Realisasi, Total Aset Fisik, Jumlah Berkas SPK.
  - Tabel Rekapitulasi Tahunan (Bulan 1 s/d 12) dengan status approval per bulan.

---

## 2. Modul Data Barang & SPJ (`/pelaporan-bm/spj`)

Khusus role Operator Sekolah dengan alur yang identik dengan legacy:

1. **Pilih Bulan Data Barang (`/pelaporan-bm/spj/pilih-bulan`)**:
   - Menu awal pemilihan bulan realisasi sebelum masuk katalog belanja (identik `legacy/pilih_bulan_data_barang.php`).
2. **Katalog Dokumen SPJ (`/pelaporan-bm/spj?bulan={n}`)**:
   - Grup dokumen berdasarkan Nomor SPK (identik `legacy/data_barang.php`).
   - Menampilkan No SPK, Sumber Dana (BOS Reguler/Kinerja), No BA & Tanggal BA, plus label `SPK:` dan `Tgl: d/m/Y` pada sel dokumen.
   - Rincian item barang: Nama, Kode Barang, Merk/Tipe, Volume, Satuan, Harga Satuan, Sub Perolehan.
   - Badge ringkasan: Total SPJ Bulan (berkas) dan Total Barang (item).
   - Urutan dokumen terbaru lebih dulu (identik legacy `ORDER BY id DESC`).
   - Fitur Live Search instan (SPK, Nama Barang, Merk/Tipe).
   - Aksi Tambah SPJ (modal pilihan kategori: Peralatan & Mesin vs Buku), Edit SPK, dan Hapus Item/SPK.
   - **Import Excel SPJ** (tombol "Import Excel" + modal unggah, hanya tampil untuk sekolah dengan NPSN di daftar allowlist): unggah template `/templates/template_import_spj.xlsx` berisi 13 kolom (No. SP2D, Sumber Perolehan\*, No. SPK/Kwitansi\*, BA NO\*, BA TGL\*, Kode Barang, Merk/Tipe\*, No. Sertifikat/Pabrik/Penerbit, Ukuran/Dimensi Bangunan, Satuan\*, Volume\*, Harga Satuan\*, Jenis\*). Nilai Jenis wajib `Peralatan & Mesin` atau `Buku` dan disimpan ke `kategori`; `nama_barang`/`jenis_aset` tetap di-lookup dari katalog via `kode_barang`. Parsing via `maatwebsite/excel`; **all-or-nothing** (satu baris invalid → seluruh impor dibatalkan dengan pesan no. baris + alasan); baris `no_spk` sama digabung jadi 1 SPK multi-item; limit 5.000 baris; diblokir saat laporan terkunci.
   - Hapus item/SPK ikut menghapus data `pelaporan_bm_realisasi` terkait (transaksi DB) agar tidak ada realisasi yatim.
   - Seluruh mutasi diblokir ketika laporan `status_kunci` aktif atau `status_kirim` `menunggu_approval`/`disetujui` (readonly + gembok).
3. **Form Dokumen SPK Multi-Item (`/pelaporan-bm/spj/create` & `/pelaporan-bm/spj/edit-spk/{no_spk}`)**:
   - Tampilan identik `legacy/data_barang_input.php`: sticky category badge (Peralatan & Mesin / Buku), seksi I Dokumen & Administrasi Keuangan (SP2D, Sumber Dana, SPK, BAST No & Tgl), seksi II & III Detail Item Barang dengan accordion dinamis.
   - Pencarian kode barang live dari katalog pagu (endpoint `/pelaporan-bm/cari-barang`) yang mereplikasi `legacy/ajax_cari_barang.php`: pencarian tidak peka huruf besar/kecil (`ILIKE` via `whereLike`), escape wildcard LIKE, hanya kode leaf (bukan prefix parent), limit 100.
   - Draft autosave localStorage per sekolah+bulan (`draft_spj_barang_{sekolah_id}_{bulan}` + suffix no_spk saat edit): pulih otomatis saat halaman dimuat, terhapus saat simpan sukses.
   - Datalist history autocomplete untuk Merk/Tipe, No Sertifikat, dan Satuan dari nilai unik yang sudah diketik (identik legacy `history_merk`/`history_sertifikat`/`history_satuan`).
   - Mode kategori **Buku**: default Jenis Aset = `Buku`, No Sertifikat wajib diisi (validasi client & server).
   - Validasi ketat BA No/BA Tgl, merk/tipe, satuan, volume &gt; 0, harga &gt; 0, dan total akumulasi realisasi.
   - **Sync snapshot alokasi**: edit SPJ ikut memperbarui baris realisasi yang teralokasi dari item tersebut (nama, merk, volume, harga, nilai — identik `legacy/proses_simpan_barang.php`). Kolom milik alokasi (`kodering_belanja`, `acuan_id`, `bulan_realisasi`) tidak disentuh.
4. **Pilih Bulan Input Realisasi (`/pelaporan-bm/input-realisasi/pilih-bulan`)**:
   - Pemilihan bulan untuk alokasi realisasi (identik `legacy/pilih_bulan.php`); pilihan terakhir diingat via localStorage.
5. **Input Realisasi Target Acuan (`/pelaporan-bm/input-realisasi?bulan_realisasi={n}`)**:
   - Rekapitulasi target acuan vs realisasi per kode rekening (identik `legacy/input_realisasi.php`).
   - Accordion daftar uraian belanja per kodering, nominal acuan, realisasi, dan kekurangan.
   - Tombol alokasi SPJ ke kodering dan edit alokasi; alokasi dibatasi sisa anggaran kodering (diblokir bila melebihi).
   - Panel status pengajuan laporan di bagian bawah: tombol Kirim Laporan ke KCD Wilayah X yang hanya aktif jika total kekurangan anggaran terpenuhi (= 0), dikonfirmasi via ConfirmDialog. Mengubah status menjadi `menunggu_approval` + mengunci laporan.
   - Setelah `status_kirim` menjadi `menunggu_approval` atau `disetujui`, halaman menjadi read-only untuk Admin KCD dan akun sekolah.
   - Role `super_admin` tetap dapat membuka halaman edit dan melepas alokasi item pada laporan `disetujui`, termasuk ketika `status_kunci = true`. Perubahan hanya menghapus baris realisasi yang dipilih dalam scope bulan+kodering; status laporan tetap `disetujui`.

---

## 3. Modul Data Realisasi (`/pelaporan-bm/realisasi`)

Sumber data tabel `pelaporan_bm_realisasi` (identik `legacy/data_realisasi.php` yang membaca `realisasi_barang_sekolah`):

- Tabel 19 kolom: No, SP2D, Sumber Perolehan, Kodering Belanja, No SPK, BA Penerimaan (No/Tgl/Bln/Thn), Bulan Realisasi, Kode Barang, dan Rincian Barang (Nama, Merk/Tipe, No Sertifikat, Ukuran, Satuan, Volume, Harga Satuan) + Nilai Perolehan.
- Urutan terbaru dulu (`ORDER BY ba_tgl DESC, id DESC`); pagination 25 baris.
- Filter komprehensif: nama/kode barang, filter bulan, filter tahun anggaran (tahun dinamis dari data `ba_tgl`).
- Kartu Total Nilai Perolehan (tersaring) beserta jumlah baris.
- Ekspor XLSX via `maatwebsite/excel` (`RealisasiBmExport`): 25 kolom A–Y + judul + sheet `KODE BARANG` + formula VLOOKUP/Nilai Perolehan/Penyusutan, samakan `legacy/data_realisasi.php`.
- Unduh template import Excel statis (`/templates/template_import_inventaris.xlsx`).

---

## 4. Modul Cetak Laporan (`/pelaporan-bm/cetak`)

- Format cetak Berita Acara Rekapitulasi Belanja Modal standar KCD Wilayah X.
- **Pre-Flight Validation**: Sistem mengecek kelayakan data via endpoint `POST /pelaporan-bm/cetak/check`. Jika tidak ada data realisasi pada bulan/sekolah yang dipilih, muncul modal alert dan unduhan dicegah.
- **Progress Unduh**: Modal simulasi progress unduh melingkar (0-100%).
- **Format 26 Kolom**: File Excel (.xlsx) mencakup identitas sekolah, SP2D, SPK, BA Penerimaan, kodering, spesifikasi, volume, dan harga satuan.

---

## 5. Modul Master & Administrasi (Admin KCD)

- **Target Acuan Belanja Modal (`/pelaporan-bm/acuan`)**:
  - Input manual kodering acuan atau import massal XLSX.
  - Filter bulan dan filter sekolah.
- **Master Kode Barang (`/admin/kode-barang`)**:
  - Database master kode barang standar pemerintah daerah.
  - Import massal dan pencarian live search.
- **Kelola User (`/admin/user`)**:
  - Manajemen akun operator sekolah dan administrator.
  - Nonaktifkan/aktifkan user (kolom `users.is_active`): user nonaktif ditolak saat login, semua sesi aktifnya langsung diputus, dan tidak bisa menonaktifkan akun sendiri.
- **Rekapan Sekolah (`/pelaporan-bm/rekapan`)**:
  - Rekapitulasi laporan seluruh sekolah per bulan, perbandingan acuan vs realisasi per kodering, serta toggle gembok laporan.
  - Paritas `legacy/rekapan_admin.php`: baris tabel = sekolah dengan acuan pada bulan terpilih (tanpa fallback ke semua sekolah); realisasi & log fisik dihitung dari baris `pelaporan_bm_realisasi` yang dialokasikan ke acuan (`acuan_id`), bukan dari seluruh SPJ bulan tersebut.
  - Detail drill-down dua tab: REKENING ACUAN (badge SESUAI/BELUM SESUAI ditentukan `kekurangan <= 0`) dan INPUT REALISASI (log fisik dengan kolom bulan realisasi).
  - Aksi admin: ACC Laporan (status → Disetujui) dan Buka Kunci Edit (status → draft) via `/pelaporan-bm/kunci-laporan/status`.
  - `super_admin` memiliki jalur koreksi langsung untuk edit alokasi realisasi yang sudah disetujui; Admin KCD tetap menggunakan alur Buka Kunci Edit sebelum koreksi.

---

## 6. Modul Autentikasi & Rotasi Password (`/ubah-password`)

- **Autentikasi Username**: Login menggunakan `username` (Operator: `[npsn]-admin`, Admin: `admin_kcd`), tanpa verifikasi email.
- **Middleware Interseptor (`EnsurePasswordNotExpired`)**: Mencegah akses ke menu lain jika password operator berstatus kedaluwarsa (`password_changed_at = null` pada login awal, atau berusia &ge; 90 hari).
- **Dedicated Page (`/ubah-password`)**: Halaman khusus mandiri untuk pembaruan password dengan validasi password rumit (min. 8 karakter, huruf besar/kecil, angka, simbol).
- **Update Timestamp**: Menyimpan waktu perubahan password (`password_changed_at = now()`) dan mengembalikan hak akses penuh ke dashboard.
---

## 7. Modul Pencatatan BM (`/pencatatan-bm`)

Alur pembentukan: **SPJ → realisasi → kirim laporan → Admin KCD setujui →
sinkronisasi → unit inventaris**, atau langsung **tambah manual/impor** oleh
operator sekolah. SPJ/realisasi yang belum disetujui hanya sumber potensial,
bukan inventaris aktif.

Peta lengkap modul ini — 54 rute (47 path unik), 14 controller, 9 service,
6 model, 14 halaman Inertia, 11 template cetak, dan asal-usul tiap file acuan
`../pencatatan-bm-kcd-x` — ada di
`docs/pencatatan-bm-peta.md`. Bagian ini menjelaskan **alur**; dokumen peta itu
menjelaskan **struktur dan pemetaan**.

- **Dashboard** (`/pencatatan-bm`): lima kartu seperti aplikasi acuan — Total
  Barang (Unit), Kondisi Baik, Rusak Ringan, Rusak Berat, dan Barang Hilang.
  Klik kartu kondisi membuka modal rincian (nama, merek, no reg, lokasi dan
  penerima terakhir) yang dimuat lazy lewat `/pencatatan-bm/kondisi/{kode}`.
- **Data Barang Inventaris** (`/pencatatan-bm/inventaris`): konsol input barang —
  input manual (termasuk unggah foto pratinjau), impor Excel/CSV 9 kolom, unduh
  template, edit (termasuk ubah `Volume`, yang menambah/menghapus unit),
  ubah kondisi per baris lewat modal `EDIT KONDISI BARANG PER UNIT`, filter
  tahun/sumber perolehan, dan pencarian ber-debounce. Kolom dan label modal
  mengikuti `import_barang.php`; matriks paritasnya di
  `docs/parity-pencatatan-bm.md`. Setiap kolom isian memberi petunjuk format di dalam kotaknya
  (`Contoh: Lenovo ThinkPad`, `1–500`, `Otomatis` untuk nilai dari server) dan
  kolom yang wajib ditandai bintang merah lewat `FieldLabel required`;
  daftar lengkap dan pengecualiannya ada di `docs/design.md` §5. Unit dengan
  atribut batch sama dan nomor register berurutan
  dikelompokkan menjadi **1 baris rentang** (mis. Vol `4`, No. Reg `001-004`).
  Nomor register pratinjau diambil dari `/pencatatan-bm/inventaris/register-berikutnya`
  tanpa menaikkan sequence; endpoint itu mensimulasikan penyisipan kronologis
  (tanggal perolehan dibandingkan dengan baris yang sudah ada) lalu menghitung
  ulang nomor, sehingga baris bertanggal lebih awal menampilkan rentang
  `002-004` dan bukan nomor urut sequence. Halaman detail unit (`/pencatatan-bm/inventaris/{unit}`)
  menampilkan tanggal perolehan format Indonesia (`formatTanggalIndonesia`),
  ubah kondisi/penempatan untuk 1 unit maupun seluruh detail unit dalam rentang
  register (dilengkapi tombol **Terapkan ke Semua**), panduan alur BAST → Pakta
  Integritas di bagian **Dokumen & Label**, unggah foto, label, QR, kartu barang,
  dan riwayat mutasi.
- **Buku Penyaluran** (`/pencatatan-bm/penyaluran`): grid **terpisah 1 baris = 1
  unit** (mengikuti `buku_salur.php` acuan) sambil menampilkan `volume_pengadaan`
  batch-nya, dengan judul kolom 2 tingkat yang di-freeze (`sticky top-0`), kolom
  centang untuk `Pilih`/`Paket` (baris yang sudah tersalur tidak bisa dicentang),
  **pembatas hijau** di antara barang yang sama dengan tahun perolehan berbeda
  (flag `pemisah_tahun`) dan di antara barang yang berganti
  (flag `pembatas_barang`), serta tombol `Dashboard` di kop halaman seperti
  acuan. Kolom `KET` diisi keterangan penyaluran terakhir
  (`inventaris_mutasi` jenis `penyaluran`), bukan keterangan aset. Pencarian
  mencocokkan barang, merek, pegawai, dan ruang; opsi dropdown juga dapat dicari.
  Register diurutkan numerik. Lokasi dan penerima wajib per baris.
  Isian disimpan sebagai draft di `localStorage` (`penyaluranDrafts`,
  debounce 400 ms) sehingga bertahan saat halaman dimuat ulang. Satu tombol
  `AKSI` per baris membuka menu BAST / FAKTA / Edit / Restart. Kondisi fisik
  memakai hijau/kuning/merah, baris selang-seling, dan BAST biru setelah salur.
  Modal menampilkan nomor klasifikasi dan tahun perolehan, dengan history serta
  unduh ulang PDF per unit. Dokumen baru memerlukan pengembalian nyata lalu penyaluran lagi.
  Modal Edit Penerima terisi dari dropdown baris di grid (termasuk draft yang belum
  disimpan). Tombol `Refresh Filter` mengosongkan pencarian/bulan/tahun.
  Simpan massal menyalurkan baris yang diisi; cetak dokumen diunduh langsung
  tanpa popup blocker. Tombol Rekap Penyaluran PDF membuka
  `/pencatatan-bm/rekap-penyaluran` (filter acuan: semua data, tahun & sumber
  perolehan, atau urut ruang; `Vol PENGADAAN` = total batch, nama penerima
  dinormalkan seperti `formatNamaGelar`).
- **Mutasi** (`/pencatatan-bm/mutasi`): perpindahan **setelah** barang berada di
  lokasi. Tujuan wajib (minimal ruang atau pegawai); mengosongkan lokasi bukan
  mutasi, melainkan pengembalian. Tanggal riwayat diformat lengkap bahasa
  Indonesia (`formatTanggalLengkap`, mis. `Senin, 30 November 2026`). Setiap
  perubahan state meninggalkan satu baris histori; `sekolah_id` tidak berubah.
- **Pengembalian Barang** (`/pencatatan-bm/pengembalian`): menutup penitipan
  dengan BAST aktif dan menerbitkan BA Pengembalian dalam satu transaksi.
  Satu unit memakai semua; banyak unit dapat sebagian. Tanggal salur terlihat,
  tanggal kembali wajib hari ini dan tidak sebelum penempatan terakhir.
  History per unit fisik mempertahankan snapshot tahun, catatan, dan penerima;
  PDF BA lama tetap dapat diunduh.
- **Rekapan BA** (`/pencatatan-bm/berita-acara`): rekap BAST dengan kolom nomor
  urut, nomor surat lengkap, barang, register, kondisi, penerima, dan tanggal.
  Nomor surat **terbit otomatis** saat BAST dibuat dari Buku Penyaluran, jadi
  halaman ini hanya-baca: tidak ada aksi `Input No`/`Edit No`/`Batalkan`, kolom
  terakhir berisi status `Selesai`. Baris tabel dan kartu mobile memakai latar
  selang-seling tipis (`even:bg-slate-50/60`) agar mudah ditelusuri. Koreksi
  nomor tetap tersedia di backend
  (`PUT`/`DELETE berita-acara/{dokumen}`) untuk kebutuhan audit, tanpa tombol UI.
  Seluruh rekap bisa diekspor ke Excel.
- **Kartu Inventaris Ruangan / Buku Inventaris / Labeling**: cetak langsung dari
  menu Pencatatan BM — KIR per ruang (13 kolom, opsi empat penanda tangan),
  **Buku Inventaris** 18 kolom melalui halaman filter `/pencatatan-bm/buku-inventaris`
  (Tanggal Laporan, Tahun Perolehan unik terurut terbaru→terlama,
  preview Penanda Tangan Kepala Sekolah, dan tombol **Generate Laporan PDF** via
  tautan `<a>` native `target="_blank"` ke `/pencatatan-bm/dokumen/buku-inventaris`
  — server membalas `stream()` (inline), bukan berkas unduhan; template PDF
  `resources/views/pencatatan-bm/buku-inventaris.blade.php` memakai kertas F4
  landscape `330×215mm`, font `Helvetica 7.5pt` (nilai acuan TCPDF, ditulis `pt`
  karena DomPDF membaca `px` sebagai 1/96 inci — lihat `docs/design.md`
  §3 Tipografi dokumen PDF), 18 kolom dengan lebar persen berjumlah tepat `100%`
  tanpa `table-layout: fixed` agar DomPDF tidak membagi kolom sama lebar maupun
  memotong kolom kanan, Title Case `merk_tipe`, blok tanda tangan yang tidak
  pernah terpisah dari baris terakhir (`page-break-inside/-before: avoid`), serta
  footer `Halaman X` italic 8 pt),
  dan label
  aset 2-up yang QR-nya mengarah ke halaman Kartu Barang publik
  (`/kartu-barang/{unit}`, dapat dipindai tanpa login).
  Tabel laporan dipecah otomatis per 100 baris (`PecahBarisPdf`) agar DomPDF
  tidak kehabisan memori, dan render berjalan di dalam `BatasMemoriPdf` yang
  menaikkan `memory_limit` selama proses lalu mengembalikannya (detail:
  `.ai/rules/pencatatan-bm-pdf.md`).
- **Data Pengguna Barang** (`/pencatatan-bm/pengguna`): satu baris per
  **transaksi penyaluran** (bukan per unit) — register digabung sebagai rentang
  (`001-004`), `VOL` = jumlah unit dalam batch, `Tgl`/`Bln`/`Thn` memakai angka
  pengadaan mentah, `Keterangan` dibaca dari mutasi `penyaluran` (fallback ke
  keterangan unit), dan `Waktu Penyaluran` diambil dari BAST yang memuat unit
  tersebut (bukan hanya unit pertama dalam rentang). Grup diurutkan
  `nama_penerima` A–Z tanpa peka huruf besar/kecil, baris dalam grup
  `urut_salur DESC` lalu nomor register. Tombol cetak Sensus PDF dan permohonan
  pengembalian per pegawai tetap ada.
- **Sinkronisasi** (`/pencatatan-bm/sinkronisasi`, khusus `super_admin`): jalankan
  ulang per periode, lihat log, dan daftar unit yang perlu tinjau manual.

### Sumber unit inventaris

Ada dua jalur masuk yang bermuara ke tabel `inventaris_unit`:

1. **Sinkronisasi realisasi** — satu baris realisasi dengan volume N melahirkan N
   unit. Hanya periode yang sudah `disetujui` Admin KCD yang diproses.
2. **Pendaftaran manual/impor** — operator mengisi barang langsung (dengan AJAX
   autocomplete kode/nama barang via `/pencatatan-bm/inventaris/cari-kode-barang`
   dari `master_data_kode_barang` yang menampilkan kode, uraian, dan `jenis_aset`
   di setiap baris saran, lalu mengisi otomatis
   `kode_barang`, `nama_barang`, `jenis_aset`, `satuan`, serta pratinjau nomor
   register — juga tersedia pada modal Edit) atau impor Excel/CSV. Kolom mengikuti
   `template_import_inventaris.xlsx` aplikasi acuan (9 kolom, urutan acuan):
   Kode Barang, Nama Barang, Merek / Type, Tanggal, Bulan Perolehan, Tahun
   Perolehan, Satuan, Volume, Harga Satuan. Impor bersifat all-or-nothing.

### Penomoran & kode klasifikasi surat

Nomor dokumen dibentuk otomatis sebagai `{serial 3 digit}/{kode klasifikasi}`
per jenis per sekolah (BAST, Pakta Integritas, BA Pengembalian). Kode
klasifikasi disimpan pada profil sekolah (`kode_bast`, `kode_fakta`,
`kode_pengembalian`) dan diisi lewat **Profil Sekolah**. Nomor yang sudah
dibatalkan tidak pernah dipakai ulang; serial aslinya disimpan di
`payload.pembatalan.nomor_urut`.

### Nomor register

- Format 3 digit: `001`, `002`, …
- **Diulang dari `001` setiap tahun perolehan** — tahun berbeda = urutan baru.
- Unik per `(sekolah_id, kode_barang, tahun_perolehan)`.
- Dialokasikan atomik lewat tabel `inventaris_register_sequences` (dikunci saat
  transaksi), jadi dua proses bersamaan tidak mendapat nomor yang sama.
- Nomor yang sudah terbit tidak pernah dipakai ulang.

### Riwayat perubahan unit

`inventaris_mutasi` menyimpan semua perubahan state dengan `jenis`:

| Jenis | Arti |
|---|---|
| `penyaluran` | penempatan pertama ke ruang/penerima |
| `mutasi` | perpindahan dari satu lokasi ke lokasi lain |
| `pengembalian` | barang kembali ke gudang (lokasi dikosongkan) |
| `koreksi` | perubahan kondisi/keterangan tanpa perpindahan |

Baris histori tidak pernah dihapus dan tidak pernah ditimpa.

Master pendukung ada di **Master Data** (sidebar): `Ruang`, `Pegawai`,
`Jabatan`, dan `Penugasan Pegawai`, terpisah dari `Profil Sekolah`. Menu
`Pejabat Sekolah` dihapus — jabatan dan pemegangnya dikelola lewat dua menu
terakhir.

Hak akses:

| Aksi | Operator/Bendahara | Admin KCD | Super Admin |
|---|---|---|---|
| Lihat dashboard/inventaris/mutasi/pengembalian | ✔ (sekolahnya) | ✔ (lintas sekolah, baca) | ✔ |
| Kelola unit, mutasi, pengembalian | ✔ (sekolahnya) | – | ✔ |
| Kelola master ruang, pegawai, jabatan, penugasan | ✔ (sekolahnya) | – | ✔ |
| Cetak dokumen/label/ekspor | ✔ | ✔ | ✔ |
| Sinkronisasi ulang | – | – | ✔ |

Dokumen memakai kop dari `master_data_sekolah` dan penandatangan dari
`master_data_penugasan_pegawai` yang berlaku pada tanggal dokumen, bukan kop
legacy. Master `master_data_pegawai` menyimpan identitas; kolom `jabatan` di
sana hanya teks bebas informatif (paritas form acuan), sedangkan jabatan
struktural selalu berasal dari penugasan. Data historis legacy tidak
dimigrasikan.

---

## 8. Modul Distribusi BHP (`/distribusi-bhp/{bos|bopd}/…`)

Domain terpisah dari Pelaporan BM. Halaman transaksi, master barang/rekening,
dan laporan memakai prefix `bos` atau `bopd`; stok, dokumen, dan laporan tidak
tercampur. Dashboard, Settings, Divisi, dan Penyedia memakai rute bersama;
Settings menyimpan format terpisah per dana dan **per sekolah**. Master barang,
kode rekening, penyedia, dan settings dimiliki satu sekolah; operator sekolah
terkunci ke sekolahnya, sedangkan admin KCD memilih sekolah lewat `SekolahFilter`
(`?sekolah_id=…`) sebelum mengelola master. Rute transaksi tanpa prefix tetap
dilayani untuk backward compatibility dan default ke `BOS`.

Alur: **penerimaan/saldo awal → stok fisik → ajukan + reservasi →
review → dokumen + buku → laporan**. Tidak ada langkah submit terpisah
setelah membuat pengajuan.

- **Dashboard** (`/distribusi-bhp/dashboard`): jumlah barang, pengajuan
  menunggu review, pengajuan disetujui, dan penerimaan dipisah BOS/BOPD.
  Pintasan Ajukan Barang, Review Pengajuan, dan Catat Penerimaan mengikuti
  izin pengguna; Lihat Stok tersedia bagi pemegang akses modul.
  Statistik pengajuan operator divisi hanya mencakup divisinya sendiri.
- **Penerimaan** (`/penerimaan`): No. BAST, tanggal BAST, penyedia, barang,
  jumlah, dan harga satuan wajib. Tanggal BAST menentukan bulan stok masuk;
  subtotal tiap barang tampil dalam rupiah. Kwitansi dan tanggal pembayaran
  diisi bersama atau dikosongkan bersama untuk masuk daftar Lunas Bayar.
- **Lunas Bayar** (`/penerimaan/lunas-bayar`): penerimaan yang barangnya sudah
  datang tetapi belum dibayar. Aksi Tandai Bayar membuka form Catat Pembayaran;
  kesalahan nomor kwitansi/tanggal tetap ditampilkan tanpa menutup form.
- **Saldo Awal** (`/saldo-awal`): posisi awal 1 Januari tahun yang dipilih;
  tambah manual atau import Excel maksimal 10 MB/2.000 baris. Tahun tujuan
  terlihat pada form dan tombol impor; kegagalan mempertahankan pilihan file.
  Hapus per barang, bukan seluruh header.
  Satu sekolah+dana+periode punya **satu header**; menambah barang baru di
  periode yang sudah terisi menambahkan detail ke header itu, dan hanya barang
  yang sudah ada di periode tersebut yang ditolak.
- **Pengajuan** (`/pengajuan`): form isian dengan autosave di perangkat
  (`localStorage`, per sumber dana). Tombol **Ajukan Pengajuan** membuat record
  dan mereservasi stok dalam satu transaksi; tidak ada tombol/langkah draft
  terpisah dan draft lama tidak ditampilkan di riwayat. Harga master terakhir
  diisi ke detail sebagai perkiraan; saat approve nilai ditimpa **FIFO**
  (`nilai_total` eksak + `harga_satuan` rata-rata) agar buku
  pengeluaran/penyaluran bernilai dan stabil saat dicetak ulang.
  Error validasi tampil per baris; kegagalan stok mempertahankan isian.
  Status penyimpanan perangkat dijelaskan, termasuk saat tidak tersedia.
  Tombol Dokumen pada riwayat hanya tampil untuk pengajuan disetujui.
- **Review Pengajuan** (`/review-pengajuan`): dialog fullscreen untuk koreksi
  jumlah, termasuk 0, catatan, dan keputusan. Konfirmasi menampilkan rincian
  jumlah dan dokumen; loading mengikuti request hingga sukses/error.
  Approval membuat 7 dokumen transaksi (nota, surat permintaan, surat
  penyaluran, BAST, BAP, buku pengeluaran/penyaluran) dalam satu transaksi.
  Approval dengan seluruh jumlah 0 ditolak (pakai Tolak Pengajuan); status
  tetap `submitted` dan nomor dokumen tidak terpakai.
  Stok Opname tetap manual; kegagalan mempertahankan dialog dan isian.
- **Dokumen** (`/pengajuan/{id}/dokumen`): PDF satuan atau
  **Unduh Semua PDF (ZIP)**. Format mengikuti template baku (lihat §8.1).
  Pengguna baca-saja dapat membuka halaman tanpa tombol unduh/pembuatan.
  Dokumen tambahan hanya untuk pengajuan disetujui dan izin cetak;
  jenis yang sudah dibuat tidak dapat dibuat ulang dari UI.
  Surat Permintaan dan Buku Pengeluaran/Penyaluran mencetak dari
  `payload.items`. Dokumen lama yang payload-nya kosong diisi sekali
  (migrasi backfill + backfill saat render/generate), lalu tidak dihitung
  ulang, sehingga reprint setelah transaksi backdated tetap sama.
  Surat Permintaan lama tanpa payload tidak lagi memakai fallback live.
- **Laporan** (`/laporan`): laporan stok 4-tier + harga satuan/nilai
  persediaan, buku pengeluaran (harga & nilai dari snapshot pengajuan), buku
  penerimaan, buku penyaluran, kartu persediaan (saldo berjalan), rekonsiliasi
  bulanan (default rentang = bulan laporan), stok opname, dan halaman read-only
  per jenis dokumen. Buku Pengeluaran/Penyaluran menampilkan catatan bahwa
  harga satuan adalah rata-rata FIFO (dibulatkan) sedangkan nilai total eksak;
  selisih tipis `harga × jumlah` bukan salah hitung. Buku Penerimaan memberi
  label **Saldo Awal** pada baris saldo awal. Stok Opname tanpa item mencetak
  "Tidak ada item." Tanpa periode, semua laporan berhenti di hari ini.
  Stok Opname dapat dibuat dari arsip laporan (tanpa pengajuan) oleh pemegang
  izin cetak; satu per sekolah+dana+bulan dan wajib hari kerja.
  Rentang rekonsiliasi divalidasi sebelum dimuat; ringkasan mobile menampilkan
  masuk/keluar/tutup. Kartu persediaan membedakan pilihan barang yang belum
  diterapkan dari barang pada data dan unduhan saat ini. Daftar dokumen
  dapat difilter bulan/tahun atau seluruh periode; admin KCD memilih sekolah.
  Navigasi pengajuan terpisah dari PDF.
- **Master**: kode rekening + batch pilihan kode barang dengan Simpan/Batalkan;
  barang + varian harga + import Excel. Pergantian rekening pada barang
  menjelaskan bahwa NUSP akan dibuat ulang. Penyedia satu tabel lintas BOS/BOPD
  tetapi tetap dimiliki per sekolah. Admin KCD wajib memilih sekolah sebelum
  menulis; tanpa pilihan, halaman hanya menampilkan seluruh sekolah (read-only)
  dan aksi simpan ditolak 422. Kegagalan impor tidak membuang file atau
  menutup dialog.
- **Divisi** (`/divisi`): buat divisi + akun `operator_divisi`
  (username `{npsn}-{suffix}`), reset password, aktif/nonaktif, hapus.
  Penonaktifan melalui konfirmasi yang menjelaskan penghentian sesi;
  akun sendiri tidak dapat dinonaktifkan lewat UI. Membatalkan reset
  membersihkan isian password.
  Koordinator divisi dipilih dari **master pegawai**; server mencatat/menutup
  penugasan jabatan `koordinator_divisi` ber-`divisi_id` (riwayat tetap utuh).
  Koordinator tercetak sebagai **Pemohon** pada Nota Permintaan dari snapshot
  dokumen (`payload.koordinator`), bukan lookup hidup.
- **Settings** (`/distribusi-bhp/settings`): format nomor default wajib,
  override per jenis opsional; format terpisah per sumber dana dan per sekolah.
  Admin memilih sekolah pada pemilih di atas form; operator sekolah otomatis
  memakai format sekolahnya. Format yang
  diisi wajib mempunyai `{urut:1}` sampai `{urut:4}`. Ukuran/orientasi kertas
  tetap ditentukan per jenis di `DokumenController::PAPER`.

### 8.1 Format cetak (mengikuti `sistem-manajemen-aset`)

| Jenis | Kertas | Orientasi | Kop |
|---|---|---|---|
| Nota Permintaan | A4 | portrait | ✅ |
| Surat Permintaan | A4 | landscape | ❌ |
| Surat Penyaluran (SPPB) | A4 | portrait | ✅ |
| BAST | A4 | portrait | ✅ |
| BAP | A4 | portrait | ✅ |
| Stok Opname | **F4** (210 × 330 mm) | portrait | ✅ |
| Buku Pengeluaran | A4 | landscape | ❌ |
| Buku Penyaluran | A4 | landscape | ❌ |
| Buku Penerimaan | A4 | landscape | ❌ |

Perbedaan ini **disengaja** — legacy memang tidak menyeragamkan kop. Dikunci
`BhpPdfFormatTest` lewat `MediaBox` PDF jadi, bukan lewat konfigurasi.

Tanggal pada dokumen selalu bahasa Indonesia (`30 Juni 2026`, `Selasa`) karena
`Carbon::setLocale('id')` dipasang global; kolom tanggal pada tabel buku memakai
`dd-mm-yyyy`.

Hak akses: lihat `docs/security.md` §1 (11 permission BHP).
