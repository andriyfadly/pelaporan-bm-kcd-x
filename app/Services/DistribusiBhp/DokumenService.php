<?php

namespace App\Services\DistribusiBhp;

use App\Models\DistribusiBhp\Dokumen;
use App\Models\DistribusiBhp\Pengajuan;
use App\Models\Master\Sekolah;
use App\Models\User;
use App\Services\Master\PenugasanPegawaiService;
use App\Support\DistribusiBhp\Periode;
use App\Support\DistribusiBhp\SumberDana;
use App\Support\HariKerja;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Approval pengajuan BHP + auto-generation dokumen distribusi.
 *
 * Seluruh langkah berjalan dalam SATU transaction: ubah status, konversi
 * reservasi stok, dan pembuatan dokumen. Bila salah satu gagal, semuanya
 * rollback sehingga tidak ada approval setengah jalan.
 *
 * Lihat docs/requirements/workflow-distribusi-bhp.md.
 */
class DokumenService
{
    /** Dokumen transaksi yang dibuat bersama saat approval. */
    public const JENIS_OTOMATIS = [
        'nota_permintaan' => 'Nota Permintaan Barang',
        'surat_permintaan' => 'Surat Permintaan Barang',
        'surat_penyaluran' => 'Surat Perintah Penyaluran Barang',
        'bast' => 'Berita Acara Serah Terima',
        'bap' => 'Berita Acara Pemeriksaan',
        'buku_pengeluaran' => 'Buku Pengeluaran Barang',
        'buku_penyaluran' => 'Buku Penyaluran Barang',
    ];

    /** Stok opname dan dokumen yang belum ada pada pengajuan lama. */
    public const JENIS_TAMBAHAN = [
        'bast',
        'bap',
        'stok_opname',
        'buku_pengeluaran',
        'buku_penyaluran',
    ];

    public function __construct(
        private readonly StokService $stok,
        private readonly NomorDokumenService $nomor,
        private readonly LaporanService $laporan,
        private readonly PenugasanPegawaiService $pejabat,
    ) {}

    /**
     * @param  array<string,int>  $jumlahDisetujui  map detail_id => jumlah disetujui
     * @param  string|null  $reviewNotes  catatan reviewer, tersimpan atomic dengan approval
     */
    public function approveDanGenerate(Pengajuan $pengajuan, User $reviewer, array $jumlahDisetujui = [], ?string $reviewNotes = null): Pengajuan
    {
        return SumberDana::dengan($pengajuan->sumber_dana, fn () => DB::transaction(function () use ($pengajuan, $reviewer, $jumlahDisetujui, $reviewNotes) {
            // Kunci pengajuan DULU: gate pejabat dan generate nomor dokumen
            // bergantung pada tanggal & status yang tidak boleh berubah di
            // tengah transaksi (dua klik "Setujui" tidak boleh dua-duanya lolos).
            $terkunci = Pengajuan::whereKey($pengajuan->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->dokumen()->exists()) {
                throw new RuntimeException('Dokumen untuk pengajuan ini sudah pernah dibuat.');
            }

            // Koordinator divisi dibaca dari penugasan yang ditunjuk divisi.
            $terkunci->loadMissing('divisi');

            // Gate pejabat: tiga penandatangan wajib berlaku pada tanggal
            // pengajuan SEBELUM status/reservasi/dokumen berubah.
            $penandatangan = $this->pejabat->snapshotPenandatangan(
                (string) $terkunci->sekolah_id,
                ($terkunci->tanggal ?? now())->toDateString(),
            );

            // applyApprove TIDAK membuka transaction sendiri, sehingga seluruh
            // langkah (approve + generate dokumen) berada di satu transaction.
            $pengajuan = $this->stok->applyApprove($terkunci, $reviewer, $jumlahDisetujui);

            if ($reviewNotes !== null && trim($reviewNotes) !== '') {
                $pengajuan->update(['review_notes' => $reviewNotes]);
            }

            $tanggal = $pengajuan->tanggal ?: now();
            $tahun = (int) $tanggal->format('Y');
            $bulan = (int) $tanggal->format('n');

            // Koordinator divisi menandatangani Nota Permintaan sebagai
            // pemohon (acuan `lib/pdf-templates/nota-permintaan-barang.ts`).
            // Snapshot per tanggal dokumen supaya reprint tidak berubah saat
            // penugasan berganti.
            $koordinator = $this->pejabat->koordinatorDivisi(
                $pengajuan->divisi_id,
                (string) $pengajuan->sekolah_id,
                $tanggal->toDateString(),
            );

            if ($pengajuan->divisi_id && $koordinator === null) {
                throw new RuntimeException('Koordinator divisi belum terisi pada tanggal pengajuan. Lengkapi di menu Divisi sebelum approval.');
            }

            if ($pengajuan->divisi_id === null) {
                $pengajuan->loadMissing('pemohon');
                $koordinator = ['nama' => $pengajuan->pemohon?->name, 'nip' => null];
            }

            foreach (array_keys(self::JENIS_OTOMATIS) as $jenis) {
                if (in_array($jenis, ['buku_pengeluaran', 'buku_penyaluran'], true)) {
                    continue;
                }
                $nomor = $this->nomor->generate($jenis, $pengajuan->sumber_dana, $tahun, $bulan, (string) $pengajuan->sekolah_id);

                // Buku harus memakai nomor resmi sebelum snapshot pengeluaran dibuat.
                if ($jenis === 'nota_permintaan' && $pengajuan->nomor_pengajuan === null) {
                    $pengajuan->update(['nomor_pengajuan' => $nomor]);
                }

                $payload = [
                    'sumber_dana' => $pengajuan->sumber_dana,
                    'sekolah_id' => $pengajuan->sekolah_id,
                    'penandatangan' => $penandatangan,
                    'koordinator' => $koordinator,
                ];

                // Surat Permintaan mencetak posisi stok SEBELUM barang keluar.
                // Simpan di payload: reprint tidak boleh berubah setelah ada
                // pengeluaran lain pada tanggal yang sama.
                if ($jenis === 'surat_permintaan') {
                    $payload['items'] = $this->snapshotSuratPermintaan($pengajuan, $tanggal);
                }

                Dokumen::create([
                    'bhp_pengajuan_id' => $pengajuan->id,
                    'jenis' => $jenis,
                    'nomor' => $nomor,
                    'tanggal_titimangsa' => $tanggal,
                    'payload' => $payload,
                ]);
            }

            foreach (['buku_pengeluaran', 'buku_penyaluran'] as $jenis) {
                $this->generateTambahan($pengajuan, $jenis, $tanggal->toDateString());
            }

            return $pengajuan;
        }, 3));
    }

