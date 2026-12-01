<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Test tidak boleh menyentuh kunci enkripsi atau file asli: kunci baru di folder sementara, disk palsu.
        $key = storage_path('framework/testing/file-test.key');
        File::ensureDirectoryExists(dirname($key));
        File::put($key, base64_encode(random_bytes(32)));
        config()->set('files.key_path', $key);
        Storage::fake('local');

        // Test tidak pernah menyentuh backup, .env, atau snapshot asli: semuanya di folder sementara yang baru.
        $temp = storage_path('framework/testing/sensitif');
        File::deleteDirectory($temp);
        File::ensureDirectoryExists("$temp/backups");
        File::ensureDirectoryExists("$temp/env");
        config()->set('backup.path', "$temp/backups");
        config()->set('envfile.path', "$temp/env/.env");
        config()->set('envfile.snapshots', "$temp/env/snapshots");
        config()->set('envfile.keep', 20);
    }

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
