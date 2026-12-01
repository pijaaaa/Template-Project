<?php

use App\Services\EnvFile;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

function jalankanSkrip(array $argumen = []): Process
{
    $proses = new Process([
        PHP_BINARY, base_path('scripts/env-rollback.php'),
        '--env='.config('envfile.path'), '--snapshots='.config('envfile.snapshots'), ...$argumen,
    ]);
    $proses->run();

    return $proses;
}

beforeEach(function () {
    $this->awal = "APP_KEY=kunci\nDB_HOST=127.0.0.1\nDB_PASSWORD=sandi-sangat-rahasia\n";
    File::put(config('envfile.path'), $this->awal);
    $this->id = app(EnvFile::class)->write(['DB_HOST' => 'salah'], 'Ani');
    $this->cache = dirname(config('envfile.path')).'/bootstrap/cache/config.php';
    File::ensureDirectoryExists(dirname($this->cache));
    File::put($this->cache, '<?php return [];');
});

it('memulihkan .env yang rusak dan menghapus cache konfigurasi', function (string $pilihan) {
    File::put(config('envfile.path'), "INI = = \"rusak\n");

    $proses = jalankanSkrip([$pilihan === 'id' ? $this->id : $pilihan]);

    expect($proses->getExitCode())->toBe(0)
        ->and(File::get(config('envfile.path')))->toBe($this->awal)
        ->and(file_exists($this->cache))->toBeFalse()
        ->and($proses->getOutput().$proses->getErrorOutput())->not->toContain('sandi-sangat-rahasia');

    // Isi yang rusak disimpan, tetapi tidak ikut dalam daftar snapshot.
    $simpanan = glob(config('envfile.snapshots').'/sebelum-rollback-*.env');
    expect($simpanan)->toHaveCount(1)->and(File::get($simpanan[0]))->toContain('rusak')
        ->and(app(EnvFile::class)->snapshots())->toHaveCount(1);
})->with(['latest', 'id']);

it('juga memulihkan .env yang hilang', function () {
    File::delete(config('envfile.path'));

    expect(jalankanSkrip(['latest'])->getExitCode())->toBe(0)->and(File::get(config('envfile.path')))->toBe($this->awal);
});

it('menampilkan daftar snapshot tanpa nilai', function () {
    $proses = jalankanSkrip();

    expect($proses->getExitCode())->toBe(0)
        ->and($proses->getOutput())->toContain($this->id, 'Ani', 'DB_HOST')->not->toContain('sandi-sangat-rahasia', 'salah')
        ->and(File::get(config('envfile.path')))->toContain('DB_HOST=salah');
});

it('menolak id yang tidak ada tanpa mengubah apa pun', function (string $id) {
    $sekarang = File::get(config('envfile.path'));

    $proses = jalankanSkrip([$id]);

    expect($proses->getExitCode())->toBe(1)->and(File::get(config('envfile.path')))->toBe($sekarang)->and(file_exists($this->cache))->toBeTrue();
})->with(['20260101-000000-00000000', '../env/.env']);

it('berhenti dengan pesan bila belum ada snapshot', function () {
    File::deleteDirectory(config('envfile.snapshots'));

    expect(jalankanSkrip(['latest'])->getExitCode())->toBe(1);
});

it('tidak bergantung pada Laravel', function () {
    expect(File::get(base_path('scripts/env-rollback.php')))->not->toContain('vendor/', 'autoload', 'Illuminate', 'bootstrap/app');
});
