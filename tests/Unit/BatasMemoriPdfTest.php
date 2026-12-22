<?php

namespace Tests\Unit;

use App\Support\BatasMemoriPdf;
use App\Support\PencatatanBm\PecahBarisPdf;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Dua penjaga masalah memori PDF DomPDF (insiden staging 2026-12-22:
 * "Allowed memory size of 134217728 bytes exhausted" di `Cellmap::add_frame`
 * saat mencetak Buku Inventaris 559 baris).
 */
class BatasMemoriPdfTest extends TestCase
{
    private string $limitSemula;

    protected function setUp(): void
    {
        parent::setUp();
        $this->limitSemula = (string) ini_get('memory_limit');
    }

    protected function tearDown(): void
    {
        if ($this->limitSemula !== '') {
            ini_set('memory_limit', $this->limitSemula);
        }

        parent::tearDown();
    }

    #[Test]
    public function batas_dinaikkan_saat_render_lalu_dikembalikan(): void
    {
        ini_set('memory_limit', '128M');

        $didalam = BatasMemoriPdf::dengan('1024M', fn (): string => (string) ini_get('memory_limit'));

        $this->assertSame('1024M', $didalam);
        $this->assertSame('128M', ini_get('memory_limit'));
    }

    #[Test]
    public function batas_tidak_diturunkan_bila_sudah_lebih_longgar(): void
    {
        ini_set('memory_limit', '2G');

        $didalam = BatasMemoriPdf::dengan('512M', fn (): string => (string) ini_get('memory_limit'));

        $this->assertSame('2G', $didalam);
    }

    #[Test]
    public function batas_dikembalikan_walau_render_melempar_exception(): void
    {
        ini_set('memory_limit', '128M');

        $tertangkan = null;

        try {
            BatasMemoriPdf::dengan('1024M', function (): void {
                throw new \RuntimeException('render gagal');
            });
        } catch (\RuntimeException $exception) {
            $tertangkan = $exception->getMessage();
        }

        $this->assertSame('render gagal', $tertangkan);

        $this->assertSame('128M', ini_get('memory_limit'));
    }

    #[Test]
    public function tanpa_batas_memory_limit_tidak_disentuh(): void
    {
        ini_set('memory_limit', '-1');

        $didalam = BatasMemoriPdf::dengan('512M', fn (): string => (string) ini_get('memory_limit'));

        $this->assertSame('-1', $didalam);
    }

    #[Test]
    public function baris_dipecah_per_batas_tabel(): void
    {
        $potongan = PecahBarisPdf::kelompok(range(1, 250));

        $this->assertCount(3, $potongan);
        $this->assertCount(PecahBarisPdf::PER_TABEL, $potongan[0]);
        $this->assertCount(50, $potongan[2]);
    }

    #[Test]
    public function data_kosong_tidak_menghasilkan_tabel(): void
    {
        $this->assertSame([], PecahBarisPdf::kelompok([]));
    }

    #[Test]
    public function hanya_tabel_kedua_dan_seterusnya_yang_pindah_halaman(): void
    {
        $this->assertFalse(PecahBarisPdf::butuhPemisahHalaman(0));
        $this->assertTrue(PecahBarisPdf::butuhPemisahHalaman(1));
    }

    #[Test]
    public function grup_rowspan_tidak_dipotong_bila_masih_muat_utuh(): void
    {
        // 40 + 30 baris: keduanya muat di satu tabel (batas 100), jadi tidak
        // boleh ada pemecahan sama sekali.
        $grup = [
            ['nomor' => 1, 'nama' => 'Andi', 'rows' => range(1, 40)],
            ['nomor' => 2, 'nama' => 'Budi', 'rows' => range(41, 70)],
        ];

        $potongan = PecahBarisPdf::kelompokkanGrup($grup);

        $this->assertCount(1, $potongan);
        $this->assertSame(['Andi', 'Budi'], array_column($potongan[0], 'nama'));
    }

    #[Test]
    public function grup_dipotong_hanya_karena_tidak_muat_utuh_di_sisa_ruang(): void
    {
        // Andi 60 memenuhi 60% tabel; Budi 60 tidak muat utuh di sisa 40 baris.
        // Memotong grup lebih baik daripada menyisakan 40 baris kosong.
        $grup = [
            ['nomor' => 1, 'nama' => 'Andi', 'rows' => range(1, 60)],
            ['nomor' => 2, 'nama' => 'Budi', 'rows' => range(61, 120)],
        ];

        /** @var array<int, array<int, array{nomor: int, nama: string, rows: array<int, int>}>> $potongan */
        $potongan = PecahBarisPdf::kelompokkanGrup($grup);

        $this->assertCount(2, $potongan);
        $this->assertSame(['Andi', 'Budi'], array_column($potongan[0], 'nama'));
        $this->assertSame(['Budi'], array_column($potongan[1], 'nama'));
        // `nomor` grup ikut tersalin ke potongan lanjutan (dipakai kolom NO).
        $this->assertSame(2, $potongan[1][0]['nomor']);
    }

    #[Test]
    public function grup_yang_melebihi_batas_dipotong_dan_namanya_diulang(): void
    {
        $grup = [['nomor' => 7, 'nama' => 'Citra', 'rows' => range(1, 150)]];

        $potongan = PecahBarisPdf::kelompokkanGrup($grup);

        $this->assertCount(2, $potongan);
        $this->assertSame('Citra', $potongan[0][0]['nama']);
        $this->assertSame('Citra', $potongan[1][0]['nama']);
        $this->assertSame(7, $potongan[1][0]['nomor']);
        $this->assertCount(100, $potongan[0][0]['rows']);
        $this->assertCount(50, $potongan[1][0]['rows']);
    }
}
