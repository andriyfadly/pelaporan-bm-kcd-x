<?php

namespace Tests;

use App\Support\DistribusiBhp\SumberDana;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test feature tidak merender asset frontend; tanpa ini,
        // halaman Inertia 500 karena Vite manifest belum di-build.
        $this->withoutVite();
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
