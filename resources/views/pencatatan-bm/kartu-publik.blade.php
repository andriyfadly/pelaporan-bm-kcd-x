@php
    $rekeningAset = $unit->jenis_aset ?? $unit->katalog?->jenis_aset;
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

    $labelKondisi = $kondisiList[$unit->kondisi] ?? $unit->kondisi ?? '-';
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
                <span class="lbl">No. Register</span>
                <span class="val">{{ $register }}</span>
            </div>
        </section>

        <section class="detail">
            <table>
                <tr>
                    <th>Nama Barang</th>
                    <td>{{ $unit->nama_barang ?? '-' }}</td>
                </tr>
                <tr>
                    <th>Merk / Tipe</th>
                    <td>{{ $unit->merk_tipe ?? '-' }}</td>
                </tr>
                <tr>
                    <th>Rekening Aset</th>
                    <td>{{ $rekeningAset ?: '-' }}</td>
                </tr>
                <tr>
                    <th>Bulan / Tahun Perolehan</th>
                    <td>{{ ($unit->bulan_perolehan ? $unit->bulan_perolehan.' / ' : '').$unit->tahun_perolehan }}</td>
                </tr>
                <tr>
                    <th>Umur Ekonomis</th>
                    <td>{{ $unit->katalog?->umur_ekonomis ? $unit->katalog->umur_ekonomis.' Tahun' : '-' }}</td>
                </tr>
                <tr>
                    <th>Kondisi</th>
                    <td>{{ $labelKondisi }}</td>
                </tr>
                <tr>
                    <th>Lokasi / Ruang</th>
                    <td>{{ $unit->ruang?->nama_ruang ?? 'Belum ditempatkan (Gudang)' }}</td>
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
