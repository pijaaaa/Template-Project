<?php

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Tanpa RefreshDatabase: memanggil setUpTraits() di sini tidak menyentuh database apa pun.
uses(TestCase::class);

it('menolak URL koneksi yang menunjuk database selain *_test', function () {
    // Port 1 dan nama yang tidak ada: tidak ada server atau data yang bisa tersentuh.
    config(['database.connections.mysql.url' => 'mysql://root@127.0.0.1:1/bukan_database_uji']);
    DB::purge('mysql');

    expect(fn () => $this->setUpTraits())
        ->toThrow(RuntimeException::class, 'Test hanya boleh memakai database *_test');
});
