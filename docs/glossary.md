# Glosarium

## Istilah Pelaporan BM

| Istilah | Arti di sistem ini |
|---------|--------------------|
| Acuan | Target pagu anggaran per kodering per bulan per sekolah (`pelaporan_bm_acuan`) |
| BA / BAST | Berita Acara (Serah Terima); nomor + tanggal dokumen penerimaan barang |
| BM | Belanja Modal |
| BOS | Bantuan Operasional Sekolah (Reguler/Kinerja) — sumber perolehan |
| Causer | Aktor pencatat log (`activity_log.causer` → User) |
| Cetak 26 kolom | Laporan XLSX resmi 26 kolom A–Z + Kab/Kota (`CetakBmExport`) |
| Draft autosave | Draf form SPK tersimpan di localStorage per sekolah+bulan |
| KCD | Cabang Dinas Pendidikan (admin wilayah) |
| Kodering | Kode rekening belanja (mis. `5.2.02`) — kunci alokasi realisasi |
| Kunci laporan | Status `status_kunci` + `status_kirim`; bulan terkunci tak bisa dimutasi |
| Kode leaf | Kode barang tanpa turunan prefix (satu-satunya yang bisa dipilih) |
| Import SPJ | Unggah Excel item SPJ massal via template 12 kolom; all-or-nothing; dibatasi allowlist NPSN (`SpjController::NPSN_IMPORT_SPJ`) |
| NPSN | Nomor Pokok Sekolah Nasional; dipakai untuk username `[npsn]-admin` |
| Pre-flight | Pengecekan `cetak/check` sebelum unduh diizinkan |
| Realisasi | Baris alokasi item SPJ ke kodering (`pelaporan_bm_realisasi`) |
| Rekapan | Perbandingan acuan vs realisasi seluruh sekolah per bulan |
| SP2D | Surat Perintah Pencairan Dana |
| SPJ | Surat Pertanggungjawaban — dokumen belanja + item barang |
| SPK | Surat Perintah Kerja — dokumen kontrak; 1 SPK = N item |
| Subject | Entitas yang dicatat log (`activity_log.subject` → model) |
| Tenant | Ruang data per sekolah (`sekolah_id`); admin = lintas tenant |

## Istilah Distribusi BHP