    /**
     * Generate satu dokumen tambahan (BAST, BAP, stok opname, buku) untuk
     * pengajuan yang sudah approved. Idempotent per jenis: memanggil ulang
     * mengembalikan dokumen yang sama (nomor tidak berubah).
     */
    public function generateTambahan(Pengajuan $pengajuan, string $jenis, ?string $tanggal = null): Dokumen
    {
        if (! in_array($jenis, self::JENIS_TAMBAHAN, true)) {
            throw new InvalidArgumentException("Jenis dokumen tambahan tidak dikenal: {$jenis}.");
        }

        return SumberDana::dengan($pengajuan->sumber_dana, fn () => DB::transaction(function () use ($pengajuan, $jenis, $tanggal) {
            $pengajuan = Pengajuan::whereKey($pengajuan->id)->lockForUpdate()->firstOrFail();
            $existing = $pengajuan->dokumen()->where('jenis', $jenis)->first();
            if ($existing) {
                // Dokumen lama bisa tersimpan tanpa snapshot items. Isi sekali
                // di jalur normal supaya reprint memakai angka yang sama.
                if (in_array($jenis, ['buku_pengeluaran', 'buku_penyaluran', 'surat_permintaan'], true)
                    && empty($existing->payload['items'])) {
                    $this->backfillItems($existing, $jenis);
                    $existing->refresh();
                }

                return $existing;
            }

            // Dokumen tambahan hanya untuk pengajuan yang sudah approved.
            if (! $pengajuan->isApproved()) {
                throw new RuntimeException('Dokumen tambahan hanya dapat dibuat untuk pengajuan yang sudah disetujui.');
            }

            $pengajuan->load('details.barang', 'dokumen', 'divisi');
            $tanggalObj = $tanggal ? Carbon::parse($tanggal) : ($pengajuan->tanggal ?: now());

            // Stok Opname adalah snapshot fisik: satu per sekolah per bulan.
            // Tanpa batas ini, dua pengajuan di bulan yang sama menghasilkan dua
            // snapshot berbeda untuk posisi stok yang sama.
            if ($jenis === 'stok_opname') {
                Sekolah::whereKey($pengajuan->sekolah_id)->lockForUpdate()->firstOrFail();
                if (HariKerja::libur($tanggalObj)) {
                    $saran = HariKerja::kerjaTerakhir($tanggalObj->year, $tanggalObj->month);
                    $alasan = HariKerja::namaLibur($tanggalObj);

                    throw new InvalidArgumentException(sprintf(
                        'Stok Opname tidak boleh bertanggal %s (%s). Hari kerja terakhir: %s.',
                        $tanggalObj->format('d/m/Y'),
                        $alasan ?: 'hari libur',
                        $saran->format('d/m/Y'),
                    ));
                }

                $bulanIni = Dokumen::query()
                    ->where('jenis', 'stok_opname')
                    ->whereYear('tanggal_titimangsa', $tanggalObj->year)
                    ->whereMonth('tanggal_titimangsa', $tanggalObj->month)
                    ->where(fn ($q) => $q->where('sekolah_id', $pengajuan->sekolah_id)
                        ->orWhereHas('pengajuan', fn ($p) => $p->where('sekolah_id', $pengajuan->sekolah_id)))
                    ->exists();

                if ($bulanIni) {
                    throw new InvalidArgumentException(sprintf(
                        'Stok Opname %02d/%d sudah dibuat untuk sekolah ini.',
                        $tanggalObj->month,
                        $tanggalObj->year,
                    ));
                }
            }

            return Dokumen::create([
                'bhp_pengajuan_id' => $pengajuan->id,
                'sekolah_id' => $pengajuan->sekolah_id,
                'jenis' => $jenis,
                'nomor' => $this->nomor->generate(
                    $jenis,
                    $pengajuan->sumber_dana,
                    (int) $tanggalObj->format('Y'),
                    (int) $tanggalObj->format('n'),
                    (string) $pengajuan->sekolah_id,
                ),
                'tanggal_titimangsa' => $tanggalObj,
                'payload' => $this->payloadFor($pengajuan, $jenis, $tanggalObj),
            ]);
        }, 3));
    }

