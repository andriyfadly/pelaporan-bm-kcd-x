<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }} — {{ $sekolah->nama_sekolah }}</title>
    <style>
        /* Acuan: margin atas 55 mm di halaman pertama lalu 26 mm di halaman
           lanjutan (`buku_inventaris_pdf.php:145,220`). DomPDF hanya punya satu
           margin `@page`, jadi 26 mm dipakai di semua halaman dan 29 mm
           ditambahkan sebagai spacer hanya sebelum tabel pertama. */
        @page { size: 330mm 215mm; margin: 26mm 5mm 15mm 5mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 7.5pt; color: #000; margin: 0; }
        table { border-collapse: collapse; }
        .judul { text-align: center; line-height: 1.25; }
        .judul .b1, .judul .b2, .judul .b3 { font-size: 13pt; font-weight: bold; }
        .meta { width: 100%; font-size: 9pt; margin-top: 2mm; }
        .meta td { border: 0; padding: 0.5mm 0; }
        table.main { width: 100%; margin-top: 2mm; }
        table.main thead { display: table-header-group; }
        table.main tr { page-break-inside: avoid; }
        table.main th, table.main td {
            border: 0.57pt solid #000;
            padding: 1mm 0.5mm;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        table.main th { text-align: center; font-weight: bold; font-size: 7.5pt; line-height: 1.15; }
        table.main thead tr.head-top th { height: 7mm; }
        table.main thead tr.head-sub th { height: 7mm; }
        table.main tbody td { font-size: 7.5pt; line-height: 1.25; height: 10mm; }
        .mid { text-align: center; }
        table.ttd { width: 100%; text-align: center; font-size: 9pt; margin-top: 8mm; page-break-inside: avoid; page-break-before: avoid; }
        table.ttd td { border: 0; vertical-align: top; }
        .ttd-nama { font-weight: bold; text-decoration: underline; }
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

{{-- Margin `@page` 26 mm + 29 mm spacer = 55 mm halaman pertama acuan
     (`buku_inventaris_pdf.php:145`). Pagination dihitung otomatis oleh DomPDF:
     memecah tabel manual per 11 baris terbukti hanya memuat ~5 baris per
     halaman di renderer ini, sehingga jumlah halaman justru menyimpang dari
     acuan (diukur dengan PDF nyata, bukan tebakan). --}}
<div style="height: 29mm;"></div>

<table class="main">
    <colgroup>
        <col style="width: 2.5%;">
        <col style="width: 8.125%;">
        <col style="width: 4.6875%;">
        <col style="width: 11.875%;">
        <col style="width: 11.875%;">
        <col style="width: 7.8125%;">
        <col style="width: 4.6875%;">
        <col style="width: 5.625%;">
        <col style="width: 3.125%;">
        <col style="width: 3.125%;">
        <col style="width: 4.375%;">
        <col style="width: 4.0625%;">
        <col style="width: 2.5%;">
        <col style="width: 2.5%;">
        <col style="width: 2.5%;">
        <col style="width: 3.125%;">
        <col style="width: 8.125%;">
        <col style="width: 9.375%;">
    </colgroup>
    <thead>
    <tr class="head-top">
        <th rowspan="2" style="width: 2.5%;">NO</th>
        <th rowspan="2" style="width: 8.125%;">KODE BARANG</th>
        <th rowspan="2" style="width: 4.6875%;">REG</th>
        <th colspan="3" style="width: 31.5625%;">SPESIFIKASI</th>
        <th rowspan="2" style="width: 4.6875%;">BAHAN</th>
        <th rowspan="2" style="width: 5.625%;">ASAL PEROLEHAN</th>
        <th rowspan="2" style="width: 3.125%;">BLN</th>
        <th rowspan="2" style="width: 3.125%;">THN</th>
        <th rowspan="2" style="width: 4.375%;">UKURAN</th>
        <th rowspan="2" style="width: 4.0625%;">SATUAN</th>
        <th colspan="3" style="width: 7.5%;">KEADAAN</th>
        <th colspan="2" style="width: 11.25%;">JUMLAH</th>
        <th rowspan="2" style="width: 9.375%;">KETERANGAN</th>
    </tr>
    <tr class="head-sub">
        <th style="width: 11.875%;">NAMA BARANG</th>
        <th style="width: 11.875%;">MERK/TYPE</th>
        <th style="width: 7.8125%;">NO SERI</th>
        <th style="width: 2.5%;">B</th>
        <th style="width: 2.5%;">RR</th>
        <th style="width: 2.5%;">RB</th>
        <th style="width: 3.125%;">Vol</th>
        <th style="width: 8.125%;">HARGA (Rp)</th>
    </tr>
    </thead>
    <tbody>
    @foreach($baris as $i => $item)
        @php($unit = $item['unit'])
        <tr>
            <td class="mid">{{ $i + 1 }}</td>
            <td class="mid">{{ $unit->kode_barang }}</td>
            <td class="mid">{{ $item['reg'] }}</td>
            <td>{{ $unit->nama_barang }}</td>
            <td>{{ $unit->merk_tipe ? ucwords(mb_strtolower($unit->merk_tipe)) : '' }}</td>
            <td class="mid">{{ $unit->no_sertifikat }}</td>
            <td class="mid">{{ $unit->bahan }}</td>
            <td class="mid">{{ $unit->asal_perolehan }}</td>
            <td class="mid">{{ $unit->bulan_perolehan }}</td>
            <td class="mid">{{ $unit->tahun_perolehan }}</td>
            <td class="mid">{{ $unit->ukuran_bangunan }}</td>
            <td class="mid">{{ $unit->satuan }}</td>
            <td class="mid">{{ $item['B'] ?: '' }}</td>
            <td class="mid">{{ $item['RR'] ?: '' }}</td>
            <td class="mid">{{ $item['RB'] ?: '' }}</td>
            <td class="mid">{{ $item['vol'] }}</td>
            {{-- `0` dari kolom NOT NULL DEFAULT 0 berarti harga belum diisi;
                 acuan mencetak kosong untuk itu, bukan "0". --}}
            <td>{{ (float) $unit->harga_satuan > 0 ? number_format((float) $unit->harga_satuan, 0, ',', '.') : '' }}</td>
            <td>{{ $unit->keterangan }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="ttd">
    <tr>
        <td style="width: 68.75%;"></td>
        <td style="width: 31.25%;">
            {{ ucwords(mb_strtolower((string) ($sekolah->kota_kab ?: 'Cirebon'))) }}, {{ $tanggal->translatedFormat('j F Y') }}<br>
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
