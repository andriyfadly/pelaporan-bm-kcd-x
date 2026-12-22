<?php

namespace App\Services\PencatatanBm;

use App\Models\Master\KodeBarang;
use App\Models\Master\Pegawai;
use App\Models\Master\Ruang;
use App\Models\Master\Sekolah;
use App\Models\PencatatanBm\Dokumen;
use App\Models\PencatatanBm\Foto;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\PencatatanBm\Mutasi;
use App\Services\Master\PenugasanPegawaiService;
use App\Support\BatasMemoriPdf;
use App\Support\NamaGelar;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Canvas;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Cetak dokumen inventaris. Data sekolah dan penandatangan dibaca dari master
 * data, lalu snapshot-nya disimpan di payload dokumen — cetak ulang tetap sama
 * setelah koreksi master.
 */
class DokumenInventarisService
{
    private const F4 = [0, 0, 609.45, 935.43];

    private const F4_LANDSCAPE = [0, 0, 935.43, 609.45];

    /** @var array<string, string> */
    private const VIEW = [
        'bast' => 'pencatatan-bm.bast',
        'fakta_integritas' => 'pencatatan-bm.fakta-integritas',
        'pengembalian' => 'pencatatan-bm.berita-acara-pengembalian',
        'surat_pengembalian' => 'pencatatan-bm.surat-pengembalian',
    ];

    public function __construct(
        private readonly QrLabelService $qr,
        private readonly PenugasanPegawaiService $penugasan,
        private readonly NomorDokumenInventarisService $nomor,
        private readonly NomorDokumenGuard $guard,
    ) {}

    /**
     * Kartu Inventaris Ruangan. Opsi penanda tangan mengikuti acuan
     * (`show_ks`/`show_wks`/`show_pb`/`show_pj`).
     *
     * @param  Collection<int, InventarisUnit>  $units
     * @param  array{show_ks?: bool, show_wks?: bool, show_pb?: bool, show_pj?: bool, tanggal?: string, penanggung_jawab?: ?string}  $opsi
     */
    public function kirRuang(Ruang $ruang, Collection $units, array $opsi = []): Response
    {
        $tanggal = $opsi['tanggal'] ?? now()->toDateString();
        $pj = ! empty($opsi['penanggung_jawab'])
            ? Pegawai::where('sekolah_id', $ruang->sekolah_id)->find($opsi['penanggung_jawab'])
            : null;

        // Kolom KET acuan membaca `penyaluran.keterangan` terakhir per unit
        // (`cetak_kir.php:105,249`).
        $keterangan = Mutasi::query()
            ->whereIn('inventaris_unit_id', $units->pluck('id')->all())
            ->where('jenis', 'penyaluran')
            ->orderBy('tanggal')
            ->orderBy('created_at')
            ->get(['inventaris_unit_id', 'keterangan'])
            ->mapWithKeys(fn (Mutasi $mutasi): array => [
                $mutasi->inventaris_unit_id => (string) ($mutasi->keterangan ?? ''),
            ])
            ->all();

        return $this->pdf('pencatatan-bm.kir', [
            'judul' => 'Kartu Inventaris Ruangan',
            'ruang' => $ruang,
            'units' => $units,
            'sekolah' => $ruang->sekolah,
            'pejabat' => $this->pejabat($ruang->sekolah_id, $tanggal),
            'labelJabatan' => $this->penugasan->labelPenandatangan((string) $ruang->sekolah_id),
            'opsi' => [
                'show_ks' => (bool) ($opsi['show_ks'] ?? false),
                'show_wks' => (bool) ($opsi['show_wks'] ?? false),
                'show_pb' => (bool) ($opsi['show_pb'] ?? false),
                'show_pj' => (bool) ($opsi['show_pj'] ?? false),
                'tanggal' => Carbon::parse($tanggal),
                'penanggung_jawab' => $pj,
                'keterangan' => $keterangan,
            ],
        ], self::F4_LANDSCAPE, 'landscape')->stream($this->namaFile('KIR', (string) $ruang->nama_ruang));
    }

