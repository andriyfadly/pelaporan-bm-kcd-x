# Spesifikasi Endpoint & Kontrak Data (API & Routes)

Dokumentasi rute web, controller, middleware, dan format payload data aplikasi.

---

## 1. Middleware & Guard Otentikasi
- `auth`: Wajib sesi aktif (Laravel Fortify).
- **Cloudflare Turnstile**: Login (`POST /login`) wajib token `cf-turnstile-response` yang diverifikasi server-side via `app/Services/TurnstileService.php`. Aktif bila `TURNSTILE_ENABLED=true` + site/secret key terisi. Bila nonaktif, verifikasi dilewati di `local`/testing saja. Hasil siteverify di-memo per-request (token sekali pakai; pipeline Fortify memanggil `authenticateUsing` dua kali per login). Parameter `remoteip` sengaja tidak dikirim — di balik proxy/serve lokal IP server tak cocok dengan IP browser sehingga Cloudflare menolak token valid dengan `timeout-or-duplicate`.
  - **UX klien** (`resources/js/Pages/Auth/Login.tsx`): tombol "Masuk" tetap nonaktif (`disabled`) selama Turnstile aktif dan widget belum lolos verifikasi; label berubah jadi "SELESAIKAN VERIFIKASI" + hint. State `turnstileVerified` di-set oleh `callback` (nama opsi resmi Turnstile untuk sukses; `success-callback` bukan opsi valid), dan direset oleh `expired-callback`/`timeout-callback`/`error-callback` serta `onFinish` submit (token sekali pakai). Bila `turnstileSiteKey` kosong (Turnstile nonaktif), tombol langsung aktif.
- `EnsurePasswordNotExpired`: Memeriksa apakah password operator sekolah kedaluwarsa (login pertama / > 90 hari). Memaksa redirect ke `/ubah-password`.
- Pembatasan Role:
  - Admin KCD: `auth()->user()->hasRole('admin_kcd')`
  - Operator Sekolah: `auth()->user()->hasRole('operator_sekolah') && !empty(auth()->user()->sekolah_id)`

---

## 2. Ringkasan Endpoint

Cakupan dokumen ini terhadap rute terdaftar (`php artisan route:list`, **330
entri method+URI**):

| Grup | Rute | Dokumentasi |
|---|---|---|
| `/distribusi-bhp` | 169 (65 flat + 52 `bos` + 52 `bopd`) | §2.H — tabel flat; 52×2 rute per-dana dinyatakan sebagai duplikat berprefix, permission sama |
| `/pencatatan-bm` | 54 entri (47 path unik) | §3 + `docs/pencatatan-bm-peta.md` §2 (per halaman) |
| `/pelaporan-bm` | 32 | §2.A–§2.E2 |
| `/master-data` | 30 | §2.I |
| `/admin` | 24 | §2.F2 |
| **Subtotal domain aplikasi** | **309** | |
| `kartu-barang` (publik) | 1 | `docs/pencatatan-bm-peta.md` §2.13 |
| Vendor/kerangka | 20 | tidak didokumentasikan ulang: Fortify `user/*` (5), `login` (2), `ubah-password` (2), Sanctum `csrf-cookie`, `storage` (2), `logout`, `up`, `_boost`, `_inertia` (2), `dashboard`/`home` (redirect), dan `/` |
| **Total** | **330** | |

Batas jujur: tabel §2.H mendaftar rute **flat**; 104 rute `bos`/`bopd` (52 × 2)
adalah padanan berprefix dengan controller & permission identik, bukan rute baru
dengan perilaku berbeda.



### A. Dashboard (`app/Http/Controllers/PelaporanBm/DashboardController.php`)
- **`GET /dashboard`**
  - Parameter: `bulan` (integer 1-12), `tahun` (integer)
  - Return: Inertia `PelaporanBm/Dashboard`
  - Props Admin: `is_admin: true`, `rekap_wilayah`, `sekolah_selesai`, `sekolah_belum`.
  - Props Operator: `is_admin: false`, `status_bulan_lalu`, `summary`, `rekap_tahunan`.

### B. Buku SPJ & Realisasi (`app/Http/Controllers/PelaporanBm/SpjController.php`)
- **`GET /pelaporan-bm/spj/pilih-bulan`**
  - Return: Inertia `PelaporanBm/Spj/PilihBulan` (Menu pilih bulan data barang identik legacy).
- **`GET /pelaporan-bm/spj`**
  - Parameter: `bulan` (1-12).
  - Return: Inertia `PelaporanBm/Spj/Index` (Katalog dokumen SPJ belanja modal identik legacy; urut terbaru dulu) + prop `canImportSpj` (NPSN sekolah ada di allowlist import).
- **`GET /pelaporan-bm/spj/create`**
  - Parameter: `kategori` (`Peralatan & Mesin`|`Buku`), `bulan` (1-12).
  - Return: Inertia `PelaporanBm/Spj/FormSpk` (Form dokumen SPK multi-item identik legacy `data_barang_input.php`). Redirect jika bulan dikunci/dikirim.
- **`GET /pelaporan-bm/spj/edit-spk/{no_spk}`**
  - Parameter: `no_spk` (wildcard), `bulan` (1-12).
  - Return: Inertia `PelaporanBm/Spj/FormSpk` berisi seluruh item SPK terkait.
- **`POST /pelaporan-bm/spj/store-spk`**
  - Payload: `no_spk`, `no_sp2d`, `sumber_perolehan`, `bulan_realisasi`, `kategori`, `ba_no`, `ba_tgl`, `items: [{id?, kode_barang, nama_barang, jenis_aset, merk_tipe, no_sertifikat, ukuran_bangunan, satuan, volume, harga_satuan}]`.
  - Result: Transaksi atomik simpan/update SPK beserta multi-item; item yang dilepas saat edit ikut menghapus realisasi terkait.
- **`POST /pelaporan-bm/spj/import`** (throttle 10/menit, **restricted NPSN**)
  - Dibatasi sekolah dengan NPSN di daftar allowlist `SpjController::NPSN_IMPORT_SPJ`
    (saat ini `20246369`, `20246370`, `20252161`, `20254692`); sekolah lain
    ditolak dengan flash error. Halaman index mengirim flag `canImportSpj`
    untuk menampilkan/menyembunyikan tombol Import Excel.
  - Payload: `file` (xlsx/xls, max 10MB, template `/templates/template_import_spj.xlsx`), `bulan` (1-12).
  - Kolom template (urutan tetap): No. SP2D, Sumber Perolehan\*, No. SPK/Kwitansi\*, BA NO\*, BA TGL\*, Kode Barang, Merk/Tipe\*, No. Sertifikat/Pabrik/Penerbit, Ukuran/Dimensi Bangunan, Satuan\*, Volume\*, Harga Satuan\*.
  - Result: **All-or-nothing** — pre-validasi seluruh baris (kolom wajib, BA TGL valid/serial Excel, `kode_barang` harus ada di master katalog → `nama_barang`+`jenis_aset` di-lookup, volume &gt; 0, harga ≥ 0); satu baris invalid = batal semua + flash error per baris. Baris `no_spk` sama = 1 dokumen SPK multi-item (sama seperti UI). Limit 5.000 baris. Diblokir saat laporan terkunci. Tercatat di log `sistem` (event `import-spj`) **dengan flag `sembunyi_dari_admin_kcd`** — log hanya terlihat oleh super_admin.
