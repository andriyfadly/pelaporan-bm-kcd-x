<?php

namespace Tests\Feature;

use App\Models\DistribusiBhp\Barang;
use App\Models\DistribusiBhp\Penerimaan;
use App\Models\DistribusiBhp\PenerimaanDetail;
use App\Models\DistribusiBhp\Pengajuan;
use App\Models\Master\Jabatan;
use App\Models\Master\Sekolah;
use App\Models\User;
use App\Services\DistribusiBhp\DokumenService;
use App\Services\DistribusiBhp\SettingsService;
use App\Services\DistribusiBhp\StokService;
use App\Services\Master\PenugasanPegawaiService;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BhpDokumenOutputTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolah;

    private User $operator;

    private User $reviewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);

        $this->sekolah = Sekolah::create(['nama_sekolah' => 'SMKN Output', 'kota_kab' => 'Kuningan']);

        $this->operator = User::create([
            'name' => 'Operator', 'username' => 'output-operator', 'password' => bcrypt('x'),
            'sekolah_id' => $this->sekolah->id, 'password_changed_at' => now(),
        ]);
        $this->operator->assignRole('operator_sekolah');

        $this->reviewer = User::create([
            'name' => 'Admin', 'username' => 'output-admin', 'password' => bcrypt('x'),
            'sekolah_id' => $this->sekolah->id, 'password_changed_at' => now(),
        ]);
        $this->reviewer->assignRole('admin_kcd');

        foreach (Jabatan::KODE_PENANDATANGAN as $i => $jabatan) {
            app(PenugasanPegawaiService::class)->simpan((string) $this->sekolah->id, (string) $this->reviewer->id, [
                'jabatan' => $jabatan,
                'nama' => 'Pejabat '.$jabatan,
                'pangkat_golongan' => 'III/d',
                'nip' => '1980010120100110'.$i,
                'mulai_menjabat' => '2026-01-01',
            ]);
        }
    }

    private function barang(string $kode = 'OUT-1', string $nama = 'Kertas HVS'): Barang
    {
        return Barang::create([
            'kode_barang' => $kode, 'nama_barang' => $nama, 'satuan' => 'Rim', 'sumber_dana' => 'BOS',
        ]);
    }

    private function terima(Barang $barang, int $jumlah, int $harga, string $tanggal): void
    {
        $penerimaan = Penerimaan::create([
            'sekolah_id' => $this->sekolah->id, 'sumber_dana' => 'BOS',
            'tanggal_bast' => $tanggal, 'no_bast' => 'BAST-'.$tanggal,
        ]);
        PenerimaanDetail::create([
            'bhp_penerimaan_id' => $penerimaan->id, 'barang_id' => $barang->id,
            'jumlah' => $jumlah, 'harga_satuan' => $harga, 'nilai_total' => $jumlah * $harga,
        ]);
    }

    /**
     * @param  array<int,array{0:Barang,1:int,2:int}>  $baris  [barang, diminta, disetujui]
     */
    private function setujui(array $baris, string $tanggal): Pengajuan
    {
        $pengajuan = Pengajuan::create([
            'sekolah_id' => $this->sekolah->id, 'user_id' => $this->operator->id,
            'sumber_dana' => 'BOS', 'status' => 'submitted', 'tanggal' => $tanggal,
        ]);

        $jumlah = [];
        foreach ($baris as [$barang, $diminta, $disetujui]) {
            $detail = $pengajuan->details()->create([
                'barang_id' => $barang->id, 'jumlah_diminta' => $diminta,
                'jumlah_direservasi' => $diminta, 'status_reservasi' => 'direservasi',
            ]);
            $jumlah[$detail->id] = $disetujui;
        }

        return app(DokumenService::class)
            ->approveDanGenerate($pengajuan->fresh('details'), $this->reviewer, $jumlah)
            ->load('details.barang', 'dokumen', 'divisi', 'pemohon');
    }

    /** @return array<string,mixed> */
    private function dataDokumen(Pengajuan $pengajuan, string $jenis): array
    {
        $dokumen = $pengajuan->dokumen->firstWhere('jenis', $jenis);

        $stok = app(StokService::class)->rekapPerBarang(
            $pengajuan->details->pluck('barang')->filter()->unique('id'),
            (string) $pengajuan->sekolah_id,
            $dokumen->tanggal_titimangsa?->toDateString(),
        );
        foreach ($pengajuan->details as $detail) {
            $id = (string) $detail->barang_id;
            if (isset($stok[$id])) {
                $stok[$id]['tersedia'] += (int) $detail->jumlah_disetujui;
            }
        }

        return [
            'judul' => $jenis,
            'dokumen' => $dokumen,
            'pengajuan' => $pengajuan,
            'stokPerBarang' => $stok,
            'sekolah' => $this->sekolah->nama_sekolah,
            'alamat' => '', 'telepon' => '', 'website' => '', 'email' => '', 'kodePos' => '',
            'pemohon' => $pengajuan->pemohon->name ?? '-',
            'koordinator' => $dokumen->payload['koordinator'] ?? null,
            'penandatangan' => $dokumen->payload['penandatangan'] ?? [],
            'labelJabatan' => app(PenugasanPegawaiService::class)->labelPenandatangan((string) $this->sekolah->id),
            'settings' => app(SettingsService::class)->get('BOS'),
        ];
    }

    public function test_reprint_surat_permintaan_memakai_snapshot_stok(): void
    {
        $barang = $this->barang();
        $this->terima($barang, 100, 1_000, '2026-06-01');

        $pertama = $this->setujui([[$barang, 10, 10]], '2026-06-10');
        $sebelum = view('distribusi-bhp.surat-permintaan', $this->dataDokumen($pertama, 'surat_permintaan'))->render();

        // Approval lain pada tanggal yang sama sebelumnya mengubah posisi live.
        $this->setujui([[$barang, 5, 5]], '2026-06-10');
        $sesudah = view('distribusi-bhp.surat-permintaan', $this->dataDokumen($pertama->fresh(), 'surat_permintaan'))->render();

        $this->assertSame(100, $this->sisaStok($sebelum));
        $this->assertSame(100, $this->sisaStok($sesudah), 'Sisa stok surat permintaan tidak boleh berubah setelah terbit.');
        $this->assertNotEmpty($pertama->dokumen->firstWhere('jenis', 'surat_permintaan')->payload['items']);
    }

    public function test_surat_permintaan_barang_sama_dua_baris_memakai_stok_sebelum_keluar(): void
    {
        $barang = $this->barang();
        $this->terima($barang, 10, 1_000, '2026-06-01');

        $pengajuan = $this->setujui([
            [$barang, 2, 2],
            [$barang, 3, 3],
        ], '2026-06-10');

        $items = $pengajuan->dokumen->firstWhere('jenis', 'surat_permintaan')->payload['items'];

        $this->assertCount(2, $items);
        $this->assertSame(10, (int) $items[0]['sisa_stok']);
        $this->assertSame(10, (int) $items[1]['sisa_stok']);
    }

    public function test_reprint_surat_permintaan_tidak_berubah_setelah_penerimaan_backdated(): void
    {
        $barang = $this->barang();
        $this->terima($barang, 100, 1_000, '2026-06-01');

        $pengajuan = $this->setujui([[$barang, 10, 10]], '2026-06-10');
        $sebelum = view('distribusi-bhp.surat-permintaan', $this->dataDokumen($pengajuan, 'surat_permintaan'))->render();

        // Penerimaan bertanggal sebelum dokumen diinput belakangan.
        $this->terima($barang, 50, 2_000, '2026-06-05');

        $sesudah = view('distribusi-bhp.surat-permintaan', $this->dataDokumen($pengajuan->fresh(), 'surat_permintaan'))->render();

        $this->assertSame(100, $this->sisaStok($sebelum));
        $this->assertSame(
            100,
            $this->sisaStok($sesudah),
            'Sisa stok SPB harus tetap posisi sebelum barang keluar, bukan stok live.',
        );
    }

    public function test_dokumen_buku_lama_diisi_snapshot_bulan_penuh(): void
    {
        $barang = $this->barang();
        $this->terima($barang, 100, 1_000, '2026-06-01');

        $pertama = $this->setujui([[$barang, 10, 10]], '2026-06-10');
        $kedua = $this->setujui([[$barang, 5, 5]], '2026-06-20');

        $dokumen = $kedua->dokumen->firstWhere('jenis', 'buku_pengeluaran');
        $this->assertNotNull($dokumen);

        // Simulasikan dokumen lama: payload tanpa snapshot baris.
        $dokumen->update(['payload' => array_diff_key($dokumen->payload, ['items' => true])]);

        $this->assertTrue(app(DokumenService::class)->backfillItemsBuku($dokumen->fresh()));
        $items = collect($dokumen->fresh()->payload['items']);

        $this->assertCount(2, $items, 'Buku harus memuat seluruh transaksi approved pada bulan itu.');
        $this->assertSame(15, (int) $items->sum('jumlah'));
        $this->assertTrue($items->every(fn (array $row): bool => (int) $row['harga_satuan'] > 0));
        $this->assertSame(15_000, (int) $items->sum('nilai_total'));
    }

    private function sisaStok(string $html): int
    {
        preg_match_all('/<td class="center">(-?\d+)<\/td>/', $html, $m);

        // Sel center numerik: no, diminta, sisa stok, disetujui.
        return (int) ($m[1][2] ?? -1);
    }

    public function test_pdf_buku_lama_tanpa_payload_diisi_snapshot_saat_render(): void
    {
        $barang = $this->barang();
        $this->terima($barang, 100, 1_000, '2026-06-01');
        $pengajuan = $this->setujui([[$barang, 15, 15]], '2026-06-10');

        $dokumen = $pengajuan->dokumen->firstWhere('jenis', 'buku_pengeluaran');
        $dokumen->update(['payload' => [
            'sumber_dana' => 'BOS', 'sekolah_id' => $this->sekolah->id,
            'penandatangan' => [], 'koordinator' => null,
        ]]);

        // Jalur render mengisi snapshot bulan penuh untuk dokumen lama.
        app(DokumenService::class)->backfillItemsBuku($dokumen->fresh());

        $html = view('distribusi-bhp.buku-pengeluaran', $this->dataDokumen($pengajuan->fresh(), 'buku_pengeluaran'))->render();

        // 15 x 1.000 = 15.000, bukan Rp0.
        $this->assertStringContainsString('15.000', $html);
    }

    public function test_bast_dan_bap_tidak_mencetak_baris_disetujui_nol(): void
    {
        $diterima = $this->barang('OUT-1', 'Kertas HVS');
        $ditolak = $this->barang('OUT-2', 'Map Plastik');
        $this->terima($diterima, 100, 1_000, '2026-06-01');

        $pengajuan = $this->setujui([[$diterima, 5, 5], [$ditolak, 7, 0]], '2026-06-10');

        foreach (['bast', 'bap'] as $jenis) {
            $html = view('distribusi-bhp.'.$jenis, $this->dataDokumen($pengajuan->fresh(), $jenis))->render();

            $this->assertStringContainsString('Kertas HVS', $html);
            $this->assertStringNotContainsString('Map Plastik', $html, "Baris disetujui 0 tidak boleh tampil di {$jenis}.");
            $this->assertDoesNotMatchRegularExpression('/<td class="center">0<\/td>/', $html);
        }
    }
}
