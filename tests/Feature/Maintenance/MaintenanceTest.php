<?php

use App\Livewire\Settings\Maintenance as Halaman;
use App\Models\ActivityLog;
use App\Models\Menu;
use App\Models\RoleMenuPermission;
use App\Models\Setting;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

const PESAN_LOGIN = 'Sistem sedang dalam pemeliharaan. Hanya administrator yang bisa masuk.';

beforeEach(function () {
    $this->withoutVite();
    keamanan(['max_attempts' => 3]);
    menu('maintenance');
});

function maintenance(mixed $nilai = true): void
{
    Setting::put('maintenance', $nilai);
}

function cobaMasuk(string $email, string $password = 'password', array $tambahan = [])
{
    session()->forget('errors');

    return test()->post('/login', ['email' => $email, 'password' => $password, ...$tambahan]);
}

/** Pesan error email dari request terakhir. */
function pesanLogin(): ?string
{
    $errors = session('errors');

    return is_array($errors) ? data_get($errors, 'default.messages.email.0') : $errors?->first('email');
}

it('tidak mengubah apa pun saat mati atau nilainya rusak', function (mixed $nilai) {
    maintenance($nilai);

    $this->get('/')->assertRedirect(route('login'));
    $this->actingAs(userDengan())->get('/')->assertOk()->assertDontSee('Mode maintenance aktif');
})->with([false, 'ya', 1, null, [[true]]]);

it('membalas 503 untuk tamu di halaman selain alur login', function (string $url) {
    maintenance();

    $this->get($url)->assertStatus(503)
        ->assertSee('Sistem sedang dalam pemeliharaan')
        ->assertSee(route('login'))
        ->assertDontSee('Keluar');
})->with(['/', '/users', '/profil', '/roles/1/permissions']);

it('membalas 503 untuk user biasa yang sudah login, dengan tombol keluar', function () {
    $user = userDengan(['dashboard' => ['view'], 'users' => ['view']]);
    maintenance();
    $this->actingAs($user);

    foreach (['/', '/users', '/profil', '/files/'.Str::uuid()] as $url) {
        $this->get($url)->assertStatus(503)->assertSee('Keluar');
    }

    $this->put('/tema', ['theme' => 'dark'])->assertStatus(503);
    expect($user->fresh()->theme)->toBe('system');

    $this->post('/logout');
    $this->assertGuest();
});

it('menolak aksi Livewire dari halaman yang dibuka sebelum maintenance', function () {
    $this->actingAs(userDengan(['users' => ['view', 'update']]));
    $lain = userDengan();
    $snapshot = snapshotLivewire('/users');
    maintenance();

    kirimLivewire($snapshot, [['toggleActive', [$lain->id]]])->assertStatus(503);
    expect($lain->fresh()->is_active)->toBeTrue();
});

it('juga menutup sesi yang dipulihkan cookie ingat-saya', function () {
    $user = userDengan();
    $respons = cobaMasuk($user->email, tambahan: ['remember' => '1']);
    $nama = auth()->guard()->getRecallerName();
    $cookie = $respons->getCookie($nama)->getValue();
    $this->flushSession();
    auth()->forgetGuards();
    maintenance();

    $this->withCookie($nama, $cookie)->get('/')->assertStatus(503);
});

it('tetap membuka alur login beserta asetnya', function () {
    keamanan(['captcha' => true]);
    maintenance();

    $halaman = $this->get('/login')->assertOk()->assertSee(PESAN_LOGIN);
    $this->get('/captcha/default')->assertOk();
    $this->get('/forgot-password')->assertOk();
    $this->get('/reset-password/token-apa-saja')->assertOk();
    $this->get('/two-factor-challenge')->assertRedirect(route('login'));

    preg_match('#src="([^"]*livewire[^"]*\.js[^"]*)"#', $halaman->getContent(), $skrip);
    expect($skrip)->not->toBeEmpty();
    $this->get(html_entity_decode($skrip[1]))->assertOk();
});

