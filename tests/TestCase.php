<?php

namespace Tests;

use App\Models\DistribusiBhp\Barang;
use App\Models\DistribusiBhp\KodeRekening;
use App\Models\DistribusiBhp\Penyedia;
use App\Models\DistribusiBhp\Settings;
use App\Models\Master\Sekolah;
use App\Support\DistribusiBhp\SumberDana;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test feature tidak merender asset frontend; tanpa ini,
        // halaman Inertia 500 karena Vite manifest belum di-build.
        $this->withoutVite();

        $this->pasangPemilikMasterBhpDefault();
    }

    /**
     * Fixture test: baris master BHP tanpa `sekolah_id` eksplisit diikat ke
     * sekolah pertama yang ada, supaya data uji lama tetap realistis.
     *
     * Aplikasi tidak memakai fallback ini — kolom `sekolah_id` NOT NULL di
     * PostgreSQL dan semua jalur tulis menyebut pemiliknya. Test yang menguji
     * isolasi lintas sekolah tetap wajib mengisi `sekolah_id` sendiri.
     */
    private function pasangPemilikMasterBhpDefault(): void
    {
        // Listener Eloquent menempel pada event dispatcher aplikasi, yang baru
        // untuk setiap test. Daftarkan ulang di sini agar tidak bergantung pada
        // test pertama dalam satu proses.
        $isi = function (Model $model): void {
            if ($model->getAttribute('sekolah_id') !== null) {
                return;
            }

            $sekolahId = Sekolah::query()->orderBy('created_at')->orderBy('id')->value('id');

            // PostgreSQL menegakkan sekolah_id NOT NULL; test yang belum
            // membuat sekolah (mis. unit settings) tetap butuh pemilik valid.
            if ($sekolahId === null) {
                $sekolahId = Sekolah::create([
                    'nama_sekolah' => 'Sekolah Default Test',
                    'kota_kab' => 'Test',
                ])->id;
            }

            $model->setAttribute('sekolah_id', $sekolahId);
        };

        Barang::creating($isi);
        KodeRekening::creating($isi);
        Penyedia::creating($isi);
        Settings::creating($isi);
    }

    protected function tearDown(): void
    {
        // SumberDana::$aktif adalah state statis proses. `untukSumberDana()`
        // dan route model binding menetapkannya tanpa mengembalikan nilai lama,
        // sehingga test berikutnya bisa mewarisi BOPD dan membaca tabel kosong.
        // Reset di sini supaya suite tidak bergantung urutan eksekusi.
        SumberDana::setAktif(null);

        parent::tearDown();
    }
}