    /**
     * @param  Collection<int, InventarisUnit>  $units
     */
    public function bukuInventaris(Sekolah $sekolah, Collection $units, int $tahun, ?string $tanggal = null): Response
    {
        // Laporan tabel lebar: 559 baris butuh ±250 MB, jadi batas memori
        // dinaikkan selama render saja (lihat `BatasMemoriPdf`).
        return BatasMemoriPdf::dengan(BatasMemoriPdf::LAPORAN_BESAR, function () use ($sekolah, $units, $tahun, $tanggal): Response {
            $pdf = $this->pdf('pencatatan-bm.buku-inventaris', [
                'judul' => 'Buku Inventaris',
                'tahun' => $tahun,
                'units' => $units,
                'sekolah' => $sekolah,
                // Acuan (`buku_inventaris_pdf.php:31-33`) membaca `kop_surat` hidup
                // saat cetak, bukan pejabat pada tanggal laporan.
                'pejabat' => $this->pejabat($sekolah->id),
                'labelJabatan' => $this->penugasan->labelPenandatangan((string) $sekolah->id),
                'tanggal' => Carbon::parse($tanggal ?? now()->toDateString()),
            ], self::F4_LANDSCAPE, 'landscape');

            // Ukur teks footer setelah jumlah halaman final tersedia.
            $pdf->render();

            $pdf->getDomPDF()->getCanvas()->page_script(function (int $halaman, int $total, Canvas $canvas): void {
                $teks = "Halaman {$halaman}/{$total}";
                $font = 'Helvetica-Oblique';
                $lebar = $canvas->get_text_width($teks, $font, 8);

                // Acuan `buku_inventaris_pdf.php:127-128`: footer 15 mm dari tepi
                // bawah; baseline teks sekitar 10 mm dari tepi.
                $canvas->text(($canvas->get_width() - $lebar) / 2, $canvas->get_height() - 32.75, $teks, $font, 8);
            });

            return $pdf->stream($this->namaFile('buku_inventaris'));
        });
    }

    /**
     * @param  Collection<int, InventarisUnit>  $units
     */
    public function sensus(Sekolah $sekolah, Collection $units, string $search = ''): Response
    {
        return BatasMemoriPdf::dengan(BatasMemoriPdf::LAPORAN_BESAR, fn (): Response => $this->pdf('pencatatan-bm.sensus', [
            'judul' => 'Sensus Aset',
            'units' => $units,
            'sekolah' => $sekolah,
            'search' => $search,
        ], self::F4_LANDSCAPE, 'landscape')
            ->stream($this->namaFile('Sensus_Barang_Milik_Daerah', now()->format('Ymd'))));
    }

    /**
     * @param  array<string, mixed>  $tambahan
     */
    /**
     * @param  array<string, mixed>  $tambahan
     */
    public function simpan(Dokumen $dokumen, ?string $view = null, array $tambahan = []): Dokumen
    {
        // Label jabatan penanda tangan dibekukan saat dokumen dibuat; koreksi
        // master jabatan setelahnya tidak boleh mengubah cetak ulang.
        $payload = $dokumen->payload ?? [];

        if (! isset($payload['labelJabatan'])) {
            $payload['labelJabatan'] = $this->penugasan->labelPenandatangan((string) $dokumen->sekolah_id);
            $dokumen->update(['payload' => $payload]);
        }

        $pdf = $this->pdf($view ?? $this->view($dokumen->jenis), array_merge([
            'judul' => $this->judul($dokumen->jenis),
            'dokumen' => $dokumen,
            'payload' => $payload,
            'sekolah' => $dokumen->sekolah,
            'pejabat' => $this->pejabatTersimpan($dokumen),
            'labelJabatan' => $payload['labelJabatan'],
        ], $tambahan), self::F4);

        $path = "inventaris/dokumen/{$dokumen->sekolah_id}/{$dokumen->jenis}-{$dokumen->id}.pdf";

        Storage::disk('local')->put($path, $pdf->output());

        $dokumen->update(['file_path' => $path]);

        return $dokumen;
    }

