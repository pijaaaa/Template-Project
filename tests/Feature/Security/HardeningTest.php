<?php

use App\Exceptions\EnvFileException;
use App\Exceptions\VaultException;
use App\Livewire\Settings\Backups;
use App\Livewire\Profile;
use App\Livewire\Settings\Environment;
use App\Livewire\TwoFactor;
use App\Livewire\Users\Index as Users;
use App\Models\ActivityLog;
use App\Models\Backup;
use App\Models\LoginHistory;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\BackupFinished;
use App\Notifications\PasswordChanged;
use App\Services\DatabaseBackup;
use App\Services\EnvChecks;
use App\Services\EnvFile;
use App\Services\FileVault;
use App\Support\Navigation;
use App\Support\SensitiveAccess;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/* Perbaikan dari catatan review Fase 0-8. */

/** Berkas yang terlihat ada tetapi tidak bisa dibuka (hak akses salah). */
class BerkasTakTerbaca
{
    public $context;

    public function url_stat(string $path, int $flags): array
    {
        return ['mode' => 0100000, 'size' => 44];
    }

    public function stream_open(): bool
    {
        return false;
    }
}

function logRusak(): void
{
    ActivityLog::creating(fn () => throw new RuntimeException('log rusak'));
    LoginHistory::creating(fn () => throw new RuntimeException('riwayat rusak'));
}

function masukSebagai(User $user, string $password = 'password')
{
    return test()->post('/login', ['email' => $user->email, 'password' => $password]);
}

/** Backup tercatat berumur sekian hari; $isi null berarti pathnya folder sehingga tidak bisa dihapus. */
function backupLama(int $hari, ?string $isi = 'isi'): Backup
{
    $backup = Backup::create(['filename' => 'backup-'.fake()->unique()->numerify('########').'.sql.gz', 'status' => 'success', 'source' => 'manual', 'size' => 3]);
    $backup->forceFill(['created_at' => now()->subDays($hari)])->save();
    $isi === null ? File::ensureDirectoryExists($backup->path()) : File::put($backup->path(), $isi);

    return $backup;
}

beforeEach(fn () => $this->withoutVite());

it('tidak menyimpan token reset password di sesi saat isian salah', function () {
    $this->from('/reset-password/token-rahasia')
        ->post('/reset-password', ['token' => 'token-rahasia', 'email' => 'x@contoh.test', 'password' => ''])
        ->assertSessionHasErrors('password');

    expect(session()->getOldInput('token'))->toBeNull()
        ->and(session()->getOldInput('email'))->toBe('x@contoh.test');
});

it('tetap membuka halaman dan logout walau log tidak bisa ditulis', function () {
    $this->actingAs(userDengan(['dashboard' => ['view']]));
    logRusak();

    $this->get('/')->assertOk();
    $this->post('/logout')->assertRedirect();
    $this->assertGuest();
});

it('tetap bisa login dan mereset hitungan walau log tidak bisa ditulis', function () {
    keamanan();
    $user = userDengan();
    logRusak();

    masukSebagai($user, 'salah')->assertSessionHasErrors('email');
    expect(DB::table('login_throttles')->count())->toBe(2);

    masukSebagai($user)->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
    // Baris email dihapus; baris IP tinggal memuat satu kegagalan tadi.
    expect(DB::table('login_throttles')->pluck('attempts')->all())->toBe([1]);
});

it('tetap mengunci akun dan menolak user nonaktif walau log tidak bisa ditulis', function () {
    keamanan(['max_attempts' => 3]);
    $user = userDengan();
    $nonaktif = userDengan(attributes: ['is_active' => false]);
    logRusak();

    foreach (range(1, 3) as $ke) {
        masukSebagai($user, 'salah')->assertSessionHasErrors('email');
    }

    masukSebagai($user)->assertSessionHasErrors(['email' => 'Terlalu banyak percobaan gagal. Coba lagi dalam 15 menit.']);
    masukSebagai($nonaktif)->assertSessionHasErrors(['email' => 'Akun Anda nonaktif.']);
    $this->assertGuest();
});

