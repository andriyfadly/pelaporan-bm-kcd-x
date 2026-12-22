<?php

namespace Tests\Feature;

use App\Exports\InventarisTemplateExport;
use App\Exports\RekapanBastExport;
use App\Models\PencatatanBm\InventarisUnit;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Kontrak paritas halaman Pencatatan BM terhadap aplikasi acuan PHP native
 * (`pencatatan-bm-kcd-x`). Daftar literal di data provider disalin apa adanya
 * dari source acuan, sehingga kolom/label/aksi yang hilang, berlebih, atau
 * berpindah urutan langsung gagal di sini.
 *
 * Selisih yang disengaja (semua tercatat di `docs/parity-pencatatan-bm.md` §2)
 * hanya yang wajib untuk keamanan/teknis: scope `sekolah_id` + RBAC, pemilih
 * sekolah (`isAdminPicker`), grup sidebar "Operasional" (Mutasi/Sinkronisasi),
 * hapus unit sebagai penanda `dihapus_manual` + nomor disusun ulang, PDF
 * dokumen tersimpan tetap attachment karena dipicu POST Inertia, label aset
 * berupa PDF, dan tombol `Ekspor Excel` inventaris yang dihapus.
 */
class PencatatanBmParityTest extends TestCase
{
    private const BASIS = 'resources/js/Pages/PencatatanBm/';

    /**
     * Kolom tabel, urut persis seperti `<thead>` acuan. `<th>` tanpa teks
     * (kolom centang) tidak masuk daftar karena memang tidak punya label.
     *
     * @return array<string, array{0: string, 1: array<int, string>}>
     */
    public static function halamanTabel(): array
    {
        return [
            // index.php:449-455 — modal rincian kondisi barang.
            'dashboard' => ['Dashboard.tsx', [
                'No', 'Nama Barang', 'Merek/Tipe', 'No Reg',
                'Ruang/Lokasi (Terakhir)', 'Penerima (Terakhir)',
            ]],
            // import_barang.php:547-556.
            'inventaris' => ['Inventaris/Index.tsx', [
                'No', 'No. Reg', 'Foto Barang', 'Nama Barang / Merk', 'Tgl Perolehan',
                'Sumber Perolehan', 'Vol', 'Harga Satuan', 'Kondisi', 'Aksi',
            ]],
            // buku_salur.php:849-874 — header dua tingkat, kolom centang tanpa teks.
            'buku penyaluran' => ['Penyaluran/Index.tsx', [
                'NO', 'NAMA BARANG', 'MERK/TIPE', 'KODE BARANG', 'PENGADAAN', 'PENYALURAN',
                'NO.REG', 'KET', 'AKSI',
                'TGL', 'BLN', 'THN', 'VOL', 'SAT', 'HARGA SATUAN', 'RUANG', 'NAMA PENERIMA', 'VOL',
            ]],
            // pengembalian.php:105-115 — tabel unit yang sedang disalurkan.
            'pengembalian' => ['Pengembalian/Index.tsx', [
                'No', 'Kode / No. Reg', 'Nama Barang', 'Merk & Tipe', 'Thn Pengadaan',
                'Penerima & Lokasi', 'Vol Salur', 'Harga Satuan', 'Aksi',
            ]],
            // rekapan_ba.php:89-99 — kolom terakhir berisi status, bukan aksi:
            // nomor terbit otomatis sehingga tidak ada `Input No`/`Edit No`.
            'rekapan ba' => ['BeritaAcara/Index.tsx', [
                'No', 'No Urut', 'Nomor Surat Lengkap', 'Nama Barang', 'No. Reg',
                'Kondisi Barang', 'Penerima', 'Tanggal BA', 'Status',
            ]],
            // data_pengguna.php:157-164 — tabel aset per pegawai.
            'data pengguna' => ['Pengguna/Index.tsx', [
                'No', 'No. Registrasi', 'Identitas Barang / Aset', 'Lokasi / Ruangan',
                'Volume Salur', 'Waktu Pengadaan', 'Waktu Penyaluran', 'Keterangan',
            ]],
            // data_pegawai.php:432-438.
            'master pegawai' => ['../MasterData/Pegawai/Index.tsx', [
                'NO', 'DAFTAR PEGAWAI', 'NIP', 'GOL./PANGKAT', 'JABATAN', 'AKSI',
            ]],
            // data_ruang.php:378-382.
            'master ruang' => ['../MasterData/Ruang/Index.tsx', ['NO', 'DAFTAR RUANG', 'AKSI']],
            // kode_sekolah.php:164-171.
            'kode sekolah' => ['../MasterData/KodeSekolah/Index.tsx', [
                'NO', 'NAMA SEKOLAH', 'KOTA / KAB', 'KODE SUB PENGGUNA', 'KODE WILAYAH',
            ]],
        ];
    }

