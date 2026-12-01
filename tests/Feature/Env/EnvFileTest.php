<?php

use App\Exceptions\EnvFileException;
use App\Services\EnvFile;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\File;

const ENV_AWAL = <<<'ENV'
# komentar atas
APP_NAME=Template
APP_KEY=base64:kunci-contoh-bukan-asli
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_HOST=127.0.0.1
DB_PASSWORD=lama
MAIL_FROM_NAME="${APP_NAME}"
VITE_APP_NAME="${APP_NAME}"
ASSET_URL="${APP_URL}/aset"
LAIN="nilai # bukan komentar" # komentar ujung
ENV;

function tulisEnv(string $isi = ENV_AWAL): string
{
    File::put(config('envfile.path'), $isi."\n");

    return $isi."\n";
}

function isiEnv(): string
{
    clearstatcache();

    return File::get(config('envfile.path'));
}

function env_file(): EnvFile
{
    return app(EnvFile::class);
}

it('hanya membaca key daftar putih, dengan nilai seperti dibaca Laravel', function () {
    tulisEnv();

    expect(env_file()->read())->toHaveKeys(EnvFile::KEYS)
        ->not->toHaveKeys(['APP_KEY', 'APP_NAME', 'LAIN'])
        ->and(env_file()->read()['MAIL_FROM_NAME'])->toBe('Template')
        ->and(env_file()->read()['MAIL_PASSWORD'])->toBe('');
});

it('menyimpan nilai sulit dan membacanya persis sama', function (string $nilai) {
    tulisEnv();

    env_file()->write(['DB_PASSWORD' => $nilai], 'uji');

    expect(env_file()->read()['DB_PASSWORD'])->toBe($nilai);

    // Cocokkan juga dengan helper env() milik Laravel, bukan hanya pembaca kita sendiri.
    $nama = 'UJI_ENV_'.md5($nilai.uniqid());
    Env::getRepository()->set($nama, Dotenv\Dotenv::parse(isiEnv())['DB_PASSWORD']);
    expect(env($nama))->toBe($nilai)
        ->and(Dotenv\Dotenv::parse(isiEnv())['APP_KEY'])->toBe('base64:kunci-contoh-bukan-asli');
})->with([
    'kutip ganda' => ['a"b'], 'kutip tunggal' => ["a'b"], 'dolar' => ['a$b'], 'interpolasi' => ['${APP_KEY}'],
    'pagar' => ['a #b'], 'backslash' => ['a\\b'], 'backslash di akhir' => ['akhir\\'], 'urutan n' => ['a\\nb'], 'backslash dolar' => ['a\\$b'],
    'spasi tepi' => [' spasi '], 'non ascii' => ['é ü 中'], 'kosong' => [''], 'kata null' => ['null'], 'kata true' => ['true'],
    'kata empty' => ['(empty)'], 'diapit kutip ganda' => ['"kutip"'], 'diapit kutip tunggal' => ["'petik'"], 'satu kutip' => ['"'],
    'sama dengan' => ['a=b;c'], 'perintah' => ['$(rm -rf /)'],
]);

it('hanya mengubah baris yang diminta', function (string $akhirBaris) {
    $awal = str_replace("\n", $akhirBaris, tulisEnv());
    File::put(config('envfile.path'), $awal);

    env_file()->write(['DB_HOST' => 'db.contoh.test'], 'uji');

    expect(isiEnv())->toBe(str_replace('DB_HOST=127.0.0.1', 'DB_HOST=db.contoh.test', $awal));
})->with(["\n", "\r\n"]);

it('menambah key yang belum ada dan menulis null untuk isian email kosong', function () {
    tulisEnv();

    env_file()->write(['MAIL_PORT' => '2525', 'MAIL_PASSWORD' => ''], 'uji');

    expect(isiEnv())->toContain("\nMAIL_PORT=2525\n", "\nMAIL_PASSWORD=null\n")->toStartWith('# komentar atas');
});

it('boleh mengubah nilai yang dirujuk baris lain', function () {
    tulisEnv();

    env_file()->write(['APP_URL' => 'https://contoh.test'], 'uji');

    expect(Dotenv\Dotenv::parse(isiEnv())['ASSET_URL'])->toBe('https://contoh.test/aset');
});

it('menolak perubahan yang tidak sah tanpa menyentuh file', function (array $perubahan) {
    $awal = tulisEnv();

    expect(fn () => env_file()->write($perubahan, 'uji'))->toThrow(EnvFileException::class);
    expect(isiEnv())->toBe($awal)->and(env_file()->snapshots())->toBe([]);
})->with([
    'APP_KEY' => [['APP_KEY' => 'baru']],
    'di luar daftar' => [['LAIN' => 'x']],
    'baris baru' => [['DB_PASSWORD' => "a\nAPP_KEY=x"]],
    'carriage return' => [['DB_HOST' => "a\rb"]],
    'nul' => [['DB_PASSWORD' => "a\0b"]],
    'bukan teks' => [['DB_PORT' => ['3306']]],
]);

it('menolak bila file tidak ada atau tidak bisa ditulis', function () {
    expect(fn () => env_file()->write(['DB_HOST' => 'x'], 'uji'))->toThrow(EnvFileException::class);

    $awal = tulisEnv();
    chmod(config('envfile.path'), 0444);

    try {
        expect(fn () => env_file()->write(['DB_HOST' => 'x'], 'uji'))->toThrow(EnvFileException::class)->and(isiEnv())->toBe($awal);
    } finally {
        chmod(config('envfile.path'), 0644);
    }
});

