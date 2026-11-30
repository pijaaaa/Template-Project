<?php

use Illuminate\Support\Facades\DB;

it('memakai MySQL test, bahasa Indonesia, dan zona Asia/Jakarta', function () {
    expect(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('template_laravel_test')
        ->and(app()->getLocale())->toBe('id')
        ->and(config('app.timezone'))->toBe('Asia/Jakarta');
});
