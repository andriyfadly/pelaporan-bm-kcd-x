<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }} — {{ $sekolah->nama_sekolah }}</title>
    <style>
        {{-- Acuan mencetak lewat TCPDF, yang memperlakukan `Npx` sama dengan
             `Npt` (1/72 inci): `pixelsToUnits()` dengan `imgscale = 1`. DomPDF
             memakai 1/96 inci, jadi nilai `px` acuan harus ditulis sebagai
             `pt` di sini agar ukuran tercetak identik (`cetak_sensus.php:63-81`). --}}
        @page { size: 330mm 215mm; margin: 15mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10pt; color: #000; margin: 0; }
        .judul { text-align: center; margin-bottom: 20pt; }
        .judul .b1 { font-size: 14pt; font-weight: bold; text-transform: uppercase; }
        .judul .b2 { font-size: 12pt; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; font-size: 10pt; }
        table tr { page-break-inside: avoid; }
        th, td { border: 1px solid #000; padding: 4pt; vertical-align: middle; }
        th { background-color: #f1f5f9; text-align: center; font-weight: bold; line-height: 22pt; }
        .mid { text-align: center; }
        .reg { font-family: 'Courier New', monospace; font-weight: bold; line-height: 28pt; }
        .merk { color: #555; font-size: 9pt; }
        .nama { font-weight: bold; }
        .kosong { text-align: center; padding: 8pt; }
    </style>
</head>
<body>
@php
    // Acuan (`cetak_sensus.php:47-56`) mencetak satu baris per baris
    // `penyaluran`: nomor register berupa rentang, VOL = jumlah unit batch itu.
    $kelompok = $units
        ->groupBy(fn ($unit): string => $unit->pegawai?->nama_lengkap ?: 'TIDAK TERIDENTIFIKASI')
        ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE)
        ->map(fn ($daftar) => $daftar
            ->groupBy(fn ($unit): string => \App\Support\PencatatanBm\KelompokPengadaan::kunci($unit)
                .'|'.($unit->ruang_id ?? '')
                .'|'.($unit->created_at?->format('Y-m-d H:i:s') ?? ''))
            ->map(fn ($grup): array => [
                'unit' => $grup->first(),
                'reg' => \App\Support\RentangRegister::dari($grup->pluck('nomor_register')->all()),
                'vol' => $grup->count(),
            ])
            ->values());

    // Nomor grup harus tetap urut antar-potongan tabel, jadi diberi nomor di
    // sini sebelum dipecah (bukan memakai indeks loop per potongan).
    $grupBernomor = $kelompok
        ->map(fn ($daftar, $nama) => ['nama' => (string) $nama, 'rows' => $daftar->all()])
        ->values()
        ->map(fn (array $satu, int $urutan) => ['nomor' => $urutan + 1] + $satu);

    // Pemecahan per grup (bukan per baris): `rowspan` nama pegawai tidak boleh
    // terputus di tengah tabel.
    $potonganSensus = \App\Support\PencatatanBm\PecahBarisPdf::kelompokkanGrup($grupBernomor->all());
@endphp

<div class="judul">
    <div class="b1">SENSUS BARANG MILIK DAERAH PERALATAN DAN MESIN</div>
    <div class="b2">{{ mb_strtoupper($sekolah->nama_sekolah) }}</div>
</div>
<br><br>

<table>
    <thead>
    <tr>
        <th style="width: 4%;">NO</th>
        <th style="width: 21%;">NAMA PEGAWAI</th>
        <th style="width: 14%;">NO. REGISTER</th>
        <th style="width: 35%;">BARANG / ASET</th>
        <th style="width: 14%;">LOKASI</th>
        <th style="width: 12%;">VOL/SATUAN</th>
    </tr>
    </thead>
    @forelse($potonganSensus as $indeksPotongan => $grupPotongan)
        @if(\App\Support\PencatatanBm\PecahBarisPdf::butuhPemisahHalaman($indeksPotongan))
            </table>
            <table>
        @endif
        @foreach($grupPotongan as $grupSatu)
            <tbody>
            @foreach($grupSatu['rows'] as $offset => $baris)
                <tr>
                    @if($offset === 0)
                        <td rowspan="{{ count($grupSatu['rows']) }}" class="mid">{{ $grupSatu['nomor'] }}</td>
                        <td rowspan="{{ count($grupSatu['rows']) }}" class="nama">{{ $grupSatu['nama'] }}</td>
                    @endif
                    <td class="mid reg">{{ $baris['reg'] ?: '-' }}</td>
                    <td>
                        <span class="nama">{{ $baris['unit']->nama_barang ?? '-' }}</span><br>
                        <span class="merk">{{ $baris['unit']->merk_tipe ?? '-' }} ({{ $baris['unit']->kode_barang }})</span>
                    </td>
                    <td class="mid">{{ $baris['unit']->ruang?->nama_ruang ?: '-' }}</td>
                    <td class="mid">{{ $baris['vol'] }} {{ $baris['unit']->satuan ?: 'Unit' }}</td>
                </tr>
            @endforeach
            </tbody>
        @endforeach
    @empty
        <tbody>
        <tr><td colspan="6" class="kosong">Tidak ada data penyerahan barang yang ditemukan.</td></tr>
        </tbody>
    @endforelse
</table>
</body>
</html>
