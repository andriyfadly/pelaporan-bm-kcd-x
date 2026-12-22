<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }} — {{ $sekolah->nama_sekolah }}</title>
    <style>
        /* F4 landscape acuan: margin kiri/kanan 5 mm, judul halaman pertama
           mulai 10 mm, header tabel 55 mm, dan header halaman lanjutan 12 mm.
           DomPDF hanya punya satu margin @page, jadi judul ditarik -2 mm dan
           tabel diberi jarak 17,5 mm: 12 - 2 + 15 + 2 + 10 + 17,5 ≈ 55 mm. */
        @page { size: 330mm 215mm; margin: 12mm 5mm 15mm 5mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 7.5pt; color: #000; margin: 0; }
        table { border-collapse: collapse; }
        .judul { text-align: center; margin-top: -2mm; }
        .judul .b1, .judul .b2, .judul .b3 { font-size: 13pt; font-weight: bold; line-height: 5mm; }
        .meta { width: 100%; font-size: 9pt; margin-top: 2mm; }
        .meta td { border: 0; padding: 0; line-height: 5mm; }
        table.main { width: 100%; margin-top: 17.5mm; }
        table.main thead { display: table-header-group; }
        table.main tr { page-break-inside: avoid; }
        table.main th, table.main td {
            border: 0.57pt solid #000;
            padding: 1mm 0.5mm;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        table.main thead tr { height: 7mm; }
        table.main th { padding: 0 0.5mm; text-align: center; font-weight: bold; font-size: 7.5pt; line-height: 1.15; height: 7mm; }
        table.main tbody td { line-height: 1.25; height: 8mm; }
        .mid { text-align: center; }
        .nominal { text-align: left; }
        table.ttd { width: 100%; text-align: center; font-size: 9pt; margin-top: 10mm; page-break-inside: avoid; page-break-before: avoid; }
        table.ttd td { border: 0; vertical-align: top; }
        .ttd-nama { font-weight: bold; }
        .ttd-ruang { height: 18mm; }
    </style>
</head>
<body>
@php
    $kepala = $pejabat['kepala_sekolah'] ?? null;

    // Acuan (`buku_inventaris_pdf.php:196-290`) mencetak satu baris per baris
    // `data_barang` (satu batch pengadaan). Batch = atribut pengadaan + waktu
    // dibentuk, sebab dua entri manual berisi barang yang benar-benar sama pun
    // tercetak sebagai dua baris terpisah dengan register masing-masing.
    $baris = $units
        ->groupBy(fn ($unit): string => \App\Support\PencatatanBm\KelompokPengadaan::kunci($unit)
            .'|'.($unit->created_at?->format('Y-m-d H:i:s') ?? ''))
        ->map(function ($kelompok): array {
            $b = $kelompok->where('kondisi', 'B')->count();
            $rr = $kelompok->where('kondisi', 'RR')->count();
            $rb = $kelompok->where('kondisi', 'RB')->count();
            $vol = $kelompok->count();

            if (($b + $rr + $rb) === 0) {
                $b = $vol;
            }

            return [
                'unit' => $kelompok->first(),
                'reg' => \App\Support\RentangRegister::dari($kelompok->pluck('nomor_register')->all()),
                'B' => $b,
                'RR' => $rr,
                'RB' => $rb,
                'vol' => $vol,
            ];
        })
        ->sortBy(fn (array $item): array => [
            (int) $item['unit']->tahun_perolehan,
            (int) $item['unit']->bulan_perolehan,
            (int) ($item['unit']->tanggal_perolehan?->day ?? 0),
            (string) $item['unit']->created_at,
            (string) $item['unit']->id,
        ])
        ->values();
@endphp

<div class="judul">
    <div class="b1">BUKU INVENTARIS</div>
    <div class="b2">PERALATAN DAN MESIN</div>
    <div class="b3">{{ mb_strtoupper($sekolah->nama_sekolah) }}</div>
</div>

<table class="meta">
    <tr>
        <td style="width: 60%;">KAB/KOTA : {{ mb_strtoupper((string) $sekolah->kota_kab) }}</td>
        <td style="width: 40%; text-align: right; font-weight: bold;">NO. KODE LOKASI : ................</td>
    </tr>
    <tr>
        <td colspan="2">PROVINSI : JAWA BARAT</td>
    </tr>
</table>

{{-- Tabel dipecah per kelompok baris: DomPDF menaikkan memori hampir linear
     terhadap jumlah sel dalam SATU tabel (3.000 baris = 4 GB). Pemecahan ini
     tidak mengubah satu sel pun, hanya bentuk tabelnya. --}}
@php($nomorAwal = 0)
@foreach(\App\Support\PencatatanBm\PecahBarisPdf::kelompok($baris) as $indeksPotongan => $potongan)
    @include('pencatatan-bm.partials.buku-inventaris-tabel', [
        'potongan' => $potongan,
        'nomorAwal' => $nomorAwal,
        'pindahHalaman' => \App\Support\PencatatanBm\PecahBarisPdf::butuhPemisahHalaman($indeksPotongan),
    ])
    @php($nomorAwal += count($potongan))
@endforeach

<table class="ttd" @if($baris->count() >= 9) style="page-break-before: auto;" @endif>
    <tr>
        <td style="width: 68.75%;"></td>
        <td style="width: 31.25%;">
            {{ ucwords(mb_strtolower(trim((string) $sekolah->kota_kab))) }}{{ $sekolah->kota_kab ? ', ' : '' }}{{ $tanggal->translatedFormat('j F Y') }}<br>
            Mengetahui,<br>
            {{ $labelJabatan['kepala_sekolah'] }}
            <div class="ttd-ruang"></div>
            <span class="ttd-nama">{{ $kepala['nama'] ?? '..........................' }}</span><br>
            NIP. {{ ($kepala['nip'] ?? null) ?: '..........................' }}
        </td>
    </tr>
</table>
</body>
</html>
