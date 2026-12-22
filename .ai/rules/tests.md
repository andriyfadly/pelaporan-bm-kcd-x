---
paths:
  - 'tests/**'
---

# Tests

## Uji file terkait saat iterasi, suite penuh hanya sebelum commit
Saat mengerjakan revisi, jalankan hanya file test yang tersentuh:
`php artisan test --compact tests/Feature/<Nama>Test.php` atau
`--filter=nama_kasus`. Suite penuh (±5 menit) dan `composer test-coverage`
(±10 menit) dijalankan **sekali di akhir**, bukan tiap perubahan. Jangan
mengklaim selesai bila proses test dihentikan (SIGTERM/exit 143): ulangi file
yang terpengaruh dan nyatakan full suite belum jalan.

## withoutVite di base TestCase
Panggil $this->withoutVite() di tests/TestCase::setUp: halaman Inertia me-render 500 bila Vite manifest belum di-build. Test feature tidak merender asset frontend, jadi tanpa aturan ini test salah-gagal.

## Gate coverage per-file, bukan hanya total
composer test-coverage memeriksa total >= 80% (flag --min) DAN tiap file >= 80% via tests/coverage-per-file.php (parse Clover XML). Status proyek: 96.5% total, semua file >= 80%. Saat menambah kode baru, tutup baris yang belum tercakup agar gate tetap hijau. Cek gap satu file: XDEBUG_MODE=coverage vendor/bin/phpunit <file> --coverage-clover /tmp/cov.xml lalu baca atribut count="0" pada <line type="stmt">.

## Jebakan yang ditangkap `composer analyse` di test
- `TestResponse::getSession()` tidak ada (hanya `RedirectResponse`). Pakai `session('key')`.
- `Log::spy()` mengembalikan instance Mockery; ekspektasi diikat ke nilai kembaliannya, bukan ke facade: `$log = Log::spy(); $log->shouldHaveReceived(...)`.
- `assertNotNull()` pada nilai yang sudah bertipe non-null selalu error. Hapus, atau uji nilai yang sebenarnya ingin dipastikan.
- Helper test jangan bertipe union (`Sekolah|array`) yang dipakai dengan destructuring — pecah jadi dua helper.

## Logika waktu harus injectable
date('n')/jam sistem tidak bisa dikunci di test. Ekstrak ke helper ber-argumen opsional (defaultBulan(?int), bulanLapor(?int)) dan uji via ReflectionMethod. Untuk cabang privat (parser/formatter), uji langsung via ReflectionMethod ketimbang memaksa jalur HTTP.