- **`DELETE /pelaporan-bm/spj/{spj}`**: Hapus item barang SPJ (beserta realisasi terkait, transaksi DB).
- **`PUT /pelaporan-bm/spj/{spj}`**: Ubah satu item SPJ.
- **`DELETE /pelaporan-bm/spj/spk/{no_spk}`**: Hapus seluruh item satu dokumen SPK + realisasi terkait (`no_spk` wildcard).
- **`GET /pelaporan-bm/unduh`**
  - Parameter: `bulan` (default bulan berjalan).
  - Return: rekap SPJ bulan itu sebagai `.xlsx`; `204` + cookie
    `download_status=empty` bila tidak ada data.
- **`GET /pelaporan-bm/cari-barang`**
  - Parameter: `q` (keyword), `kategori`.
  - Return JSON: daftar kode barang leaf (bukan prefix parent) dari `master_data_kode_barang` — matching lowercase + escape wildcard LIKE, limit 100 (replika `legacy/ajax_cari_barang.php`); fallback pencarian riwayat SPJ sekolah (limit 10) bila katalog kosong.

### B2. Input Realisasi (`app/Http/Controllers/PelaporanBm/InputRealisasiController.php`)
- **`GET /pelaporan-bm/input-realisasi/pilih-bulan`**
  - Return: Inertia `PelaporanBm/InputRealisasi/PilihBulan` (Pilih bulan input realisasi identik legacy).
- **`GET /pelaporan-bm/input-realisasi`**
  - Parameter: `bulan_realisasi` (1-12, default bulan berjalan).
  - Return: Inertia `PelaporanBm/InputRealisasi/Index` — rekap acuan per kodering (nominal acuan, realisasi, kekurangan) + status kunci/kirim dan `canEditApproved`.
  - `canEditApproved = true` hanya untuk user dengan role `super_admin` ketika `status_kirim = disetujui`. Prop ini mengatur affordance UI; otorisasi mutasi tetap diperiksa di controller.
- **`GET /pelaporan-bm/input-realisasi/tambah`**
  - Parameter: `kodering`, `bulan_realisasi`.
  - Return: Inertia `PelaporanBm/InputRealisasi/Tambah` — daftar item SPJ bulan tersebut yang belum dialokasikan ke kodering.
- **`POST /pelaporan-bm/input-realisasi/simpan`**
  - Payload: `kodering`, `bulan_realisasi`, `item_ids` (array id `pelaporan_bm_spj`).
  - Result: Membuat row `pelaporan_bm_realisasi` per item (transaksi DB; status realisasi di-derive dari row ini). Diblokir jika bulan dikunci/`menunggu_approval`/`disetujui`, atau bila total nilai item terpilih melebihi sisa anggaran kodering (acuan - realisasi berjalan).
- **`GET /pelaporan-bm/input-realisasi/edit`**
  - Parameter: `kodering`, `bulan_realisasi`.
  - Return: Inertia `PelaporanBm/InputRealisasi/Edit` — item yang sudah dialokasikan ke kodering tersebut, `isReadOnly`, dan `canEditApproved`.
  - Laporan terkunci atau berstatus `menunggu_approval`/`disetujui` read-only untuk role selain `super_admin`. `super_admin` boleh mengedit hanya status `disetujui`, termasuk saat `status_kunci = true`.
- **`POST /pelaporan-bm/input-realisasi/update`**
  - Payload: `kodering`, `bulan_realisasi`, `uncheck_ids` (array id `pelaporan_bm_realisasi` yang dilepas).
  - Result: Menghapus row realisasi terpilih (status realisasi SPJ asal otomatis kembali belum-teralisasi karena derive).
  - Guard: request biasa ditolak untuk laporan terkunci atau berstatus `menunggu_approval`/`disetujui`. Role `super_admin` boleh menghapus alokasi pada laporan `disetujui`; `uncheck_ids` tetap dibatasi oleh sekolah, bulan, dan kodering. Status `KunciLaporan.status_kirim` dan `status_kunci` tidak diubah.
- **`POST /pelaporan-bm/input-realisasi/kirim-laporan`**
  - Payload: `bulan_realisasi` (1-12).
  - Result: Validasi server-side total realisasi &ge; total acuan (balance), lalu mengunci status laporan menjadi `menunggu_approval` + `status_kunci = true` (upsert `pelaporan_bm_kunci_laporan` per sekolah+bulan).

### C. Data Realisasi (`app/Http/Controllers/PelaporanBm/RealisasiController.php`)
- **`GET /pelaporan-bm/realisasi`**
  - Parameter: `filter_barang`, `filter_bulan` (1-12), `filter_tahun`.
  - Sumber data: tabel `pelaporan_bm_realisasi` (identik legacy `realisasi_barang_sekolah`), urut `ba_tgl DESC, id DESC`, pagination 25.
  - Return: Inertia `PelaporanBm/Realisasi/Index` (19 kolom) + `totalNilaiPerolehan` tersaring + `availableYears` dinamis.
- **`GET /pelaporan-bm/realisasi/unduh`**
  - Parameter: `filter_barang`, `filter_bulan`, `filter_tahun`.
  - Return: Unduhan `.xlsx` via `maatwebsite/excel` (25 kolom A–Y + sheet `KODE BARANG`, urut ASC) — laporan realisasi sesuai filter.

### D. Cetak Laporan 26 Kolom (`app/Http/Controllers/PelaporanBm/CetakController.php`)
- **`GET /pelaporan-bm/cetak`**
  - Parameter: `bulan`, `sekolah_id` (admin only)
  - Return: Inertia `PelaporanBm/Cetak/Index`.
- **`POST /pelaporan-bm/cetak/check`**
  - Payload: `bulan`, `sekolah_id` (opsional jika role user)
  - Return JSON: `{ status: 'ok'|'empty', count: number, message: string }`.
- **`GET /pelaporan-bm/cetak/unduh`** (throttle 30/menit)
  - Parameter: `bulan`, `tahun`, `sekolah_id`
  - Return: Unduhan `.xlsx` (26 Kolom format KCD Wilayah X). Bila tidak ada
    data → `204 No Content` + cookie `download_status=empty` (dibaca modal
    progres di frontend), bukan berkas kosong.

### E. Administrasi & Kunci Laporan (`app/Http/Controllers/PelaporanBm/KunciLaporanController.php`)
- **`POST /pelaporan-bm/kunci-laporan/toggle`** (Admin only)
  - Payload: `sekolah_id`, `bulan`, `tahun`
  - Return JSON: `{ status: 'disetujui'|'draft' }`.
- **`POST /pelaporan-bm/kunci-laporan/status`** (Admin only)
  - Payload: `sekolah_id`, `bulan`, `tahun`, `status`.
  - Return JSON: status terbaru; dipakai tombol verifikasi di dashboard admin.

### E2. Target Acuan & Rekapan (`AcuanController`, `RekapanController`)
- **`GET /pelaporan-bm/acuan`** — Inertia `PelaporanBm/Acuan/Index`; filter
  `bulan`, `tahun`, `sekolah_id`, `search_satuan`. Default bulan = bulan berjalan
  − 1 (Januari dibulatkan mundur ke Desember).
- **`POST /pelaporan-bm/acuan`** — tambah satu baris acuan manual.
- **`POST /pelaporan-bm/acuan/import`** — import XLSX (all-or-nothing, batas
  5.000 baris, `bulan` dari request, target sekolah via NPSN).
- **`DELETE /pelaporan-bm/acuan/{acuan}`** dan
  **`POST /pelaporan-bm/acuan/destroy-all`** — hapus satu / semua acuan pada
  periode terpilih (throttle 10/menit).
