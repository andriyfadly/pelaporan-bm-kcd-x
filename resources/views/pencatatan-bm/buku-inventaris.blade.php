<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }} — {{ $sekolah->nama_sekolah }}</title>
    <style>
        @page { size: 330mm 215mm; margin: 10mm 5mm 14mm 5mm; }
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
            border: 0.75pt solid #000;
            padding: 1.5mm 1mm;
            vertical-align: middle;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        table.main th { text-align: center; font-weight: bold; font-size: 7.5pt; line-height: 1.15; }
        table.main thead tr.head-top th { height: 7mm; }
        table.main thead tr.head-sub th { height: 7mm; }
        table.main tbody td { font-size: 7.5pt; line-height: 1.25; height: 7mm; }
        .mid { text-align: center; }
        .num { text-align: right; }
        .kosong { text-align: center; padding: 4mm; }
        table.ttd { width: 100%; text-align: center; font-size: 9pt; margin-top: 8mm; page-break-inside: avoid; }
        table.ttd td { border: 0; vertical-align: top; }
        .ttd-ruang { height: 18mm; }
        .footer {
            position: fixed;
            left: 0;
            right: 0;
            bottom: -9mm;
            text-align: center;
            font-size: 8pt;
            font-style: italic;
            color: #000;
        }
        .footer .page-num::after { content: counter(page); }
    </style>
</head>
<body>
@php
    $kepala = $pejabat['kepala_sekolah'] ?? null;

    // Satu baris per kelompok barang; register digabung jadi rentang.
    $baris = $units
        ->groupBy(fn ($unit): string => implode('|', [
            $unit->kode_barang,
            $unit->nama_barang,
            $unit->merk_tipe,
            $unit->no_sertifikat,
            $unit->bahan,
            $unit->asal_perolehan,
            $unit->bulan_perolehan,
            $unit->tahun_perolehan,
            $unit->ukuran_bangunan,
            $unit->satuan,
            $unit->harga_satuan,
            $unit->keterangan,
        ]))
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
        ->values();
@endphp

<div class="footer">Halaman <span class="page-num"></span></div>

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
    @forelse($baris as $i => $item)
        @php($unit = $item['unit'])
        <tr>
            <td class="mid">{{ $i + 1 }}</td>
            <td class="mid">{{ $unit->kode_barang }}</td>
            <td class="mid">{{ $item['reg'] }}</td>
            <td>{{ $unit->nama_barang ?? '-' }}</td>
            <td>{{ $unit->merk_tipe ? ucwords(mb_strtolower($unit->merk_tipe)) : '-' }}</td>
            <td class="mid">{{ $unit->no_sertifikat ?: '-' }}</td>
            <td class="mid">{{ $unit->bahan ?: '-' }}</td>
            <td class="mid">{{ $unit->asal_perolehan ?: '-' }}</td>
            <td class="mid">{{ $unit->bulan_perolehan ?? '-' }}</td>
            <td class="mid">{{ $unit->tahun_perolehan }}</td>
            <td class="mid">{{ $unit->ukuran_bangunan ?: '-' }}</td>
            <td class="mid">{{ $unit->satuan ?: '-' }}</td>
            <td class="mid">{{ $item['B'] ?: '' }}</td>
            <td class="mid">{{ $item['RR'] ?: '' }}</td>
            <td class="mid">{{ $item['RB'] ?: '' }}</td>
            <td class="mid">{{ $item['vol'] }}</td>
            <td class="num">{{ number_format((float) $unit->harga_satuan, 0, ',', '.') }}</td>
            <td>{{ $unit->keterangan ?: '' }}</td>
        </tr>
    @empty
        <tr><td colspan="18" class="kosong">Data barang tidak ditemukan.</td></tr>
    @endforelse
    </tbody>
</table>

<table class="ttd">
    <tr>
        <td style="width: 68.75%;"></td>
        <td style="width: 31.25%;">
            {{ ucwords(mb_strtolower((string) ($sekolah->kota_kab ?: 'Cirebon'))) }}, {{ $tanggal->translatedFormat('d F Y') }}<br>
            Mengetahui,<br>
            {{ $labelJabatan['kepala_sekolah'] ?? 'Kepala Sekolah' }}
            <div class="ttd-ruang"></div>
            <b>{{ $kepala['nama'] ?? '...........................' }}</b><br>
            NIP. {{ ($kepala['nip'] ?? null) ?: '...................' }}
        </td>
    </tr>
</table>
</body>
</html>