it('menolak bila hasilnya akan merusak baris lain', function (string $isi) {
    $awal = tulisEnv($isi);

    expect(fn () => env_file()->write(['DB_HOST' => 'baru'], 'uji'))->toThrow(EnvFileException::class);
    expect(isiEnv())->toBe($awal);
})->with([
    'baris palsu di dalam nilai panjang' => ["CATATAN=\"baris satu\nDB_HOST=di dalam catatan\nselesai\"\nDB_HOST=lama"],
    'nilai panjang pada key sasaran' => ["DB_HOST=\"satu\ndua\"\nX=1"],
    'file sudah rusak' => ["DB_HOST=\"tidak ditutup\nX=1"],
]);

it('membuat snapshot isi lama dan hanya menyimpan sejumlah terbaru', function () {
    config(['envfile.keep' => 2]);
    $awal = tulisEnv();

    $pertama = env_file()->write(['DB_HOST' => 'satu'], 'Ani');

    expect(File::get(config('envfile.snapshots')."/$pertama.env"))->toBe($awal)
        ->and(env_file()->snapshots()[0])->toMatchArray(['id' => $pertama, 'actor' => 'Ani', 'keys' => ['DB_HOST']]);

    foreach (['dua', 'tiga'] as $nilai) {
        $this->travel(1)->seconds();
        env_file()->write(['DB_HOST' => $nilai], 'Ani');
    }

    expect(env_file()->snapshots())->toHaveCount(2)
        ->and(array_column(env_file()->snapshots(), 'id'))->not->toContain($pertama)
        ->and(File::allFiles(config('envfile.snapshots')))->toHaveCount(4);
});

it('menolak id snapshot palsu', function (string $id) {
    tulisEnv();

    expect(fn () => env_file()->readSnapshot($id))->toThrow(EnvFileException::class)
        ->and(fn () => env_file()->restore($id, 'uji'))->toThrow(EnvFileException::class);
})->with(['../.env', '..\\..\\.env', '20260101-000000-00000000', '', '*']);

it('mengembalikan isi lama bila pemeriksaan sesudah tulis gagal', function () {
    $awal = tulisEnv();

    expect(fn () => env_file()->write(['DB_HOST' => 'baru'], 'uji', function (array $nilai) {
        expect($nilai['DB_HOST'])->toBe('baru');
        throw new EnvFileException('Database tidak bisa dihubungi.');
    }))->toThrow(EnvFileException::class, 'Database tidak bisa dihubungi.');

    expect(isiEnv())->toBe($awal);
});

it('tidak mengubah waktu modifikasi file', function () {
    tulisEnv();
    touch(config('envfile.path'), 1000000000);

    env_file()->write(['DB_HOST' => 'baru'], 'uji');

    clearstatcache();
    expect(filemtime(config('envfile.path')))->toBe(1000000000)
        ->and(glob(config('envfile.path').'.tmp*'))->toBe([]);
});

it('memulihkan hanya key daftar putih dari snapshot', function () {
    tulisEnv();
    $id = env_file()->write(['DB_HOST' => 'baru', 'MAIL_PORT' => '2525', 'DB_PASSWORD' => 'baru'], 'uji');
    // Perubahan manual sesudahnya di luar daftar putih harus bertahan.
    File::put(config('envfile.path'), str_replace('kunci-contoh-bukan-asli', 'kunci-yang-diganti', isiEnv()));
    $this->travel(1)->seconds();

    $sebelumPulih = env_file()->restore($id, 'uji');

    expect(env_file()->read()['DB_HOST'])->toBe('127.0.0.1')
        ->and(env_file()->read()['DB_PASSWORD'])->toBe('lama')
        ->and(isiEnv())->toContain('kunci-yang-diganti')->not->toContain('MAIL_PORT')
        ->and(env_file()->readSnapshot($sebelumPulih)['DB_HOST'])->toBe('baru');
});

it('mengembalikan baris persis seperti aslinya, termasuk rujukan ${...}', function () {
    $awal = tulisEnv();
    $id = env_file()->write(['MAIL_FROM_NAME' => 'Nama Baru', 'DB_HOST' => 'baru'], 'uji');
    $this->travel(1)->seconds();

    env_file()->restore($id, 'uji');

    expect(isiEnv())->toBe($awal);
});

it('menulis nilainya bila baris lama sekarang berarti lain', function () {
    tulisEnv();
    $id = env_file()->write(['MAIL_FROM_NAME' => 'Nama Baru'], 'uji');
    File::put(config('envfile.path'), str_replace('APP_NAME=Template', 'APP_NAME=Diganti', isiEnv()));
    $this->travel(1)->seconds();

    env_file()->restore($id, 'uji');

    expect(env_file()->read()['MAIL_FROM_NAME'])->toBe('Template')->and(isiEnv())->toContain('MAIL_FROM_NAME=Template');
});

it('tidak menyebut nilai rahasia dalam pesan error', function () {
    tulisEnv();

    try {
        env_file()->write(['DB_PASSWORD' => "rahasia-sekali\n"], 'uji');
        $this->fail('harus ditolak');
    } catch (EnvFileException $exception) {
        expect($exception->getMessage())->toContain('DB_PASSWORD')->not->toContain('rahasia-sekali');
    }
});