- **`GET /pelaporan-bm/rekapan`** — Inertia `PelaporanBm/Rekapan/Index`; progres
  realisasi per kodering, urut laporan TUNTAS dulu lalu alfabetis.

### F. Otentikasi & Rotasi Password (`app/Http/Controllers/Auth/PasswordExpiredController.php`)
- **`GET /ubah-password`**
  - Return: Inertia `Auth/ChangePassword`.
- **`POST /ubah-password`**
  - Payload: `current_password` (string), `password` (string, min. 8 karakter, huruf besar/kecil, angka, simbol, beda dari password lama), `password_confirmation` (string).
  - Result: Mengubah password akun dan memperbarui `password_changed_at = now()`.

### F2. Administrasi Pengguna, Kode Barang & Log (`app/Http/Controllers/Admin/*`, `PelaporanBm/*`)

Semua rute `admin/*` dijaga `role:super_admin|admin_kcd`; sub-rute menambah
permission granular.

| Method | Path | Permission | Ket |
|---|---|---|---|
| GET/POST | `/admin/user` | `kelola-user` | `UserController::index`/`store` |
| PUT/DELETE | `/admin/user/{user}` | `kelola-user` | dilindungi dari hapus diri & hapus `super_admin` |
| GET | `/admin/log-aktivitas` | `lihat-log-aktivitas` | `ActivityLogController::index` (filter event/subject/dari-sampai/q/sekolah) |
| GET/POST | `/admin/kode-barang` | — | `KodeBarangController` (katalog pagu) |
| POST | `/admin/kode-barang/import` | — | throttle 10/menit, 5 kolom `.xlsx/.xls` |
| DELETE | `/admin/kode-barang/{kodeBarang}` | — | hapus satu kode |
| GET | `/admin/log-error` dan `/admin/log-error/{view?}` | `viewLogViewer` | satu rute dengan parameter opsional — `IndexController` (super_admin + admin_kcd) |
| GET | `/admin/log-error/api/hosts` | `viewLogViewer` | `HostsController::index` — daftar host log |
| GET | `/admin/log-error/api/logs` | `viewLogViewer` | `LogsController::index` — daftar berkas log |
| GET | `/admin/log-error/api/folders` | `viewLogViewer` | `FoldersController::index` |
| DELETE | `/admin/log-error/api/folders/{folderIdentifier}` | `viewLogViewer` | `FoldersController::delete` |
| POST | `/admin/log-error/api/folders/{folderIdentifier}/clear-cache` | `viewLogViewer` | `FoldersController::clearCache` |
| GET | `/admin/log-error/api/folders/{folderIdentifier}/download` | `viewLogViewer` | `FoldersController::download` |
| GET | `/admin/log-error/api/folders/{folderIdentifier}/download/request` | `viewLogViewer` | `FoldersController::requestDownload` |
| GET | `/admin/log-error/api/files` | `viewLogViewer` | `FilesController::index` |
| DELETE | `/admin/log-error/api/files/{fileIdentifier}` | `viewLogViewer` | `FilesController::delete` |
| POST | `/admin/log-error/api/files/{fileIdentifier}/clear-cache` | `viewLogViewer` | `FilesController::clearCache` |
| GET | `/admin/log-error/api/files/{fileIdentifier}/download` | `viewLogViewer` | `FilesController::download` |
| GET | `/admin/log-error/api/files/{fileIdentifier}/download/request` | `viewLogViewer` | `FilesController::requestDownload` |
| POST | `/admin/log-error/api/clear-cache-all` | `viewLogViewer` | `FilesController::clearCacheAll` |
| POST | `/admin/log-error/api/delete-multiple-files` | `viewLogViewer` | `FilesController::deleteMultipleFiles` |

Catatan akurasi: baris di atas menulis gate `viewLogViewer`, tetapi route
memakai middleware paket `Opcodes\LogViewer\Http\Middleware\AuthorizeLogViewer`;
gate `viewLogViewer` didefinisikan `AppServiceProvider.php:43` sebagai
`$user->can('lihat-log-aktivitas')`, jadi efektifnya sama dengan permission itu.
Rute `/admin/log-error/api/*` berasal dari paket `opcodesio/log-viewer`; nama
controller-nya sengaja tidak diberi namespace aplikasi. Total rute `admin/*`
= **24** (`php artisan route:list --path=admin`).

Fortify menyediakan `POST /logout`, `GET|POST /user/confirm-password`,
`PUT /user/password`, `PUT /user/profile-information`,
`GET /user/confirmed-password-status`, dan Sanctum `GET /sanctum/csrf-cookie`
sebagai rute vendor — tidak didokumentasikan ulang di sini.

### G. Migrasi Data Legacy (console command)
- **`php artisan app:migrasi-data-lama`** (`app/Console/Commands/MigrasiDataLamaCommand.php`)
  - Membaca dump SQL `storage/bm_kcd_x.sql` (DB transaksional belanja modal) dan `storage/db_inventaris.sql` (katalog `kode_barang`, 27 batch INSERT).
   - Cakupan (terverifikasi test `MigrasiLegacyTest`): 77 `kode_sekolah` → `Sekolah`, 717 `data_barang_acuan` (3 batch) → `Acuan` + backfill `npsn`, 490 `master_barang_sekolah` (4 batch) → `Spj`, 42 `realisasi_barang_sekolah` → `Realisasi`, 13 `laporan_realisasi` → `KunciLaporan` (status `disetujui` + `tanggal_kirim` terbawa), katalog kode barang via `upsert` chunk 500. Users legacy **tidak** dimigrasi (dilewati; akun dikelola `UserSeeder`).
  - Idempoten (`updateOrCreate` by id lama) — aman dijalankan ulang.
  - Wajib dijalankan sekali setelah `migrate --seed` pada instalasi baru yang menginginkan data legacy.

### H. Distribusi BHP (`app/Http/Controllers/DistribusiBhp/*`)

Semua rute ber-prefix `/distribusi-bhp`, name `distribusi-bhp.*`, dan dijaga
permission BHP. Prefix ini tidak menyentuh `/pelaporan-bm` (lihat
`docs/requirements/domain-boundaries.md`).

Middleware `sumber-dana-bhp` (`SetSumberDanaBhp`) menyetel sumber dana aktif
request dari input/query `sumber_dana` **fail-closed**: nilai yang dikirim
tetapi tidak valid (mis. `APBN`) → **422**, nilai kosong → default `BOS`.
State sumber dana dipulihkan di `finally` sehingga tidak bocor antar-request.
Route model binding lintas tabel (BOS/BOPD) ditangani trait
`HasSumberDanaTable::resolveRouteBinding`.

**Master per sekolah.** `GET` halaman master menerima `?sekolah_id=…` untuk
admin KCD; operator sekolah selalu memakai `sekolah_id` akun dan parameter
diabaikan. Respons JSON pratinjau impor barang menyertakan `sekolah_id` agar
klien dapat memastikan pratinjau masih milik konteks yang sama sebelum simpan.
`POST` master tanpa konteks sekolah (admin tanpa `sekolah_id`) → **422**.

