<?php

namespace App\Http\Controllers\PencatatanBm;

use App\Http\Controllers\Concerns\ResolvesSekolah;
use App\Http\Controllers\Controller;
use App\Models\Master\Sekolah;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\PencatatanBm\Mutasi;
use App\Services\PencatatanBm\DokumenInventarisService;
use App\Support\NormalisasiTeks;
use App\Support\PencatatanBm\KelompokPengadaan;
use App\Support\RentangRegister;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rekap penyaluran PDF, persis `buku_salur_pdf.php` acuan: 16 kolom dua baris
 * header, satu baris per unit disalurkan.
 */
class RekapPenyaluranController extends Controller
{
    use ResolvesSekolah;

    public function __construct(
        private readonly DokumenInventarisService $dokumen,
    ) {}

    public function unduh(Request $request): Response
    {
        $sekolahId = $this->resolveSekolahIdWajib($request);
        $filter = (string) $request->input('filter', 'semua');

        $query = $this->query($sekolahId);

        if ($filter === 'tahun_sumber') {
            $tahun = $request->input('tahun');

            if (blank($tahun)) {
                throw ValidationException::withMessages([
                    'tahun' => 'Harap pilih Tahun terlebih dahulu!',
                ]);
            }

            $asal = array_filter((array) $request->input('asal', []));

            if ($asal === []) {
                throw ValidationException::withMessages([
                    'asal' => 'Harap centang minimal satu Sumber Perolehan!',
                ]);
            }

            $query->where('tahun_perolehan', (int) $tahun)->whereIn('asal_perolehan', $asal);
        }

        $units = $query->get();

        // Acuan (`buku_salur_pdf.php:317`) tidak menyaring ruangan: seluruh
        // baris tetap tercetak, hanya diurutkan lokasi A-Z lalu nomor reg.
        $urutkanLokasi = $filter === 'ruang' || $request->input('berdasarkan_ruang') === 'ya';

        $sekolah = Sekolah::findOrFail($sekolahId);
        $tanggalCetak = now()->toDateString();

        $pdf = Pdf::loadView('pencatatan-bm.rekap-penyaluran', [
            'judul' => 'Rekap Penyaluran Belanja Modal',
            'sekolah' => $sekolah,
            'units' => $units,
            'rincian' => $this->rincian($units, $urutkanLokasi),
            'pejabat' => $this->dokumen->pejabat($sekolahId, $tanggalCetak),
            'labelJabatan' => $this->dokumen->labelPenandatangan($sekolahId),
        ])->setPaper([0, 0, 935.43, 609.45], 'landscape');

        return $pdf->stream('rekap_penyaluran_'.$sekolahId.'.pdf');
    }

    /** @return Builder<InventarisUnit> */
    private function query(string $sekolahId): Builder
    {
        // Acuan mengurutkan tahun, bulan, lalu tanggal perolehan
        // (`buku_salur_pdf.php:143-146`); nomor register jadi penentu terakhir
        // supaya urutan tetap deterministik di dalam satu tanggal.
        return InventarisUnit::query()
            ->with(['ruang:id,nama_ruang', 'pegawai:id,nama_lengkap'])
            ->where('sekolah_id', $sekolahId)
            ->whereIn('status', [InventarisUnit::STATUS_AKTIF, InventarisUnit::STATUS_DIKEMBALIKAN])
            ->orderBy('tahun_perolehan')
            ->orderBy('bulan_perolehan')
            ->orderBy('tanggal_perolehan')
            ->orderBy('nomor_register');
    }

