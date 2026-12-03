<?php

namespace Tests\Feature;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Kontrak UI halaman Pencatatan BM yang hanya terlihat di source klien:
 *
 * 1. Tabel lebar (5+ kolom) wajib punya daftar kartu `md:hidden`; kalau hanya
 *    di-scroll horizontal, kolom aksi di ujung kanan tidak terjangkau di ponsel.
 * 2. Aksi destruktif wajib lewat `ConfirmDialog`, bukan `confirm()` browser.
 * 3. Dialog wajib memakai komponen `Modal` bersama, bukan overlay `fixed inset-0`
 *    buatan sendiri (focus trap/ESC/scroll lock hanya dijamin Modal).
 * 4. Halaman yang punya aksi tulis/cetak menerima boolean permission dari
 *    controller dan memakainya untuk menyembunyikan/menonaktifkan aksi.
 * 5. Penanda field wajib datang dari `FieldLabel` bersama (asterisk
 *    `aria-hidden`), bukan teks ` *` di dalam label; setiap form berisi satu
 *    `<WajibNote />`.
 */
class PencatatanBmUiKontrakTest extends TestCase
{
    private const BASIS = 'resources/js/Pages/PencatatanBm/';

    /** @return array<string, array{0: string}> */
    public static function halamanTabelLebar(): array
    {
        return [
            'inventaris' => ['Inventaris/Index.tsx'],
            'penyaluran' => ['Penyaluran/Index.tsx'],
            'pengembalian' => ['Pengembalian/Index.tsx'],
            'sinkronisasi' => ['Sinkronisasi/Index.tsx'],
            'berita acara' => ['BeritaAcara/Index.tsx'],
            // Konsol `data_barang.php`: tabel 7 kolom dengan aksi di kanan.
            'data barang' => ['DataBarang/Index.tsx'],
        ];
    }

    #[DataProvider('halamanTabelLebar')]
    public function test_tabel_lebar_punya_daftar_mobile(string $berkas): void
    {
        $isi = $this->baca($berkas);

        $this->assertStringContainsString('md:hidden', $isi, "{$berkas} tidak punya daftar kartu untuk layar kecil.");
        $this->assertStringContainsString('hidden md:block', $isi, "{$berkas} masih menampilkan tabel penuh di layar kecil.");
    }

    /** @return array<string, array{0: string}> */
    public static function halamanBerpaginator(): array
    {
        // Inventaris tidak berpaginator: acuan merender semua baris dalam satu
        // wadah bergulir (`import_barang.php:437`).
        return [
            'mutasi' => ['Mutasi/Index.tsx'],
        ];
    }

