# PRD Distribusi BHP

## 1. Tujuan Produk

Sistem mengelola barang habis pakai sekolah dari penerimaan/saldo awal sampai pengajuan divisi, persetujuan admin, pengurangan stok, pembuatan dokumen distribusi, dan laporan. Domain ini berdampingan dengan Pelaporan BM dan tidak memakai transaksi BM.

## 2. Sumber Dana

Sumber dana BHP pada fase awal:

- `BOS`
- `BOPD`

Semua master dan transaksi BHP wajib memiliki sumber dana. Item dengan sumber dana berbeda tidak boleh berada dalam satu transaksi pengajuan/penerimaan.

## 3. Master Data

- Kode rekening BHP, unik per sumber dana.
- Barang BHP: kode, nama, spesifikasi/NUSP, satuan, rekening, sumber dana.
- Harga barang: satu barang dapat memiliki beberapa harga historis.
- Penyedia.
- Divisi.
- Keperluan.
- Koordinator.
- Penandatangan dokumen: master pejabat sekolah per jabatan
  (kepala sekolah, wakasek sarpras, pembantu pengurus barang) dengan nama,
  pangkat/golongan, NIP, jenis jabatan (definitif/plt/plh), dan riwayat masa
  jabatan. Approval pengajuan mensyaratkan ketiga jabatan terisi dan berlaku
  pada tanggal pengajuan; snapshot pejabat tersimpan pada payload dokumen
  sehingga reprint tidak berubah saat pejabat berganti.

## 4. Penerimaan dan Saldo Awal

- Buku penerimaan dengan invoice, BAST, kwitansi, penyedia, tanggal, dan sumber dana.
- Detail barang masuk: barang, jumlah, harga, nilai total, merk/tipe, keterangan.
- Saldo awal per barang, periode, dan sumber dana.
- Import saldo awal all-or-nothing dengan validasi baris.
- Manajemen status bayar/lunas bila diperlukan operasional.
- Pembuatan dokumen BAP dan BAST internal.

## 5. Stok

```text
Fisik     = total penerimaan + saldo awal
Terpakai  = total pengajuan approved yang telah disalurkan
Reservasi = total pengajuan submitted yang belum selesai
Tersedia  = max(0, Fisik - Terpakai - Reservasi)
```

Semua perubahan stok harus berada dalam database transaction dan menggunakan row lock pada barang/detail yang relevan.

Semua pembacaan stok dibatasi **sampai hari ini**. Penerimaan atau pengajuan yang bertanggal di masa depan belum menambah Fisik/Terpakai/Reservasi, sehingga stok tidak bisa dipakai sebelum tanggal transaksinya tiba. Penerimaan dan pengajuan tanpa tanggal memakai `created_at` sebagai tanggal efektif; penerimaan memakai urutan **BAST → titimangsa → tanggal input**, dan saldo awal memakai 1 Januari tahun periodenya.

## 6. Pengajuan Divisi

- User divisi mengisi form pengajuan (isian disimpan otomatis di perangkat).
- Sistem mengisi identitas pemohon dari akun/jabatan aktif.
- Pemohon memilih sumber dana.
- Pemohon menambahkan barang dan jumlah.
- Sistem menampilkan stok tersedia.
- Jumlah tidak boleh nol/negatif atau melebihi stok tersedia.
- Tombol ajukan langsung membuat reservasi; tidak ada draft tersimpan di server.
- Submit mengubah status menjadi `submitted` dan membuat reservasi.
- Harga satuan diisi dari harga master terakhir saat pengajuan dibuat sebagai perkiraan; nilai final dihitung FIFO saat approval dan dipakai buku pengeluaran/penyaluran.
- Pengajuan submitted tidak dapat diedit pemohon.

## 7. Review dan Approval

- Admin melihat daftar submitted berdasarkan sumber dana/periode/divisi.
- Admin dapat menyetujui penuh, mengoreksi jumlah, atau menolak.
- Rejection wajib memiliki alasan.
- Approval satu kali harus atomic: status, jumlah disetujui, reservasi, pemakaian, dan dokumen.
- Approval ulang ditolak.
- Jika approval gagal, seluruh perubahan rollback.

## 8. Dokumen