    /**
     * Label yang dibaca pengguna: teks `FieldLabel`, `<label>`, kartu identitas,
     * dan teks tombol. Semua harus muncul, urutan tidak dipatok di sini karena
     * tata letak modal berbeda dari tabel.
     *
     * @return array<string, array{0: string, 1: array<int, string>}>
     */
    public static function halamanLabel(): array
    {
        return [
            // index.php:372-409 — label kartu statistik dashboard.
            'dashboard' => ['Dashboard.tsx', [
                'Total Barang (Unit)', 'Kondisi Baik', 'Rusak Ringan', 'Rusak Berat', 'Barang Hilang',
            ]],
            // import_barang.php:648-712 (modal manual) dan :734-770 (modal edit).
            // `Jenis Aset` adalah tambahan aplikasi ini (acuan tidak punya field
            // itu); dicatat sebagai selisih disengaja di `parity-pencatatan-bm.md` §2.
            'inventaris' => ['Inventaris/Index.tsx', [
                'Preview Foto', 'Upload Foto Barang', 'No. Register (Otomatis)', 'No. Identitas',
                'Kode Barang / Cari Nama Barang', 'Nama Jenis Barang (Otomatis dari Kode Barang)',
                'Jenis Aset (Otomatis dari Kode Barang)',
                'Merek / Type', 'Bahan / Material', 'Volume', 'Satuan', 'Keadaan Barang',
                'Harga Satuan (Rp)', 'Keterangan', 'Asal Usul Perolehan', 'Tanggal Perolehan',
                'No. Register Saat Ini', 'Nama Jenis Barang (otomatis dari kode barang)',
                'Jenis Aset (otomatis dari kode barang)',
            ]],
            // buku_salur.php:2199-2284, :2327-2342 — label modal dan kolom isian.
            'buku penyaluran' => ['Penyaluran/Index.tsx', [
                'History BAST', 'History FAKTA', 'Nomor Surat', 'Tanggal',
                'Nama Penerima', 'Ruangan', 'Lokasi', 'Dibuat:',
            ]],
            // pengembalian.php:238-262 — label modal generate BA, ditambah nomor otomatis.
            'pengembalian' => ['Pengembalian/Index.tsx', [
                'Nomor Berita Acara (Otomatis)',
                'Metode Pengembalian:', 'Ketik No. Unit Yang Rusak/Kembali:',
                'Kondisi Barang Saat Dikembalikan:', 'Keterangan Tambahan:',
            ]],
            // data_pengguna.php:136-146 — modal dokumen per grup pegawai.
            'data pengguna' => ['Pengguna/Index.tsx', ['Nomor Surat', 'Tanggal Surat']],
            // cetak_label.php:383-401 — filter dan sakel "pilih semua".
            'label' => ['Label/Index.tsx', ['Cari Nama Barang / Merk', 'Filter Tahun', 'Pilih Semua yang Tampil']],
            // preview_import.php:150-308 — halaman verifikasi impor per item.
            'verifikasi impor' => ['Inventaris/Verifikasi.tsx', [
                'No. Register (Otomatis)', 'Nama / Jenis Barang', 'Tahun Perolehan', 'Merek / Type',
                'Harga Satuan', 'Volume', 'Bahan / Material (WAJIB ISI)', 'Asal Perolehan (WAJIB ISI)',
                'Kondisi Barang (WAJIB ISI)', 'No Identitas (Mesin/Sertifikat/Chasis)',
                'Keterangan Tambahan',
            ]],
            // cetak_buku_inventaris.php:214-251 — form cetak laporan.
            'buku inventaris' => ['BukuInventaris/Index.tsx', ['Tanggal Laporan', 'Tahun Perolehan', 'Penanda Tangan']],
            // kartu_inventaris_ruangan.php:258-300 — form dan penanda tangan KIR.
            'kir' => ['Dokumen/Index.tsx', [
                'Lokasi Ruangan', 'Tanggal Cetak', 'Penanda Tangan',
                'Kepala Sekolah', 'Wakasek Sarpras', 'Pengurus Barang', 'PJ Ruangan (Opsional)',
            ]],
            // data_kop.php:231-249 — kartu identitas hanya-baca.
            'struktur manajemen' => ['../MasterData/ProfilSekolah/Edit.tsx', [
                'Nama Unit Kerja', 'Kota / Kab', 'Sub Pengguna', 'Kode Wilayah',
                'Alamat & No. Telepon', 'Email Sekolah', 'Kab / Kota', 'Kode Pos',
                'Logo Sekolah / Labelling', 'Kepala Sekolah', 'Wakasek Sarpras', 'Pengurus Barang',
            ]],
            // data_pegawai.php:381-399 — form tambah pegawai acuan.
            'master pegawai' => ['../MasterData/Pegawai/Index.tsx', [
                'Nama Lengkap', 'NIP', 'Pangkat / Golongan', 'Jabatan',
            ]],
            // data_ruang.php:332.
            'master ruang' => ['../MasterData/Ruang/Index.tsx', ['Nama Ruangan']],
        ];
    }