    public function generateStokOpname(string $sekolahId, string $sumberDana, string $tanggal): Dokumen
    {
        return SumberDana::dengan($sumberDana, fn (): Dokumen => DB::transaction(function () use ($sekolahId, $sumberDana, $tanggal): Dokumen {
            Sekolah::whereKey($sekolahId)->lockForUpdate()->firstOrFail();
            $tanggalObj = Carbon::parse($tanggal);

            if (HariKerja::libur($tanggalObj)) {
                throw new InvalidArgumentException('Stok Opname hanya dapat dibuat pada hari kerja.');
            }

            $existing = Dokumen::where('jenis', 'stok_opname')
                ->whereYear('tanggal_titimangsa', $tanggalObj->year)
                ->whereMonth('tanggal_titimangsa', $tanggalObj->month)
                ->where(fn ($q) => $q->where('sekolah_id', $sekolahId)
                    ->orWhereHas('pengajuan', fn ($p) => $p->where('sekolah_id', $sekolahId)))
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            return Dokumen::create([
                'sekolah_id' => $sekolahId,
                'jenis' => 'stok_opname',
                'nomor' => $this->nomor->generate('stok_opname', $sumberDana, $tanggalObj->year, $tanggalObj->month, $sekolahId),
                'tanggal_titimangsa' => $tanggalObj,
                'payload' => [
                    'sumber_dana' => $sumberDana,
                    'sekolah_id' => $sekolahId,
                    'penandatangan' => $this->pejabat->snapshotPenandatangan($sekolahId, $tanggal),
                    'items' => $this->laporan->laporanStok($sumberDana, $sekolahId, Periode::sampaiTanggal($tanggal)),
                ],
            ]);
        }, 3));
    }

    /**
     * Snapshot baris Surat Permintaan: jumlah diminta/disetujui + posisi stok
     * sebelum barang pengajuan ini keluar, dihitung pada tanggal dokumen.
     *
     * @return array<int,array<string,mixed>>
     */
    private function snapshotSuratPermintaan(Pengajuan $pengajuan, Carbon $tanggal): array
    {
        $details = $pengajuan->details()->with('barang')->get();

        $rekap = $this->stok->rekapPerBarang(
            $details->pluck('barang')->filter()->unique('id'),
            (string) $pengajuan->sekolah_id,
            $tanggal->toDateString(),
        );

        // Stok sebelum keluar dihitung per BARANG, bukan per baris: barang yang
        // sama di dua baris keluar sekaligus, jadi jumlah disetujui seluruh
        // baris barang itu dikembalikan satu kali.
        $disetujuiPerBarang = $details
            ->groupBy('barang_id')
            ->map(fn ($rows): int => (int) $rows->sum('jumlah_disetujui'));

        return $details->map(function ($detail) use ($rekap, $disetujuiPerBarang): array {
            $id = (string) $detail->barang_id;

            return [
                'detail_id' => $detail->id,
                'barang_id' => $id,
                'jumlah_diminta' => (int) $detail->jumlah_diminta,
                'jumlah_disetujui' => (int) $detail->jumlah_disetujui,
                // Pengajuan ini sudah approved saat dokumen dibuat, jadi
                // jumlahnya ditambahkan kembali untuk mendapat posisi sebelum.
                'sisa_stok' => (int) ($rekap[$id]['tersedia'] ?? 0) + (int) ($disetujuiPerBarang[$id] ?? 0),
            ];
        })->all();
    }