| Method | Path | Permission | Controller::method |
|---|---|---|---|
| GET | `/distribusi-bhp/dashboard` | `lihat-distribusi-bhp` | `DashboardController::index` |
| GET/PUT | `/distribusi-bhp/settings` | `kelola-master-bhp` | `SettingsController::edit` / `update` — hanya `format_nomor` (paper & orientasi hardcode); per sekolah. Admin KCD mengirim `?sekolah_id=…`; operator sekolah memakai sekolahnya sendiri |
| GET/POST | `/distribusi-bhp/divisi` | `kelola-divisi-bhp` | `DivisiController::index` / `store` — body `store` menerima `koordinator_pegawai_id` (opsional, UUID `master_data_pegawai` sekolah sendiri); server membuat penugasan `koordinator_divisi` ber-`divisi_id` |
| PUT/DELETE | `/distribusi-bhp/divisi/{divisi}` | `kelola-divisi-bhp` | `DivisiController::update` / `destroy` — hapus ikut menghapus akun operator (penugasan koordinator ikut terhapus via FK cascade); ditolak bila masih ada pengajuan. `update` tanpa field `koordinator_pegawai_id` mempertahankan penunjukan lama; nilai kosong mengakhiri masa jabatan tanpa menghapus histori |
| PUT | `/distribusi-bhp/divisi/operator/{operator}/password` | `kelola-divisi-bhp` | `DivisiController::resetPassword` |
| PUT | `/distribusi-bhp/divisi/operator/{operator}/toggle` | `kelola-divisi-bhp` | `DivisiController::toggleActive` |
| GET | `/distribusi-bhp/pengajuan` | `lihat-distribusi-bhp` | `PengajuanController::index` |
| POST | `/distribusi-bhp/pengajuan` | `kelola-pengajuan-bhp` | `PengajuanController::store` — buat + reservasi stok sekaligus; `harga_satuan` diisi harga master terakhir sebagai perkiraan, ditimpa nilai FIFO saat approval |
| PUT | `/distribusi-bhp/pengajuan/{pengajuan}` | `kelola-pengajuan-bhp` | `PengajuanController::update` — sisa alur draft lama |
| DELETE | `/distribusi-bhp/pengajuan/{pengajuan}` | `kelola-pengajuan-bhp` | `PengajuanController::destroy` — sisa alur draft lama |
| POST | `/distribusi-bhp/pengajuan/{pengajuan}/submit` | `kelola-pengajuan-bhp` | `PengajuanController::submit` |
| GET | `/distribusi-bhp/review-pengajuan` | `review-pengajuan-bhp` | `ReviewPengajuanController::index` |
| POST | `/distribusi-bhp/review-pengajuan/{pengajuan}/approve` | `approve-pengajuan-bhp` | `ReviewPengajuanController::approve` |
| POST | `/distribusi-bhp/review-pengajuan/{pengajuan}/reject` | `approve-pengajuan-bhp` | `ReviewPengajuanController::reject` |
| GET | `/distribusi-bhp/master/kode-rekening` | `lihat-distribusi-bhp` | `KodeRekeningController::index` |
| POST | `/distribusi-bhp/master/kode-rekening` | `kelola-master-bhp` | `KodeRekeningController::store` |
| POST | `/distribusi-bhp/master/kode-rekening/batch-assign` | `lihat-distribusi-bhp` | `KodeRekeningController::batchAssign` |
| GET/POST/PUT/DELETE | `/distribusi-bhp/master/barang` | `lihat-distribusi-bhp` (read) / `kelola-barang-bhp` (write) | `BarangController` |
| GET | `/distribusi-bhp/master/barang/{barang}/kelola-harga` | `lihat-distribusi-bhp` | `BarangController::hargaIndex` — halaman kelola harga barang |
| GET | `/distribusi-bhp/master/barang/template` | `kelola-barang-bhp` | `BarangController::template` — unduh template Excel import barang |
| POST | `/distribusi-bhp/master/barang/import` | `kelola-barang-bhp` | `BarangController::import` — import Excel (all-or-nothing, max 1000 baris, throttle 10/menit). Kolom: Kode Rekening, Nama Barang, Satuan, Harga Satuan. Kode Barang/NUSP di-generate otomatis |
| POST | `/distribusi-bhp/{bos,bopd}/master/barang/import/preview` | `kelola-barang-bhp` | `BarangController::previewImport` — pratinjau Excel read-only; `valid`, dana, nilai/aksi/error per baris Excel; batas sama dengan impor, throttle 10/menit |
| POST | `/distribusi-bhp/master/barang/{barang}/harga` | `kelola-barang-bhp` | `BarangController::storeHarga` — `sumber_dana` wajib |
| PUT/DELETE | `/distribusi-bhp/master/harga-barang/{harga}` | `kelola-barang-bhp` | `BarangController::updateHarga` / `destroyHarga` |
| GET/POST/PUT/DELETE | `/distribusi-bhp/penyedia` | `lihat-distribusi-bhp` (read) / `kelola-penyedia-bhp` (write) | `PenyediaController::index`/`store`/`update`/`destroy` |
| PUT/DELETE | `/distribusi-bhp/penyedia/{penyedia}` | `kelola-penyedia-bhp` | `PenyediaController::update` / `destroy` |
| GET/POST | `/distribusi-bhp/penerimaan` | `kelola-penerimaan-bhp` | `PenerimaanController` |
| PATCH | `/distribusi-bhp/penerimaan/{penerimaan}/pembayaran` | `kelola-penerimaan-bhp` | `PenerimaanController::tandaiBayar` — isi No. Kwitansi + Tanggal Pembayaran; baris keluar dari daftar Lunas Bayar |
| GET | `/distribusi-bhp/penerimaan/lunas-bayar` | `kelola-penerimaan-bhp` | `PenerimaanController::lunasBayar` — penerimaan yang barangnya sudah datang tetapi kwitansinya masih kosong |
| DELETE | `/distribusi-bhp/penerimaan/{penerimaan}` | `kelola-penerimaan-bhp` | `PenerimaanController` — hapus **seluruh** saldo awal (header + semua detail) milik sekolah sendiri yang belum dipakai |
| GET/POST | `/distribusi-bhp/saldo-awal` | `kelola-penerimaan-bhp` | `SaldoAwalController` — halaman saldo awal (filter `sumber_dana`, `periode`) |
| DELETE | `/distribusi-bhp/saldo-awal/{detail}` | `kelola-penerimaan-bhp` | `SaldoAwalController` — hapus **satu barang** saldo awal (barang lain tetap; header ikut terhapus bila detail habis). Ditolak bila barang dipakai pengajuan aktif (submitted/approved) |
| POST | `/distribusi-bhp/saldo-awal/import` | `kelola-penerimaan-bhp` | `SaldoAwalController` — import Excel (all-or-nothing, throttle 10/menit) |
| POST | `/distribusi-bhp/{bos,bopd}/saldo-awal/import/preview` | `kelola-penerimaan-bhp` | `SaldoAwalController::previewImport` — pratinjau read-only ter-scope sekolah/dana/tahun; berkas asli divalidasi ulang saat commit, throttle 10/menit |
| GET | `/distribusi-bhp/saldo-awal/template` | `kelola-penerimaan-bhp` | `SaldoAwalController` — unduh template import |
| GET | `/distribusi-bhp/pengajuan/{pengajuan}/dokumen` | `lihat-distribusi-bhp` | `DokumenController::show` |
| GET | `/distribusi-bhp/pengajuan/{pengajuan}/dokumen/{dokumen}/pdf` | `cetak-dokumen-bhp` | `DokumenController::pdf` |
| POST | `/distribusi-bhp/pengajuan/{pengajuan}/dokumen/batch` | `cetak-dokumen-bhp` | `DokumenController::batch` |
| POST | `/distribusi-bhp/pengajuan/{pengajuan}/dokumen/tambahan` | `cetak-dokumen-bhp` | `DokumenController::tambahan` |
| GET | `/distribusi-bhp/laporan` | `lihat-distribusi-bhp` | `LaporanController::index` — stok + nilai, buku pengeluaran, rekonsiliasi; `bulan_awal`/`bulan_akhir` default = bulan laporan |
| GET | `/distribusi-bhp/laporan/kartu-persediaan` | `lihat-distribusi-bhp` | `LaporanController::kartuPersediaan` |
| GET | `/distribusi-bhp/laporan/export` | `cetak-dokumen-bhp` | `LaporanController::export` — XLSX stok (termasuk harga & nilai persediaan)/pengeluaran (harga & nilai)/penerimaan/kartu persediaan per periode |
| GET | `/distribusi-bhp/laporan/bast-internal` | `lihat-distribusi-bhp` | `LaporanController::bastInternal` — view dokumen BAST |
| GET | `/distribusi-bhp/laporan/berita-acara-pemeriksaan` | `lihat-distribusi-bhp` | `LaporanController::bap` — view dokumen BAP |
| GET | `/distribusi-bhp/laporan/buku-pengeluaran` | `lihat-distribusi-bhp` | `LaporanController::bukuPengeluaranPage` — view pengajuan approved |
| GET | `/distribusi-bhp/laporan/buku-penerimaan` | `lihat-distribusi-bhp` | `LaporanController::bukuPenerimaanPage` — rekap barang masuk per bulan |
| GET | `/distribusi-bhp/laporan/buku-penerimaan/cetak` | `cetak-dokumen-bhp` | `LaporanController::cetakBukuPenerimaan` — PDF A4 landscape tanpa kop, tanggal `dd-mm-yyyy` |
| GET | `/distribusi-bhp/laporan/buku-penyaluran` | `lihat-distribusi-bhp` | `LaporanController::bukuPenyaluran` — view dokumen penyaluran |
| GET | `/distribusi-bhp/laporan/stok-opname` | `lihat-distribusi-bhp` | `LaporanController::stokOpname` — arsip dokumen stok opname; `tahun`/`bulan` opsional (kosong = semua periode), `sekolah_id` untuk admin KCD |
| POST | `/distribusi-bhp/laporan/stok-opname` | `cetak-dokumen-bhp` | `DokumenController::stokOpname` — buat Stok Opname mandiri tanpa pengajuan; idempotent per sekolah+dana+bulan (permintaan ulang mengembalikan dokumen yang ada), tanggal wajib hari kerja |
| GET | `/distribusi-bhp/laporan/stok-opname/{dokumen}/pdf` | `cetak-dokumen-bhp` | `DokumenController::stokOpnamePdf` — PDF opname mandiri/periode; pemilik dari `sekolah_id` dokumen atau pengajuan, sekolah lain 403 |
| GET | `/distribusi-bhp/laporan/surat-permintaan-barang` | `lihat-distribusi-bhp` | `LaporanController::suratPermintaan` — view surat permintaan |
| GET | `/distribusi-bhp/laporan/surat-perintah-penyaluran` | `lihat-distribusi-bhp` | `LaporanController::suratPenyaluran` — view surat penyaluran |
| GET | `/distribusi-bhp/laporan/berita-acara-serah-terima` | `lihat-distribusi-bhp` | `LaporanController::bastSerahTerima` — view BAST serah terima |