it('melaporkan kunci yang tidak bisa dibaca sebagai VaultException', function () {
    stream_wrapper_register('takterbaca', BerkasTakTerbaca::class);

    try {
        config(['files.key_path' => 'takterbaca://file.key']);

        expect(fn () => app(FileVault::class)->metadataEncrypter())->toThrow(VaultException::class)
            ->and(app(FileVault::class)->keyAvailable())->toBeFalse();
    } finally {
        stream_wrapper_unregister('takterbaca');
    }
});

it('tidak mengirim email antrean ke user yang sudah dinonaktifkan', function (bool $aktif, int $terkirim) {
    config(['queue.default' => 'database']);
    $user = userDengan();

    (new PasswordChanged)->sendTo($user);
    $user->update(['is_active' => $aktif]);
    Artisan::call('queue:work', ['--once' => true]);

    expect(emailTerkirim())->toBe($terkirim)->and(DB::table('jobs')->count())->toBe(0);
})->with(['tetap aktif' => [true, 1], 'dinonaktifkan' => [false, 0]]);

it('melanjutkan retensi bila satu file lama tidak bisa dihapus', function () {
    $terbaru = backupLama(0);
    $macet = backupLama(1, null);
    backupLama(2);

    app(DatabaseBackup::class)->prune(1);

    expect(Backup::orderBy('id')->pluck('id')->all())->toBe([$terbaru->id, $macet->id]);
});

it('tetap memberi tahu hasil backup baru bila retensi gagal', function () {
    Notification::fake();
    $admin = superAdmin();
    Setting::put('backup', ['schedule' => 'off', 'time' => '02:00', 'keep' => 1]);
    backupLama(1, null);
    $layanan = app(DatabaseBackup::class);

    $backup = $layanan->run($layanan->start('manual', null));

    expect($backup->status)->toBe('success');
    Notification::assertSentTo($admin, BackupFinished::class);
});

it('menolak nama database yang akan dibaca mysqldump sebagai opsi', function () {
    Notification::fake();
    $asli = config('database.connections.mysql.database');
    $layanan = app(DatabaseBackup::class);
    $backup = $layanan->start('manual', null);
    config(['database.connections.mysql.database' => '--help']);

    try {
        $layanan->run($backup);
    } finally {
        config(['database.connections.mysql.database' => $asli]);
    }

    expect($backup->status)->toBe('failed')->and($backup->error)->toContain('Nama database');
});

it('menolak nama database berawalan tanda hubung di editor .env', function () {
    File::put(config('envfile.path'), "DB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=contoh\nDB_USERNAME=root\nDB_PASSWORD=\n");
    menu('env');
    $this->actingAs(superAdmin());
    SensitiveAccess::confirm();

    Livewire::test(Environment::class)->set('form.DB_DATABASE', '--help')->call('saveDatabase')->assertHasErrors('form.DB_DATABASE');

    expect(File::get(config('envfile.path')))->toContain('DB_DATABASE=contoh');
});

it('menunjukkan skrip darurat bila isi lama .env tidak bisa dikembalikan', function () {
    $path = config('envfile.path');
    File::put($path, "APP_DEBUG=true\n");

    $rusak = function () use ($path): void {
        // Folder di tempat file: pengembalian pasti gagal.
        File::delete($path);
        File::makeDirectory($path);

        throw new EnvFileException('Pemeriksaan gagal.');
    };

    expect(fn () => app(EnvFile::class)->write(['APP_DEBUG' => 'false'], 'uji', $rusak))
        ->toThrow(EnvFileException::class, 'scripts/env-rollback.php');
});

it('meminta password sebelum menghapus backup atau mengubah retensi', function (string $method) {
    menu('backups');
    $this->actingAs(superAdmin());
    $backup = backupLama(0);
    $halaman = Livewire::test(Backups::class)->assertDontSee('Hapus '.$backup->filename);

    $halaman->set('keep', 1)->call($method, ...($method === 'delete' ? [$backup->id] : []))->assertForbidden();

    expect(Backup::count())->toBe(1)->and(Setting::get('backup'))->toBeNull();

    SensitiveAccess::confirm();
    Livewire::test(Backups::class)->assertSee('Hapus '.$backup->filename)
        ->set('keep', 1)->call($method, ...($method === 'delete' ? [$backup->id] : []))->assertOk();

    expect($method === 'delete' ? Backup::count() === 0 : Setting::get('backup')['keep'] === 1)->toBeTrue();
})->with(['delete', 'saveSettings']);

