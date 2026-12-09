# Workflow Distribusi BHP

## 1. Penerimaan

```text
Admin memilih BOS/BOPD
        ↓
Input dokumen penerimaan
        ↓
Tambah detail barang dan jumlah
        ↓
Validasi barang/rekening/sumber dana
        ↓
Commit penerimaan dan update stok fisik
```

## 2. Pengajuan

```text
User divisi mengisi form pengajuan
        ↓
Isian disimpan otomatis di perangkat (localStorage), belum menyentuh server
        ↓
Memilih sumber dana, barang, dan jumlah
        ↓
Klik "Ajukan Pengajuan" → konfirmasi
        ↓
Validasi stok tersedia, buat pengajuan + reservasi dalam satu transaksi
        ↓
Harga master terakhir di-snapshot ke detail pengajuan
        ↓
Reservasi stok terbentuk (status submitted)
```

Catatan: status `draft` di database hanya sisa alur lama. Isian yang belum
diajukan tidak pernah menjadi baris database, dan draft tidak ditampilkan di
daftar pengajuan. Bila reservasi gagal (stok kurang), seluruh transaksi batal
sehingga tidak ada record menggantung.

Error validasi ditampilkan per baris. Stok kurang mempertahankan tanggal,
barang, jumlah, dan keperluan; pemohon memperbaiki isian tanpa mengulang form.
Isian perangkat hanya dibersihkan setelah pengajuan berhasil. Bila penyimpanan
perangkat tidak tersedia, halaman memberi peringatan sebelum ditinggalkan.

## 3. Approval

```text
Admin membuka pengajuan submitted
        ↓
Review item, jumlah, dan catatan
        ↓
Pilih Setujui / Tolak → konfirmasi keputusan
        ↓
Transaction lock
        ↓
Reservasi dikurangi
Pemakaian ditambah
Status diperbarui
7 dokumen transaksi dibuat (nota, surat permintaan, surat penyaluran,
BAST, BAP, buku pengeluaran, buku penyaluran)
```

Catatan persetujuan opsional dan ikut disimpan; penolakan wajib mempunyai
alasan. Jumlah disetujui 0 menolak satu baris, tanpa menghapus detail keputusan.
Approval dengan **seluruh** baris 0 ditolak sebelum stok/dokumen disentuh:
status tetap `submitted`, reservasi utuh, dan nomor dokumen tidak terpakai.
Gunakan Tolak Pengajuan bila memang tidak ada barang yang disetujui.
Membatalkan konfirmasi mempertahankan isian review. Kegagalan validasi atau
stok mempertahankan dialog beserta jumlah dan catatan, hanya sukses yang
menutupnya.

Review fullscreen menampilkan permintaan, reservasi, keperluan, dan jumlah
disetujui per barang. Dialog konfirmasi merangkum jumlah dan jenis dokumen.
Indikator loading mengikuti request server sampai respons selesai; tidak ada
persentase atau tahapan selesai buatan. Stok Opname tetap dibuat terpisah
sesuai periode, satu per sekolah per bulan, pada tanggal hari kerja.

## 4. State Machine

| State | Aksi valid |
|---|---|
| `draft` | sisa alur lama: hanya transien di dalam transaksi ajukan; tidak tampil di daftar |
| `submitted` | review, approve, reject; tidak boleh diedit pemohon |
| `approved` | lihat, cetak; tidak boleh approve ulang |
| `rejected` | lihat alasan; buat pengajuan baru atau revisi sesuai policy |

## 5. Transaction Contract

Approval harus menjalankan urutan berikut dalam satu transaction:

1. Lock pengajuan.
2. Pastikan status masih `submitted`.
3. Lock seluruh barang terkait.
4. Hitung ulang stok fisik, terpakai, reservasi, dan tersedia **pada tanggal
   bisnis pengajuan** (tanggal pengajuan → tanggal input), bukan posisi hari
   ini. Submit reservasi memakai batas yang sama. Pengajuan bertanggal mundur
   tidak boleh memakai penerimaan yang belum ada pada tanggal itu. Setelah
   lolos pada tanggal pengajuan, approval juga memeriksa setiap tanggal
   pengeluaran approved sesudahnya: approval mundur ditolak bila membuat saldo
   pada salah satu tanggal itu negatif.
5. Validasi jumlah approved: tidak boleh melebihi jumlah diminta, dan minimal
   satu baris harus > 0. Semua 0 = tolak pengajuan, bukan approve kosong.
6. Nilai pengeluaran FIFO: ambil layer penerimaan tertua yang masih bersisa
   (urut tanggal efektif penerimaan), simpan `nilai_total` eksak dan
   `harga_satuan` = nilai / jumlah. Baris lama tanpa layer bernilai memakai
   harga master terakhir.
7. Konversi reservasi menjadi pemakaian.
8. Buat nomor dokumen (lock row sequence; insert row pertama anti-race via
   unique constraint + retry).
9. Buat dokumen distribusi.
10. Catat audit log.

Jika satu langkah gagal, seluruh langkah rollback.

## 6. Isolasi Scope (tambahan, hasil audit 2026-10-08)

- Snapshot payload dokumen tambahan (`stok_opname`, `buku_pengeluaran`,
  `buku_penyaluran`) selalu difilter `sekolah_id` milik pengajuan — dokumen
  sekolah A tidak menyimpan stok/pengeluaran sekolah B.
