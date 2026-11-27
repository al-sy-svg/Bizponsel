<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * phpunit.xml <env> (CACHE_STORE=array, DB sqlite in-memory, SESSION_DRIVER=array,
     * dll) hanya diterapkan saat Laravel membangun config dari .env. Jika
     * bootstrap/cache/config.php ada (artisan config:cache / optimize), nilai
     * config di-hardcode dari .env mesin dan env test diabaikan — akibatnya
     * cache menempel antar-run, Http::fake tak terpakai, dan puluhan test gagal.
     *
     * Karena itu config cache dibersihkan sebelum tiap boot test. Deploy
     * produksi tetap memakai artisan optimize (lihat doc21 rilis).
     */
    protected function setUp(): void
    {
        $cachedConfig = dirname(__DIR__) . '/bootstrap/cache/config.php';

        if (is_file($cachedConfig)) {
            @unlink($cachedConfig);
        }

        parent::setUp();
    }
}
