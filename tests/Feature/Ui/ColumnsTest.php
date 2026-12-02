<?php

use App\Models\User;
use App\Support\SensitiveAccess;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->withoutVite();
    $this->seed();
    $this->actingAs(User::sole());
});

it('x-ui.columns membuat grid satu kolom, dua kolom mulai xl, dan menggabung atribut', function () {
    $html = Blade::render('<x-ui.columns class="mt-2" id="kolom">isi</x-ui.columns>');

    expect($html)->toContain('grid', 'items-start', 'gap-6', 'xl:grid-cols-2', 'mt-2', 'id="kolom"', 'isi');
});

it('halaman form satu kolom di tengah, halaman panjang dua kolom', function (string $url, bool $dua) {
    SensitiveAccess::confirm();
    // Environment membaca file .env uji (folder sementara dari TestCase).
    File::put(config('envfile.path'), "APP_ENV=local
APP_KEY=base64:contoh
APP_DEBUG=true
APP_URL=http://localhost
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=x
DB_USERNAME=x
MAIL_MAILER=log
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_FROM_ADDRESS=a@b.test
MAIL_FROM_NAME=Uji
");

    $html = $this->get($url)->assertOk()->getContent();

    $dua
        ? expect($html)->toContain('xl:grid-cols-2')
        : expect($html)->toContain('mx-auto max-w-3xl')->not->toContain('xl:grid-cols-2');
})->with([
    'tampilan' => ['/pengaturan/tampilan', false],
    'profil' => ['/profil', false],
    'notifikasi' => ['/pengaturan/notifikasi', false],
    'keamanan' => ['/pengaturan/keamanan', false],
    'maintenance' => ['/pengaturan/maintenance', false],
    'backup' => ['/pengaturan/backup', false],
    'go-live' => ['/pengaturan/go-live', true],
    'environment' => ['/pengaturan/env', true],
]);