it('melarang proxy atau browser menyimpan unduhan backup', function () {
    menu('backups');
    $this->actingAs(superAdmin());
    SensitiveAccess::confirm();

    $header = (string) $this->get(route('backups.download', backupLama(0)->id))->assertOk()->headers->get('Cache-Control');

    expect($header)->toContain('no-store', 'private')->not->toContain('public');
});

it('menolak user nonaktif di langkah 2FA walau log tidak bisa ditulis', function () {
    keamanan();
    $user = userDengan();
    aktifkan2fa($user);
    masukSebagai($user)->assertRedirect(route('two-factor.login'));
    $user->update(['is_active' => false]);
    logRusak();

    $this->post('/two-factor-challenge', ['code' => '000000'])->assertRedirect(route('login'))->assertSessionHasErrors(['email' => 'Akun Anda nonaktif.']);
});

it('membatasi tebakan password saat ini di profil', function () {
    $this->actingAs($user = userDengan());
    $halaman = Livewire::test(Profile::class)->set('password', 'password-baru-1')->set('password_confirmation', 'password-baru-1');

    foreach (range(1, 5) as $ke) {
        $halaman->set('current_password', 'salah-sekali')->call('savePassword')->assertHasErrors('current_password');
    }

    $halaman->set('current_password', 'password')->call('savePassword')->assertHasErrors('current_password');
    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();

    // Hitungannya satu untuk semua isian password saat ini.
    Livewire::test(TwoFactor::class)->set('password', 'password')->call('enable')->assertHasErrors('password');
    expect($user->fresh()->two_factor_secret)->toBeNull();

    $this->travel(61)->seconds();
    $halaman->set('current_password', 'password')->call('savePassword')->assertHasNoErrors();
});

it('membatasi tebakan password pada pengaturan 2FA', function () {
    $this->actingAs($user = userDengan());
    $halaman = Livewire::test(TwoFactor::class);

    foreach (range(1, 5) as $ke) {
        $halaman->set('password', 'salah-sekali')->call('enable')->assertHasErrors('password');
    }

    $halaman->set('password', 'password')->call('enable')->assertHasErrors('password')->assertSet('password', '');
    expect($user->fresh()->two_factor_secret)->toBeNull();
});

it('tidak menghitung salah ketik password baru sebagai tebakan', function () {
    $this->actingAs(userDengan());
    $halaman = Livewire::test(Profile::class)->set('password', 'password-baru-1')->set('password_confirmation', 'beda-sekali-1');

    foreach (range(1, 7) as $ke) {
        $halaman->set('current_password', 'password')->call('savePassword')->assertHasErrors('password')->assertHasNoErrors('current_password');
    }
});

it('meminta password saat ini untuk mengubah email atau password sendiri di halaman User', function (string $field, string $nilai) {
    menu('users');
    $this->actingAs($admin = superAdmin());
    $lama = $admin->only('email', 'password');
    $halaman = Livewire::test(Users::class)->call('edit', $admin->id)->assertSee('Password saat ini');

    $halaman->set($field, $nilai)->call('save')->assertHasErrors('currentPassword');
    $halaman->set('currentPassword', 'salah-sekali')->call('save')->assertHasErrors('currentPassword')->assertSet('currentPassword', '');
    expect($admin->fresh()->only('email', 'password'))->toBe($lama);

    $halaman->set('currentPassword', 'password')->call('save')->assertHasNoErrors()->assertSet('currentPassword', '');
    expect($admin->fresh()->only('email', 'password'))->not->toBe($lama);
})->with([['form.password', 'password-baru-1'], ['form.email', 'baru@contoh.test']]);

it('tidak meminta password untuk mengubah nama sendiri atau data user lain', function () {
    menu('users');
    $this->actingAs($admin = superAdmin());
    $lain = userDengan();

    Livewire::test(Users::class)->call('edit', $admin->id)->set('form.name', 'Nama Baru')->call('save')->assertHasNoErrors();
    Livewire::test(Users::class)->call('edit', $lain->id)->assertDontSee('Password saat ini')
        ->set('form.password', 'password-baru-1')->call('save')->assertHasNoErrors();
});