    /**
     * Teks tombol/aksi yang harus bisa diklik pengguna.
     *
     * @return array<string, array{0: string, 1: array<int, string>}>
     */
    public static function halamanAksi(): array
    {
        return [
            // index.php:465 — tombol tutup modal rincian.
            'dashboard' => ['Dashboard.tsx', ['Tutup']],
            // import_barang.php:715, :777 — footer kedua modal.
            'inventaris' => ['Inventaris/Index.tsx', ['Tutup', 'Simpan Barang', 'Simpan Perubahan', 'Simpan Kondisi', 'Preview & Import']],
            // buku_salur.php:1088-1112 — menu aksi per baris dan tombol bawah.
            'buku penyaluran' => ['Penyaluran/Index.tsx', [
                'AKSI', 'BAST', 'FAKTA', 'Edit', 'Restart', 'SIMPAN DATA', 'REKAP PENYALURAN PDF',
                // Tombol `Dashboard` di kop halaman (`buku_salur.php:790-793`).
                'Dashboard',
            ]],
            // pengembalian.php:225-270 — footer modal generate BA.
            'pengembalian' => ['Pengembalian/Index.tsx', ['Batal', 'Cetak & Proses', 'Kembalikan']],
            // rekapan_ba.php:78 (ekspor), :176-190 (aksi baris), :247-252 (modal).
            'rekapan ba' => ['BeritaAcara/Index.tsx', [
                'Export ke Excel (.xlsx)', 'Selesai',
            ]],
            // data_pengguna.php:74,146.
            'data pengguna' => ['Pengguna/Index.tsx', ['Cetak PDF Sensus', 'Cetak Dokumen', 'Batal']],
            // preview_import.php:153, :282, :308, :286.
            'verifikasi impor' => ['Inventaris/Verifikasi.tsx', [
                'Batalkan', 'Item Berikutnya', 'Simpan Ke Inventaris', 'Item Terakhir Telah Dicapai',
            ]],
            // cetak_label.php:421.
            'label' => ['Label/Index.tsx', ['Cetak Label Terpilih']],
            // cetak_buku_inventaris.php:249 dan kartu_inventaris_ruangan.php:342.
            'buku inventaris' => ['BukuInventaris/Index.tsx', ['GENERATE LAPORAN PDF']],
            'kir' => ['Dokumen/Index.tsx', ['GENERATE PDF']],
            // data_kop.php:320.
            'struktur manajemen' => ['../MasterData/ProfilSekolah/Edit.tsx', ['Simpan Perubahan']],
        ];
    }

    /**
     * @param  array<int, string>  $kolom
     */
    #[DataProvider('halamanTabel')]
    public function test_kolom_tabel_sama_dengan_acuan(string $berkas, array $kolom): void
    {
        $thead = $this->blokThead($this->baca($berkas));

        $this->assertNotSame('', $thead, "{$berkas} tidak punya blok <thead>.");
        $this->assertSame($kolom, $this->teksTh($thead), "{$berkas}: kolom tabel berbeda dari acuan.");
    }

    /**
     * @param  array<int, string>  $label
     */
    #[DataProvider('halamanLabel')]
    public function test_label_sama_dengan_acuan(string $berkas, array $label): void
    {
        $ada = $this->teksLabel($this->baca($berkas));

        foreach ($label as $teks) {
            $this->assertContains($teks, $ada, "{$berkas}: label `{$teks}` tidak ada.");
        }
    }

    /**
     * @param  array<int, string>  $aksi
     */
    #[DataProvider('halamanAksi')]
    public function test_aksi_sama_dengan_acuan(string $berkas, array $aksi): void
    {
        $isi = $this->rapatTag($this->baca($berkas));

        foreach ($aksi as $teks) {
            // Teks tombol bisa berupa teks JSX (`>Kembalikan`) atau string
            // literal di dalam ekspresi (`'Cetak & Proses'`).
            $this->assertTrue(
                str_contains($isi, '>'.$teks) || str_contains($isi, "'{$teks}'"),
                "{$berkas}: aksi `{$teks}` tidak ada.",
            );
        }
    }

    /**
     * index.php:372-409 — lima kartu, label dan urutannya persis acuan.
     */
    public function test_kartu_dashboard_sama_dengan_acuan(): void
    {
        $pola = "/\{[^{}]*kode:\s*'[^']*',\s*label:\s*'([^']+)'[^{}]*\}/";
        $isi = $this->baca('Dashboard.tsx');

        $this->assertMatchesRegularExpression($pola, $isi, 'Dashboard.tsx tidak mendeklarasikan kartu sebagai daftar {kode, label}.');

        preg_match_all($pola, $isi, $cocok);

        $this->assertSame([
            'Total Barang (Unit)',
            'Kondisi Baik',
            'Rusak Ringan',
            'Rusak Berat',
            'Barang Hilang',
        ], $cocok[1], 'Label/urutan kartu dashboard berbeda dari acuan.');
    }

    /**
     * Acuan menata kartu dashboard 4 + 1 (`col-xl-3`), bukan satu baris lima kartu.
     */
    public function test_kartu_dashboard_dua_baris(): void
    {
        $isi = $this->baca('Dashboard.tsx');

        $this->assertStringContainsString('lg:grid-cols-4', $isi, 'Dashboard.tsx belum memakai grid 4 kolom seperti acuan.');
        $this->assertStringNotContainsString('lg:grid-cols-5', $isi, 'Dashboard.tsx masih menaruh lima kartu dalam satu baris.');
    }

