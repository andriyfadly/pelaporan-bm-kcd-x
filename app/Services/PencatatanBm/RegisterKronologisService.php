<?php

namespace App\Services\PencatatanBm;

use App\Models\Master\Sekolah;
use App\Models\PencatatanBm\InventarisRegisterSequence;
use App\Models\PencatatanBm\InventarisUnit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menyusun ulang nomor register inventaris secara kronologis, meniru
 * `urutkanUlangRegister()` acuan (`import_barang.php:24-58`): urut tahun, bulan,
 * tanggal, lalu id; nomor mulai `001` per (kode_barang, tahun_perolehan).
 *
 * Dipanggil pada setiap buka daftar barang, setelah hapus, dan saat volume
 * berubah. Nomor di dalam dokumen lama adalah snapshot dan tidak ikut berubah.
 */
class RegisterKronologisService
{
    /** Nomor sementara fase 1; di atas jangkauan final dan unik per sekolah. */
    private const DASAR_SEMENTARA = 900000;

    public function susunUlang(string $sekolahId): void
    {
        $unit = InventarisUnit::query()
            ->where('sekolah_id', $sekolahId)
            ->orderBy('kode_barang')
            ->orderBy('tahun_perolehan')
            ->orderBy('bulan_perolehan')
            ->orderBy('tanggal_perolehan')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'kode_barang', 'tahun_perolehan', 'nomor_register', 'status']);

        if ($unit->isEmpty()) {
            return;
        }

        $final = $this->nomorFinal($unit);

        // Fast path: halaman daftar adalah GET, jadi jangan menulis/locking bila
        // semua nomor sudah sesuai. Nol selisih = nol transaksi.
        if ($this->sudahSesuai($unit, $final)) {
            return;
        }

        DB::transaction(function () use ($sekolahId, $unit, $final): void {
            // Mutex yang sama dengan penomoran dokumen, supaya urutan lock
            // konsisten dan tidak deadlock dengan penerbitan dokumen.
            Sekolah::whereKey($sekolahId)->lockForUpdate()->first();

            // Fase 1: seluruh unit (termasuk yang terhapus) dapat nomor sementara
            // unik per sekolah. Tanpa ini, unique index (sekolah, kode, tahun,
            // register) akan bentrok saat dua unit bertukar nomor dalam transaksi.
            foreach ($unit->values() as $i => $baris) {
                InventarisUnit::whereKey($baris->id)->update([
                    'nomor_register' => str_pad((string) (self::DASAR_SEMENTARA + $i), 6, '0', STR_PAD_LEFT),
                ]);
            }

            // Fase 2: nomor final hanya untuk unit aktif; unit terhapus tetap di
            // nomor sementara dan tidak pernah tampil.
            foreach ($final as $id => $nomor) {
                InventarisUnit::whereKey($id)->update(['nomor_register' => $nomor]);
            }

            $this->sinkronkanSequence($sekolahId, $final, $unit);
        });
    }

    /**
     * Nomor yang seharusnya untuk setiap unit aktif.
     *
     * @param  Collection<int, InventarisUnit>  $unit  urut kronologis
     * @return array<string, string> id unit => nomor 3 digit
     */
    private function nomorFinal(Collection $unit): array
    {
        $hasil = [];
        $urutan = [];

        foreach ($unit as $baris) {
            if (! $this->aktif($baris)) {
                continue;
            }

            $kunci = $baris->kode_barang.'|'.$baris->tahun_perolehan;
            $urutan[$kunci] = ($urutan[$kunci] ?? 0) + 1;

            $hasil[$baris->id] = str_pad((string) $urutan[$kunci], 3, '0', STR_PAD_LEFT);
        }

        return $hasil;
    }

    /**
     * @param  Collection<int, InventarisUnit>  $unit
     * @param  array<string, string>  $final
     */
    private function sudahSesuai(Collection $unit, array $final): bool
    {
        foreach ($unit as $baris) {
            $seharusnya = $final[$baris->id] ?? null;

            if ($seharusnya !== null && $baris->nomor_register !== $seharusnya) {
                return false;
            }
        }

        return true;
    }

    /**
     * Sequence harus menunjuk nomor berikutnya supaya pendaftaran baru tidak
     * menabrak nomor hasil penyusunan ulang.
     *
     * @param  array<string, string>  $final
     * @param  Collection<int, InventarisUnit>  $unit
     */
    private function sinkronkanSequence(string $sekolahId, array $final, Collection $unit): void
    {
        /** @var array<string, array{kode: string, tahun: int, jumlah: int}> $perKunci */
        $perKunci = [];

        foreach ($unit as $baris) {
            if (! isset($final[$baris->id])) {
                continue;
            }

            $kunci = $baris->kode_barang.'|'.$baris->tahun_perolehan;
            $perKunci[$kunci] ??= [
                'kode' => $baris->kode_barang,
                'tahun' => (int) $baris->tahun_perolehan,
                'jumlah' => 0,
            ];
            $perKunci[$kunci]['jumlah']++;
        }

        foreach ($perKunci as $data) {
            InventarisRegisterSequence::query()->updateOrCreate(
                [
                    'sekolah_id' => $sekolahId,
                    'kode_barang' => $data['kode'],
                    'tahun' => $data['tahun'],
                ],
                ['next_number' => $data['jumlah'] + 1],
            );
        }
    }

    private function aktif(InventarisUnit $unit): bool
    {
        return ! in_array($unit->status, [
            InventarisUnit::STATUS_DIHAPUS_MANUAL,
            InventarisUnit::STATUS_DIHAPUS_KOREKSI,
        ], true);
    }
}
