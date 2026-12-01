<?php

use App\Livewire\Settings\Environment;
use App\Models\ActivityLog;
use App\Models\Menu;
use App\Models\RoleMenuPermission;
use App\Services\EnvFile;
use App\Support\Activity;
use App\Support\SensitiveAccess;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    menu('env');
    $db = config('database.connections.mysql');
    File::put(config('envfile.path'), implode("\n", [
        'APP_ENV=local', 'APP_KEY=base64:kunci-contoh-bukan-asli', 'APP_DEBUG=true', 'APP_URL=http://localhost:8000',
        "DB_HOST={$db['host']}", "DB_PORT={$db['port']}", "DB_DATABASE={$db['database']}", "DB_USERNAME={$db['username']}", "DB_PASSWORD={$db['password']}",
        'MAIL_MAILER=log', 'MAIL_SCHEME=null', 'MAIL_HOST=127.0.0.1', 'MAIL_PORT=1025', 'MAIL_USERNAME=pengirim', 'MAIL_PASSWORD=sandi-surat-rahasia',
        'MAIL_FROM_ADDRESS=halo@contoh.test', 'MAIL_FROM_NAME="Sistem Contoh"',
    ])."\n");
});

afterEach(function () {
    // Baris yang di-commit di luar transaksi test.
    if (config('database.connections.luar')) {
        DB::connection('luar')->table('users')->where('email', 'sa.env@contoh.test')->delete();
        DB::connection('luar')->table('roles')->where('name', 'SA uji env')->delete();
        DB::purge('luar');
    }
});

/** Pemeriksaan database memakai koneksi sendiri, jadi Super Admin harus benar-benar tersimpan. */
function superAdminTersimpan(): void
{
    config(['database.connections.luar' => config('database.connections.mysql')]);
    $role = DB::connection('luar')->table('roles')->insertGetId(['name' => 'SA uji env', 'is_superadmin' => true, 'require_2fa' => false]);
    DB::connection('luar')->table('users')->insert(['name' => 'SA', 'email' => 'sa.env@contoh.test', 'password' => 'x', 'role_id' => $role, 'is_active' => true]);
}

function halamanEnv(bool $konfirmasi = true)
{
    test()->actingAs(superAdmin());

    if ($konfirmasi) {
        SensitiveAccess::confirm();
    }

    return Livewire::test(Environment::class);
}

/** Isian dan aksinya dalam satu request, seperti browser: rahasia dibuang sesudah tiap request. */
function kirimIsian($halaman, string $aksi, array $isian)
{
    return $halaman->update([['method' => $aksi, 'params' => [], 'path' => '']], $isian);
}

function berkasEnv(): string
{
    return File::get(config('envfile.path'));
}

function nilaiEnv(string $key): string
{
    return app(EnvFile::class)->read()[$key];
}

it('hanya untuk Super Admin', function () {
    $this->actingAs(userDengan(['env' => ['view', 'update']]));
    SensitiveAccess::confirm();

    $this->get('/pengaturan/env')->assertForbidden();
    Livewire::test(Environment::class)->assertForbidden();
});

it('tidak mengirim nilai apa pun sebelum password dikonfirmasi', function () {
    $halaman = halamanEnv(false)->assertDontSee('halo@contoh.test')->assertDontSee('127.0.0.1');
    expect(json_encode($halaman->snapshot))->not->toContain('contoh.test', '127.0.0.1');

    $halaman->set('currentPassword', 'password')->call('confirmPassword')->assertHasNoErrors()
        ->assertSet('form.MAIL_FROM_ADDRESS', 'halo@contoh.test');
});

it('menolak setiap aksi tanpa konfirmasi yang masih berlaku', function (string $aksi) {
    $awal = berkasEnv();
    $halaman = halamanEnv();
    $this->travel(16)->minutes();

    $halaman->call($aksi, '20260101-000000-00000000')->assertForbidden();
    expect(berkasEnv())->toBe($awal);
})->with(['saveApp', 'saveDatabase', 'saveMail', 'testMail', 'rollback']);

