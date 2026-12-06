@php
    // Acuan membaca `kode_barang.jenis_aset` (`salur.php:144`), bukan salinan
    // pada baris barang.
    $rekeningAset = $unit->katalog?->jenis_aset ?? $unit->jenis_aset;
    $register = str_pad((string) ((int) ltrim((string) $unit->nomor_register, '0')), 3, '0', STR_PAD_LEFT);
    $fotoData = null;

    if ($unit->foto_path) {
        $fotoFullPath = storage_path('app/public/'.$unit->foto_path);
        if (is_file($fotoFullPath)) {
            $ext = strtolower(pathinfo($fotoFullPath, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'png' => 'image/png',
                'webp' => 'image/webp',
                default => 'image/jpeg',
            };
            $fotoData = 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($fotoFullPath));
        }
    }

@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kartu Barang — {{ $register }}</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 16px;
            background: #f1f5f9;
            color: #0f172a;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }
        .kartu {
            max-width: 720px;
            margin: 0 auto;
            background: #ffffff;
            border: 2px solid #0f172a;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.08);
        }
        .kop {
            padding: 18px 20px;
            text-align: center;
            border-bottom: 3px double #0f172a;
        }
        .kop .instansi {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            color: #475569;
        }
        .kop .sekolah {
            margin: 4px 0 2px;
            font-size: 18px;
            font-weight: 800;
            color: #0f172a;
        }
        .kop .alamat {
            margin: 0;
            font-size: 12px;
            color: #475569;
        }
        .kode-bar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 20px;
            background: #f8fafc;
            border-bottom: 1px solid #cbd5e1;
        }
        .kode-item .lbl {
            display: block;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
        }
        .kode-item .val {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 17px;
            font-weight: 800;
            color: #0f172a;
        }
        /* Acuan mencetak rekening selebar baris di bawah kode+register
           (`salur.php:144-147`). */
        .kode-rekening { flex-basis: 100%; }
        .kode-rekening .val { font-size: 18px; }
        .detail {
            padding: 16px 20px;
        }
        .detail table {
            width: 100%;
            border-collapse: collapse;
        }
        .detail tr {
            border-bottom: 1px solid #e2e8f0;
        }
        .detail tr:last-child {
            border-bottom: none;
        }
        .detail th {
            width: 38%;
            padding: 9px 8px 9px 0;
            text-align: left;
            font-size: 13px;
            font-weight: 600;
            color: #475569;
            vertical-align: top;
        }
        .detail td {
            padding: 9px 0;
            font-size: 14px;
            font-weight: 700;
            color: #0f172a;
            vertical-align: top;
        }
        .foto {
            padding: 18px 20px;
            text-align: center;
            background: #f8fafc;
            border-top: 1px solid #cbd5e1;
        }
        .foto img {
            max-width: 100%;
            max-height: 320px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            padding: 4px;
        }
        .foto-kosong {
            margin: 0;
            padding: 28px 12px;
            border: 1px dashed #94a3b8;
            border-radius: 8px;
            font-size: 13px;
            font-style: italic;
            color: #64748b;
        }
    </style>
</head>
<body>
    <main class="kartu">
        <header class="kop">
            <div class="instansi">Kartu Identitas Barang Inventaris</div>
            <h1 class="sekolah">{{ $unit->sekolah?->nama_sekolah ?? 'Satuan Pendidikan' }}</h1>
            @if($unit->sekolah?->alamat || $unit->sekolah?->kota_kab)
                <p class="alamat">
                    {{ trim(implode(' — ', array_filter([$unit->sekolah?->alamat, $unit->sekolah?->kota_kab]))) }}
                </p>
            @endif
        </header>

        <section class="kode-bar">
            <div class="kode-item">
                <span class="lbl">Kode Barang</span>
                <span class="val">{{ $unit->kode_barang }}</span>
            </div>
            <div class="kode-item">
                <span class="lbl">Register</span>
                <span class="val">{{ $register }}</span>
            </div>
            {{-- Acuan mencetak rekening aset di area kode, bukan sebagai baris
                 tabel (`salur.php:139-148`). --}}
            <div class="kode-item kode-rekening">
                <span class="lbl">Rekening Aset</span>
                <span class="val">{{ $rekeningAset ?: '-' }}</span>
            </div>
        </section>

        <section class="detail">
            <table>
                {{-- Lima baris acuan (`salur.php:139-160`). Acuan tidak
                     menampilkan kondisi maupun lokasi di halaman publik. --}}
                <tr>
                    <th>Nama Barang</th>
                    <td>{{ $unit->nama_barang ?? '-' }}</td>
                </tr>
                <tr>
                    <th>Type / Merk</th>
                    <td>{{ $unit->merk_tipe ?? '-' }}</td>
                </tr>
                <tr>
                    <th>Bulan Perolehan</th>
                    <td>{{ $unit->bulan_perolehan ?: '-' }}</td>
                </tr>
                <tr>
                    <th>Tahun Perolehan</th>
                    <td>{{ $unit->tahun_perolehan ?: '-' }}</td>
                </tr>
                <tr>
                    {{-- Acuan menempelkan " Tahun" tanpa cek kosong
                         (`salur.php:155-158`). --}}
                    <th>Umur Ekonomis</th>
                    <td>{{ $unit->katalog?->umur_ekonomis ?? '-' }} Tahun</td>
                </tr>
            </table>
        </section>

        <section class="foto">
            @if($fotoData)
                <img src="{{ $fotoData }}" alt="Foto {{ $unit->nama_barang ?? $unit->kode_barang }}">
            @else
                <p class="foto-kosong">Foto barang belum tersedia</p>
            @endif
        </section>
    </main>
</body>
</html>
