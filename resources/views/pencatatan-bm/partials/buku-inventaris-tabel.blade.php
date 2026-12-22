{{--
    Satu potongan tabel Buku Inventaris. Dipanggil berulang oleh
    `buku-inventaris.blade.php` per kelompok baris dari
    `App\Support\PencatatanBm\PecahBarisPdf`.

    `$pindahHalaman` wajib `true` untuk potongan kedua dan seterusnya; tanpa
    pemisah halaman DomPDF mengulang `<thead>` di tengah halaman.

    Parameter: `$potongan` (array baris), `$nomorAwal` (nomor urut terakhir
    sebelum potongan ini), `$pindahHalaman` (bool).
--}}
<table class="main" @if($pindahHalaman) style="page-break-before: always;" @endif>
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
    <tr>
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
    <tr>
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
    @foreach($potongan as $offset => $item)
        @php($unit = $item['unit'])
        <tr>
            <td class="mid">{{ $nomorAwal + $offset + 1 }}</td>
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
            <td class="nominal">{{ (float) $unit->harga_satuan > 0 ? number_format((float) $unit->harga_satuan, 0, ',', '.') : '' }}</td>
            <td>{{ $unit->keterangan }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