it('membuang nilai dari halaman setelah konfirmasi kedaluwarsa', function () {
    $halaman = halamanEnv();
    $this->travel(16)->minutes();

    $halaman->call('$refresh')->assertSet('form', [])->assertDontSee('halo@contoh.test');
});

it('tidak pernah menaruh rahasia di HTML atau snapshot', function () {
    $halaman = halamanEnv();
    $periksa = function () use ($halaman) {
        expect($halaman->html().json_encode($halaman->snapshot))
            ->not->toContain('sandi-surat-rahasia', 'kunci-contoh-bukan-asli', 'ketikan-rahasia');
    };
    $periksa();

    config(['mail.mailers.smtp.port' => 1]);
    kirimIsian($halaman, 'testMail', ['form.MAIL_MAILER' => 'smtp', 'form.MAIL_PORT' => '1', 'form.MAIL_PASSWORD' => 'ketikan-rahasia']);
    $periksa();
    kirimIsian($halaman, 'saveDatabase', ['form.DB_PASSWORD' => 'ketikan-rahasia']);
    $periksa();
    // Juga bila hanya mengetik tanpa menekan apa pun.
    $halaman->set('form.MAIL_PASSWORD', 'ketikan-rahasia');
    $periksa();
});

it('hanya mengubah rahasia yang diisi atau diminta dikosongkan', function () {
    $halaman = halamanEnv();

    $halaman->set('form.MAIL_FROM_NAME', 'Nama Baru')->call('saveMail')->assertHasNoErrors();
    expect(nilaiEnv('MAIL_PASSWORD'))->toBe('sandi-surat-rahasia')->and(nilaiEnv('MAIL_FROM_NAME'))->toBe('Nama Baru');

    kirimIsian($halaman, 'saveMail', ['form.MAIL_PASSWORD' => 'sandi-pengganti']);
    expect(nilaiEnv('MAIL_PASSWORD'))->toBe('sandi-pengganti');

    $halaman->set('clear.MAIL_PASSWORD', true)->call('saveMail');
    expect(nilaiEnv('MAIL_PASSWORD'))->toBe('')->and(berkasEnv())->toContain('MAIL_PASSWORD=null');
});

it('memberi tahu bila tidak ada yang berubah', function () {
    $awal = berkasEnv();

    halamanEnv()->call('saveApp')->assertDispatched('toast', type: 'info');

    expect(berkasEnv())->toBe($awal)->and(app(EnvFile::class)->snapshots())->toBe([]);
});

it('menolak nilai yang tidak sah', function (string $aksi, string $key, mixed $nilai) {
    $awal = berkasEnv();

    kirimIsian(halamanEnv(), $aksi, ["form.$key" => $nilai])->assertHasErrors("form.$key");

    expect(berkasEnv())->toBe($awal);
})->with([
    ['saveApp', 'APP_ENV', 'testing'], ['saveApp', 'APP_ENV', 'prod'], ['saveApp', 'APP_DEBUG', 'ya'],
    ['saveApp', 'APP_URL', 'contoh.test'], ['saveApp', 'APP_URL', 'ftp://contoh.test'], ['saveApp', 'APP_URL', 'https://admin:rahasia@contoh.test'],
    ['saveDatabase', 'DB_HOST', 'host dengan spasi'], ['saveDatabase', 'DB_HOST', ''], ['saveDatabase', 'DB_PORT', '0'], ['saveDatabase', 'DB_PORT', '65536'],
    ['saveDatabase', 'DB_PORT', 'abc'], ['saveDatabase', 'DB_DATABASE', 'nama;drop'], ['saveDatabase', 'DB_USERNAME', ''], ['saveDatabase', 'DB_PASSWORD', "a\nb"],
    ['saveMail', 'MAIL_MAILER', 'kirim'], ['saveMail', 'MAIL_SCHEME', 'http'], ['saveMail', 'MAIL_PORT', '-1'],
    ['saveMail', 'MAIL_FROM_ADDRESS', 'bukan-email'], ['saveMail', 'MAIL_FROM_NAME', "a\r\nBcc: x"], ['saveMail', 'MAIL_FROM_NAME', ['array']],
]);

