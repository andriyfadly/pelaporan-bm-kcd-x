<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }}</title>
    <style>
        /* Acuan: judul di 8 mm, header tabel halaman pertama di 30 mm, header
           halaman lanjutan di 10 mm (buku_salur_pdf.php:137-196). */
        @page { size: 330mm 215mm; margin: 10mm 5mm 15mm 5mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 8pt; color: #000; margin: 0; }
        .judul { text-align: center; line-height: 6mm; font-weight: bold; font-size: 12pt; margin-top: -2mm; }
        table { width: 100%; border-collapse: collapse; margin-top: 4mm; }
        th, td { border: 1px solid #000; padding: 0 1mm; vertical-align: middle; line-height: 1.15; }
        thead tr { height: 7mm; }
        th { text-align: center; font-weight: bold; font-size: 8pt; height: 7mm; }
        tbody td { height: 10mm; }
        .mid { text-align: center; }
        .kosong { text-align: center; padding: 6px; }
    </style>
</head>
<body>
<div class="judul">
    <div>REKAP PENYALURAN BELANJA MODAL</div>
    <div>PERALATAN DAN MESIN</div>
    <div>{{ mb_strtoupper($sekolah->nama_sekolah) }}</div>
</div>

{{-- Tabel dipecah per kelompok baris: DomPDF menaikkan memori hampir linear
     terhadap jumlah sel dalam SATU tabel. Tabel kedua dan seterusnya wajib
     dipisah halaman agar `<thead>` tidak terulang di tengah halaman. --}}
@php($nomorAwal = 0)
@forelse(\App\Support\PencatatanBm\PecahBarisPdf::kelompok($rincian) as $indeksPotongan => $potongan)
<table @if(\App\Support\PencatatanBm\PecahBarisPdf::butuhPemisahHalaman($indeksPotongan)) style="page-break-before: always;" @endif>
<thead>
    <tr>
        <th rowspan="2" style="width: 8mm;">NO</th>
        <th rowspan="2" style="width: 35mm;">NAMA BARANG</th>
        <th rowspan="2" style="width: 25mm;">MERK/TIPE</th>
        <th rowspan="2" style="width: 28mm;">KODE BARANG</th>
        <th colspan="6">PENGADAAN</th>
        <th colspan="4">PENYALURAN</th>
        <th rowspan="2" style="width: 18mm;">NO. REG</th>
        <th rowspan="2" style="width: 31mm;">KETERANGAN</th>
    </tr>
    <tr>
        <th style="width: 8mm;">TGL</th>
        <th style="width: 8mm;">BLN</th>
        <th style="width: 10mm;">THN</th>
        <th style="width: 10mm;">Vol</th>
        <th style="width: 15mm;">SATUAN</th>
        <th style="width: 27mm;">HARGA SATUAN</th>
        <th style="width: 27mm;">LOKASI</th>
        <th style="width: 10mm;">Vol</th>
        <th style="width: 15mm;">SATUAN</th>
        <th style="width: 45mm;">NAMA PENERIMA</th>
    </tr>
    </thead>
    <tbody>
    @foreach($potongan as $offset => $item)
        <tr>
            <td class="mid">{{ $nomorAwal + $offset + 1 }}</td>
            <td>{{ $item['nama_barang'] ?? '-' }}</td>
            <td>{{ $item['merk_tipe'] ?? '-' }}</td>
            <td class="mid">{{ $item['kode_barang'] }}</td>
            <td class="mid">{{ $item['tanggal_perolehan'] ?? '-' }}</td>
            <td class="mid">{{ $item['bulan_perolehan'] ?? '-' }}</td>
            <td class="mid">{{ $item['tahun_perolehan'] }}</td>
            <td class="mid">{{ $item['volume_pengadaan'] ?? $item['volume'] }}</td>
            <td class="mid">{{ $item['satuan'] ?: '-' }}</td>
            <td style="text-align: left;">Rp. {{ number_format($item['harga_satuan'], 0, ',', '.') }}</td>
            <td style="text-align: left;">{{ $item['disalurkan'] ? ($item['lokasi'] ?: '-') : '-' }}</td>
            <td class="mid">{{ $item['volume'] }}</td>
            <td class="mid">{{ $item['satuan'] ?: '-' }}</td>
            <td>{{ $item['disalurkan'] ? ($item['penerima'] ?: '-') : '-' }}</td>
            <td class="mid">{{ $item['nomor_register'] }}</td>
            <td>{{ $item['disalurkan'] ? ($item['keterangan'] ?: '') : 'Belum Disalurkan / Dikembalikan' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
@php($nomorAwal += count($potongan))
@empty
{{-- Tanpa data tabel tetap dicetak berisi header saja; acuan juga begitu
     (`buku_salur_pdf.php:340-356`) dan tidak menambah baris kosong. --}}
<table>
<thead>
    <tr>
        <th rowspan="2" style="width: 8mm;">NO</th>
        <th rowspan="2" style="width: 35mm;">NAMA BARANG</th>
        <th rowspan="2" style="width: 25mm;">MERK/TIPE</th>
        <th rowspan="2" style="width: 28mm;">KODE BARANG</th>
        <th colspan="6">PENGADAAN</th>
        <th colspan="4">PENYALURAN</th>
        <th rowspan="2" style="width: 18mm;">NO. REG</th>
        <th rowspan="2" style="width: 31mm;">KETERANGAN</th>
    </tr>
    <tr>
        <th style="width: 8mm;">TGL</th>
        <th style="width: 8mm;">BLN</th>
        <th style="width: 10mm;">THN</th>
        <th style="width: 10mm;">Vol</th>
        <th style="width: 15mm;">SATUAN</th>
        <th style="width: 27mm;">HARGA SATUAN</th>
        <th style="width: 27mm;">LOKASI</th>
        <th style="width: 10mm;">Vol</th>
        <th style="width: 15mm;">SATUAN</th>
        <th style="width: 45mm;">NAMA PENERIMA</th>
    </tr>
</thead>
    <tbody></tbody>
</table>
@endforelse

</body>
</html>