Rute pratinjau import tersedia pada prefix flat maupun BOS/BOPD; UI menggunakan
prefix dana eksplisit. Daftar lengkap rute dapat dilihat melalui
`php artisan route:list --path=distribusi-bhp`. Sidebar
mengarah ke rute per-sumber-dana (`/distribusi-bhp/{bos,bopd}/...`); flat route
tetap didukung untuk backward compatibility dan default ke `BOS`. Rute
bos/bopd adalah duplikat dari tabel di atas dengan prefix tambahan, permission
sama. Rute flat non-per-dana (dashboard, settings, divisi, penyedia, master
kode rekening/barang) hanya didaftarkan sekali.

### I. Master Data Sekolah (`app/Http/Controllers/Master/*`, prefix `/master-data`)

Rute generic lintas domain (di luar `distribusi-bhp`). Dua kelompok:

- **Profil sekolah** — dijaga `kelola-master-data-sekolah`.
- **Master aset sekolah** (ruang, pegawai, jabatan, penugasan) — dijaga
  permission granular per sub-prefix, bukan `kelola-master-data-sekolah`.

`sekolah_id` selalu dari user login — operator hanya menyentuh sekolahnya.

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET/POST | `/master-data/jabatan` | `JabatanController::index`/`store` | `kelola-jabatan-bm` |
| PUT/DELETE | `/master-data/jabatan/{jabatan}` | `JabatanController::update`/`destroy` | `kelola-jabatan-bm` |
| GET/POST | `/master-data/penugasan` | `PenugasanPegawaiController::index`/`store` | `kelola-penugasan-pegawai-bm` |
| PUT | `/master-data/penugasan/{penugasan}` | `PenugasanPegawaiController::update` | `kelola-penugasan-pegawai-bm` |
| PUT | `/master-data/penugasan/{penugasan}/akhiri` | `PenugasanPegawaiController::akhiri` | `kelola-penugasan-pegawai-bm` |
| PUT | `/master-data/penugasan/{penugasan}/mutasi` | `PenugasanPegawaiController::mutasi` | `kelola-penugasan-pegawai-bm` |
| GET/POST | `/master-data/ruang` | `RuangController::index`/`store` | `kelola-ruang-bm` |
| POST | `/master-data/ruang/massal` | `RuangController::storeMassal` | `kelola-ruang-bm` — tambah banyak sekaligus |
| POST | `/master-data/ruang/import` | `RuangController::import` | `kelola-ruang-bm` |
| GET | `/master-data/ruang/template` | `RuangController::template` | `kelola-ruang-bm` — unduh template impor |
| POST | `/master-data/ruang/hapus-semua` | `RuangController::destroySemua` | `kelola-ruang-bm` |
| PUT/DELETE | `/master-data/ruang/{ruang}` | `RuangController::update`/`destroy` | `kelola-ruang-bm` |
| GET/POST | `/master-data/pegawai` | `PegawaiController::index`/`store` | `kelola-pegawai-bm` |
| POST | `/master-data/pegawai/massal` | `PegawaiController::storeMassal` | `kelola-pegawai-bm` — tambah banyak, `Jabatan` bebas disimpan sebagai penugasan |
| POST | `/master-data/pegawai/import` | `PegawaiController::import` | `kelola-pegawai-bm` |
| GET | `/master-data/pegawai/template` | `PegawaiController::template` | `kelola-pegawai-bm` — unduh template impor |
| POST | `/master-data/pegawai/hapus-semua` | `PegawaiController::destroySemua` | `kelola-pegawai-bm` |
| PUT/DELETE | `/master-data/pegawai/{pegawai}` | `PegawaiController::update`/`destroy` | `kelola-pegawai-bm` |
| GET | `/master-data/profil-sekolah` | `ProfilSekolahController::edit` | `kelola-master-data-sekolah` |
| PUT | `/master-data/profil-sekolah` | `ProfilSekolahController::update` | `kelola-master-data-sekolah` |
| GET | `/master-data/kode-sekolah` | `KodeSekolahController::index` | `kelola-master-data-sekolah` — daftar lintas sekolah, hanya-baca |
| POST | `/master-data/kode-sekolah/import` | `KodeSekolahController::import` | `kelola-master-data-sekolah` — throttle 10/menit |
| GET | `/master-data/kode-sekolah/template` | `KodeSekolahController::template` | `kelola-master-data-sekolah` — unduh template, throttle 30/menit |

Total rute `/master-data` = **30** (`php artisan route:list --path=master-data`).