it('meminta rahasia diisi ulang bila server tujuan berubah', function (string $aksi, string $key, string $nilai, string $rahasia) {
    File::put(config('envfile.path'), $awal = implode("\n", [
        'APP_ENV=local', 'APP_DEBUG=true', 'APP_URL=http://localhost:8000',
        'DB_HOST=127.0.0.1', 'DB_PORT=3306', 'DB_DATABASE=contoh', 'DB_USERNAME=root', 'DB_PASSWORD=sandi-db-rahasia',
        'MAIL_MAILER=smtp', 'MAIL_SCHEME=null', 'MAIL_HOST=127.0.0.1', 'MAIL_PORT=1025', 'MAIL_USERNAME=pengirim', 'MAIL_PASSWORD=sandi-surat-rahasia',
        'MAIL_FROM_ADDRESS=halo@contoh.test', 'MAIL_FROM_NAME=Contoh',
    ])."\n");
    menu('env');
    $this->actingAs(superAdmin());
    SensitiveAccess::confirm();
    $periksa = $this->mock(EnvChecks::class);
    $periksa->shouldNotReceive('mail');
    $periksa->shouldNotReceive('database');

    Livewire::test(Environment::class)->set("form.$key", $nilai)->call($aksi)->assertHasErrors("form.$rahasia");

    expect(File::get(config('envfile.path')))->toBe($awal);
})->with([
    ['testMail', 'MAIL_HOST', 'penyerang.contoh.test', 'MAIL_PASSWORD'],
    ['saveMail', 'MAIL_PORT', '2525', 'MAIL_PASSWORD'],
    ['saveMail', 'MAIL_SCHEME', 'smtps', 'MAIL_PASSWORD'],
    ['saveDatabase', 'DB_HOST', 'penyerang.contoh.test', 'DB_PASSWORD'],
    ['saveDatabase', 'DB_PORT', '3307', 'DB_PASSWORD'],
]);

it('menerima server baru bila rahasianya diketik ulang atau sengaja dikosongkan', function (array $isian, string $terkirim) {
    File::put(config('envfile.path'), implode("\n", [
        'MAIL_MAILER=smtp', 'MAIL_SCHEME=null', 'MAIL_HOST=127.0.0.1', 'MAIL_PORT=1025', 'MAIL_USERNAME=pengirim', 'MAIL_PASSWORD=sandi-surat-rahasia',
        'MAIL_FROM_ADDRESS=halo@contoh.test', 'MAIL_FROM_NAME=Contoh',
    ])."\n");
    menu('env');
    $this->actingAs(superAdmin());
    SensitiveAccess::confirm();
    $this->mock(EnvChecks::class)->shouldReceive('mail')->once()->withArgs(fn (array $nilai) => $nilai['MAIL_PASSWORD'] === $terkirim);

    Livewire::test(Environment::class)->update(
        [['method' => 'testMail', 'params' => [], 'path' => '']],
        ['form.MAIL_HOST' => 'surat.contoh.test', ...$isian],
    )->assertHasNoErrors();
})->with([
    'diketik ulang, sama' => [['form.MAIL_PASSWORD' => 'sandi-surat-rahasia'], 'sandi-surat-rahasia'],
    'dikosongkan' => [['clear.MAIL_PASSWORD' => true], ''],
]);

it('menyembunyikan halaman khusus Super Admin dari sidebar role lain', function () {
    $this->seed(DatabaseSeeder::class);
    $label = fn (User $user) => collect(Navigation::for($user))->flatMap(fn (array $item) => [$item['label'], ...array_column($item['children'], 'label')])->all();
    $hak = array_fill_keys(['security', 'maintenance', 'backups', 'env', 'golive'], ['view']);

    expect($label(userDengan($hak)))->toContain('Keamanan')->not->toContain('Maintenance', 'Backup', 'Environment', 'Go-live')
        ->and($label(superAdmin()))->toContain('Keamanan', 'Maintenance', 'Backup', 'Environment', 'Go-live');
});
