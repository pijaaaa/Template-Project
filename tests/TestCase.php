<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    // Cek sebelum RefreshDatabase menghapus apa pun: config yang ter-cache mengabaikan phpunit.xml.
    protected function setUpTraits()
    {
        // Nama efektif: URL koneksi (DB_URL) menimpa config; membacanya tidak membuka koneksi.
        $database = DB::connection()->getDatabaseName();

        if (! str_ends_with((string) $database, '_test')) {
            throw new \RuntimeException('Test hanya boleh memakai database *_test. Jalankan: php artisan config:clear');
        }

        return parent::setUpTraits();
    }
}