- Operator divisi hanya dapat mengakses dokumen (lihat, PDF, batch, tambahan)
  untuk pengajuan divisinya sendiri.
- Statistik dashboard operator divisi difilter `divisi_id`.

## 7. Batas Tanggal Laporan

- Satu aturan tanggal dipakai bersama laporan stok, kartu persediaan, buku,
  rekonsiliasi, export, dan snapshot dokumen: penerimaan → **BAST → titimangsa
  → tanggal input**; pengajuan → **tanggal pengajuan → tanggal input**; saldo
  awal → **1 Januari tahun periodenya**.
- Tanpa periode, semua laporan berhenti di **hari ini**. Transaksi bertanggal
  masa depan tidak menambah stok dan tidak masuk buku.
- Dengan periode, batasnya akhir bulan periode. Rekonsiliasi bulanan default
  menampilkan rentang **bulan laporan yang dipilih**, sehingga kolom "Tutup"
  sama dengan posisi stok di halaman yang sama.
- Nilai pengeluaran memakai FIFO: `pengajuan_detail.nilai_total` (dinilai dari
  layer penerimaan tertua saat approval) dan `harga_satuan` = nilai / jumlah.
  Baris lama tanpa `nilai_total` memakai kuantitas x harga snapshot.
- Nilai persediaan di laporan stok = nilai penerimaan sampai batas tanggal −
  HPP pengeluaran tersimpan sampai batas itu (identitas akuntansi). Pada alur
  normal hasilnya sama dengan sisa layer FIFO, tetapi penerimaan bertanggal
  mundur yang diinput setelah approval tidak lagi memutus rekonsiliasi
  `masuk − keluar = nilai persediaan`. Harga satuannya rata-rata per unit.
- Surat Permintaan memakai snapshot stok di `dokumen.payload.items`
  (`sisa_stok` = posisi sebelum barang pengajuan keluar, pada tanggal dokumen),
  sehingga cetak ulang tidak berubah saat ada pengeluaran lain di tanggal sama.
- Buku Pengeluaran/Penyaluran menyimpan snapshot bulan penuh di
  `dokumen.payload.items` saat dibuat. Ringkasan dokumen lama yang payload-nya
  kosong diisi **sekali** lewat migrasi
  `2026_12_07_120000_backfill_spb_payload_items` dan backfill saat render/
  generate; setelah terisi, isinya tidak dihitung ulang. Tidak ada lagi jalur
  fallback parsial yang hanya mencetak baris pengajuan itu sendiri.
- Karena payload lama tidak pernah tersimpan, angka hasil backfill adalah posisi
  pada `tanggal_titimangsa` yang dihitung saat backfill dijalankan. Cetakan
  aslinya tidak dapat dipulihkan; setelah backfill reprint stabil.
- `harga_satuan` per baris buku = rata-rata FIFO yang dibulatkan, sedangkan
  `nilai_total` = nilai eksak hasil FIFO. Karena pembulatan, `harga_satuan ×
  jumlah` boleh berbeda tipis dari `nilai_total`; dokumen dan halaman
  menampilkan catatan ini. Jangan mengubah `nilai_total` menjadi hasil kali
  harga rata-rata — nilai eksak yang dipakai rekonsiliasi.
- Nomor Nota Permintaan disimpan ke `pengajuan.nomor_pengajuan` saat approval
  (hanya bila masih kosong). Kolom itu menjadi identitas resmi pengajuan di
  Buku Pengeluaran, Buku Penyaluran, dan kartu; lookup dokumen hanya fallback
  untuk data lama.
- Baris detail yang disetujui 0 tetap tersimpan sebagai keputusan reviewer
  (menolak satu baris), tetapi tidak dihitung sebagai pemakaian dan tidak
  ditampilkan di buku, kartu, rekonsiliasi, BAST, BAP, maupun SPPB.
- Penerimaan biasa tidak dapat dihapus bila sudah ada pengeluaran approved
  pada atau setelah tanggal efektif penerimaan itu. Stok pengganti yang
  bertanggal lebih baru tidak membuka jalan menghapus layer yang sudah membentuk
  HPP.
- Penerimaan bertanggal mundur tetap boleh diinput, tetapi pemakaian approved
  lama dihitung ulang memakai layer yang **sudah ada saat approval** (tanggal
  input detail <= `reviewed_at` pengajuan). Layer yang baru diinput belakangan
  tidak boleh dipakai ulang oleh approval lama; HPP berikutnya memakai sisa
  layer yang benar sehingga `masuk − keluar = nilai persediaan` tetap berlaku.
- Stok opname memakai `laporanStok` pada tanggal titimangsa. Bila tidak ada
  barang pada snapshot itu, dokumen mencetak satu baris "Tidak ada item." —
  bukan detail pengajuan, karena opname adalah posisi stok.
- Nilai persediaan tidak pernah dicetak negatif. Bila data lama terlanjur
  over-issue (pemakaian melebihi penerimaan), baris stok di-clamp ke 0 dan
  anomali kuantitas tetap dilaporkan rekonsiliasi.
- Nilai penerimaan 0 yang tersimpan eksplisit adalah harga sah. Fallback harga
  master hanya dipakai untuk baris lama dengan `nilai_total` NULL dan tanpa
  harga satuan.
