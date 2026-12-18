<?php

namespace Tests\Feature;

use App\Http\Controllers\PencatatanBm\RekapPenyaluranController;
use App\Models\Master\Pegawai;
use App\Models\Master\Ruang;
use App\Models\Master\Sekolah;
use App\Models\PencatatanBm\Dokumen;
use App\Models\PencatatanBm\InventarisRegisterSequence;
use App\Models\PencatatanBm\InventarisUnit;
use App\Models\PencatatanBm\Mutasi;
use App\Models\User;
use App\Services\Master\PenugasanPegawaiService;
use App\Services\PencatatanBm\PendaftaranInventarisService;
use Database\Seeders\PeranDanHakAksesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Cetak: KIR, Buku Inventaris, Sensus, dan Rekap Penyaluran mengikuti tata
 * letak acuan (kolom, filter, dan pesan validasi).
 */
class InventarisDokumenCetakTest extends TestCase
{
    use RefreshDatabase;

    private Sekolah $sekolah;

    private User $operator;

    private Ruang $ruang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PeranDanHakAksesSeeder::class);

        $this->sekolah = activity()->withoutLogging(fn () => Sekolah::create([
            'nama_sekolah' => 'sma cetak',
            'kota_kab' => 'Kota Bandung',
            'kode_pos' => '40123',
            'kode_bast' => 'BAST/2026',
            'kode_fakta' => 'FAKTA/2026',
        ]));

        $this->operator = activity()->withoutLogging(fn () => User::create([
            'name' => 'Operator Cetak',
            'username' => 'op_cetak',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $this->sekolah->id,
            'password_changed_at' => now(),
        ]));
        $this->operator->assignRole('operator_sekolah');

        $this->ruang = activity()->withoutLogging(fn () => Ruang::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_ruang' => 'ruang guru',
        ]));

        $pegawai = activity()->withoutLogging(fn () => Pegawai::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_lengkap' => 'Budi Santoso',
        ]));

        $pendaftaran = app(PendaftaranInventarisService::class);

        foreach (['2026-03-10', '2025-07-01'] as $tanggal) {
            $pendaftaran->daftarkan($this->sekolah->id, [
                'kode_barang' => '1.3.2.10.01.02.002',
                'nama_barang' => 'Laptop',
                'merk_tipe' => 'Lenovo',
                'bahan' => 'Logam',
                'volume' => 1,
                'tanggal_perolehan' => $tanggal,
            ]);
        }

        InventarisUnit::query()->update([
            'ruang_id' => $this->ruang->id,
            'pegawai_id' => $pegawai->id,
        ]);
    }

    public function test_kir_memuat_unit_kerja_dan_ruangan(): void
    {
        $response = $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.dokumen.kir', ['ruang' => $this->ruang->id]));

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());

        // Acuan `cetak_kir.php:134-160`: kop instansi + judul dokumen.
        $html = view('pencatatan-bm.kir', [
            'judul' => 'Kartu Inventaris Ruangan',
            'ruang' => $this->ruang,
            'units' => InventarisUnit::query()->get(),
            'sekolah' => $this->sekolah,
            'pejabat' => [],
            'labelJabatan' => [],
            'opsi' => ['tanggal' => now()],
        ])->render();

        $this->assertStringContainsString('PEMERINTAH DAERAH PROVINSI JAWA BARAT', $html);
        $this->assertStringContainsString('KARTU INVENTARIS RUANGAN (KIR)', $html);
    }

    public function test_kir_menghitung_kondisi_unit_terbaru_bukan_keadaan_perolehan(): void
    {
        $units = InventarisUnit::where('tahun_perolehan', 2026)->get();
        $units->first()->update(['kondisi' => 'RB', 'keadaan_perolehan' => 'B']);
        $html = view('pencatatan-bm.kir', [
            'judul' => 'KIR', 'ruang' => $this->ruang, 'sekolah' => $this->sekolah,
            'units' => $units->fresh(), 'pejabat' => [], 'opsi' => ['tanggal' => now()],
        ])->render();

        $this->assertMatchesRegularExpression('/<td class="mid">1<\/td>\s*<td class="mid"><\/td>\s*<td class="mid"><\/td>\s*<td class="mid">1<\/td>/', $html);
    }

    public function test_kir_menerima_opsi_penanda_tangan(): void
    {
        $response = $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.dokumen.kir', [
                'ruang' => $this->ruang->id,
                'show_ks' => 1,
                'show_wks' => 1,
                'show_pj' => 1,
                'tanggal' => '2026-03-12',
            ]));

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_buku_inventaris_tanpa_tahun_memuat_semua_tahun(): void
    {
        $response = $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.dokumen.buku-inventaris'));

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_dokumen_index_mengirim_pj_per_ruang_untuk_kir(): void
    {
        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.dokumen.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                // Acuan (kartu_inventaris_ruangan.php) hanya menawarkan pemegang
                // aset yang benar-benar ada di ruangan terpilih.
                ->where('pjPerRuang.'.$this->ruang->id.'.0.nama', 'Budi Santoso')
                ->has('ruangList', 1)
                ->missing('pegawaiList'));
    }

    public function test_sensus_mencari_nama_penerima(): void
    {
        $cari = fn (string $kata) => $this->teksPdf(
            $this->actingAs($this->operator)
                ->get(route('pencatatan-bm.dokumen.sensus', ['search' => $kata]))
                ->assertOk()
                ->getContent()
        );

        // Acuan (cetak_sensus.php) mencocokkan nama penerima selain kolom barang.
        $this->assertStringContainsString('Budi Santoso', $cari('Budi'));
        $this->assertStringContainsString('Laptop', $cari('Budi'));

        // Kata yang tidak ada di kolom mana pun tetap menghasilkan halaman kosong.
        $this->assertStringNotContainsString('Budi Santoso', $cari('Zzz'));
        $this->assertStringNotContainsString('Laptop', $cari('Zzz'));
    }

    public function test_sensus_mengelompokkan_unit_per_pegawai(): void
    {
        $html = view('pencatatan-bm.sensus', [
            'judul' => 'Sensus Aset',
            'sekolah' => $this->sekolah,
            'search' => '',
            'units' => InventarisUnit::with(['pegawai', 'ruang'])->get(),
        ])->render();

        $this->assertStringContainsString('SENSUS BARANG MILIK DAERAH PERALATAN DAN MESIN', $html);
        $this->assertStringContainsString('rowspan="2"', $html);
        $this->assertStringContainsString('Budi Santoso', $html);
    }

    /**
     * Acuan `cetak_sensus.php:26` mengurutkan nama penerima secara
     * case-insensitive, jadi `Ani` harus mendahului `budi`.
     */
    public function test_sensus_mengurutkan_pegawai_tanpa_peka_huruf_besar(): void
    {
        // Huruf kecil: sortir biasa menaruh `Budi` lebih dulu karena kode ASCII
        // `B` (66) < `a` (97); acuan MySQL case-insensitive menaruh `ani` dulu.
        $ani = activity()->withoutLogging(fn () => Pegawai::create([
            'sekolah_id' => $this->sekolah->id,
            'nama_lengkap' => 'ani lestari',
        ]));

        InventarisUnit::query()->orderBy('nomor_register')->firstOrFail()
            ->update(['pegawai_id' => $ani->id]);

        $html = view('pencatatan-bm.sensus', [
            'judul' => 'Sensus Aset',
            'sekolah' => $this->sekolah,
            'search' => '',
            'units' => InventarisUnit::with(['pegawai', 'ruang'])->get(),
        ])->render();

        $this->assertLessThan(
            strpos($html, 'Budi Santoso'),
            strpos($html, 'ani lestari'),
            'Nama pegawai harus urut A-Z tanpa membedakan huruf besar/kecil.',
        );
    }

    public function test_rekap_penyaluran_tahun_sumber_wajib_pilih_tahun(): void
    {
        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.rekap-penyaluran.unduh', ['filter' => 'tahun_sumber']))
            ->assertSessionHasErrors('tahun');

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.rekap-penyaluran.unduh', ['filter' => 'tahun_sumber', 'tahun' => 2026]))
            ->assertSessionHasErrors('asal');
    }

    public function test_rekap_penyaluran_memakai_volume_batch_dan_nama_penerima_acuan(): void
    {
        // Acuan mencetak Vol PENGADAAN dari `data_barang.volume` (total batch,
        // `buku_salur_pdf.php:230`) dan menormalkan nama penerima lewat
        // `formatNamaGelar()` (`:14-21,228`). Dua unit sekaligus = batch 2.
        app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.005',
            'nama_barang' => 'Proyektor',
            'merk_tipe' => 'epson',
            'volume' => 2,
            'tanggal_perolehan' => '2026-04-02',
        ]);

        InventarisUnit::query()
            ->where('kode_barang', '1.3.2.10.01.02.005')
            ->update(['pegawai_id' => Pegawai::first()->id]);

        // KETERANGAN rekap dibaca dari histori penyaluran, bukan kolom aset.
        $units = InventarisUnit::where('kode_barang', '1.3.2.10.01.02.005')->get();
        $units->each(fn (InventarisUnit $unit) => Mutasi::create([
            'sekolah_id' => $this->sekolah->id,
            'inventaris_unit_id' => $unit->id,
            'jenis' => 'penyaluran',
            'tanggal' => '2026-04-03',
            'keterangan' => 'Proyektor kelas',
        ]));

        $teks = $this->teksPdf(
            $this->actingAs($this->operator)
                ->get(route('pencatatan-bm.rekap-penyaluran.unduh', ['filter' => 'semua']))
                ->assertOk()
                ->getContent()
        );

        $this->assertStringContainsString('Epson', $teks);
        $this->assertStringContainsString('Budi Santoso', $teks);
        $this->assertStringContainsString('Proyektor kelas', $teks);
    }

    public function test_rekap_penyaluran_ruang_hanya_mengurutkan_tanpa_memfilter(): void
    {
        // Acuan (`buku_salur_pdf.php:317`) tidak menyaring ruangan: seluruh
        // baris tetap tercetak, hanya diurutkan lokasi A-Z. Karena itu tidak ada
        // lagi validasi `ruang` wajib.
        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.rekap-penyaluran.unduh', ['filter' => 'ruang']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_rekap_penyaluran_semua_data_menghasilkan_pdf(): void
    {
        $response = $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.rekap-penyaluran.unduh', ['filter' => 'semua']));

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_rekap_penyaluran_memuat_kolom_satuan_dan_blok_ttd_wakasek(): void
    {
        $service = app(PenugasanPegawaiService::class);
        $service->simpan($this->sekolah->id, (string) $this->operator->id, [
            'jabatan' => 'wakasek_sarpras',
            'nama' => 'Dewi Lestari',
            'nip' => '197505052000032001',
            'mulai_menjabat' => '2026-01-01',
        ]);

        $units = InventarisUnit::with(['ruang', 'pegawai'])->get();

        $html = view('pencatatan-bm.rekap-penyaluran', [
            'judul' => 'Rekap Penyaluran Belanja Modal',
            'sekolah' => $this->sekolah,
            'units' => $units,
            'rincian' => $this->rincianRekap($units),
            'pejabat' => $service->pejabatPada($this->sekolah->id, '2026-06-01'),
            'labelJabatan' => $service->labelPenandatangan($this->sekolah->id),
        ])->render();

        // Acuan: PENGADAAN punya 6 sub-kolom (TGL, BLN, THN, Vol, SATUAN, HARGA)
        // dan PENYALURAN 4 (LOKASI, Vol, SATUAN, PENERIMA) = 16 kolom total.
        $this->assertStringContainsString('<th colspan="6">PENGADAAN</th>', $html);
        $this->assertStringContainsString('<th colspan="4">PENYALURAN</th>', $html);
        $this->assertSame(2, substr_count($html, '>SATUAN</th>'));

        // Unit disalurkan mencetak satuannya, bukan tanda hubung.
        $this->assertMatchesRegularExpression('/<td class="mid">Unit<\/td>/', $html);

        // Blok tanda tangan acuan: Wakasek Sarpras + nama + NIP.
        $this->assertStringContainsString('Wakasek Sarpras', $html);
        $this->assertStringContainsString('Dewi Lestari', $html);
        $this->assertStringContainsString('NIP. 197505052000032001', $html);
    }

    public function test_buku_inventaris_membuang_barang_bertanggal_setelah_tanggal_cetak(): void
    {
        $depan = now()->addYear();

        activity()->withoutLogging(fn () => InventarisUnit::create([
            'sekolah_id' => $this->sekolah->id,
            'kode_barang' => '1.3.2.10.01.02.999',
            'nama_barang' => 'Barang Masa Depan',
            'nomor_register' => '901',
            'tanggal_perolehan' => $depan->toDateString(),
            'tahun_perolehan' => (int) $depan->year,
            'bulan_perolehan' => (int) $depan->month,
            'satuan' => 'Unit',
            'status' => InventarisUnit::STATUS_AKTIF,
            'kondisi' => 'B',
        ]));

        $teks = fn (string $tanggal): string => $this->teksPdf(
            $this->actingAs($this->operator)
                ->get(route('pencatatan-bm.dokumen.buku-inventaris', ['tanggal' => $tanggal]))
                ->assertOk()
                ->getContent()
        );

        $hariIni = $teks(now()->toDateString());
        $this->assertStringNotContainsString('Barang Masa Depan', $hariIni);
        // Barang yang sudah ada tetap tercetak.
        $this->assertStringContainsString('Laptop', $hariIni);

        $this->assertStringContainsString('Barang Masa Depan', $teks($depan->copy()->addDay()->toDateString()));
    }

    /**
     * Acuan mencetak SELURUH `data_barang` sekolah tanpa filter status, dan
     * cutoff tanggalnya dibangun dari kolom tahun/bulan/hari terpisah
     * (`buku_inventaris_pdf.php:175-215`).
     */
    public function test_buku_inventaris_mencetak_unit_dikembalikan_dan_cutoff_tahun(): void
    {
        $kembali = $this->daftar('Barang Kembali', '2025-06-01');
        $kembali->update([
            'status' => InventarisUnit::STATUS_DIKEMBALIKAN,
            'ruang_id' => null,
            'pegawai_id' => null,
        ]);

        // Tanpa `tanggal_perolehan`, acuan memakai 1 Januari tahunnya; 2030 > 2026
        // sehingga baris ini TIDAK boleh tercetak.
        $tanpaTanggal = $this->daftar('Barang Tanpa Tanggal', '2030-01-01');
        $tanpaTanggal->update(['tanggal_perolehan' => null, 'bulan_perolehan' => 0]);

        $html = view('pencatatan-bm.buku-inventaris', [
            'judul' => 'Buku Inventaris',
            'tahun' => 0,
            'units' => InventarisUnit::query()
                ->whereIn('status', [InventarisUnit::STATUS_AKTIF, InventarisUnit::STATUS_DIKEMBALIKAN])
                ->get()
                ->filter(fn (InventarisUnit $unit): bool => ((int) $unit->tahun_perolehan * 10000
                    + ((int) $unit->bulan_perolehan ?: 1) * 100
                    + ($unit->tanggal_perolehan === null ? 1 : (int) $unit->tanggal_perolehan->day)) <= 20261231)
                ->values(),
            'sekolah' => $this->sekolah,
            'pejabat' => ['kepala_sekolah' => null],
            'labelJabatan' => ['kepala_sekolah' => 'Kepala Sekolah'],
            'tanggal' => now(),
        ])->render();

        $this->assertStringContainsString('Barang Kembali', $html);
        $this->assertStringNotContainsString('Barang Tanpa Tanggal', $html);
    }

    /**
     * Satu baris Buku Inventaris = satu batch pengadaan: VOL adalah jumlah unit
     * batch itu, bukan 1 per unit (`buku_inventaris_pdf.php:261`).
     */
    public function test_buku_inventaris_memakai_volume_batch_bukan_satu_per_unit(): void
    {
        app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.007',
            'nama_barang' => 'Kursi',
            'merk_tipe' => 'Chitose',
            'volume' => 3,
            'tanggal_perolehan' => '2026-02-02',
        ]);

        $html = view('pencatatan-bm.buku-inventaris', [
            'judul' => 'Buku Inventaris',
            'tahun' => 0,
            'units' => InventarisUnit::query()->where('nama_barang', 'Kursi')->get(),
            'sekolah' => $this->sekolah,
            'pejabat' => ['kepala_sekolah' => null],
            'labelJabatan' => ['kepala_sekolah' => 'Kepala Sekolah'],
            'tanggal' => now(),
        ])->render();

        // Satu baris dengan VOL 3 dan register rentang.
        $this->assertStringContainsString('001-003', $html);
        $this->assertMatchesRegularExpression('/<td class="mid">3<\/td>/', $html);
    }

    /**
     * Geometri Buku Inventaris mengikuti acuan F4 landscape: judul 10 mm,
     * header tabel 55 mm, header lanjutan 12 mm, header 2 x 7 mm, baris data
     * minimal 10 mm, dan footer 15 mm dari tepi bawah.
     */
    public function test_buku_inventaris_memakai_geometri_acuan(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/pencatatan-bm/buku-inventaris.blade.php'));

        foreach ([
            '@page { size: 330mm 215mm; margin: 12mm 5mm 15mm 5mm; }',
            'margin-top: -2mm',
            'table.main { width: 100%; margin-top: 17.5mm; }',
            'table.main thead tr { height: 7mm; }',
            'table.main th { padding: 0 0.5mm;',
            'table.main tbody td { line-height: 1.25; height: 8mm; }',
            '.nominal { text-align: left; }',
        ] as $teks) {
            $this->assertStringContainsString($teks, $blade, "Geometri Buku Inventaris kehilangan `{$teks}`.");
        }

        // Acuan tidak memberi latar abu-abu pada header tabel.
        $this->assertStringNotContainsString('background-color: #f1f1f1', $blade);
    }

    /**
     * Rekap Penyaluran: judul 8 mm, header tabel 30 mm pada halaman pertama,
     * header 2 x 7 mm, dan baris data minimal 10 mm.
     */
    public function test_rekap_penyaluran_memakai_geometri_acuan(): void
    {
        $blade = (string) file_get_contents(base_path('resources/views/pencatatan-bm/rekap-penyaluran.blade.php'));

        foreach ([
            '@page { size: 330mm 215mm; margin: 10mm 5mm 15mm 5mm; }',
            '.judul { text-align: center; line-height: 6mm; font-weight: bold; font-size: 12pt; margin-top: -2mm; }',
            'thead tr { height: 7mm; }',
            'tbody td { height: 10mm; }',
            'font-size: 8pt',
        ] as $teks) {
            $this->assertStringContainsString($teks, $blade, "Geometri Rekap Penyaluran kehilangan `{$teks}`.");
        }

        // Acuan rata kiri untuk harga dan lokasi (`buku_salur_pdf.php:208`).
        $this->assertStringContainsString('<td style="text-align: left;">Rp.', $blade);
        $this->assertStringContainsString('<td style="text-align: left;">{{ $item[\'disalurkan\']', $blade);
    }

    private function daftar(string $nama, string $tanggal): InventarisUnit
    {
        $unit = app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.'.substr((string) crc32($nama), -3),
            'nama_barang' => $nama,
            'volume' => 1,
            'tanggal_perolehan' => $tanggal,
        ]);

        return $unit[0];
    }

    /**
     * Acuan `buku_inventaris_pdf.php:127-128` mencetak `Halaman n/total` di
     * kaki setiap halaman. DomPDF tidak punya counter `pages`, jadi footer
     * dicetak dari PHP setelah render.
     */
    public function test_buku_inventaris_memuat_footer_halaman_total(): void
    {
        $response = $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.dokumen.buku-inventaris', ['tanggal' => now()->toDateString()]))
            ->assertOk();

        $teks = $this->teksPdf((string) $response->getContent());

        $this->assertMatchesRegularExpression('/Halaman\s+1\/1/', $teks, 'Footer halaman tidak tercetak.');

        // Footer sekarang urusan PHP; blade tidak boleh menyisakan penanda lama.
        $html = view('pencatatan-bm.buku-inventaris', [
            'judul' => 'Buku Inventaris',
            'tahun' => (int) now()->year,
            'units' => InventarisUnit::query()->get(),
            'sekolah' => $this->sekolah,
            'pejabat' => ['kepala_sekolah' => null],
            'labelJabatan' => ['kepala_sekolah' => 'Kepala Sekolah'],
            'tanggal' => now(),
        ])->render();

        $this->assertStringNotContainsString('page-num', $html);
        $this->assertStringNotContainsString('counter(pages)', $html);
    }

    /**
     * Acuan `buku_salur_pdf.php:245-300`: unit yang belum disalurkan tetap
     * dicetak sebagai baris blok register, bukan hilang dari rekap.
     */
    public function test_rekap_penyaluran_mencetak_baris_belum_disalurkan(): void
    {
        InventarisUnit::query()->delete();
        $this->tigaUnitSatuBatch();

        InventarisUnit::query()->update(['ruang_id' => null, 'pegawai_id' => null]);

        $rincian = $this->rincianDariController();

        $this->assertCount(1, $rincian);
        $this->assertFalse($rincian[0]['disalurkan']);
        $this->assertSame('001-003', $rincian[0]['nomor_register']);
        $this->assertSame(3, $rincian[0]['volume']);
        $this->assertNull($rincian[0]['lokasi']);
        $this->assertNull($rincian[0]['penerima']);
    }

    /**
     * Register bolong: `001` dan `003` disalurkan, `002` belum → satu baris
     * blok untuk `002` saja.
     */
    public function test_rekap_penyaluran_memecah_blok_register_bolong(): void
    {
        InventarisUnit::query()->delete();
        $this->tigaUnitSatuBatch();

        $units = InventarisUnit::query()->orderBy('nomor_register')->get();
        $units[0]->update(['ruang_id' => $this->ruang->id]);
        $units[2]->update(['ruang_id' => $this->ruang->id]);
        $units[1]->update(['ruang_id' => null, 'pegawai_id' => null]);

        $rincian = $this->rincianDariController();

        $belum = array_values(array_filter($rincian, static fn (array $baris): bool => ! $baris['disalurkan']));

        $this->assertCount(1, $belum);
        $this->assertSame('002', $belum[0]['nomor_register']);
        $this->assertSame(1, $belum[0]['volume']);
        $this->assertSame(3, $belum[0]['volume_pengadaan']);
    }

    public function test_rekap_penyaluran_urut_ruang_menaruh_belum_disalurkan_di_bawah(): void
    {
        InventarisUnit::query()->delete();
        $this->tigaUnitSatuBatch();

        $units = InventarisUnit::query()->orderBy('nomor_register')->get();
        $units[0]->update(['ruang_id' => $this->ruang->id]);
        $units[1]->update(['ruang_id' => null, 'pegawai_id' => null]);
        $units[2]->update(['ruang_id' => null, 'pegawai_id' => null]);

        $rincian = $this->rincianDariController(['filter' => 'ruang']);

        $this->assertTrue($rincian[0]['disalurkan'], 'Baris tersalurkan harus lebih dulu.');
        $this->assertFalse($rincian[array_key_last($rincian)]['disalurkan'], 'Baris belum disalurkan harus di bawah.');
        $this->assertSame('002-003', $rincian[array_key_last($rincian)]['nomor_register']);
    }

    /**
     * Acuan memakai `$pdf->Output(..., 'I')` untuk PDF yang dipicu klik tautan
     * GET, jadi berkas tampil di tab baru dengan nama berkas acuan.
     */
    public function test_pdf_get_tampil_inline_dengan_nama_berkas_acuan(): void
    {
        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.dokumen.buku-inventaris', ['tanggal' => now()->toDateString()]))
            ->assertOk()
            ->assertHeader('content-disposition', 'inline; filename=buku_inventaris.pdf');

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.dokumen.kir', ['ruang' => $this->ruang->id]))
            ->assertOk()
            ->assertHeader('content-disposition', 'inline; filename=KIR_ruang_guru.pdf');

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.rekap-penyaluran.unduh', ['filter' => 'semua']))
            ->assertOk()
            ->assertHeader('content-disposition', 'inline; filename=rekap_penyaluran_'.$this->sekolah->id.'.pdf');
    }

    /**
     * Dokumen tersimpan dipicu POST Inertia, jadi tetap attachment.
     */
    public function test_pdf_dokumen_tersimpan_tetap_attachment(): void
    {
        $unit = InventarisUnit::query()->where('sekolah_id', $this->sekolah->id)->firstOrFail();

        $this->actingAs($this->operator)
            ->post(route('pencatatan-bm.dokumen.bast-baris'), ['unit_ids' => [$unit->id], 'tanggal' => '2026-03-12', 'nomor' => 'BAST-01'])
            ->assertRedirect();

        $dokumen = Dokumen::firstOrFail();

        $response = $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.dokumen.pdf', $dokumen))
            ->assertOk();

        $this->assertStringStartsWith('attachment;', (string) $response->headers->get('content-disposition'));
    }

    /**
     * Acuan tidak mencetak baris kosong: tanpa data, tabel hanya berisi header
     * 16 kolom (`buku_salur_pdf.php:340-356`).
     */
    public function test_rekap_penyaluran_tanpa_data_tanpa_baris_kosong(): void
    {
        InventarisUnit::query()->delete();

        $html = view('pencatatan-bm.rekap-penyaluran', [
            'judul' => 'Rekap Penyaluran Belanja Modal',
            'sekolah' => $this->sekolah,
            'units' => collect(),
            'rincian' => [],
            'pejabat' => [],
            'labelJabatan' => [],
        ])->render();

        $this->assertStringNotContainsString('colspan="16"', $html);
        $this->assertStringContainsString('NO. REG', $html);
    }

    public function test_rekap_penyaluran_urut_ruang_tetap_menghasilkan_pdf(): void
    {
        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.rekap-penyaluran.unduh', [
                'filter' => 'semua',
                'berdasarkan_ruang' => 'ya',
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_halaman_buku_inventaris_memuat_tahun_terurut_dan_penanda_tangan_terisolasi_tenant(): void
    {
        $sekolahLain = activity()->withoutLogging(fn () => Sekolah::create([
            'nama_sekolah' => 'sma lain',
            'kota_kab' => 'Kota Cirebon',
            'kode_pos' => '45123',
        ]));

        app(PendaftaranInventarisService::class)->daftarkan($sekolahLain->id, [
            'kode_barang' => '1.3.2.10.01.02.009',
            'nama_barang' => 'Proyektor',
            'volume' => 1,
            'tanggal_perolehan' => '2019-05-01',
        ]);

        $this->actingAs($this->operator)
            ->get(route('pencatatan-bm.buku-inventaris.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('PencatatanBm/BukuInventaris/Index')
                ->where('tahunList', [2026, 2025])
                ->where('selectedSekolahId', $this->sekolah->id)
                ->where('canCetak', true)
            );
    }

    public function test_halaman_buku_inventaris_menolak_pengguna_tanpa_hak_cetak(): void
    {
        $userTanpaCetak = activity()->withoutLogging(fn () => User::create([
            'name' => 'Tanpa Cetak',
            'username' => 'tanpa_cetak_bi',
            'password' => bcrypt('Password123!'),
            'sekolah_id' => $this->sekolah->id,
            'password_changed_at' => now(),
        ]));

        $this->actingAs($userTanpaCetak)
            ->get(route('pencatatan-bm.buku-inventaris.index'))
            ->assertForbidden();
    }

    /** Tiga unit satu batch pengadaan, nomor register 001-003. */
    private function tigaUnitSatuBatch(): void
    {
        // Sequence global tidak ikut terhapus bersama baris unit.
        InventarisRegisterSequence::query()->delete();

        app(PendaftaranInventarisService::class)->daftarkan($this->sekolah->id, [
            'kode_barang' => '1.3.2.10.01.02.002',
            'nama_barang' => 'Laptop',
            'merk_tipe' => 'Lenovo',
            'bahan' => 'Logam',
            'volume' => 3,
            'tanggal_perolehan' => '2026-05-04',
            'harga_satuan' => 9000000,
        ]);
    }

    /**
     * Rincian rekap dari controller (dipanggil seperti request GET biasa).
     *
     * @param  array<string, mixed>  $query
     * @return array<int, array<string, mixed>>
     */
    private function rincianDariController(array $query = []): array
    {
        $controller = app(RekapPenyaluranController::class);
        $request = Request::create('/pencatatan-bm/rekap-penyaluran', 'GET', $query + ['filter' => 'semua']);
        $request->setUserResolver(fn () => $this->operator);

        $prop = new \ReflectionProperty($controller, 'dokumen');
        $prop->setAccessible(true);

        $metode = new \ReflectionMethod($controller, 'rincian');
        $metode->setAccessible(true);

        $units = InventarisUnit::query()
            ->with(['ruang:id,nama_ruang', 'pegawai:id,nama_lengkap'])
            ->where('sekolah_id', $this->sekolah->id)
            ->orderBy('tahun_perolehan')
            ->orderBy('bulan_perolehan')
            ->orderBy('tanggal_perolehan')
            ->orderBy('nomor_register')
            ->get();

        $urutkan = ($query['filter'] ?? 'semua') === 'ruang';

        /** @var array<int, array<string, mixed>> $hasil */
        $hasil = $metode->invoke($controller, $units, $urutkan);

        return $hasil;
    }

    /** Buka stream PDF DomPDF (FlateDecode) jadi teks mentah untuk assertion. */
    private function teksPdf(string $pdf): string
    {
        preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $cocok);

        $teks = '';
        foreach ($cocok[1] as $stream) {
            $hasil = @gzuncompress($stream);
            if ($hasil !== false) {
                $teks .= $hasil;
            }
        }

        return $teks;
    }

    /**
     * @param  Collection<int, InventarisUnit>  $units
     * @return array<int, array<string, mixed>>
     */
    private function rincianRekap($units): array
    {
        return $units->map(fn (InventarisUnit $unit): array => [
            'kode_barang' => $unit->kode_barang,
            'nama_barang' => $unit->nama_barang,
            'merk_tipe' => $unit->merk_tipe,
            'tanggal_perolehan' => $unit->tanggal_perolehan?->format('d/m/Y'),
            'bulan_perolehan' => $unit->bulan_perolehan,
            'tahun_perolehan' => $unit->tahun_perolehan,
            'volume' => 1,
            'satuan' => $unit->satuan,
            'harga_satuan' => (float) $unit->harga_satuan,
            'lokasi' => $unit->ruang?->nama_ruang,
            'penerima' => $unit->pegawai?->nama_lengkap,
            'nomor_register' => $unit->nomor_register,
            'keterangan' => '',
            'disalurkan' => $unit->ruang_id !== null || $unit->pegawai_id !== null,
        ])->all();
    }

    public function test_buku_inventaris_merender_satu_tabel_untuk_banyak_baris(): void
    {
        // DomPDF memaginasi sendiri; satu tabel panjang adalah bentuk yang
        // terukur memberi 7/12 baris per halaman, bukan chunk manual.
        $html = view('pencatatan-bm.buku-inventaris', [
            'judul' => 'Buku Inventaris',
            'tahun' => 2026,
            'units' => collect(range(1, 13))->map(fn (int $i) => new InventarisUnit([
                'nomor_register' => sprintf('%03d', $i),
                'kode_barang' => '1.3.2.10.01.02.002',
                'nama_barang' => 'Laptop',
                'merk_tipe' => 'Lenovo',
                'harga_satuan' => 9000000,
                'tahun_perolehan' => 2026,
                'bulan_perolehan' => 3,
                'tanggal_perolehan' => '2026-03-10',
                'kondisi' => 'B',
                'pembelian_id' => 'beli-'.$i,
            ])),
            'sekolah' => $this->sekolah,
            'pejabat' => [],
            'labelJabatan' => ['kepala_sekolah' => 'Kepala Sekolah'],
            'tanggal' => now(),
        ])->render();

        $this->assertSame(1, substr_count($html, 'class="main"'));
        $this->assertSame(0, substr_count($html, 'page-break-before: always;'));
        $this->assertMatchesRegularExpression('/<td class="mid">13<\/td>/', $html);
        // Harga kosong tidak mencetak "0".
        $this->assertSame(0, substr_count($html, '>0</td>'));
    }
}