    /**
     * Kartu Barang publik: baris identitas mengikuti `salur.php:139-160`
     * (`Nama Barang`, `Type / Merk`, `Rekening Aset`, `Bulan Perolehan`,
     * `Tahun Perolehan`, `Umur Ekonomis`). `Kondisi` dan `Lokasi / Ruang`
     * sengaja tidak ada di acuan (tercatat §2), dan NIP tidak boleh tampil.
     */
    public function test_kartu_publik_memakai_identitas_acuan(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/pencatatan-bm/kartu-publik.blade.php'));

        foreach ([
            'Nama Barang',
            'Type / Merk',
            'Rekening Aset',
            'Bulan Perolehan',
            'Tahun Perolehan',
            'Umur Ekonomis',
            '<span class="lbl">Register</span>',
        ] as $teks) {
            $this->assertStringContainsString($teks, $blade, "Kartu publik harus memuat `{$teks}`.");
        }

        // Acuan tidak mencetak kondisi/lokasi di halaman publik, dan halaman ini
        // terbuka tanpa login sehingga identitas pegawai tidak boleh muncul.
        $this->assertStringNotContainsString('<th>Kondisi</th>', $blade);
        $this->assertStringNotContainsString('Lokasi / Ruang', $blade);
        $this->assertStringNotContainsString('nip', mb_strtolower($blade), 'Kartu publik tidak boleh memuat NIP.');
    }

    /**
     * Varian sidebar mobile (`nav-pencatatan-user`) wajib memakai label dan
     * urutan yang sama dengan desktop/acuan: `Data Import Barang` (bukan
     * `Data Barang Inventaris`), dan `Labeling` sebelum `Kartu Inventaris
     * Ruangan` (`index.php:314,326-327`).
     */
    public function test_sidebar_mobile_memakai_label_dan_urutan_acuan(): void
    {
        $isi = (string) file_get_contents(base_path('resources/js/Layouts/AppLayout.tsx'));

        $awalUser = strpos($isi, 'id="nav-pencatatan-user"');
        $this->assertNotFalse($awalUser);
        $blokUser = substr($isi, (int) $awalUser, 16000);
        $blokUser = (string) preg_replace(['/>\s+/', '/\s+</'], ['>', '<'], $blokUser);

        $this->assertStringNotContainsString('Data Barang Inventaris', $blokUser);
        $this->assertStringContainsString('Data Import Barang', $blokUser);

        $labeling = strpos($blokUser, '>Labeling<');
        $kir = strpos($blokUser, '>Kartu Inventaris Ruangan<');
        $this->assertNotFalse($labeling);
        $this->assertNotFalse($kir);
        $this->assertLessThan($kir, $labeling, 'Sidebar mobile harus menaruh `Labeling` sebelum `Kartu Inventaris Ruangan`.');

        // Desktop tetap sama.
        $this->assertStringContainsString('Data Import Barang', $isi);
    }

    /**
     * Urutan tombol bawah Buku Penyaluran: acuan menaruh `REKAP PENYALURAN PDF`
     * lebih dulu, lalu `SIMPAN DATA` (`buku_salur.php:1133-1140`, wadah flex-row).
     */
    public function test_urutan_tombol_buku_penyaluran_mengikuti_acuan(): void
    {
        $isi = (string) file_get_contents(base_path('resources/js/Pages/PencatatanBm/Penyaluran/Index.tsx'));

        // Kemunculan pertama `SIMPAN DATA` adalah teks peringatan
        // (`:329`), jadi patokannya wajib elemen tombolnya.
        $rekap = strpos($isi, 'REKAP PENYALURAN PDF');
        $simpan = strpos($isi, '<Save className="h-4 w-4" /> SIMPAN DATA');
        $this->assertNotFalse($rekap);
        $this->assertNotFalse($simpan);
        $this->assertLessThan($simpan, $rekap, '`REKAP PENYALURAN PDF` harus mendahului `SIMPAN DATA`.');
    }

    /**
     * Sidebar Pencatatan BM: label dan urutan menu mengikuti `index.php:299-340`.
     */
    public function test_sidebar_pencatatan_mengikuti_urutan_acuan(): void
    {
        $isi = (string) file_get_contents(base_path('resources/js/Layouts/AppLayout.tsx'));

        $awal = strpos($isi, 'id="nav-pencatatan"');
        $this->assertNotFalse($awal, 'Sidebar tidak punya blok nav-pencatatan.');

        // Ambil sampai label terakhir, lalu rapatkan spasi supaya teks yang
        // ditulis di baris sendiri tetap terbaca sebagai `>Label<`.
        $blok = substr($isi, (int) $awal, 16000);
        $blok = (string) preg_replace(['/>\s+/', '/\s+</'], ['>', '<'], $blok);

        $urutan = [
            'Dashboard',
            'Struktur Manajemen',
            'Data Pegawai',
            'Data Ruang',
            'Data Import Barang',
            'Kode Sekolah',
            'Buku Inventaris',
            'Buku Penyaluran',
            'Labeling',
            'Kartu Inventaris Ruangan',
            'Data Pengguna Barang',
            'Rekapan BA',
            'Pengembalian Barang',
            'Mutasi',
            'Sinkronisasi',
        ];

        $posisi = -1;

        foreach ($urutan as $label) {
            $ketemu = strpos($blok, '>'.$label.'<', $posisi + 1);

            $this->assertNotFalse($ketemu, "Sidebar tidak memuat menu `{$label}` setelah menu sebelumnya.");
            $posisi = (int) $ketemu;
        }

        // Grup tambahan dipisah supaya jelas bukan bagian paritas acuan.
        $this->assertStringContainsString('Operasional', $blok);
        $this->assertStringContainsString('Reports &amp; Tools', $blok);
    }

