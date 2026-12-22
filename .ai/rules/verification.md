---
paths:
  - '**'
---

# Verifikasi & Jalankan Test

## Iterasi: test file terkait saja
Suite penuh `php artisan test --compact` butuh ±5 menit; `composer test-coverage`
±10 menit. Saat memperbaiki revisi, jangan menjalankannya berulang kali. Uji
hanya yang tersentuh:

```bash
php artisan test --compact tests/Feature/InventarisKonsolTest.php
php artisan test --compact --filter=test_edit_mengisi_jenis_aset
```

Suite penuh + coverage dijalankan **sekali di akhir**, sebelum commit/merge.

Pemetaan cepat: perubahan UI Pencatatan BM → `PencatatanBmUiKontrakTest` +
`PencatatanBmParityTest`; controller/service inventaris → `Inventaris*Test`;
Distribusi BHP → `Bhp*Test`; Pelaporan BM → `PelaporanBmTest` + `SecurityHardeningTest`.

## Proses test yang dihentikan bukan hasil lulus
Bila runner dihentikan pemakai (SIGTERM / exit 143) atau timeout, anggap test
belum dijalankan: ulangi file yang terpengaruh, dan jangan menulis klaim
"semua hijau" pada commit itu.

## Urutan gate sebelum commit
`vendor/bin/pint --dirty --format agent` → `npx tsc --noEmit` →
`composer analyse` → `php artisan test --compact` (sekali) → `npm run build`.
Jangan mengaku selesai tanpa output yang mendukung.
