<?php

namespace App\Services\PencatatanBm;

use App\Models\Master\KodeBarang;
use App\Models\PencatatanBm\InventarisRegisterSequence;
use App\Models\PencatatanBm\InventarisUnit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pendaftaran unit inventaris di luar sinkronisasi realisasi (input manual dan
 * impor Excel), mengikuti alur aplikasi acuan: satu baris barang dengan volume N
 * melahirkan N unit, masing-masing dengan nomor register sendiri.
 *
 * Katalog kode barang hanya dipakai sebagai nilai default; kode yang belum ada
 * di katalog tetap boleh didaftarkan seperti pada aplikasi acuan.
 */
class PendaftaranInventarisService
{
    /**
     * Acuan memisahkan `data_barang.keadaan_barang` (keadaan saat dibeli, satu
     * nilai per baris) dari `kondisi_barang_detail.kondisi` (rincian per unit).
     * Input manual dan impor sama-sama melahirkan rincian `B`
     * (`import_barang.php:398-405`), sedangkan impor tidak menulis rincian sama
     * sekali sehingga unit tersisa memakai sentinel `-`.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, InventarisUnit>
     */
    public function daftarkan(string $sekolahId, array $data, bool $dariImpor = false): array
    {
        $volume = max(1, (int) ($data['volume'] ?? 1));
        $kode = trim((string) $data['kode_barang']);
        $pembelianId = (string) Str::uuid();
        $keadaan = (string) ($data['keadaan_perolehan'] ?? $data['kondisi'] ?? 'B');
        $kondisi = $dariImpor ? InventarisUnit::KONDISI_BELUM_DISET : 'B';

        $katalog = KodeBarang::where('kode_barang', $kode)->first();

        $tanggal = ! empty($data['tanggal_perolehan'])
            ? Carbon::parse($data['tanggal_perolehan'])
            : now();

        $harga = (float) ($data['harga_satuan'] ?? 0);
        $namaBarang = trim((string) ($data['nama_barang'] ?? ''));
        $satuan = trim((string) ($data['satuan'] ?? ''));
        $tahun = (int) $tanggal->year;

        return DB::transaction(function () use ($sekolahId, $data, $volume, $kode, $katalog, $tanggal, $tahun, $harga, $namaBarang, $satuan, $pembelianId, $keadaan, $kondisi): array {
            $unit = [];

            for ($i = 0; $i < $volume; $i++) {
                $unit[] = InventarisUnit::create([
                    'sekolah_id' => $sekolahId,
                    'realisasi_id' => null,
                    'pembelian_id' => $pembelianId,
                    'unit_index' => null,
                    'kode_barang' => $kode,
                    'nomor_register' => InventarisRegisterSequence::alokasi($sekolahId, $kode, $tahun),
                    'nama_barang' => $namaBarang !== '' ? $namaBarang : $katalog?->uraian,
                    'jenis_aset' => $data['jenis_aset'] ?? $katalog?->jenis_aset,
                    'merk_tipe' => $data['merk_tipe'] ?? null,
                    'bahan' => $data['bahan'] ?? null,
                    'no_sertifikat' => $data['no_sertifikat'] ?? null,
                    'ukuran_bangunan' => $data['ukuran_bangunan'] ?? null,
                    'satuan' => $satuan !== '' ? $satuan : ($katalog?->satuan ?: 'Unit'),
                    'tanggal_perolehan' => $tanggal,
                    'bulan_perolehan' => $tanggal->month,
                    'tahun_perolehan' => $tanggal->year,
                    'harga_satuan' => $harga,
                    'nilai_perolehan_unit' => $harga,
                    'asal_perolehan' => $data['asal_perolehan'] ?? null,
                    'kondisi' => $kondisi,
                    'keadaan_perolehan' => $keadaan,
                    'keterangan' => $data['keterangan'] ?? null,
                ]);
            }

            return $unit;
        });
    }
}
