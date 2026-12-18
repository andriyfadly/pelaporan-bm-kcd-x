<?php

namespace Tests\Support;

/**
 * Pembaca teks dan geometri PDF hasil DomPDF untuk golden test.
 *
 * Tidak menambah dependensi: DomPDF menulis teks sebagai operator `TJ`/`Tj`
 * di content stream FlateDecode, dan kertas sebagai `/MediaBox`.
 */
final class PdfText
{
    /**
     * @return array{pages: int, media_box: array{0: float, 1: float}, text: string}
     */
    public static function extract(string $pdf): array
    {
        preg_match('/\/MediaBox\s*\[\s*[\d.]+\s+[\d.]+\s+([\d.]+)\s+([\d.]+)\s*\]/', $pdf, $kotak);

        preg_match_all('/\/Type\s*\/Page[^s]/', $pdf, $halaman);

        $potongan = [];

        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $stream);

        foreach ($stream[1] as $mentah) {
            $isi = @gzuncompress($mentah);

            if ($isi === false) {
                $isi = @gzinflate($mentah);
            }

            if ($isi === false || ! str_contains($isi, 'BT')) {
                continue;
            }

            $potongan[] = self::dariKonten($isi);
        }

        // Tanpa flag `/u`: sebagian string font berisi byte non-UTF-8 dan
        // `preg_replace(..., '/u')` akan mengembalikan null untuk seluruh teks.
        $teks = preg_replace('/\s+/', ' ', implode(' ', $potongan)) ?? '';

        return [
            'pages' => count($halaman[0]),
            'media_box' => [
                round((float) ($kotak[1] ?? 0), 2),
                round((float) ($kotak[2] ?? 0), 2),
            ],
            // Ganti byte font yang bukan UTF-8 valid agar teks bisa disimpan
            // sebagai JSON dan dibandingkan stabil antar-render.
            'text' => trim(mb_scrub($teks, 'UTF-8')),
        ];
    }

    private static function dariKonten(string $konten): string
    {
        // `[(teks)] TJ` (DomPDF) atau `(teks) Tj`; string di dalam array boleh
        // memuat tanda kurung sehingga pola array tidak boleh berhenti di `]`.
        preg_match_all(
            '/\[((?:\((?:\\\\.|[^\\\\)])*\)|[^\]])*)\]\s*TJ|\(((?:\\\\.|[^\\\\)])*)\)\s*Tj/s',
            $konten,
            $cocok,
            PREG_SET_ORDER,
        );

        $teks = '';

        foreach ($cocok as $bagian) {
            if (($bagian[1] ?? '') !== '') {
                preg_match_all('/\(((?:\\\\.|[^\\\\)])*)\)/s', $bagian[1], $string);

                foreach ($string[1] as $isi) {
                    $teks .= self::urai($isi);
                }
            } else {
                $teks .= self::urai($bagian[2] ?? '');
            }

            $teks .= ' ';
        }

        return $teks;
    }

    private static function urai(string $teks): string
    {
        return preg_replace_callback('/\\\\([nrtbf()\\\\]|[0-7]{1,3})/', function (array $cocok): string {
            $peta = [
                'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => '', 'f' => '',
                '(' => '(', ')' => ')', '\\' => '\\',
            ];

            return $peta[$cocok[1]] ?? chr(octdec($cocok[1]));
        }, $teks) ?? $teks;
    }
}