it('menolak database yang akan mengunci semua orang', function (string $key, string $nilai, bool $adaAdmin) {
    if ($adaAdmin) {
        superAdminTersimpan();
    }
    $awal = berkasEnv();

    kirimIsian(halamanEnv(), 'saveDatabase', ["form.$key" => $nilai])->assertDispatched('toast', type: 'error');

    expect(berkasEnv())->toBe($awal)->and(app(EnvFile::class)->snapshots())->toBe([]);
})->with([
    'password salah' => ['DB_PASSWORD', 'password-yang-salah', true],
    'port mati' => ['DB_PORT', '1', true],
    'tanpa tabel aplikasi' => ['DB_DATABASE', 'information_schema', true],
    'tanpa Super Admin aktif' => ['DB_HOST', 'localhost', false],
]);

it('menolak database yang migrasinya belum lengkap', function () {
    superAdminTersimpan();
    $folder = storage_path('framework/testing/sensitif/migrasi');
    File::ensureDirectoryExists($folder);
    File::put("$folder/2099_01_01_000000_belum_dijalankan.php", '<?php');
    app('migrator')->path($folder);
    $awal = berkasEnv();

    kirimIsian(halamanEnv(), 'saveDatabase', ['form.DB_HOST' => 'localhost'])
        ->assertDispatched('toast', type: 'error', message: 'Database tujuan belum dimigrasi lengkap (1 migrasi belum dijalankan). Jalankan migrasi di sana dulu.');

    expect(berkasEnv())->toBe($awal);
});

it('menyimpan database yang sah lalu membersihkan cache dan memberi sinyal antrean', function () {
    superAdminTersimpan();
    Artisan::spy();

    halamanEnv()->set('form.DB_HOST', 'localhost')->call('saveDatabase')->assertHasNoErrors()->assertDispatched('toast', type: 'success');

    expect(nilaiEnv('DB_HOST'))->toBe('localhost')->and(app(EnvFile::class)->snapshots())->toHaveCount(1);
    Artisan::shouldHaveReceived('call')->with('config:clear')->once();
    Artisan::shouldHaveReceived('call')->with('queue:restart')->once();

    $log = ActivityLog::where('module', 'env')->sole();
    expect($log->description)->toContain('DB_HOST')->and($log->after)->toBe(['DB_HOST' => 'localhost'])->and($log->before)->toBe(['DB_HOST' => '127.0.0.1']);
});

it('menyamarkan rahasia di log', function () {
    kirimIsian(halamanEnv(), 'saveMail', ['form.MAIL_PASSWORD' => 'sandi-pengganti']);

    $log = ActivityLog::where('module', 'env')->sole();
    expect($log->toJson())->not->toContain('sandi-pengganti', 'sandi-surat-rahasia')
        ->and($log->after)->toBe(['MAIL_PASSWORD' => Activity::MASK]);
});

it('menyamarkan alamat berisi password', function () {
    expect(Activity::mask(['alamat' => 'smtp://akun:sandi@mail.contoh.test:587', 'biasa' => 'https://contoh.test/a@b']))
        ->toBe(['alamat' => 'smtp://'.Activity::MASK.'@mail.contoh.test:587', 'biasa' => 'https://contoh.test/a@b']);
});

it('tidak menampilkan password yang tertanam di APP_URL lama dan tidak menimpanya', function () {
    File::put(config('envfile.path'), str_replace('APP_URL=http://localhost:8000', 'APP_URL=http://akun:sandi-url@localhost:8000', berkasEnv()));

    $halaman = halamanEnv()->assertDontSee('sandi-url')->assertSet('form.APP_URL', 'http://localhost:8000');
    $halaman->set('form.APP_DEBUG', 'false')->call('saveApp');

    expect(berkasEnv())->toContain('sandi-url', 'APP_DEBUG=false')
        ->and(json_encode($halaman->snapshot).ActivityLog::all()->toJson())->not->toContain('sandi-url');
});