    #[DataProvider('halamanBerpaginator')]
    public function test_halaman_berpaginator_merender_pagination(string $berkas): void
    {
        $isi = $this->baca($berkas);

        $this->assertStringContainsString('@/Components/Pagination', $isi, "{$berkas} tidak mengimpor Pagination.");
        $this->assertStringContainsString('<Pagination', $isi, "{$berkas} tidak merender Pagination.");
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function halamanDenganPermission(): array
    {
        return [
            'inventaris kelola' => ['Inventaris/Index.tsx', 'canKelola'],
            'penyaluran mutasi' => ['Penyaluran/Index.tsx', 'canMutasi'],
            'penyaluran cetak' => ['Penyaluran/Index.tsx', 'canCetak'],
            'pengembalian proses' => ['Pengembalian/Index.tsx', 'canProsesPengembalian'],
            'mutasi' => ['Mutasi/Index.tsx', 'canMutasi'],
            'dokumen' => ['Dokumen/Index.tsx', 'canCetak'],
            'buku inventaris' => ['BukuInventaris/Index.tsx', 'canCetak'],
            'label' => ['Label/Index.tsx', 'canCetak'],
            'berita acara' => ['BeritaAcara/Index.tsx', 'canCetak'],
            'pengguna' => ['Pengguna/Index.tsx', 'canCetak'],
            'sinkronisasi' => ['Sinkronisasi/Index.tsx', 'canSinkronisasi'],
        ];
    }

    #[DataProvider('halamanDenganPermission')]
    public function test_halaman_memakai_permission_prop(string $berkas, string $prop): void
    {
        $isi = $this->baca($berkas);

        $this->assertMatchesRegularExpression(
            '/interface Props\b[\s\S]*?\b'.preg_quote($prop, '/').'\s*:\s*boolean/',
            $isi,
            "{$berkas} tidak mendeklarasikan prop permission `{$prop}`.",
        );
        $this->assertStringContainsString(
            $prop,
            $isi,
            "{$berkas} tidak memakai `{$prop}` untuk mengatur aksinya.",
        );
    }

    public function test_tidak_ada_confirm_bawaan_browser(): void
    {
        foreach ($this->berkasTsx() as $path => $isi) {
            $this->assertDoesNotMatchRegularExpression(
                '/(?<![.\w])confirm\(/',
                $isi,
                basename($path).' memakai confirm() bawaan browser; gunakan ConfirmDialog.',
            );
        }
    }

    public function test_tidak_ada_overlay_modal_buatan_sendiri(): void
    {
        foreach ($this->berkasTsx() as $path => $isi) {
            $this->assertStringNotContainsString(
                'fixed inset-0',
                $isi,
                basename($path).' memakai overlay sendiri; gunakan komponen Modal bersama.',
            );
        }
    }

    public function test_semua_input_non_tanggal_punya_placeholder(): void
    {
        // Tipe kontrol yang memang tidak menerima placeholder: browser mengabaikan
        // atribut ini pada date picker, file, dan kontrol pilihan.
        $dikecualikan = ['hidden', 'date', 'checkbox', 'radio', 'file'];
        $pelanggaran = [];

        foreach ($this->berkasTsx() as $path => $isi) {
            foreach ($this->tagKontrol($isi) as $offset => $tag) {
                if (preg_match('/\btype="('.implode('|', $dikecualikan).')"/', $tag)) {
                    continue;
                }

                if (! str_contains($tag, 'placeholder')) {
                    $baris = substr_count(substr($isi, 0, $offset), "\n") + 1;
                    $pelanggaran[] = basename($path).':'.$baris;
                }
            }
        }

        $this->assertSame(
            [],
            $pelanggaran,
            'Kontrol berikut belum punya placeholder: '.implode(', ', $pelanggaran),
        );
    }

    /**
     * Penanda wajib harus datang dari satu komponen, bukan teks ` *` yang
     * ditempel di tiap label: teks manual tidak bisa diberi `aria-hidden`
     * dan mudah hilang saat label disunting.
     */
    public function test_penanda_wajib_memakai_komponen_field_label(): void
    {
        $path = base_path('resources/js/Components/FieldLabel.tsx');
        $this->assertFileExists($path);
        $komponen = (string) file_get_contents($path);

        $this->assertStringContainsString('aria-hidden="true"', $komponen);
        $this->assertStringContainsString('text-rose-500', $komponen);

        $terlarang = [
            'Volume *',
            'Nama Barang *',
            'Tanggal Perolehan *',
            'Kode Barang / Cari Nama Barang *',
        ];

        foreach ($this->berkasTsx() as $berkas => $isi) {
            foreach ($terlarang as $teks) {
                $this->assertStringNotContainsString(
                    $teks,
                    $isi,
                    basename($berkas)." menulis asterisk manual: {$teks}",
                );
            }
        }
    }

    /** @return array<string, array{0: string}> */
    public static function halamanBerformWajib(): array
    {
        return [
            'inventaris' => ['Inventaris/Index.tsx'],
            'inventaris detail' => ['Inventaris/Show.tsx'],
            'penyaluran' => ['Penyaluran/Index.tsx'],
            'pengembalian' => ['Pengembalian/Index.tsx'],
            'mutasi' => ['Mutasi/Index.tsx'],
            'sinkronisasi' => ['Sinkronisasi/Index.tsx'],
            'berita acara' => ['BeritaAcara/Index.tsx'],
            'pengguna' => ['Pengguna/Index.tsx'],
        ];
    }

    #[DataProvider('halamanBerformWajib')]
    public function test_halaman_berform_wajib_memakai_field_label(string $berkas): void
    {
        $isi = $this->baca($berkas);

        $this->assertStringContainsString(
            "from '@/Components/FieldLabel'",
            $isi,
            "{$berkas} belum memakai FieldLabel untuk menandai field wajib.",
        );
        $this->assertStringContainsString(
            'required',
            $isi,
            "{$berkas} mengimpor FieldLabel tanpa pernah menandai field wajib.",
        );
        $this->assertStringContainsString(
            '<WajibNote />',
            $isi,
            "{$berkas} tidak menjelaskan arti tanda * ke pengguna.",
        );
    }

    /**
     * Kumpulkan tag `<input>`/`<textarea>` pembuka utuh beserta offset-nya.
     *
     * Tag tidak bisa diambil dengan regex `[^>]*`: nilai atribut JSX seperti
     * `onChange={(e) => ...}` memuat `>` lebih dulu, sehingga regex akan
     * memotong tag di tengah dan placeholder yang ditambahkan sesudahnya
     * tidak terlihat.
     *
     * @return array<int, string>
     */
    private function tagKontrol(string $isi): array
    {
        $hasil = [];
        $panjang = strlen($isi);

        if (! preg_match_all('/<(?:input|textarea)\b/i', $isi, $cocok, PREG_OFFSET_CAPTURE)) {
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
                    $hasil[$awal] = substr($isi, $awal, $i - $awal + 1);

                    break;
                }
            }
        }

        return $hasil;
    }

    /**
     * @return array<string, string>
     */
    private function berkasTsx(): array
    {
        $hasil = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(base_path(self::BASIS), FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file->getExtension() === 'tsx') {
                $hasil[$file->getPathname()] = (string) file_get_contents($file->getPathname());
            }
        }

        $this->assertNotEmpty($hasil, 'Tidak ada halaman Pencatatan BM yang terbaca.');

        return $hasil;
    }

    private function baca(string $berkas): string
    {
        $path = base_path(self::BASIS.$berkas);
        $this->assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