    public function unduh(Dokumen $dokumen): Response
    {
        return BatasMemoriPdf::respons(BatasMemoriPdf::DOKUMEN, fn (): Response => $this->render($dokumen)->download($this->namaFileDokumen($dokumen)));
    }

    /**
     * Cetak surat permohonan secara inline. Acuan memakai
     * `Output(..., 'I')` (`surat_permohonan_kembali.php:304`) dan endpoint ini
     * dipicu form native `target="_blank"`, bukan callback Inertia, jadi tidak
     * ada risiko popup blocker seperti dokumen lain.
     */
    public function stream(Dokumen $dokumen): Response
    {
        return BatasMemoriPdf::respons(BatasMemoriPdf::DOKUMEN, fn (): Response => $this->render($dokumen)->stream($this->namaFileDokumen($dokumen)));
    }

    private function render(Dokumen $dokumen)
    {
        return $this->pdf($this->view($dokumen->jenis), [
            'judul' => $this->judul($dokumen->jenis),
            'dokumen' => $dokumen,
            'payload' => $dokumen->payload,
            'sekolah' => $dokumen->sekolah,
            'pejabat' => $this->pejabatTersimpan($dokumen),
            'labelJabatan' => $dokumen->payload['labelJabatan']
                ?? $this->penugasan->labelPenandatangan((string) $dokumen->sekolah_id),
        ], self::F4);
    }

    /**
     * Label 2-up untuk banyak unit sekaligus.
     *
     * @param  Collection<int, InventarisUnit>  $units
     */
    public function labelMassal(Sekolah $sekolah, Collection $units): Response
    {
        // Uraian diambil dari katalog kode barang (sumber nama resmi aset);
        // fallback ke nama barang yang tersimpan di unit.
        $katalog = KodeBarang::query()
            ->whereIn('kode_barang', $units->pluck('kode_barang')->unique())
            ->pluck('uraian', 'kode_barang');

        $label = $units->mapWithKeys(fn (InventarisUnit $unit): array => [
            $unit->id => [
                'uraian' => $katalog[$unit->kode_barang] ?? ($unit->nama_barang ?? '-'),
                'qr' => $this->qr->svg($unit),
            ],
        ])->all();

        return response()->view('pencatatan-bm.label', [
            'sekolah' => $sekolah,
            'units' => $units,
            'label' => $label,
        ]);
    }

    /**
     * Label satu unit dibuka lewat tautan GET `target="_blank"` dan dicetak
     * lewat dialog browser, sama seperti `cetak_label.php:352` acuan.
     */
    public function labelUnit(InventarisUnit $unit): Response
    {
        $katalog = KodeBarang::query()
            ->where('kode_barang', $unit->kode_barang)
            ->value('uraian');

        return response()->view('pencatatan-bm.label', [
            'sekolah' => $unit->sekolah()->firstOrFail(),
            'units' => collect([$unit]),
            'label' => [
                $unit->id => [
                    'uraian' => $katalog ?? ($unit->nama_barang ?? '-'),
                    'qr' => $this->qr->svg($unit),
                ],
            ],
        ]);
    }