| Istilah | Arti di sistem ini |
|---------|--------------------|
| BHP | Barang Habis Pakai — domain terpisah dari Belanja Modal |
| BOPD | Belanja Operasional Pendidikan Daerah — sumber dana BHP selain BOS |
| Sumber dana | `BOS`/`BOPD`; pada tabel BHP dipisah fisik (`bhp_bos_*`/`bhp_bopd_*`), implisit dari nama tabel |
| Barang | Master item BHP (`bhp_{bos,bopd}_barang`); punya kode, satuan, kode rekening |
| Kode Rekening (BHP) | Kode akun BHP (`bhp_{bos,bopd}_kode_rekening`), unik `kode` per tabel dana |
| Penyedia | Rekanan/supplier barang (`bhp_penyedia`, satu tabel lintas dana, dimiliki per sekolah) |
| Penerimaan | Pencatatan barang masuk (`bhp_{bos,bopd}_penerimaan` + detail); menambah stok fisik |
| Saldo awal | Penerimaan yang ditandai `is_saldo_awal` + `periode_tahun`; stok awal tahun |
| Pengajuan | Permintaan/distribusi BHP (`bhp_{bos,bopd}_pengajuan`); hidup dengan status |
| Nota Permintaan Barang | Dokumen pertama yang digenerate saat approve — daftar barang diminta |
| Surat Permintaan Barang | Dokumen penyaluran — rincian barang yang diminta sekolah |
| Surat Perintah Penyaluran | Dokumen perintah penyaluran dari penyedia/operator |
| BAST | Berita Acara Serah Terima — dokumen serah terima barang |
| BAP | Berita Acara Pemeriksaan — dokumen pemeriksaan barang |
| Stok Opname | Berita Acara Stok Opname — laporan stok fisik periodik |
| Buku Pengeluaran | Laporan item yang sudah approved beserta keperluan |
| Buku Penyaluran | Dokumen/laporan penyaluran BHP |
| Detail pengajuan | Baris barang pada pengajuan (`bhp_{bos,bopd}_pengajuan_detail`) |
| Reservasi | Stok yang "dipesan" pengajuan `submitted`; belum mengurangi terpakai |
| Terpakai | Jumlah disetujui (`jumlah_disetujui`) pada pengajuan `approved` |
| Fisik | Total barang masuk (Σ detail penerimaan) |
| Tersedia | `Fisik − Terpakai − Reservasi`, tidak pernah negatif — "stok 4-tier" |
| Stok 4-tier | Empat angka stok: Fisik, Terpakai, Reservasi, Tersedia (`StokService`) |
| Ajukan pengajuan | Aksi pemohon: validasi stok tersedia lalu buat reservasi dalam satu transaksi (`submitted`) |
| Approve | Aksi admin: koreksi jumlah, reservasi → pemakaian (`submitted → approved`) |
| Reject | Aksi admin: lepas reservasi + alasan wajib (`submitted → rejected`) |
| Dokumen BHP | Surat/berita acara hasil generate (`bhp_{bos,bopd}_dokumen`), satu tabel per dana dengan kolom `jenis` |
| Jenis dokumen | `nota_permintaan`, `surat_permintaan`, `surat_penyaluran`, `bast`, `bap`, `stok_opname`, `buku_pengeluaran`, `buku_penyaluran` |
| Dokumen transaksi otomatis | 7 dokumen saat approve: nota, surat permintaan, surat penyaluran, BAST, BAP, buku pengeluaran, buku penyaluran |
| Dokumen tambahan | Stok Opname per periode dan dokumen yang belum ada pada pengajuan lama; idempotent per jenis |
| Stok Opname bulanan | Snapshot stok fisik satu per sekolah, sumber dana, dan bulan, bertanggal hari kerja. Dapat dibuat dari arsip laporan tanpa pengajuan; permintaan ulang mengembalikan dokumen bulan itu |
| Hari kerja | Bukan Sabtu/Minggu dan bukan libur nasional. Cuti bersama tetap hari kerja. Sumber libur: API [tanggalmerah.upset.dev](https://upset.dev/tanggalmerah) (di-cache 1 hari), dengan jaring `config/hari_libur.php` bila API mati |
| Nomor dokumen | Format `{urut:3}/BHP/{kode}/{sumber_dana}/{bulan_romawi}/{tahun}`, counter atomic |
| Batch PDF | **ZIP berisi satu PDF per dokumen** (bukan satu PDF gabungan: Dompdf tidak mendukung `@page` bernama sehingga ukuran/orientasi tiap jenis akan hilang); histori di `bhp_{bos,bopd}_batch_dokumen` |
| Lunas Bayar | Barang sudah datang tetapi transaksi keuangannya belum terjadi (kwitansi kosong / `tanggal_pembayaran` null atau setelah akhir bulan laporan). Bukan tanda sudah dibayar |
| Buku Penerimaan | Rekap barang masuk per bulan (tanggal, BAST, nota/invoice, penyedia, barang, jumlah, harga, nilai, keterangan). Tersedia sebagai halaman, Excel, dan PDF |
| Buku pengeluaran | Laporan item yang sudah approved beserta harga satuan & nilai total dari snapshot FIFO saat approval |
| Buku penyaluran | Dokumen/laporan penyaluran BHP (harga & nilai ikut snapshot FIFO saat approval) |
| FIFO (First In First Out) | Metode penilaian BHP: unit keluar diambil dari penerimaan tertua yang masih bersisa, urut tanggal efektif penerimaan. Layer dihitung ulang saat approval; nilai yang sudah tersimpan tidak berubah oleh penerimaan baru. Implementasi: `App\Services\DistribusiBhp\FifoService` |
| Harga snapshot | `pengajuan_detail.harga_satuan` diisi harga master saat pengajuan dibuat sebagai perkiraan, lalu **ditimpa saat approval** dengan rata-rata FIFO (nilai / jumlah). `pengajuan_detail.nilai_total` menyimpan nilai FIFO eksak. Baris lama tanpa `nilai_total` memakai kuantitas x harga snapshot |
| Nilai persediaan | Nilai layer **FIFO** yang belum terpakai sampai akhir periode (fallback harga master bila layer tidak bernilai). Reservasi tidak dikurangkan karena barangnya belum keluar gudang. Metode penilaian: `App\Services\DistribusiBhp\FifoService` |
| Kartu barang | Profil barang + mutasi masuk/keluar (tanpa saldo berjalan) |
| Kartu persediaan | Mutasi kronologis **dengan saldo berjalan** per barang |
| Pejabat sekolah | Penandatangan dokumen (kepala sekolah, wakasek sarpras, pembantu pengurus barang). Tidak lagi tabel sendiri: diambil dari `master_data_penugasan_pegawai` pada jabatan berkode terkait |
| Koordinator divisi | Pegawai yang memimpin satu divisi BHP. Bukan tabel sendiri: penugasan jabatan `koordinator_divisi` dengan `divisi_id` pada `master_data_penugasan_pegawai`. Satu aktif per divisi; menandatangani Nota Permintaan sebagai `Pemohon` |
| Penugasan pegawai | Periode seorang pegawai memegang satu jabatan (`definitif`/`plt`/`plh`), tabel `master_data_penugasan_pegawai` |
| operator_divisi | Role khusus BHP: membuat & mensubmit pengajuan, tanpa master/approval |
| Impor BHP | `DistribusiBhpImportSeeder` — impor master + penerimaan dari DB SQLite legacy |
| source_id | ID asli entitas dari DB sumber (`bhp_{bos,bopd}_penerimaan.source_id`) untuk jejak audit/impor |
| cart_status | Status baris di DB sumber; hanya `saved` yang diimpor (`in_cart` = draft keranjang) |

## Istilah Pencatatan BM

| Istilah | Arti di sistem ini |
|---------|--------------------|
| Unit inventaris | Satu baris `inventaris_unit` = satu barang fisik bernomor register |
| Register | Nomor urut 3 digit per `(sekolah, kode barang, tahun perolehan)`; **diulang dari 001 tiap tahun** |
| Rentang register | Gabungan nomor berurutan milik satu batch pengadaan, ditulis `001-004` (`RentangRegister::dari`); dipakai Data Barang Inventaris, Data Pengguna, dan dokumen cetak |
| Batch pengadaan | Unit yang berbagi atribut pengadaan identik — `KelompokPengadaan::kunci` = `kode_barang`, `tahun/bulan/tanggal perolehan`, `harga_satuan`, `nama_barang`, `merk_tipe`, `asal_perolehan`. Menentukan `VOL` dan register rentang. Entri manual dengan atribut identik pada detik yang sama tidak bisa dibedakan tanpa kolom batch |
| VOL (volume) | Jumlah unit dalam satu batch pengadaan — bukan jumlah baris tabel |
| Waktu penyaluran | Tanggal BAST yang memuat unit tersebut di `payload.units[]` dokumen `bast` (bukan hanya `inventaris_unit_id` unit pertama rentang) |
| Tahun perolehan | Tahun yang menjadi bucket register; wajib terisi, diambil dari tanggal perolehan |
| Jalur masuk unit | `sinkronisasi` (dari realisasi disetujui) atau `manual/impor` (`realisasi_id` NULL) |
| Penyaluran | Penempatan **pertama** unit ke ruang/penerima. Setelah itu jalurnya mutasi |
| Mutasi | Perpindahan unit dari satu lokasi ke lokasi lain; tujuan wajib, pengosongan bukan mutasi |
| Pengembalian | Unit kembali ke gudang; ruang & pegawai dikosongkan, status `dikembalikan` |
| Koreksi | Perubahan kondisi/keterangan tanpa perpindahan, dicatat sebagai histori jenis `koreksi` |
| BAST bernomor | Dokumen BAST yang `nomor` terisi dan belum dibatalkan; syarat pengembalian |
| Nomor BA dibatalkan | `nomor` dikosongkan + `nomor_dibatalkan_pada` diisi, dokumen tetap ada, nomornya boleh dipakai ulang |
| Sinkronisasi | Pembentukan unit dari realisasi periode `disetujui`; aman dijalankan ulang |
| Unit surplus | Unit yang melebihi volume realisasi setelah koreksi; `dihapus_koreksi` bila belum pernah dimutasi |
| Perlu review | Unit surplus yang sudah berpindah tangan; sengaja tidak dipensiunkan otomatis |
