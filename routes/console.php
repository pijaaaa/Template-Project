<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('db:create-test', function () {
    DB::statement('CREATE DATABASE IF NOT EXISTS template_laravel_test');
    $this->info('Database template_laravel_test siap.');
})->purpose('Buat database MySQL untuk test');