it('menyamarkan password yang memuat @ atau garis miring', function (string $alamat, string $hasil) {
    expect(Activity::mask(['alamat' => $alamat])['alamat'])->toBe($hasil);
})->with([
    ['https://user:p@ssw0rd@host.test', 'https://[disamarkan]@host.test'],
    ['smtp://akun:sa/ndi#x@mail.test:587', 'smtp://[disamarkan]@mail.test:587'],
    ['https://token@host.test/x', 'https://[disamarkan]@host.test/x'],
    ['https://host.test:8000/a@b', 'https://host.test:8000/a@b'],
    ['https://host.test/a@b', 'https://host.test/a@b'],
]);

it('tidak menampilkan potongan password dari APP_URL yang memuat @', function () {
    File::put(config('envfile.path'), str_replace('APP_URL=http://localhost:8000', 'APP_URL=http://akun:p@ssw0rd@localhost:8000', berkasEnv()));

    halamanEnv()->assertDontSee('ssw0rd')->assertSet('form.APP_URL', 'http://localhost:8000');
});

it('menguji SMTP dengan isian tanpa menyimpannya', function () {
    $awal = berkasEnv();

    halamanEnv()->call('testMail')->assertDispatched('toast', type: 'success');
    // Port berubah, jadi password diketik ulang.
    kirimIsian(halamanEnv(), 'testMail', ['form.MAIL_MAILER' => 'smtp', 'form.MAIL_PORT' => '1', 'form.MAIL_PASSWORD' => 'sandi-surat-rahasia'])
        ->assertDispatched('toast', type: 'error')->assertDontSee('stream_socket_client');

    expect(berkasEnv())->toBe($awal);
});

it('mengembalikan snapshot, membuat snapshot baru, dan mencatatnya', function () {
    $halaman = halamanEnv()->set('form.MAIL_FROM_NAME', 'Nama Baru')->call('saveMail');
    $id = app(EnvFile::class)->snapshots()[0]['id'];
    $this->travel(2)->seconds();

    $halaman->call('rollback', $id)->assertDispatched('toast', type: 'success')->assertSet('form.MAIL_FROM_NAME', 'Sistem Contoh');

    expect(nilaiEnv('MAIL_FROM_NAME'))->toBe('Sistem Contoh')->and(app(EnvFile::class)->snapshots())->toHaveCount(2)
        ->and(ActivityLog::where('module', 'env')->count())->toBe(2);
});

it('menolak rollback ke database yang tidak layak atau id palsu', function () {
    superAdminTersimpan();
    $env = app(EnvFile::class);
    $env->write(['DB_DATABASE' => 'information_schema'], 'uji');
    $this->travel(2)->seconds();
    $env->write(['DB_DATABASE' => config('database.connections.mysql.database')], 'uji');
    $rusak = $env->snapshots()[0]['id'];
    $awal = berkasEnv();

    halamanEnv()->call('rollback', $rusak)->assertDispatched('toast', type: 'error')
        ->call('rollback', '../../.env')->assertDispatched('toast', type: 'error');

    expect(berkasEnv())->toBe($awal);
});

it('menjelaskan bila .env tidak bisa dibaca', function () {
    File::delete(config('envfile.path'));

    halamanEnv()->assertSee('File .env tidak ada atau tidak bisa ditulis');
});

it('menambah menu environment tanpa hak bawaan untuk Admin', function () {
    Menu::query()->delete();
    $this->seed(DatabaseSeeder::class);

    expect(Menu::firstWhere('key', 'env')->parent->key)->toBe('settings')
        ->and(RoleMenuPermission::whereRelation('menu', 'key', 'env')->count())->toBe(0);
});