    /**
     * @return array<string,mixed>
     */
    private function payloadFor(Pengajuan $pengajuan, string $jenis, Carbon $tanggalObj): array
    {
        $payload = [
            'sumber_dana' => $pengajuan->sumber_dana,
            'sekolah_id' => $pengajuan->sekolah_id,
            // Snapshot penandatangan per tanggal dokumen (bukan live lookup),
            // sehingga reprint tidak berubah ketika pejabat berganti.
            'penandatangan' => $this->pejabat->snapshotPenandatangan(
                (string) $pengajuan->sekolah_id,
                $tanggalObj->toDateString(),
            ),
            'koordinator' => $this->pejabat->koordinatorDivisi(
                $pengajuan->divisi_id,
                (string) $pengajuan->sekolah_id,
                $tanggalObj->toDateString(),
            ),
        ];

        if ($jenis === 'stok_opname') {
            $payload['items'] = $this->laporan->laporanStok(
                $pengajuan->sumber_dana,
                $pengajuan->sekolah_id,
                Periode::sampaiTanggal($tanggalObj->toDateString()),
            );
        } elseif (in_array($jenis, ['buku_pengeluaran', 'buku_penyaluran'], true)) {
            $payload['items'] = $this->itemsBuku($pengajuan, $jenis, $tanggalObj);
        }

        return $payload;
    }

    /**
     * Baris snapshot buku bulanan: seluruh transaksi approved pada bulan
     * tanggal dokumen, bukan hanya pengajuan pemilik dokumen.
     *
     * @return array<int,array<string,mixed>>
     */
    private function itemsBuku(Pengajuan $pengajuan, string $jenis, Carbon $tanggalObj): array
    {
        $items = $this->laporan->bukuPengeluaran(
            $pengajuan->sumber_dana,
            $pengajuan->sekolah_id,
            Periode::bulan((int) $tanggalObj->format('Y'), (int) $tanggalObj->format('n')),
        );

        if ($jenis !== 'buku_penyaluran') {
            return $items;
        }

        // Setiap baris buku bulanan merujuk BAST/SPPB milik pengajuannya sendiri.
        $pengajuans = Pengajuan::with('dokumen')
            ->where('sekolah_id', $pengajuan->sekolah_id)
            ->whereIn('id', array_column($items, 'pengajuan_id'))
            ->get()->keyBy('id');

        return array_map(function (array $item) use ($pengajuans): array {
            $dokumen = $pengajuans->get($item['pengajuan_id'])?->dokumen;
            $bast = $dokumen?->firstWhere('jenis', 'bast');
            $sppb = $dokumen?->firstWhere('jenis', 'surat_penyaluran');

            return [
                ...$item,
                'bast_tanggal' => $bast?->tanggal_titimangsa?->format('d-m-Y'),
                'bast_nomor' => $bast?->nomor,
                'sppb_tanggal' => $sppb?->tanggal_titimangsa?->format('d-m-Y'),
                'sppb_nomor' => $sppb?->nomor,
            ];
        }, $items);
    }

    /**
     * Isi `payload['items']` yang kosong pada dokumen lama tanpa mengubah
     * nomor/tanggal dokumen. Idempoten: dokumen yang sudah punya items tidak
     * disentuh.
     *
     * @return bool true bila payload diisi
     */
    public function backfillSuratPermintaan(Dokumen $dokumen): bool
    {
        return $this->backfillItems($dokumen, 'surat_permintaan');
    }

    /**
     * Seragamkan dokumen buku lama: isi `payload['items']` dengan snapshot
     * bulan penuh (bukan baris parsial pengajuan itu saja). Idempoten.
     */
    public function backfillItemsBuku(Dokumen $dokumen): bool
    {
        if (! in_array($dokumen->jenis, ['buku_pengeluaran', 'buku_penyaluran'], true)) {
            return false;
        }

        return $this->backfillItems($dokumen, $dokumen->jenis);
    }

    private function backfillItems(Dokumen $dokumen, string $jenis): bool
    {
        return SumberDana::dengan($dokumen->sumber_dana, function () use ($dokumen, $jenis): bool {
            $pengajuan = $dokumen->pengajuan;

            if ($pengajuan === null || ! empty($dokumen->payload['items'])) {
                return false;
            }

            $pengajuan->loadMissing('details.barang', 'dokumen', 'divisi');
            $tanggal = $dokumen->tanggal_titimangsa
                ? Carbon::parse($dokumen->tanggal_titimangsa)
                : ($pengajuan->tanggal ?: now());

            $payload = $dokumen->payload ?? [];
            $payload['items'] = $jenis === 'surat_permintaan'
                ? $this->snapshotSuratPermintaan($pengajuan, $tanggal)
                : $this->itemsBuku($pengajuan, $jenis, $tanggal);

            $dokumen->update(['payload' => $payload]);

            return true;
        });
    }
}