    /**
     * Dokumen yang telah terbit dalam siklus penitipan sejak pengembalian
     * terakhir. Edit penerima, restart, dan pembatalan nomor bukan pengembalian.
     *
     * @param  Collection<int, InventarisUnit>  $units
     * @return array<string, Dokumen>
     */
    public function dokumenCustody(Collection $units, string $jenis, bool $aktif = false): array
    {
        if ($units->isEmpty()) {
            return [];
        }

        $sekolahId = (string) $units->first()->sekolah_id;
        $custody = $units->keyBy('id');
        $pengembalian = Mutasi::query()
            ->where('sekolah_id', $sekolahId)
            ->whereIn('inventaris_unit_id', $custody->keys())
            ->where('jenis', 'pengembalian')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'inventaris_unit_id', 'created_at'])
            ->unique('inventaris_unit_id')
            ->keyBy('inventaris_unit_id');
        $dokumen = Dokumen::query()
            ->where('sekolah_id', $sekolahId)
            ->where('jenis', $jenis)
            ->when($aktif, fn ($q) => $q->whereNotNull('nomor')->whereNull('nomor_dibatalkan_pada'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'nomor', 'inventaris_unit_id', 'inventaris_pegawai_id', 'payload', 'created_at']);
        $peta = [];

        foreach ($dokumen as $baris) {
            $snapshots = $baris->payload['units'] ?? [];
            if ($snapshots === [] && $baris->inventaris_unit_id !== null) {
                $snapshots = [($baris->payload['unit'] ?? []) + ['id' => $baris->inventaris_unit_id]];
            }

            foreach ($snapshots as $snapshot) {
                $id = is_array($snapshot) ? ($snapshot['id'] ?? null) : null;
                if (! is_string($id) || isset($peta[$id]) || ! $custody->has($id)) {
                    continue;
                }

                $kembali = $pengembalian->get($id);
                if (array_key_exists('custody_pengembalian_id', $snapshot)) {
                    if ($snapshot['custody_pengembalian_id'] !== $kembali?->id) {
                        continue;
                    }
                } elseif ($kembali !== null && $kembali->created_at->greaterThanOrEqualTo($baris->created_at)) {
                    continue;
                }

                $unit = $custody->get($id);
                if ($aktif) {
                    if ($unit->pegawai_id === null && $unit->ruang_id === null) {
                        continue;
                    }
                    $pegawaiId = $snapshot['pegawai_id'] ?? $baris->inventaris_pegawai_id;
                    if ((string) $pegawaiId !== (string) $unit->pegawai_id
                        || (array_key_exists('ruang_id', $snapshot)
                            && (string) $snapshot['ruang_id'] !== (string) $unit->ruang_id)) {
                        continue;
                    }
                }

                $peta[$id] = $baris;
            }
        }

        return $peta;
    }

    /**
     * @param  array<int, string>|null  $unitIds
     * @return array<string, string>
     */
    public function petaBastAktif(string $sekolahId, ?array $unitIds = null): array
    {
        $units = InventarisUnit::query()
            ->where('sekolah_id', $sekolahId)
            ->when($unitIds !== null, fn ($q) => $q->whereIn('id', $unitIds))
            ->get(['id', 'sekolah_id', 'pegawai_id', 'ruang_id']);

        return array_map(fn (Dokumen $bast): string => (string) $bast->nomor, $this->dokumenCustody($units, 'bast', true));
    }

    /**
     * Payload Berita Acara Pengembalian untuk satu baris register: banyak unit +
     * mutasi pengembalian + nomor BAST terakhir, semuanya dibekukan ke dokumen.
     *
     * @param  Collection<int, InventarisUnit>  $units
     * @param  EloquentCollection<int, Mutasi>  $mutasis
     * @param  array<string, string>|null  $bastPerUnit  Hasil preflight sebelum penitipan dikosongkan.
     * @return array<string, mixed>
     */
    public function payloadPengembalianBanyak(Collection $units, EloquentCollection $mutasis, string $tanggal, ?array $bastPerUnit = null): array
    {
        $pertama = $units->first();
        $unitIds = $units->pluck('id')->all();
        $mutasiPertama = $mutasis->first();
        $mutasis->loadMissing(['asalPegawai', 'asalRuang']);

        $bastPerUnit ??= $this->petaBastAktif((string) $pertama->sekolah_id, $unitIds);
        $nomorUnik = collect($bastPerUnit)->unique()->values();

        $penerima = $mutasiPertama->asalPegawai;

        return [
            'sekolah_id' => $pertama->sekolah_id,
            'sekolah' => [
                'nama_sekolah' => $pertama->sekolah?->nama_sekolah,
                'npsn' => $pertama->sekolah?->npsn,
                'alamat' => $pertama->sekolah?->alamat,
                'telepon' => $pertama->sekolah?->telepon,
                'email' => $pertama->sekolah?->email,
                'website' => $pertama->sekolah?->website,
                'kota_kab' => $pertama->sekolah?->kota_kab,
                'kode_pos' => $pertama->sekolah?->kode_pos,
                'logo_path' => $pertama->sekolah?->logo_path,
            ],
            // `unit` dipertahankan untuk pembaca payload lama; `units` adalah
            // sumber rincian pada template.
            'unit' => $this->qr->snapshotUnit($pertama),
            'units' => $units->map(function (InventarisUnit $unit) use ($mutasis): array {
                $mutasi = $mutasis->firstWhere('inventaris_unit_id', $unit->id);

                return array_replace($this->qr->snapshotUnit($unit), [
                    'pembelian_id' => $unit->pembelian_id ?? $unit->id,
                    'pegawai_id' => $mutasi?->asal_pegawai_id,
                    'ruang_id' => $mutasi?->asal_ruang_id,
                    'pegawai' => $mutasi?->asalPegawai?->nama_lengkap,
                    'ruang' => $mutasi?->asalRuang?->nama_ruang,
                    'asal_pegawai' => $mutasi?->asalPegawai?->nama_lengkap,
                    'asal_ruang' => $mutasi?->asalRuang?->nama_ruang,
                    'tanggal_salur' => $unit->mutasi->firstWhere('jenis', 'penyaluran')?->tanggal?->toDateString(),
                    'keterangan' => $mutasi?->keterangan,
                ]);
            })->values()->all(),
            'penerima' => [
                'nama' => $penerima?->nama_lengkap,
                'nip' => $penerima?->nip,
                'pangkat_golongan' => $penerima?->pangkat_golongan,
                'jabatan' => null,
            ],
            'penerima_id' => $penerima?->id,
            'nama_format' => NamaGelar::format($penerima?->nama_lengkap),
            // Satu nomor hanya bila seluruh unit merujuk BAST yang sama.
            'nomor_bast' => $nomorUnik->count() === 1 ? $nomorUnik->first() : null,
            'bast_per_unit' => $bastPerUnit,
            'mutasi_ids' => $mutasis->pluck('id')->values()->all(),
            'mutasi' => $this->qr->snapshotMutasi($mutasiPertama),
            'pejabat' => $this->pejabat($pertama->sekolah_id, $tanggal),
            'tanggal' => $tanggal,
        ];
    }

    /**
     * Terbitkan Berita Acara Pengembalian bernomor + berkas PDF-nya.
     *
     * @param  array<string, mixed>  $payload
     */
    public function simpanPengembalianBanyak(array $payload, string $tanggal, ?string $userId): Dokumen
    {
        $nomor = $this->nomor->berikutnya($payload['sekolah_id'], 'pengembalian');
        $this->guard->pastikanTersedia($payload['sekolah_id'], 'pengembalian', $nomor);

        $dokumen = Dokumen::create([
            'sekolah_id' => $payload['sekolah_id'],
            'jenis' => 'pengembalian',
            'nomor' => $nomor,
            'tanggal' => $tanggal,
            'inventaris_unit_id' => null,
            'inventaris_pegawai_id' => $payload['penerima_id'] ?? null,
            'payload' => $payload,
            'user_id' => $userId,
        ]);

        return $this->simpan($dokumen, 'pencatatan-bm.berita-acara-pengembalian');
    }

    public function unduhFoto(Foto $foto): StreamedResponse
    {
        return Storage::disk('public')->download($foto->path);
    }

    /**
     * Snapshot tiga jabatan penandatangan pada tanggal dokumen; dokumen tetap
     * bisa dicetak walau salah satu jabatan belum diisi (tidak seperti
     * approval pengajuan BHP).
     *
     * @return array<string, array<string, mixed>|null>
     */
    public function pejabat(string $sekolahId, ?string $tanggal = null): array
    {
        return $this->penugasan->pejabatPada($sekolahId, $tanggal);
    }

    /**
     * Nama jabatan penandatangan dari `master_data_jabatan`, dipakai blok tanda
     * tangan PDF.
     *
     * @return array<string, string>
     */
    public function labelPenandatangan(string $sekolahId): array
    {
        return $this->penugasan->labelPenandatangan($sekolahId);
    }

    /**
     * Penandatangan yang sudah dibekukan di payload dokumen. Reprint dokumen
     * lama harus memakai ini, bukan lookup hidup, supaya tidak berubah ketika
     * pejabat berganti.
     *
     * @return array<string, array<string, mixed>|null>
     */
    private function pejabatTersimpan(Dokumen $dokumen): array
    {
        $tersimpan = $dokumen->payload['pejabat'] ?? null;

        if (is_array($tersimpan)) {
            return $tersimpan;
        }

        // shortcut: dokumen lama tanpa snapshot pejabat jatuh ke data hidup;
        // tidak ada dokumen seperti itu di database saat migrasi ini dibuat.
        return $this->pejabat($dokumen->sekolah_id, $dokumen->tanggal?->toDateString());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function pdf(string $view, array $data, string|array $paper = 'a4', string $orientation = 'portrait')
    {
        return Pdf::loadView($view, $data)->setPaper($paper, $orientation);
    }

    /**
     * Nama berkas dokumen tersimpan mengikuti acuan: `BAST_{barang}_{reg}.pdf`,
     * `FAKTA_PDF_...`, `BAST_Pengembalian_...`, `Surat_Permohonan_Kembali_{nama}`.
     */
    private function namaFileDokumen(Dokumen $dokumen): string
    {
        $prefiks = match ($dokumen->jenis) {
            'bast' => 'BAST',
            'fakta_integritas' => 'FAKTA_PDF',
            'pengembalian' => 'BAST_Pengembalian',
            'surat_pengembalian' => 'Surat_Permohonan_Kembali',
            default => $this->judul($dokumen->jenis),
        };

        $unit = $dokumen->payload['unit']
            ?? ($dokumen->payload['units'][0] ?? null);

        if (is_array($unit) && isset($unit['nama_barang'], $unit['nomor_register'])) {
            return $this->namaFile($prefiks, trim((string) $unit['nama_barang']).'_'.(string) $unit['nomor_register']);
        }

        return $this->namaFile($prefiks, (string) ($dokumen->nomor ?? $dokumen->id));
    }

    /**
     * Nama berkas mengikuti acuan (`KIR_{ruang}.pdf`, `buku_inventaris.pdf`,
     * `BAST_{barang}_{reg}.pdf`): spasi jadi `_`, karakter path dinetralkan.
     */
    private function namaFile(string $jenis, string $identitas = ''): string
    {
        $nama = str_replace(['/', '\\', ' '], ['-', '-', '_'], "{$jenis}_{$identitas}");

        return trim($nama, '_').'.pdf';
    }

    private function view(string $jenis): string
    {
        // Jenis dokumen di luar Dokumen::JENIS tidak bisa diterbitkan modul ini.
        return self::VIEW[$jenis];
    }

    private function judul(string $jenis): string
    {
        return Dokumen::LABEL_JENIS[$jenis] ?? ucwords(str_replace('_', ' ', $jenis));
    }
}