    /**
     * Baris tersalurkan per unit + baris blok register yang belum disalurkan,
     * sama seperti `buku_salur_pdf.php:245-300`.
     *
     * @param  Collection<int, InventarisUnit>  $units
     * @return array<int, array<string, mixed>>
     */
    private function rincian(Collection $units, bool $urutkanLokasi): array
    {
        // Vol PENGADAAN acuan = `data_barang.volume`, yaitu jumlah unit satu
        // batch pembelian; Vol PENYALURAN tetap 1 karena satu baris = satu unit.
        $perBatch = $units->groupBy(fn (InventarisUnit $unit): string => KelompokPengadaan::kunci($unit));
        $volumePengadaan = $perBatch->map(fn (Collection $kelompok): int => $kelompok->count());

        // Acuan membaca `penyaluran.keterangan`; padanannya baris mutasi
        // ber-jenis penyaluran, bukan kolom keterangan aset.
        $keterangan = $this->keteranganPenyaluran($units);

        // Acuan mencetak baris tersalurkan lalu baris blok "belum disalurkan"
        // untuk batch yang sama, bukan menggumpalkan semua blok di akhir
        // (`buku_salur_pdf.php:245-300`).
        $baris = [];

        foreach ($perBatch as $kelompok) {
            $tersalur = $kelompok
                ->filter(fn (InventarisUnit $unit): bool => $unit->ruang_id !== null || $unit->pegawai_id !== null)
                ->sortBy(fn (InventarisUnit $unit): int => (int) $unit->nomor_register)
                ->values();

            foreach ($tersalur as $unit) {
                $baris[] = [
                    'kode_barang' => $unit->kode_barang,
                    'nama_barang' => $unit->nama_barang,
                    // Acuan mencetak merek dengan `ucwords(strtolower(...))`
                    // (`buku_salur_pdf.php:187`).
                    'merk_tipe' => ucwords(mb_strtolower(trim((string) $unit->merk_tipe))),
                    // Acuan mencetak kolom TGL sebagai nomor hari, bukan tanggal penuh
                    // (`buku_salur_pdf.php:230`).
                    'tanggal_perolehan' => $unit->tanggal_perolehan?->day,
                    'bulan_perolehan' => $unit->bulan_perolehan,
                    'tahun_perolehan' => $unit->tahun_perolehan,
                    'volume' => 1,
                    'volume_pengadaan' => $volumePengadaan[KelompokPengadaan::kunci($unit)] ?? 1,
                    'satuan' => $unit->satuan,
                    'harga_satuan' => (float) $unit->harga_satuan,
                    'lokasi' => $unit->ruang?->nama_ruang,
                    // Acuan menormalkan nama penerima lewat `formatNamaGelar()`:
                    // Title Case + ejaan gelar (`buku_salur_pdf.php:14-21,228`).
                    'penerima' => NormalisasiTeks::namaPegawai((string) $unit->pegawai?->nama_lengkap),
                    'nomor_register' => $unit->nomor_register,
                    'keterangan' => $keterangan[$unit->id] ?? '',
                    'disalurkan' => true,
                    '_lokasi' => mb_strtoupper(trim((string) $unit->ruang?->nama_ruang)),
                    '_sort_key' => (int) $unit->nomor_register,
                ];
            }

            // Sisa batch ini yang belum disalurkan, per blok register berurutan,
            // dengan LOKASI/PENERIMA '-' dan keterangan tetap.
            $sisa = $kelompok
                ->filter(fn (InventarisUnit $unit): bool => $unit->ruang_id === null && $unit->pegawai_id === null)
                ->sortBy(fn (InventarisUnit $unit): int => (int) $unit->nomor_register)
                ->values();

            foreach (RentangRegister::potongRun($sisa) as $blok) {
                /** @var InventarisUnit $acuan */
                $acuan = $blok->first();
                $awal = (int) $acuan->nomor_register;

                $baris[] = [
                    'kode_barang' => $acuan->kode_barang,
                    'nama_barang' => $acuan->nama_barang,
                    'merk_tipe' => ucwords(mb_strtolower(trim((string) $acuan->merk_tipe))),
                    'tanggal_perolehan' => $acuan->tanggal_perolehan?->day,
                    'bulan_perolehan' => $acuan->bulan_perolehan,
                    'tahun_perolehan' => $acuan->tahun_perolehan,
                    'volume' => $blok->count(),
                    'volume_pengadaan' => $volumePengadaan[KelompokPengadaan::kunci($acuan)] ?? $blok->count(),
                    'satuan' => $acuan->satuan,
                    'harga_satuan' => (float) $acuan->harga_satuan,
                    'lokasi' => null,
                    'penerima' => null,
                    'nomor_register' => RentangRegister::dari($blok->pluck('nomor_register')->all()),
                    'keterangan' => '',
                    'disalurkan' => false,
                    '_lokasi' => 'ZZZZ',
                    '_sort_key' => $awal,
                ];
            }
        }

        if ($urutkanLokasi) {
            usort($baris, static fn (array $a, array $b): int => [$a['_lokasi'], $a['_sort_key']] <=> [$b['_lokasi'], $b['_sort_key']]);
        }

        return array_map(static function (array $item): array {
            unset($item['_lokasi'], $item['_sort_key']);

            return $item;
        }, $baris);
    }

    /**
     * @param  Collection<int, InventarisUnit>  $units
     * @return array<string, string>
     */
    private function keteranganPenyaluran(Collection $units): array
    {
        return Mutasi::query()
            ->whereIn('inventaris_unit_id', $units->pluck('id')->all())
            ->where('jenis', 'penyaluran')
            ->orderBy('tanggal')
            ->orderBy('created_at')
            ->get(['inventaris_unit_id', 'keterangan'])
            ->reduce(function (array $peta, Mutasi $mutasi): array {
                $keterangan = trim((string) $mutasi->keterangan);

                if ($keterangan !== '') {
                    $peta[$mutasi->inventaris_unit_id] = $keterangan;
                }

                return $peta;
            }, []);
    }
}