Satu approval menghasilkan dokumen terkait sesuai kebutuhan transaksi:

- Nota Permintaan Barang.
- Surat Permintaan Barang.
- Surat Perintah Penyaluran Barang.
- Berita Acara Serah Terima.
- Berita Acara Pemeriksaan.
- Stok Opname.
- Buku Pengeluaran Barang.
- Buku Penyaluran.
- Kartu Barang.
- Kartu Persediaan Barang.
- BAST Internal.

Nomor dan tanggal dokumen harus konsisten dalam satu approval. Format nomor configurable melalui settings BHP dan sequence tidak boleh duplikat.

## 9. Kriteria Penerimaan

- BOS dan BOPD terisolasi pada master, stok, pengajuan, dan laporan.
- Stok tidak pernah negatif pada concurrent approval.
- Rejected/cancelled mengembalikan reservasi.
- Approved mengubah reservasi menjadi pemakaian sesuai jumlah approved.
- Koreksi jumlah approval tidak menghapus histori jumlah diminta.
- Dokumen tidak dibuat dua kali untuk approval yang sama.
- User divisi hanya melihat divisi/pengajuan yang menjadi kewenangannya.
- Admin tidak dapat memproses sekolah lain tanpa permission/tenant scope.
- Setiap pengajuan yang disetujui punya `harga_satuan` terisi bila master barang punya harga, sehingga Buku Pengeluaran/Penyaluran tidak mencetak Rp 0.
- Laporan tanpa periode berhenti di hari ini, sama dengan Buku Penerimaan; rekonsiliasi bulanan memakai tanggal efektif yang sama dengan laporan stok dan kartu persediaan.

## 10. Harga dan Nilai Laporan

- Penilaian pengeluaran memakai **FIFO** (`App\Services\DistribusiBhp\FifoService`): unit diambil dari layer penerimaan tertua yang masih bersisa, urut tanggal efektif penerimaan (saldo awal → BAST → titimangsa → tanggal input), lalu tanggal input dan id sebagai penentu akhir.
- Saat approval, `pengajuan_detail.nilai_total` menyimpan nilai FIFO eksak dan `harga_satuan` = `round(nilai_total / jumlah_disetujui)`. Keduanya **snapshot**: penerimaan baru sesudahnya tidak mengubah nilai pengajuan lama, jadi reprint dokumen historis tetap sama.
- `harga_satuan` juga diisi harga master terakhir saat pengajuan dibuat, tetapi itu hanya perkiraan sementara; approval menimpanya dengan rata-rata FIFO.
- Baris lama tanpa `nilai_total` memakai `jumlah × harga_satuan`; baris tanpa harga sama sekali memakai harga master terakhir saat laporan dibentuk, sehingga data produksi lama ikut bernilai tanpa migrasi.
- **Buku Pengeluaran** dan **Buku Penyaluran** mencetak Harga Satuan dan Nilai Total dari snapshot tersebut; export XLSX Buku Pengeluaran memuat kolom yang sama.
- **Laporan Stok** menampilkan nilai sisa layer FIFO yang belum terpakai sampai akhir periode; Harga Satuan yang ditampilkan = `round(nilai / fisik_nyata)`. Bila layer tidak bernilai (data lama) dipakai fallback harga master. Reservasi tidak mengurangi nilai karena barang reservasi belum keluar gudang.
- Dua pengajuan yang di-approve pada **tanggal bisnis yang sama** tidak saling melihat konsumsi FIFO satu sama lain; kuantitas tetap divalidasi terhadap stok, hanya nilai rupiah yang dapat berbeda. Batasan ini didokumentasikan di docblock `FifoService`.
- Layer FIFO dibatasi sampai **hari ini** (`FifoService::layer()`), bukan sampai tanggal pengajuan. Pengajuan *backdated* yang di-approve belakangan dapat dinilai dari layer yang diterima setelah tanggal pengajuannya, padahal kartu persediaan di tanggal itu belum memuat layer tersebut. Kuantitas tetap divalidasi terhadap stok; yang bisa berbeda hanya nilai rupiah versus kartu.
- Tanpa periode, laporan stok/kartu/buku memakai posisi hari ini; dengan periode, batasnya akhir bulan periode.