Payload penting:

- `POST kode-rekening`: `kode` (string), `nama` (string), `sumber_dana` (`BOS`/`BOPD`),
  `kode_barang` (opsional, salah satu dari 5 nilai `KODE_BARANG_OPTIONS`),
  `uraian_kode_barang` (opsional). Akses `kelola-master-bhp` (admin KCD).
- `POST kode-rekening/batch-assign`: `assignments[]` — array objek (`id` UUID,
  `kode_barang` string dari 5 opsi, `uraian_kode_barang` string). Akses
  `lihat-distribusi-bhp` (sekolah). Update massal field
  `kode_barang`/`uraian_kode_barang`.
- `POST pengajuan`: `sumber_dana` (`BOS`/`BOPD`), `tanggal`, `items[]`
  (`barang_id`, `jumlah_diminta`, `keperluan`). `PUT pengajuan/{pengajuan}`
  memakai payload sama dan hanya berlaku untuk status `draft`.
  **Source-match guard**: `update`, `submit`, dan `destroy` menolak bila
  `sumber_dana` request tidak cocok dengan sumber dana model ter-binding
  (mencegah IDOR lintas sumber dana lewat route model binding).
- `POST penerimaan` / `POST saldo-awal`: `sekolah_id` **selalu dari user login**
  (input request diabaikan); domain BHP tidak mengenal pool pusat sehingga
  konteks sekolah **wajib** — admin tanpa sekolah menerima 422.
- `POST pejabat` / `PUT pejabat/{pejabat}`: `jabatan` ∈ {`kepala_sekolah`,
  `wakasek_sarpras`, `pembantu_pengurus_barang`}, `jenis_jabatan` ∈
  {`definitif`, `plt`, `plh`}, `nama`, `pangkat_golongan`, `nip`,
  `mulai_menjabat`, `selesai_menjabat` (opsional). `PUT pejabat/{pejabat}/akhiri`:
  `selesai_menjabat` (wajib). Menambah pejabat aktif otomatis menutup pejabat
  aktif lama (H-1); periode overlap ditolak.
- `POST dokumen/tambahan`: `jenis` ∈ {`bast`, `bap`, `stok_opname`,
  `buku_pengeluaran`, `buku_penyaluran`}, `tanggal` (opsional). Idempotent per
  jenis. Snapshot isi dokumen mengikuti **tanggal dokumen**: stok opname
  memakai posisi stok per tanggal itu, buku bulanan hanya memuat transaksi pada
  bulan tanggal itu, dan pejabat mengikuti penugasan yang berlaku pada tanggal
  itu. Stok opname hanya boleh **satu per sekolah per bulan** dan wajib
  bertanggal hari kerja; tanggal Sabtu/Minggu/libur nasional ditolak
  `422`/error dengan pesan `Stok Opname tidak boleh bertanggal ... Hari kerja
  terakhir: ...`. Cuti bersama bukan libur. Jalur arsip
  `POST laporan/stok-opname` tidak memerlukan pengajuan dan **mengembalikan
  dokumen yang sudah ada** untuk sekolah+dana+bulan itu, bukan menolak.
- `GET laporan/export`: `sumber_dana`, `jenis` ∈ {`stok`, `pengeluaran`,
  `kartu_persediaan`}; `barang_id` **wajib** bila `jenis=kartu_persediaan`
  (divalidasi `uuid` + `exists` ke tabel barang **sesuai sumber dana** laporan,
  via `SumberDana::existsRule('barang', $sumberDana)` — barang dana lain
  ditolak sebagai validation error). Barang dengan sumber dana berbeda dari
  `sumber_dana` laporan → redirect + flash `error` (bukan 500). `tahun`
  (`2000..2100`) dan `bulan` (`1..12`) opsional; default bulan berjalan.
  Nama berkas memuat periode (`..._{BOS|BOPD}_{YYYY-MM}.xlsx`) agar unduhan
  bulan berbeda tidak saling menimpa.
- `GET laporan`: `sumber_dana`, `tahun`, `bulan` (opsional, default bulan
  berjalan). `laporanStok` = posisi pada **akhir bulan** itu (penerimaan,
  reserved, dan approved setelah tanggal tersebut tidak dihitung).
  `bukuPengeluaran` = hanya transaksi yang tanggal pengajuannya di dalam bulan.
- Halaman arsip dokumen (`laporan/stok-opname`, `buku-penyaluran`, `bast-internal`,
  `surat-permintaan-barang`, `surat-perintah-penyaluran`, `berita-acara-*`)
  menerima `tahun` + `bulan` opsional; keduanya kosong berarti **seluruh
  periode**. Respons menyertakan `periode`, `semuaPeriode`, `sekolahId`, dan
  `sekolahOptions` (kosong untuk user sekolah). Filter `sekolah_id` hanya
  berlaku untuk admin KCD; user sekolah selalu terkunci ke sekolahnya.
- `GET laporan/kartu-persediaan`: `barang_id` (`uuid` + `exists` ke tabel barang
  sesuai sumber dana, opsional), `sumber_dana` (opsional; default `BOS`),
  `tahun`, `bulan` (opsional; default bulan berjalan). Mengembalikan `kartu`
  berisi `barang` (`saldo_awal`, `total_masuk`, `total_keluar`, `saldo_akhir`
  **periode**) + `mutasi[]` bulan itu dengan saldo berjalan. Tanpa `tahun`/
  `bulan` eksplisit, UI selalu mengirim periode berjalan sehingga angka layar =
  angka export.
- `GET laporan/buku-pengeluaran`: `sumber_dana`, `tahun`, `bulan` (opsional,
  default bulan berjalan) — view pengajuan approved pada periode itu.

### J. Migrasi Data Legacy BHP (seeder)

- **`php artisan db:seed --class=DistribusiBhpImportSeeder`**
  (`database/seeders/DistribusiBhpImportSeeder.php`)
  - Membaca DB SQLite sumber (Next/Prisma). Default:
    `../sistem-manajemen-aset/prisma/dev.db.backup.db`; dapat diarahkan via
    `setSourcePath()`.
  - Cakupan: kode rekening, penyedia (`bhp_penyedia`, satu tabel lintas dana
    tetapi per sekolah), barang, harga barang, penerimaan + detail. Semua baris
    master diikat ke `sekolah_id` sekolah tujuan impor. Baris sumber dana
    `BOS`/`BOPD` dituliskan ke tabel fisik per dana (`bhp_bos_*`/`bhp_bopd_*`)
    via konteks `SumberDana::dengan()`.
  - Melewati baris `deleted_at` (bila kolom ada) dan detail
    `cart_status != 'saved'`.
  - Idempotent (upsert berbasis `source_id` untuk penerimaan, natural key untuk
    master). Terdaftar di `DatabaseSeeder`, jadi ikut `migrate --seed`; bila
    sumber tidak ada, seeder hanya memberi peringatan dan dilewati.
  - Terverifikasi `BhpImportSeederTest`.

---

## 3. Pencatatan BM — Inventaris Aset (`app/Http/Controllers/PencatatanBm/*`, prefix `/pencatatan-bm`)

Tabel rute **per halaman** (termasuk pemetaan controller → halaman Inertia →
template cetak, dan asal-usul file acuan) ada di
`docs/pencatatan-bm-peta.md` §2. Bagian ini fokus pada kontrak payload.