    /**
     * Template impor harus 9 kolom dengan urutan header `template_import_inventaris.xlsx`
     * acuan. Dibaca langsung dari arsip (row 1 -> sharedStrings) supaya urutan
     * kolom tidak bisa bergeser tanpa gagal.
     */
    public function test_template_impor_sama_dengan_xlsx_acuan(): void
    {
        $path = base_path('../pencatatan-bm-kcd-x/template_import_inventaris.xlsx');

        if (! is_file($path)) {
            $this->markTestSkipped('Acuan tidak tersedia di mesin ini.');
        }

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path) === true, 'Template acuan tidak bisa dibuka.');

        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $shared = (string) $zip->getFromName('xl/sharedStrings.xml');
        $zip->close();

        preg_match_all('/<si>.*?<t[^>]*>(.*?)<\/t>.*?<\/si>/s', $shared, $teks);
        preg_match('/<row r="1".*?<\/row>/s', $sheet, $baris);
        preg_match_all('/<c r="[A-Z]+1"[^>]*>.*?<v>(\d+)<\/v>.*?<\/c>/s', $baris[0] ?? '', $sel);

        $this->assertNotEmpty($sel[1], 'Baris header acuan tidak terbaca.');

        $acuan = array_map(static fn (string $i): string => trim($teks[1][(int) $i] ?? ''), $sel[1]);

        $this->assertSame(
            ['Kode Barang', 'Nama Barang', 'Merek / Type', 'Tanggal', 'Bulan Perolehan', 'Tahun Perolehan', 'Satuan', 'Volume', 'Harga Satuan'],
            $acuan,
            'Header template acuan berubah; samakan InventarisTemplateExport.',
        );

        $this->assertSame($acuan, (new InventarisTemplateExport(collect()))->headings());
    }

    /**
     * Acuan `rekapan_ba.php:418` — delapan kolom ekspor, urutan sama.
     */
    public function test_export_rekapan_ba_memakai_delapan_kolom_acuan(): void
    {
        $this->assertSame([
            'No', 'Nomor Urut', 'Nomor Surat Lengkap', 'Nama Barang', 'No. Reg',
            'Kondisi Barang', 'Nama Penerima', 'Tanggal BA',
        ], (new RekapanBastExport([]))->headings());

        $acuan = $this->bacaAcuan('rekapan_ba.php');
        $this->assertStringContainsString(
            '["No", "Nomor Urut", "Nomor Surat Lengkap", "Nama Barang", "No. Reg", "Kondisi Barang", "Nama Penerima", "Tanggal BA"]',
            $acuan,
            'Literal header acuan berubah; samakan ekspor aplikasi.',
        );
    }

    /**
     * Header tabel Buku Inventaris dibandingkan langsung ke literal acuan
     * `buku_inventaris_pdf.php:61-159`. Urutan diperiksa, bukan sekadar
     * keberadaan: kolom yang berpindah posisi mengubah arti laporan.
     */
    public function test_header_buku_inventaris_sama_dengan_acuan(): void
    {
        $acuan = $this->bacaAcuan('buku_inventaris_pdf.php');

        $this->assertNotSame('', $acuan, 'Source acuan buku inventaris tidak terbaca.');

        $blade = (string) file_get_contents(base_path('resources/views/pencatatan-bm/buku-inventaris.blade.php'));

        // Urutan sel header tingkat-1 dan tingkat-2 persis seperti acuan.
        $baris1 = ['NO', 'KODE BARANG', 'REG', 'SPESIFIKASI', 'BAHAN', 'ASAL PEROLEHAN', 'BLN', 'THN', 'UKURAN', 'SATUAN', 'KEADAAN', 'JUMLAH', 'KETERANGAN'];
        $baris2 = ['NAMA BARANG', 'MERK/TYPE', 'NO SERI', 'B', 'RR', 'RB', 'Vol', 'HARGA (Rp)'];

        $this->assertUrut($baris1, $blade, 'header baris pertama blade');
        $this->assertUrut($baris2, $blade, 'header baris kedua blade');

        // Kolom acuan bertetangga: setiap header muncul setelah header sebelumnya.
        foreach (array_merge($baris1, $baris2) as $teks) {
            $this->assertStringContainsString(
                "'{$teks}'",
                $acuan,
                "Acuan tidak memuat header `{$teks}`.",
            );
        }

        // Acuan menulis `Vol` apa adanya (bukan `VOL`) di sub-header, sesuai
        // literal `buku_inventaris_pdf.php:118`.
        $this->assertStringContainsString('>Vol<', $blade, 'Sub-header `Vol` harus sama kapitalisasinya dengan acuan.');
    }

    /**
     * Acuan menyisakan 75 mm sebelum blok tanda tangan pada baris terakhir
     * (`buku_inventaris_pdf.php:212-222`). DomPDF tidak punya reserve-height,
     * jadi tabel pendek memakai `page-break-before: avoid`; tabel panjang
     * melepasnya agar DomPDF tidak memindahkan seluruh tabel ke halaman baru.
     */
    public function test_tanda_tangan_buku_inventaris_tidak_terpisah_dari_baris_terakhir(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/pencatatan-bm/buku-inventaris.blade.php'));

        // DomPDF memaginasi tabel sendiri; memecah manual terbukti menurunkan
        // kapasitas (diukur pada PDF nyata, lihat §2 parity doc).
        $this->assertDoesNotMatchRegularExpression(
            '/chunk\(\d+\)/',
            $blade,
            'Blade tidak boleh memecah tabel Buku Inventaris secara manual.',
        );
        $this->assertMatchesRegularExpression(
            '/table\.ttd\s*\{[^}]*page-break-before:\s*avoid[^}]*\}/',
            $blade,
            'Tabel tanda tangan wajib `page-break-before: avoid` agar tidak menjadi halaman yatim.',
        );
        $this->assertMatchesRegularExpression(
            '/table\.ttd\s*\{[^}]*page-break-inside:\s*avoid[^}]*\}/',
            $blade,
            'Blok tanda tangan sendiri tidak boleh terbelah dua halaman.',
        );
        $this->assertStringContainsString(
            '<table class="ttd" @if($baris->count() >= 9) style="page-break-before: auto;" @endif>',
            $blade,
            'Tabel panjang harus melepas `avoid` agar seluruh tabel tidak pindah halaman.',
        );
    }

    /**
     * Lebar 18 kolom acuan dinyatakan dalam mm pada F4 landscape 330 mm
     * (`buku_inventaris_pdf.php:56-62`). Blade memakai persen; konversi harus
     * menghasilkan proporsi yang sama persis, bukan sekadar "mirip".
     */
    public function test_lebar_kolom_buku_inventaris_sama_persis_dengan_acuan(): void
    {
        $mm = [8, 26, 15, 38, 38, 25, 15, 18, 10, 10, 14, 13, 8, 8, 8, 10, 26, 30];

        $this->assertSame(320, array_sum($mm), 'Total lebar kolom acuan harus 320 mm (330 mm - margin 5 mm kiri/kanan).');

        // Kolom hidup di partial yang dipanggil per potongan tabel, bukan di
        // blade induk (tabel dipecah per 100 baris oleh `PecahBarisPdf`).
        $blade = (string) file_get_contents(
            base_path('resources/views/pencatatan-bm/partials/buku-inventaris-tabel.blade.php')
        );

        preg_match_all('/<col style="width: ([0-9.]+)%;">/', $blade, $col);
        $persen = array_map('floatval', $col[1]);

        $this->assertCount(18, $persen, 'Blade harus punya 18 kolom seperti acuan.');

        foreach ($mm as $i => $lebar) {
            $harap = $lebar / 320 * 100;
            $this->assertEqualsWithDelta(
                $harap,
                $persen[$i],
                1e-9,
                'Kolom ke-'.($i + 1)." harus {$lebar} mm (= {$harap}%), bukan {$persen[$i]}%.",
            );
        }
    }

    /**
     * Acuan mencetak Sensus, KIR, dan kop surat lewat TCPDF, yang memperlakukan
     * `Npx` sama dengan `Npt` (1/72 inci; `pixelsToUnits()` dengan
     * `imgscale = 1`). DomPDF memakai 1/96 inci, jadi setiap ukuran `px` acuan
     * harus muncul sebagai `pt` dengan angka yang sama — kalau tidak, teks
     * tercetak 25% lebih kecil.
     *
     * @return array<string, array{0: string, 1: string, 2: array<int, string>}>
     */
    public static function tipografiAcuan(): array
    {
        return [
            // cetak_sensus.php:69-81,116
            'sensus' => ['cetak_sensus.php', 'resources/views/pencatatan-bm/sensus.blade.php', [
                'font-size: 10pt; color: #000;',      // body
                '.judul .b1 { font-size: 14pt;',      // judul
                '.judul .b2 { font-size: 12pt;',      // subjudul
                'border-collapse: collapse; font-size: 10pt;', // tabel
                '.merk { color: #555; font-size: 9pt;',
            ]],
            // cetak_kir.php:183-186,339,353
            'kir' => ['cetak_kir.php', 'resources/views/pencatatan-bm/kir.blade.php', [
                'font-size: 9pt; color: #000;',       // body
                '.info td { border: 0; padding: 2pt; font-size: 10pt;',
                'table.main { width: 100%; font-size: 9pt;',
                'table.ttd { width: 100%; text-align: center; font-size: 10pt; margin-top: 5mm;',
                '.ttd-ruang { height: 50pt; }',
            ]],
            // bast_pdf.php:346-355
            'kop' => ['bast_pdf.php', 'resources/views/pencatatan-bm/partials/kop.blade.php', [
                '.kop-baris { font-size: 14pt; }',
                '.kop-sekolah { font-size: 14pt; font-weight: bold; }',
                '.kop-kontak { font-size: 10pt; }',
                '.kop-kota { font-size: 10pt; font-weight: bold; }',
            ]],
        ];
    }

    /**
     * @param  array<int, string>  $harap
     */
    #[DataProvider('tipografiAcuan')]
    public function test_tipografi_pdf_sama_dengan_acuan(string $acuan, string $berkas, array $harap): void
    {
        $sumber = $this->bacaAcuan($acuan);
        $this->assertNotSame('', $sumber, "Source acuan `{$acuan}` tidak terbaca.");

        $blade = (string) file_get_contents(base_path($berkas));

        foreach ($harap as $teks) {
            $this->assertStringContainsString($teks, $blade, "`{$berkas}` harus memuat `{$teks}`.");
        }

        // Tidak boleh ada sisa ukuran font dalam `px`: DomPDF akan mengecilkannya.
        preg_match_all('/font-size: ?([0-9.]+)px/', $blade, $px);
        $this->assertSame([], $px[1], "`{$berkas}` masih memakai font-size px; acuan TCPDF memakai pt.");
    }

    /**
     * Acuan membuang barang bertanggal setelah tanggal cetak, tetapi barang
     * tanpa tanggal tetap tercetak sebagai tanggal 1 tahunnya
     * (`buku_inventaris_pdf.php:180-190`). Tahun dropdown tidak memfilter
     * status (`cetak_buku_inventaris.php:20-26`).
     */
    public function test_buku_inventaris_memakai_cutoff_dan_tahun_tanpa_filter_status(): void
    {
        $controller = (string) file_get_contents(base_path('app/Http/Controllers/PencatatanBm/DokumenInventarisController.php'));
        $service = (string) file_get_contents(base_path('app/Services/PencatatanBm/DokumenInventarisService.php'));

        $this->assertStringContainsString('STATUS_DIKEMBALIKAN', $controller, 'Unit dikembalikan harus ikut tercetak.');
        $this->assertStringContainsString('kunciTanggal', $controller, 'Cutoff tanggal acuan memakai tahun/bulan/hari terpisah.');

        $tahunList = substr($controller, (int) strpos($controller, 'halamanBukuInventaris'), 900);
        $this->assertStringNotContainsString(
            'STATUS_AKTIF',
            $tahunList,
            'Dropdown tahun tidak boleh memfilter status (acuan: SELECT DISTINCT tahun tanpa status).',
        );

        // Acuan membaca kop_surat hidup saat cetak, bukan pejabat pada tanggal laporan.
        $this->assertStringContainsString("'pejabat' => \$this->pejabat(\$sekolah->id)", $service);

        // Footer acuan italic (`SetFont('helvetica','I',8)`).
        $this->assertStringContainsString("'Helvetica-Oblique'", $service);
    }

    /**
     * `assertUrut` — setiap teks muncul dan posisinya naik.
     *
     * @param  array<int, string>  $daftar
     */
    private function assertUrut(array $daftar, string $sumber, string $konteks): void
    {
        $sebelum = -1;

        foreach ($daftar as $teks) {
            $posisi = strpos($sumber, '>'.$teks.'<');

            if ($posisi === false) {
                $posisi = strpos($sumber, $teks);
            }

            $this->assertNotFalse($posisi, "`{$teks}` tidak ditemukan pada {$konteks}.");
            $this->assertGreaterThan($sebelum, $posisi, "`{$teks}` tidak berada setelah header sebelumnya pada {$konteks}.");
            $sebelum = $posisi;
        }
    }

    /**
     * Acuan `import_barang.php:522-538` merender Tahun, lalu Asal, lalu pencarian.
     */
    public function test_urutan_filter_inventaris_mengikuti_acuan(): void
    {
        $isi = $this->baca('Inventaris/Index.tsx');

        $tahun = strpos($isi, 'aria-label="Filter tahun"');
        $asal = strpos($isi, 'aria-label="Filter sumber perolehan"');
        $cari = strpos($isi, 'ariaLabel="Cari barang inventaris"');

        $this->assertNotFalse($tahun, 'Filter tahun tidak ditemukan.');
        $this->assertNotFalse($asal, 'Filter asal tidak ditemukan.');
        $this->assertNotFalse($cari, 'Pencarian tidak ditemukan.');

        $this->assertTrue($tahun < $asal && $asal < $cari, 'Urutan filter harus Tahun -> Asal -> Pencarian.');
    }

    /**
     * Acuan `edit_kondisi_unit.php:195` memaginasi 10 unit per halaman.
     */
    public function test_modal_kondisi_memakai_paginasi_sepuluh(): void
    {
        $isi = $this->baca('Inventaris/Index.tsx');

        $this->assertStringContainsString('KONDISI_PER_HALAMAN = 10', $isi);
        $this->assertStringContainsString('.slice((halamanKondisi - 1) * KONDISI_PER_HALAMAN', $isi);
    }

    /**
     * Acuan `edit_kondisi_unit.php:217-219` hanya menawarkan B/RR/RB.
     */
    public function test_opsi_kondisi_form_hanya_tiga(): void
    {
        $this->assertSame(
            ['B', 'RR', 'RB'],
            array_keys(InventarisUnit::KONDISI_FORM),
            'Form kondisi harus hanya menawarkan Baik/Rusak Ringan/Rusak Berat.',
        );

        // Kondisi `H` tetap ada untuk data lama dan tampilan baca-saja.
        $this->assertArrayHasKey('H', InventarisUnit::KONDISI);
    }

    /**
     * Acuan `import_barang.php:942-951`: kode persis langsung mengisi nama barang.
     */
    public function test_ketik_kode_persis_memicu_on_select(): void
    {
        $isi = $this->baca('Inventaris/Index.tsx');

        $this->assertStringContainsString('onBlur={terapkanKodePersis}', $isi);
        $this->assertStringContainsString('item.kode_barang === bersih', $isi);
    }

    private function blokThead(string $tsx): string
    {
        $awal = stripos($tsx, '<thead');

        if ($awal === false) {
            return '';
        }

        $akhir = stripos($tsx, '</thead>', $awal);

        return $akhir === false ? '' : substr($tsx, $awal, $akhir - $awal + 8);
    }

    /**
     * @return array<int, string>
     */
    private function teksTh(string $thead): array
    {
        $hasil = [];

        foreach ($this->potongTag($thead, 'th') as [$tag, $akhir]) {
            $tutup = stripos($thead, '</th>', $akhir);
            $teks = $this->bersihkan($tutup === false ? '' : substr($thead, $akhir + 1, $tutup - $akhir - 1));

            if ($teks !== '') {
                $hasil[] = $teks;
            }
        }

        return $hasil;
    }

    /**
     * @return array<int, string>
     */
    private function teksLabel(string $tsx): array
    {
        $hasil = [];

        // `label` bisa berupa prop `FieldLabel`/`KodeBarangAutocomplete` atau
        // entri `{kode, label}` pada daftar konfigurasi kartu.
        $pola = [
            '/\blabel="([^"]+)"/',
            "/\blabel:\s*'([^']+)'/",
        ];

        foreach ($pola as $satu) {
            if (preg_match_all($satu, $tsx, $cocok)) {
                $hasil = array_merge($hasil, $cocok[1]);
            }
        }

        // Teks yang benar-benar dirender, termasuk caption non-<label> seperti
        // `Preview Foto` pada modal input manual acuan.
        $rapat = $this->rapatTag($tsx);

        if (preg_match_all('/>([^<>]+)</', $rapat, $cocok)) {
            foreach ($cocok[1] as $teks) {
                $teks = $this->bersihkan($teks);

                if ($teks !== '') {
                    $hasil[] = $teks;
                }
            }
        }

        return array_values(array_unique($hasil));
    }

    /**
     * Tag pembuka `<th>`/`<label>` utuh beserta offset `>` penutupnya.
     *
     * Regex `[^>]*` tidak bisa dipakai: nilai atribut JSX seperti
     * `onChange={(e) => ...}` memuat `>` lebih dulu dan memotong tag di tengah.
     *
     * @return array<int, array{0: string, 1: int}>
     */
    private function potongTag(string $isi, string $nama): array
    {
        $hasil = [];
        $panjang = strlen($isi);

        if (! preg_match_all('/<'.$nama.'\b/i', $isi, $cocok, PREG_OFFSET_CAPTURE)) {
            return $hasil;
        }

        foreach ($cocok[0] as [, $awal]) {
            $kurung = 0;

            for ($i = $awal; $i < $panjang; $i++) {
                $karakter = $isi[$i];

                if ($karakter === '{') {
                    $kurung++;
                } elseif ($karakter === '}') {
                    $kurung--;
                } elseif ($karakter === '>' && $kurung === 0) {
                    $hasil[] = [substr($isi, $awal, $i - $awal + 1), $i];

                    break;
                }
            }
        }

        return $hasil;
    }

    private function bersihkan(string $teks): string
    {
        $hasil = '';
        $kurung = 0;

        for ($i = 0, $n = strlen($teks); $i < $n; $i++) {
            $karakter = $teks[$i];

            if ($karakter === '{') {
                $kurung++;
            } elseif ($karakter === '}') {
                $kurung = max(0, $kurung - 1);
            } elseif ($kurung === 0) {
                $hasil .= $karakter;
            }
        }

        return $this->rapikan(html_entity_decode(strip_tags($hasil), ENT_QUOTES));
    }

    private function rapikan(string $teks): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $teks));
    }

    /**
     * Rapikan lalu buang spasi tepat di dalam `<`/`>`, supaya teks yang
     * ditulis di baris sendiri tetap terbaca sebagai `>Tutup<`.
     */
    private function rapatTag(string $teks): string
    {
        $isi = $this->rapikan($teks);

        return trim((string) preg_replace(['/>\s+/', '/\s+</'], ['>', '<'], $isi));
    }

    /** Baca berkas acuan; lewati test bila folder acuan tidak tersedia. */
    private function bacaAcuan(string $berkas): string
    {
        $path = base_path('../pencatatan-bm-kcd-x/'.$berkas);

        if (! is_file($path)) {
            $this->markTestSkipped('Acuan tidak tersedia di mesin ini.');
        }

        return (string) file_get_contents($path);
    }

    private function baca(string $berkas): string
    {
        $path = base_path(self::BASIS.$berkas);
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
