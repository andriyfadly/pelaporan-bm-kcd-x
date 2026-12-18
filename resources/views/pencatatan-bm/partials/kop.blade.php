{{--
    Kop surat dokumen inventaris, sama untuk BAST, Pakta Integritas, Berita Acara
    Pengembalian, dan Surat Permohonan. Teks provinsi/dinas mengikuti acuan
    (hardcoded), sedangkan identitas sekolah diambil dari snapshot payload.
--}}
@php
    // Varian `kir` mengikuti `cetak_kir.php:133-140`: nama sekolah 16 pt.
    $varian = $varian ?? 'umum';
    // Jarak setelah garis kop: BAST/Pakta/Pengembalian Ln(1), surat Ln(4),
    // KIR SetY(y+6). Parameter ini yang membuat dokumen tidak melayang.
    $jarakBawah = $jarakBawah ?? '12pt';

    // Logo unggahan sekolah (data_kop.php) menang; tanpa itu pakai logo provinsi.
    $logoSrc = null;
    $logoPath = $sekolah['logo_path'] ?? null;

    if (is_string($logoPath) && $logoPath !== '' && is_file(storage_path('app/public/'.$logoPath))) {
        $logoSrc = 'data:image/png;base64,'.base64_encode((string) file_get_contents(storage_path('app/public/'.$logoPath)));
    } elseif (is_file(public_path('images/logo-jabar.png'))) {
        $logoSrc = 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('images/logo-jabar.png')));
    }

    $namaSekolah = mb_strtoupper((string) ($sekolah['nama_sekolah'] ?? '-'));
    $alamat = trim((string) ($sekolah['alamat'] ?? ''));
    $email = trim((string) ($sekolah['email'] ?? ''));
    $kota = mb_strtoupper(trim((string) ($sekolah['kota_kab'] ?? '')));
    $kodePos = trim((string) ($sekolah['kode_pos'] ?? ''));
@endphp
<table class="kop">
    <tr>
        <td class="kop-logo">
            @if($logoSrc)
                <img src="{{ $logoSrc }}" alt="Logo Jawa Barat">
            @endif
        </td>
        <td class="kop-teks">
            <div class="kop-baris">PEMERINTAH DAERAH PROVINSI JAWA BARAT</div>
            <div class="kop-baris">DINAS PENDIDIKAN</div>
            <div class="kop-baris">CABANG DINAS PENDIDIKAN WILAYAH X</div>
            <div class="kop-sekolah {{ $varian === 'kir' ? 'kop-sekolah-kir' : '' }}">{{ $namaSekolah }}</div>
            <div class="kop-kontak">
                {{ $alamat }}@if($email !== '') &nbsp; Email: {{ $email }}@endif
            </div>
            <div class="kop-kota">{{ $kota }}@if($kodePos !== '') - {{ $kodePos }}@endif</div>
        </td>
    </tr>
</table>
<div class="kop-garis-atas"></div>
<div class="kop-garis-bawah" style="margin-bottom: {{ $jarakBawah }};"></div>
<style>
    table.kop { width: 100%; border-collapse: collapse; }
    table.kop td { vertical-align: middle; padding: 0; }
    .kop-logo { width: 15%; text-align: center; }
    .kop-logo img { height: 22mm; }
    .kop-teks { width: 85%; text-align: center; line-height: 1.15; }
    {{-- Acuan mencetak kop lewat TCPDF (`Npx` ≡ `Npt`): baris provinsi/dinas/
         cabang 14 pt, nama sekolah 14 pt tebal, alamat + kota 10 pt
         (`bast_pdf.php:346-355`). DomPDF membaca `px` sebagai 1/96 inci, jadi
         nilai itu ditulis `pt` supaya ukurannya sama. --}}
    .kop-baris { font-size: 14pt; }
    .kop-sekolah { font-size: 14pt; font-weight: bold; }
    /* Kop KIR acuan memberi nama sekolah 16 pt (`cetak_kir.php:136`). */
    .kop-sekolah-kir { font-size: 16pt; }
    .kop-kontak { font-size: 10pt; }
    .kop-kota { font-size: 10pt; font-weight: bold; }
    /* Dua garis kop: tebal di atas, tipis di bawah (TCPDF 2.1 px / 0.8 px ≡ pt). */
    .kop-garis-atas { border-top: 2.1pt solid #000; margin-top: 6pt; }
    .kop-garis-bawah { border-top: 0.8pt solid #000; margin-top: 1pt; }
</style>