it('menolak login user biasa sesudah password benar, tanpa menghitungnya', function () {
    $user = userDengan();
    maintenance();

    foreach (range(1, 4) as $ke) {
        cobaMasuk($user->email);
        expect(pesanLogin())->toBe(PESAN_LOGIN);
        $this->assertGuest();
    }

    cobaMasuk($user->email, 'salah-sekali');
    expect(pesanLogin())->toBe(__('auth.failed'));

    maintenance(false);
    cobaMasuk($user->email);
    $this->assertAuthenticatedAs($user);
});

it('menolak langkah 2FA user biasa bila maintenance dinyalakan di antaranya', function () {
    $user = userDengan();
    $secret = aktifkan2fa($user);
    cobaMasuk($user->email)->assertRedirect(route('two-factor.login'));
    maintenance();

    $this->post('/two-factor-challenge', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
        ->assertRedirect(route('login'));
    $this->assertGuest();
    expect(pesanLogin())->toBe(PESAN_LOGIN);
});

it('membiarkan Super Admin masuk lewat captcha dan 2FA lalu memakai sistem', function () {
    keamanan(['captcha' => true]);
    menu('users');
    $admin = superAdmin();
    $secret = aktifkan2fa($admin);
    maintenance();
    captchaBerjawaban();

    cobaMasuk($admin->email, tambahan: ['captcha' => 'abcde'])->assertRedirect(route('two-factor.login'));
    $this->get('/two-factor-challenge')->assertOk();
    $this->post('/two-factor-challenge', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertRedirect('/');

    $this->assertAuthenticatedAs($admin);
    $this->get('/')->assertOk()->assertSee('Mode maintenance aktif');
    $lain = userDengan();
    kirimLivewire(snapshotLivewire('/users'), [['toggleActive', [$lain->id]]])->assertOk();
    expect($lain->fresh()->is_active)->toBeFalse();
});

it('membiarkan Super Admin mereset password', function () {
    $admin = superAdmin();
    maintenance();

    $this->post('/forgot-password', ['email' => $admin->email])->assertSessionHasNoErrors();
    $this->post('/reset-password', [
        'token' => Password::createToken($admin), 'email' => $admin->email,
        'password' => 'baru-sekali-123', 'password_confirmation' => 'baru-sekali-123',
    ])->assertRedirect(route('login'));
});

it('hanya mengizinkan Super Admin membuka pengaturannya, walau hak menu diberikan', function () {
    $this->actingAs(userDengan(['maintenance' => ['view', 'update']]));

    $this->get('/pengaturan/maintenance')->assertForbidden();
    Livewire::test(Halaman::class)->assertForbidden();
});

it('menyalakan dan mematikan dari sistem serta mencatatnya', function () {
    $this->actingAs(superAdmin());
    $this->get('/pengaturan/maintenance')->assertOk();

    Livewire::test(Halaman::class)->call('activate')->assertRedirect(route('settings.maintenance'));
    expect(Setting::get('maintenance'))->toBeTrue()
        ->and(ActivityLog::where('module', 'settings')->latest('id')->first()->subject_label)->toBe('maintenance');

    Livewire::test(Halaman::class)->call('deactivate')->assertRedirect(route('settings.maintenance'));
    expect(Setting::get('maintenance'))->toBeFalse();
});

it('bisa dimatikan lewat command', function () {
    maintenance();

    $this->artisan('maintenance:off')->assertSuccessful();

    expect(Setting::get('maintenance'))->toBeFalse();
});

it('menambah menu maintenance tanpa hak bawaan untuk Admin', function () {
    Menu::query()->delete();
    $this->seed(DatabaseSeeder::class);

    expect(Menu::firstWhere('key', 'maintenance')->parent->key)->toBe('settings')
        ->and(RoleMenuPermission::whereRelation('menu', 'key', 'maintenance')->count())->toBe(0);
});
