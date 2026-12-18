{{--
    Tanda tangan dua kolom. Dipakai BAST dan Berita Acara Pengembalian.
    Parameter: $kiri = ['label' => ..., 'nama' => ..., 'nip' => ...], $kanan idem,
    $tinggiTtd = tinggi area tanda tangan (default 27 mm untuk BAST;
    pengembalian 22 mm karena acuan memakai empat baris kosong, bukan lima).
--}}
<table class="ttd">
    <tr>
        <td class="ttd-kolom" style="width: 50%;">
            <div class="ttd-label">{{ $kiri['label'] ?? '' }}</div>
            <div class="ttd-ruang"></div>
            <div class="ttd-nama">{{ $kiri['nama'] ?? '-' }}</div>
            <div class="ttd-nip">NIP. {{ ($kiri['nip'] ?? null) ?: '-' }}</div>
        </td>
        <td class="ttd-jarak"></td>
        <td class="ttd-kolom" style="width: 40%;">
            <div class="ttd-label">{{ $kanan['label'] ?? '' }}</div>
            <div class="ttd-ruang"></div>
            <div class="ttd-nama">{{ $kanan['nama'] ?? '-' }}</div>
            <div class="ttd-nip">NIP. {{ ($kanan['nip'] ?? null) ?: '-' }}</div>
        </td>
    </tr>
</table>
<style>
    table.ttd { width: 100%; border-collapse: collapse; margin-top: 6px; page-break-inside: avoid; }
    table.ttd td { vertical-align: top; padding: 0; }
    .ttd-kolom { text-align: center; }
    .ttd-jarak { width: 10%; }
    .ttd-label { font-weight: bold; }
    .ttd-ruang { height: {{ $tinggiTtd ?? '27mm' }}; }
    .ttd-nama { font-weight: bold; }
</style>
