{{--
    Gaya bersama dokumen bernarasi inventaris: F4 potret 215 × 330 mm,
    margin 22 mm seperti ACM acuan.
--}}
<style>
    @page { size: 215mm 330mm; margin: 10mm 22mm 20mm 22mm; }
    body { font-family: 'Times New Roman', 'Times', serif; font-size: 11pt; color: #000; margin: 0; line-height: 1.4; }
    {{-- Acuan `bast_pdf.php:368`: paragraf tanpa margin bawah; jarak antar
         paragraf murni berasal dari `line-height: 1.4`. --}}
    p { margin: 0; text-align: justify; line-height: 1.4; }
    table.data { width: 100%; border-collapse: collapse; line-height: 1.2; }
    table.data td { padding: 1px 0; vertical-align: top; }
    table.rincian { margin-bottom: 8px; }
    .judul-dokumen { text-align: center; line-height: 1.2; margin-top: 0; }
    .judul-baris { font-size: 13pt; font-weight: bold; }
    table.border { width: 100%; border-collapse: collapse; font-size: 10pt; line-height: 1.1; }
    table.border th, table.border td { border: 1px solid #000; padding: 4px 5px; vertical-align: top; }
    table.border th { text-align: center; font-weight: bold; }
</style>
