---
paths:
  - 'app/Http/Controllers/PencatatanBm/**'
  - 'app/Services/PencatatanBm/**'
  - 'app/Support/PencatatanBm/**'
  - 'app/Support/BatasMemoriPdf.php'
  - 'resources/views/pencatatan-bm/**'
---

# PDF Pencatatan BM (DomPDF)

## Memori adalah batas nyata, bukan jumlah halaman
PHP-FPM staging/produksi memakai `memory_limit = 128M`. DomPDF memakai memori
**hampir linear terhadap jumlah sel dalam satu tabel**. Diukur 2026-12-22,
F4 landscape 18 kolom:

| Baris | Satu tabel | Dipecah per 100 | Halaman (1 tabel → dipecah) |
|---|---|---|---|
| 100 | 100 MB | — | — |
| 559 | 470 MB | 256 MB | 36 → 40 |
| 1.500 | 2.148 MB | 582 MB | 95 → 105 |
| 3.000 | 4.000 MB | 1.100 MB | — |

Akibatnya, sebelum perbaikan, Buku Inventaris gagal di staging
(`Allowed memory size of 134217728 bytes exhausted` di `Cellmap::add_frame`)
hanya dengan 559 unit.

## Dua lapis, keduanya wajib
1. **`App\Support\BatasMemoriPdf::dengan()`** menaikkan `memory_limit` selama
   render lalu mengembalikannya di `finally`. Tanpa ini, laporan tetap gagal
   meski tabelnya sudah dipecah (dibuktikan: chunking saja masih gagal di 128M).
   Jangan menaikkan limit di `php.ini` global — request lain jadi ikut longgar
   dan kebocoran memori tidak terdeteksi.
2. **`App\Support\PencatatanBm\PecahBarisPdf`** memecah tabel laporan lebar per
   100 baris. Tabel kedua dan seterusnya **wajib** `page-break-before: always`.
   Tanpa pemisah halaman, `<thead>` terulang di tengah halaman (terukur 11
   header untuk 9 halaman). Dengan pemisah: 1 header per halaman.

Biaya pemecahan: ±10% halaman tambahan karena baris terakhir tiap tabel tidak
boleh terpotong. Itu sengaja — menukar 10% halaman dengan 4× memori jauh lebih
murah daripada dokumen gagal tercetak.

## Batas praktis
- `BatasMemoriPdf::LAPORAN_BESAR` (1024 MB) menutup ±3.000 baris.
- Di atas itu, jangan naikkan limit lagi: pecah laporannya (per tahun, per
  ruang, per pegawai). Ratusan ribu baris dalam satu PDF tidak realistis —
  DomPDF butuh ~40 GB dan puluhan menit.
- `PecahBarisPdf::PER_TABEL` = 100 sudah diukur sebagai titik terbaik; 50/200/500
  lebih boros memori atau lebih banyak halaman.

## Template tabel ber-`rowspan` (Sensus)
Gunakan `PecahBarisPdf::kelompokkanGrup()`, **bukan** `kelompok()`. Grup tidak
boleh terbelah karena `rowspan` nama pegawai akan menutup baris yang salah.
Grup hanya dipotong bila dirinya sendiri tidak muat utuh di sisa ruang tabel,
dan kunci grup (`nama`, `nomor`) diulang pada potongan lanjutan.

## Test penjaga
- `tests/Feature/InventarisPdfGoldenTest` — teks & geometri PDF tidak berubah.
- `tests/Feature/InventarisDokumenCetakTest` — header tetap tercetak walau data
  kosong; rekap penyaluran tanpa baris kosong.
- `tests/Unit/BatasMemoriPdfTest` — limit naik lalu pulih, tidak menurunkan
  limit yang sudah longgar, pulih walau render melempar exception, dan
  pemecahan grup `rowspan` tidak merusak urutan.
