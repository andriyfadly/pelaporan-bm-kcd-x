<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Kontrak paritas halaman Pencatatan BM terhadap aplikasi acuan PHP native
 * (`pencatatan-bm-kcd-x`). Daftar literal di data provider disalin apa adanya
 * dari source acuan, sehingga kolom/label/aksi yang hilang, berlebih, atau
 * berpindah urutan langsung gagal di sini.
 *
 * Selisih yang disengaja hanya dua, keduanya tercatat di
 * `docs/parity-pencatatan-bm.md`: pemilih sekolah (`isAdminPicker`, wajib agar
 * scope `sekolah_id` tetap terjaga) dan grup sidebar "Operasional"
 * (Mutasi/Sinkronisasi, fitur yang tidak ada di acuan).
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
            // rekapan_ba.php:89-99.
            'rekapan ba' => ['BeritaAcara/Index.tsx', [
                'No', 'No Urut', 'Nomor Surat Lengkap', 'Nama Barang', 'No. Reg',
                'Kondisi Barang', 'Penerima', 'Tanggal BA', 'Aksi',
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
            'inventaris' => ['Inventaris/Index.tsx', [
                'Preview Foto', 'Upload Foto Barang', 'No. Register (Otomatis)', 'No. Identitas',
                'Kode Barang / Cari Nama Barang', 'Nama Jenis Barang (Otomatis dari Kode Barang)',
                'Merek / Type', 'Bahan / Material', 'Volume', 'Satuan', 'Keadaan Barang',
                'Harga Satuan (Rp)', 'Keterangan', 'Asal Usul Perolehan', 'Tanggal Perolehan',
                'No. Register Saat Ini', 'Nama Jenis Barang (otomatis dari kode barang)',
            ]],
            // pengembalian.php:238-262 — label modal generate BA.
            'pengembalian' => ['Pengembalian/Index.tsx', [
                'Metode Pengembalian:', 'Ketik No. Unit Yang Rusak/Kembali:',
                'Kondisi Barang Saat Dikembalikan:', 'Keterangan Tambahan:',
            ]],
            // rekapan_ba.php:208-232 — kolom modal nomor urut.
            'rekapan ba' => ['BeritaAcara/Index.tsx', ['Nomor Urut Surat', 'Kode Klasifikasi Internal (Readonly)']],
            // data_pengguna.php:136-146 — modal dokumen per grup pegawai.
            'data pengguna' => ['Pengguna/Index.tsx', ['Nomor Surat', 'Tanggal Surat']],
            // cetak_label.php:383-401 — filter dan sakel "pilih semua".
            'label' => ['Label/Index.tsx', ['Cari Nama Barang / Merk', 'Filter Tahun', 'Pilih Semua yang Tampil']],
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
            'inventaris' => ['Inventaris/Index.tsx', ['Tutup', 'Simpan Barang', 'Simpan Perubahan', 'Simpan Kondisi']],
            // buku_salur.php:1088-1112 — menu aksi per baris dan tombol bawah.
            'buku penyaluran' => ['Penyaluran/Index.tsx', [
                'AKSI', 'BAST', 'FAKTA', 'Edit', 'Restart', 'SIMPAN DATA', 'REKAP PENYALURAN PDF',
            ]],
            // pengembalian.php:225-270 — footer modal generate BA.
            'pengembalian' => ['Pengembalian/Index.tsx', ['Batal', 'Cetak & Proses', 'Kembalikan']],
            // rekapan_ba.php:78 (ekspor), :176-190 (aksi baris), :247-252 (modal).
            'rekapan ba' => ['BeritaAcara/Index.tsx', [
                'Export ke Excel (.xlsx)', 'Selesai', 'Edit No', 'Input No', 'Batal', 'Simpan Nomor',
            ]],
            // data_pengguna.php:74,146.
            'data pengguna' => ['Pengguna/Index.tsx', ['Cetak PDF Sensus', 'Cetak Dokumen', 'Batal']],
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

    private function baca(string $berkas): string
    {
        $path = base_path(self::BASIS.$berkas);
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
