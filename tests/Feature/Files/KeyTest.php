<?php

use App\Exceptions\VaultException;
use App\Services\FileVault;
use Illuminate\Support\Facades\Artisan;

it('memakai kunci di folder sementara selama test', function () {
    expect(config('files.key_path'))->not->toContain('app'.DIRECTORY_SEPARATOR.'keys')->not->toContain('app/keys');
});

it('membuat kunci 32 byte tanpa menampilkan isinya', function () {
    @unlink(config('files.key_path'));

    expect(Artisan::call('files:key'))->toBe(0);

    $isi = trim(file_get_contents(config('files.key_path')));
    expect(strlen(base64_decode($isi, true)))->toBe(32)->and(Artisan::output())->not->toContain($isi);
});

it('menolak menimpa kunci yang sudah ada', function () {
    $lama = file_get_contents(config('files.key_path'));

    expect(Artisan::call('files:key'))->toBe(1)
        ->and(Artisan::call('files:key', ['--if-missing' => true]))->toBe(0)
        ->and(file_get_contents(config('files.key_path')))->toBe($lama);
});

it('gagal dengan pesan tanpa path bila kunci hilang atau rusak', function (?string $isi) {
    $path = config('files.key_path');
    $isi === null ? unlink($path) : file_put_contents($path, $isi);

    expect(fn () => app(FileVault::class)->metadataEncrypter())
        ->toThrow(fn (VaultException $e) => expect($e->getMessage())->not->toContain($path)->not->toContain('storage'));
})->with(['hilang' => [null], 'bukan base64' => ['!!!'], 'terlalu pendek' => [base64_encode('pendek')]]);
