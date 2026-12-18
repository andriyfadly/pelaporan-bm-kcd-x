{{--
    Label aset 2-up, mengikuti cetak_label.php acuan: kode lokasi 11.01.32.{wilayah}.000001.{sub}.{tahun},
    kode barang + register 4 digit, uraian dari katalog kode barang, QR ke kartu barang.
--}}
@php
    $logoPath = $sekolah->logo_path;
    $logoFile = $logoPath ? storage_path('app/public/'.$logoPath) : null;
    $logoSrc = $logoFile && is_file($logoFile)
        ? 'data:'.mime_content_type($logoFile).';base64,'.base64_encode((string) file_get_contents($logoFile))
        : null;

    $kodeWilayah = trim((string) ($sekolah->kode_wilayah ?? '')) ?: '00';
    $kodeSub = str_pad(trim((string) ($sekolah->kode_sub_pengguna ?? '')) ?: '000001', 6, '0', STR_PAD_LEFT);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Label Aset — {{ $sekolah->nama_sekolah }}</title>
    <style>
        @page { size: 21.5cm 33cm portrait; margin: 0.7cm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 9px; color: #000; margin: 0; }
        table.label-row { width: 100%; border-collapse: collapse; page-break-inside: avoid; border-bottom: 1px dashed #000; }
        table.label-row td { width: 50%; vertical-align: top; padding: 4px; }
        table.label-row td + td { border-left: 1px dashed #000; }
        .label-box { height: 80px; border: 2px solid #000; display: table; width: 100%; overflow: hidden; }
        .label-box > div { display: table-cell; vertical-align: middle; }
        .label-logo { width: 68px; height: 76px; text-align: center; border-right: 2px solid #000; }
        .label-logo img { width: 61px; height: 68px; object-fit: contain; }
        .label-isi { padding: 5px; text-align: center; }
        .label-qr { width: 68px; height: 76px; text-align: center; border-left: 2px solid #000; }
        .label-qr img { width: 61px; height: 68px; object-fit: contain; }
        .kode1, .kode2 { font-size: 12px; margin: 0; }
        {{-- Acuan: `.garis` melebar 105% agar menembus padding 5px kotak isi
             dan menyambung ke garis tepi (`cetak_label.php:188`). --}}
        .garis { border-top: 2px solid #000; width: 105%; margin: 3px 0; }
        .uraian { font-size: 10px; line-height: 1.15; word-break: break-word; padding-top: 3px; }

        @media screen {
            body { background: #fff; padding: 16px; }
            table.label-row { max-width: 21.5cm; margin: 0 auto 12px; }
        }

        @media print {
            body { padding: 0; }
        }
    </style>
</head>
<body>
@foreach($units->chunk(2) as $pasangan)
    <table class="label-row">
        <tr>
            @foreach($pasangan as $unit)
                @php
                    $kode1 = sprintf('11.01.32.%s.000001.%s.%s', $kodeWilayah, $kodeSub, $unit->tahun_perolehan);
                    $kode2 = $unit->kode_barang.'.'.str_pad((string) (int) $unit->nomor_register, 4, '0', STR_PAD_LEFT);
                    $uraian = $label[$unit->id]['uraian'] ?? ($unit->nama_barang ?? '-');
                    $qrSvg = $label[$unit->id]['qr'] ?? null;
                @endphp
                <td>
                    <div class="label-box">
                        <div class="label-logo">
                            @if($logoSrc)
                                <img src="{{ $logoSrc }}" alt="Logo">
                            @endif
                        </div>
                        <div class="label-isi">
                            <div class="kode1">{{ $kode1 }}</div>
                            <div class="garis"></div>
                            <div class="kode2">{{ $kode2 }}</div>
                            <div class="garis"></div>
                            <div class="uraian">{{ $uraian }}</div>
                        </div>
                        <div class="label-qr">
                            @if($qrSvg)
                                <img src="data:image/svg+xml;base64,{{ base64_encode($qrSvg) }}" alt="QR {{ $unit->nomor_register }}">
                            @endif
                        </div>
                    </div>
                </td>
            @endforeach
            @if($pasangan->count() === 1)
                <td></td>
            @endif
        </tr>
    </table>
@endforeach

<script>
    window.addEventListener('load', function () {
        window.setTimeout(function () {
            window.print();
        }, 250);
    });
</script>
</body>
</html>