Unit inventaris terbentuk dari dua jalur: **sinkronisasi** `pelaporan_bm_realisasi`
yang periodenya (`sekolah_id`, `bulan_realisasi`, `tahun`) berstatus `disetujui`
di `pelaporan_bm_kunci_laporan`, atau **pendaftaran manual/impor** oleh pemegang
`kelola-inventaris-bm` (`inventaris_unit.realisasi_id` NULL). Keduanya memakai
layanan penomoran register yang sama.

`sekolah_id` selalu dari `resolveSekolahId()` (operator dipaksa ke sekolahnya;
admin tanpa sekolah melihat lintas sekolah). Data sekolah lain dijawab **404**,
bukan 403, agar UUID sekolah lain tidak membocorkan keberadaan data.

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/master-data/kode-sekolah` | `KodeSekolahController::index` | `kelola-master-data-sekolah` (daftar lintas sekolah, hanya-baca) |
| GET | `/pencatatan-bm` | `DashboardController::index` | `lihat-pencatatan-bm` |
| GET | `/pencatatan-bm/statistik` | `DashboardController::statistik` | `lihat-pencatatan-bm` (JSON ringkasan kartu) |
| GET | `/pencatatan-bm/kondisi/{kode}` | `DashboardController::rincian` | `lihat-pencatatan-bm` |
| GET | `/pencatatan-bm/data-barang` | `DataBarangController::index` | `lihat-pencatatan-bm` (konsol `data_barang.php`, tanpa entri sidebar) |
| PUT | `/pencatatan-bm/data-barang/{unit}` | `DataBarangController::update` | `kelola-inventaris-bm` (hanya `keadaan_perolehan`/`harga_satuan`/`keterangan`) |
| GET | `/pencatatan-bm/inventaris` | `InventarisController::index` | `lihat-pencatatan-bm` |
| GET | `/pencatatan-bm/inventaris/register-berikutnya` | `InventarisController::nextRegister` | `kelola-inventaris-bm` (parameter `kode_barang`, `tahun`, `volume`, `tanggal_perolehan`, `bulan_perolehan`; mensimulasikan penyisipan kronologis lalu mengembalikan `register` tunggal atau rentang `003`/`004-006` tanpa menaikkan sequence) |
| GET | `/pencatatan-bm/inventaris/cari-kode-barang` | `InventarisController::cariKodeBarang` | `kelola-inventaris-bm` + `throttle:120,1` (JSON autocomplete kode leaf `master_data_kode_barang`) |
| POST | `/pencatatan-bm/inventaris` | `PendaftaranInventarisController::store` | `kelola-inventaris-bm` |
| PUT | `/pencatatan-bm/inventaris/{unit}` | `InventarisController::update` | `kelola-inventaris-bm` |
| DELETE | `/pencatatan-bm/inventaris/{unit}` | `InventarisController::destroy` | `kelola-inventaris-bm` |
| POST | `/pencatatan-bm/inventaris-import` | `PendaftaranInventarisController::import` | `kelola-inventaris-bm` (parse 9 kolom, simpan ke session, arahkan ke verifikasi) |
| POST | `/pencatatan-bm/inventaris-import-langsung` | `PendaftaranInventarisController::importLangsung` | `kelola-inventaris-bm` (jalur `proses_import_langsung.php`: langsung menulis unit tanpa halaman verifikasi) |
| GET | `/pencatatan-bm/inventaris-import/verifikasi` | `PendaftaranInventarisController::halamanVerifikasi` | `kelola-inventaris-bm` |
| GET | `/pencatatan-bm/inventaris-import/batalkan` | `PendaftaranInventarisController::batalkanVerifikasi` | `kelola-inventaris-bm` (kosongkan sesi verifikasi) |
| POST | `/pencatatan-bm/inventaris-import/simpan` | `PendaftaranInventarisController::simpanVerifikasi` | `kelola-inventaris-bm` |
| GET | `/pencatatan-bm/inventaris-template` | `PendaftaranInventarisController::template` | `kelola-inventaris-bm` (template 9 kolom) |
| GET | `/pencatatan-bm/inventaris-template-langsung` | `PendaftaranInventarisController::templateLangsung` | `kelola-inventaris-bm` (template 11 kolom jalur langsung) |
| GET | `/pencatatan-bm/inventaris/{unit}` | `InventarisController::show` | `lihat-pencatatan-bm` |
| GET | `/pencatatan-bm/inventaris/{unit}/kartu` | `InventarisController::kartu` | `lihat-pencatatan-bm` |
| GET | `/kartu-barang/{unit}` | `InventarisController::kartuPublik` | Publik (`throttle:60,1`, tanpa login — tujuan scan QR label) |
| PUT | `/pencatatan-bm/inventaris/{unit}/kondisi` | `InventarisController::updateKondisi` | `kelola-inventaris-bm` (satu unit, atau `items[]` untuk seluruh unit dalam satu baris rentang) |
| POST | `/pencatatan-bm/inventaris/{unit}/foto` | `UnitInventarisController::storeFoto` | `kelola-inventaris-bm` |
| GET | `/pencatatan-bm/foto/{foto}` | `UnitInventarisController::foto` | `lihat-pencatatan-bm` |
| GET | `/pencatatan-bm/penyaluran` | `PenyaluranController::index` | `lihat-pencatatan-bm` |
| POST | `/pencatatan-bm/penyaluran` | `PenyaluranController::storeMassal` | `mutasi-inventaris-bm` |
| POST | `/pencatatan-bm/penyaluran/reset-massal` | `PenyaluranController::resetMassal` | `mutasi-inventaris-bm` |
| POST | `/pencatatan-bm/penyaluran/penerima-massal` | `PenyaluranController::ubahPenerimaMassal` | `mutasi-inventaris-bm` |
| GET | `/pencatatan-bm/penyaluran/riwayat` | `PenyaluranController::riwayat` | `cetak-inventaris-bm` |
| GET | `/pencatatan-bm/rekap-penyaluran` | `RekapPenyaluranController::unduh` | `cetak-inventaris-bm` |
| GET | `/pencatatan-bm/mutasi` | `MutasiController::index` | `lihat-pencatatan-bm` |
| POST | `/pencatatan-bm/mutasi/{unit}` | `MutasiController::store` | `mutasi-inventaris-bm` |
| GET | `/pencatatan-bm/pengembalian` | `PengembalianController::index` | `lihat-pencatatan-bm` |
| POST | `/pencatatan-bm/pengembalian` | `PengembalianController::store` | `proses-pengembalian-bm` |
| GET | `/pencatatan-bm/pengguna` | `DataPenggunaController::index` | `lihat-pencatatan-bm` |
| GET | `/pencatatan-bm/berita-acara` | `BeritaAcaraController::index` | `cetak-inventaris-bm` — hanya-baca, tanpa prop `kodeBast` |
| GET | `/pencatatan-bm/berita-acara/export` | `BeritaAcaraController::export` | `cetak-inventaris-bm` + `throttle:30,1` |
| PUT | `/pencatatan-bm/berita-acara/{dokumen}` | `BeritaAcaraController::update` | `cetak-inventaris-bm` — koreksi audit, **tidak** dipanggil UI |
| DELETE | `/pencatatan-bm/berita-acara/{dokumen}` | `BeritaAcaraController::destroy` | `cetak-inventaris-bm` — pembatalan audit, **tidak** dipanggil UI |
| GET | `/pencatatan-bm/penomoran/{jenis}` | `PenomoranController::pratinjau` | `cetak-inventaris-bm` |
| GET | `/pencatatan-bm/buku-inventaris` | `DokumenInventarisController::halamanBukuInventaris` | `cetak-inventaris-bm` |
| GET | `/pencatatan-bm/dokumen` | `DokumenInventarisController::index` | `cetak-inventaris-bm` |
| GET | `/pencatatan-bm/dokumen/kir?ruang={id}` | `DokumenInventarisController::kir` | `cetak-inventaris-bm` (`stream()` inline, nama berkas `KIR_{ruang}.pdf`) |
| GET | `/pencatatan-bm/dokumen/buku-inventaris?tahun=&tanggal=` | `DokumenInventarisController::bukuInventaris` | `cetak-inventaris-bm` (`stream()` inline; `tahun` kosong/`0` = semua tahun, `tanggal` = cutoff cetak) |
| GET | `/pencatatan-bm/dokumen/sensus?search=` | `DokumenInventarisController::sensus` | `cetak-inventaris-bm` (`stream()` inline) |
| POST | `/pencatatan-bm/dokumen/bast-baris` | `DokumenInventarisController::bastBaris` | `cetak-inventaris-bm` |
| POST | `/pencatatan-bm/dokumen/fakta-integritas/{pegawai}` | `DokumenInventarisController::faktaIntegritas` | `cetak-inventaris-bm` |
| POST | `/pencatatan-bm/dokumen/surat-pengembalian-pegawai/{pegawai}` | `DokumenInventarisController::suratPengembalianPegawai` | `cetak-inventaris-bm` (`stream()` inline; acuan `Output(..., 'I')`) |
| GET | `/pencatatan-bm/dokumen/{dokumen}/pdf` | `DokumenInventarisController::pdf` | `cetak-inventaris-bm` (`download()` attachment — dokumen tersimpan berisi snapshot resmi) |
| POST | `/pencatatan-bm/label-cetak` | `UnitInventarisController::cetakMassal` | `cetak-inventaris-bm` (HTML print) |
| GET | `/pencatatan-bm/label/{unit}/qr` | `UnitInventarisController::qr` | `cetak-inventaris-bm` |
| GET | `/pencatatan-bm/label/{unit}/pdf` | `UnitInventarisController::label` | `cetak-inventaris-bm` (HTML print) |
| GET | `/pencatatan-bm/sinkronisasi` | `SyncController::index` | `sinkronisasi-inventaris-bm` |
| POST | `/pencatatan-bm/sinkronisasi` | `SyncController::store` | `sinkronisasi-inventaris-bm` |

Catatan urutan route: `/inventaris/register-berikutnya` **harus** dideklarasikan
sebelum `/inventaris/{unit}`, dan `/dokumen/{dokumen}/pdf` tetap paling akhir di
blok dokumen.

Master ruang & pegawai sekolah berada di grup `/master-data` (bukan
`/pencatatan-bm`) karena dipakai juga oleh modul lain:

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET/POST | `/master-data/ruang` | `RuangController::index`/`store` | `kelola-ruang-bm` |
| PUT/DELETE | `/master-data/ruang/{ruang}` | `RuangController::update`/`destroy` | `kelola-ruang-bm` |
| GET/POST | `/master-data/pegawai` | `PegawaiController::index`/`store` | `kelola-pegawai-bm` |
| PUT/DELETE | `/master-data/pegawai/{pegawai}` | `PegawaiController::update`/`destroy` | `kelola-pegawai-bm` |

Payload penting:

- `POST penyaluran` (massal): `baris[]` — tiap baris berisi `unit_ids[]`,
  `ruang_id` (wajib), `pegawai_id` (wajib), `keterangan`, dan `tanggal`. Satu
  baris = satu unit. Satu unit ditolak → seluruh request rollback.
- `GET penyaluran/riwayat?unit_ids[]=&jenis=bast|fakta_integritas`: daftar
  dokumen (`id`, `nomor`, `tanggal`, `dibuat`, `nama_penerima`) untuk panel
  `History` modal baris. `nama_penerima` berasal dari snapshot dokumen, jadi
  tetap benar walau penerima unit sudah berubah.
- `POST penyaluran/penerima-massal`: `unit_ids[]` + `pegawai_id` (wajib) +
  `ruang_id` opsional; `POST penyaluran/reset-massal`: `unit_ids[]`.
- `POST dokumen/bast-baris`: `unit_ids[]` + `nomor`/`tanggal` opsional; semua
  unit wajib satu sekolah dan sudah disalurkan.
- `POST dokumen/surat-pengembalian-pegawai/{pegawai}`: `nomor` (wajib) dan
  `tanggal` (wajib); respons berupa berkas PDF sekaligus menyimpan dokumen.
- `PUT inventaris/{unit}`: atribut barang (`kode_barang`, `nama_barang`,
  `merk_tipe`, `bahan`, `satuan`, `harga_satuan`, `asal_perolehan`,
  `no_sertifikat`, `tanggal_perolehan`, `keterangan`, `kondisi`, `foto`,
  `volume`). `nomor_register` tidak berubah: `volume` yang naik menambah unit
  dengan nomor register berikutnya, `volume` yang turun menandai unit bernomor
  terbesar `dihapus_manual`. Perubahan kode/tahun yang membuat register bentrok
  ditolak dengan error pada `kode_barang`.
- `PUT inventaris/{unit}/kondisi`: `items[]` (`.id`, `.kondisi`, `.keterangan`,
  `.ruang_id`, `.pegawai_id`) untuk modal `EDIT KONDISI BARANG PER UNIT` satu
  baris rentang, atau `kondisi` tunggal ∈ {`B`, `RR`, `RB`, `H`} (wajib) dengan
  `keterangan`, `ruang_id`, `pegawai_id` opsional. Ruang/pegawai **wajib**
  milik sekolah unit (validasi `exists ... where sekolah_id`).
- `POST mutasi/{unit}`: `tanggal` (wajib), `ruang_id`, `pegawai_id`,
  `kondisi`, `keterangan`. Minimal satu dari ruang/pegawai/kondisi harus
  berubah. Unit `dihapus_koreksi` ditolak.
- `POST pengembalian`: `unit_ids[]` (wajib), `kondisi` (wajib), `unit_reg`
  (opsional, satu nomor unit seperti `009` atau `9`), `keterangan`. `tanggal`
  opsional — tanpa itu server memakai tanggal hari ini seperti acuan. Ditolak
  bila unit tidak sedang ditempatkan atau belum punya BAST aktif.
- `POST inventaris/{unit}/foto`: multipart `foto` — `image`,
  `mimes:jpg,jpeg,png,webp`, maks 5120 KB. Nama file dibuat server-side;
  path, MIME, ukuran, dan SHA-256 dicatat di `inventaris_foto`.
- `DELETE berita-acara/{dokumen}`: `alasan` (wajib, maks 500). Nomor
  dikosongkan, alasan dan serial aslinya disimpan di `payload.pembatalan`;
  dokumen tidak dihapus dan serial itu tidak dipakai ulang.
- `POST sinkronisasi`: `sekolah_id` (uuid), `bulan` (1–12), `tahun`. Aman
  diulang; hanya periode `disetujui` yang menghasilkan unit. Kegagalan
  dicatat di `inventaris_sync_logs`, status persetujuan tidak dibatalkan.

QR unit berisi **signed URL** ke detail unit (`temporarySignedRoute`, 1 tahun),
tanpa `sekolah_id` di payload. Scan tetap melewati otorisasi tenant.

Command re-sync (admin/ops):

```bash
php artisan pencatatan-bm:resync --bulan=3 --tahun=2026            # semua sekolah
php artisan pencatatan-bm:resync --bulan=3 --tahun=2026 --sekolah=<uuid>
php artisan pencatatan-bm:resync --bulan=3 --tahun=2026 --dry-run  # rencana saja
```
