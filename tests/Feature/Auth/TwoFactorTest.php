<?php

use App\Livewire\TwoFactor;
use App\Livewire\Users\Index as Users;
use App\Models\ActivityLog;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Fortify;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->withoutVite();
    keamanan(['max_attempts' => 3, 'lock_minutes' => 10]);
});

/** Pasang 2FA aktif langsung di database; hasilnya secret TOTP. */
function aktifkan2fa(User $user): string
{
    $secret = app(Google2FA::class)->generateSecretKey();
    $user->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
        'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['cadangan-satu', 'cadangan-dua'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $secret;
}

function secretMilik(User $user): string
{
    return Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);
}

function otp(string $secret): string
{
    return app(Google2FA::class)->getCurrentOtp($secret);
}

/** Langkah password; user ber-2FA berhenti di tantangan. */
function masukkanPassword(User $user, string $password = 'password')
{
    return test()->post('/login', ['email' => $user->email, 'password' => $password]);
}

it('mengaktifkan hanya dengan password saat ini, dan berlaku setelah kode benar', function () {
    $user = userDengan();
    $this->actingAs($user);
    $komponen = Livewire::test(TwoFactor::class)->set('password', 'salah-sekali')->call('enable')
        ->assertHasErrors('password')->assertSet('password', '');
    expect($user->fresh()->two_factor_secret)->toBeNull();

    $komponen->set('password', 'password')->call('enable')->assertHasNoErrors()->assertSet('password', '');
    $secret = secretMilik($user);
    $komponen->assertSee($secret)->assertSeeHtml('data-qr');
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();

    $komponen->set('code', '000000')->call('confirm')->assertHasErrors('code')->assertSee($secret);
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();

    $komponen->set('code', otp($secret))->call('confirm')->assertHasNoErrors()->assertDontSee($secret);
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    $kode = $user->fresh()->recoveryCodes();
    expect($kode)->toHaveCount(8);
    $komponen->assertSee($kode[0])->assertSee($kode[7]);

    // Kode cadangan tampil sekali saja.
    $komponen->call('$refresh')->assertDontSee($kode[0]);
});

it('tidak menampilkan secret lagi setelah masa pengaturan lewat', function () {
    $user = userDengan();
    $this->actingAs($user);
    Livewire::test(TwoFactor::class)->set('password', 'password')->call('enable');
    $secret = secretMilik($user);

    $this->travel(11)->minutes();
    Livewire::test(TwoFactor::class)->assertDontSee($secret)
        ->set('code', otp($secret))->call('confirm')->assertHasErrors('password');
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();

    // Mengaktifkan lagi membuat secret baru.
    Livewire::test(TwoFactor::class)->set('password', 'password')->call('enable');
    expect(secretMilik($user))->not->toBe($secret);
});

it('meminta password untuk membuat ulang kode cadangan dan mematikan', function () {
    $user = userDengan();
    aktifkan2fa($user);
    $this->actingAs($user);
    $komponen = Livewire::test(TwoFactor::class)->assertDontSee('cadangan-satu');

    $komponen->call('regenerate')->assertHasErrors('password');
    $komponen->call('disable')->assertHasErrors('password');
    expect($user->fresh()->recoveryCodes())->toContain('cadangan-satu');

    $komponen->set('password', 'password')->call('regenerate')->assertHasNoErrors();
    $baru = $user->fresh()->recoveryCodes();
    expect($baru)->not->toContain('cadangan-satu');
    $komponen->assertSee($baru[0]);

    $komponen->set('password', 'password')->call('disable')->assertHasNoErrors();
    expect($user->fresh()->only('two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'))
        ->toBe(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);
});

it('menolak mengganti secret selagi 2FA aktif', function (string $aksi) {
    $user = userDengan();
    $secret = aktifkan2fa($user);
    $this->actingAs($user);

    Livewire::test(TwoFactor::class)->set('password', 'password')->call($aksi)->assertForbidden();
    expect(secretMilik($user))->toBe($secret);
})->with(['enable', 'confirm']);

it('berhenti di tantangan lalu menerima kode TOTP', function () {
    $user = userDengan(['dashboard' => ['view']]);
    $secret = aktifkan2fa($user);

    masukkanPassword($user)->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
    $this->get('/two-factor-challenge')->assertOk()->assertSee('name="code"', false)->assertSee('name="recovery_code"', false);

    $this->post('/two-factor-challenge', ['code' => otp($secret)])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
    expect(LoginHistory::where('event', 'success')->count())->toBe(1)
        ->and((int) DB::table('login_throttles')->sum('attempts'))->toBe(0);
});

it('menerima kode cadangan satu kali', function () {
    $user = userDengan(['dashboard' => ['view']]);
    aktifkan2fa($user);

    masukkanPassword($user);
    $this->post('/two-factor-challenge', ['recovery_code' => 'cadangan-satu'])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
    $this->post('/logout');

    masukkanPassword($user);
    $this->post('/two-factor-challenge', ['recovery_code' => 'cadangan-satu'])->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
});

it('menghitung kode salah ke penguncian', function () {
    $user = userDengan();
    $secret = aktifkan2fa($user);

    masukkanPassword($user);
    foreach (range(1, 3) as $ke) {
        $this->post('/two-factor-challenge', ['code' => '000000'])->assertRedirect(route('two-factor.login'));
    }

    $this->post('/two-factor-challenge', ['code' => otp($secret)])->assertRedirect(route('login'))->assertSessionHasErrors('email');
    $this->assertGuest();
    expect(LoginHistory::where('event', 'failed')->count())->toBe(4);

    // Langkah password ikut terkunci, dan tantangan yang tertunda sudah dibuang.
    $this->get('/two-factor-challenge')->assertRedirect(route('login'));
    masukkanPassword($user)->assertSessionHasErrors('email');
    $this->get('/two-factor-challenge')->assertRedirect(route('login'));
});

it('tidak menghitung password yang benar sebagai kegagalan', function () {
    $user = userDengan(['dashboard' => ['view']]);
    $secret = aktifkan2fa($user);

    masukkanPassword($user, 'salah-sekali');
    masukkanPassword($user, 'salah-sekali');
    masukkanPassword($user)->assertRedirect(route('two-factor.login'));
    $this->post('/two-factor-challenge', ['code' => otp($secret)])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
});

it('tidak mereset hitungan kode salah dengan mengulang langkah password', function () {
    $user = userDengan();
    $secret = aktifkan2fa($user);

    foreach (range(1, 3) as $ke) {
        masukkanPassword($user);
        $this->post('/two-factor-challenge', ['code' => '000000']);
    }

    masukkanPassword($user)->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('mengarahkan tantangan tanpa login tertunda ke halaman login', function () {
    $this->get('/two-factor-challenge')->assertRedirect(route('login'));
    $this->post('/two-factor-challenge', ['code' => '000000']);
    $this->assertGuest();
    $this->get('/two-factor-challenge')->assertRedirect(route('login'));
});

it('menolak tantangan bila user dinonaktifkan di antara dua langkah', function () {
    $user = userDengan();
    $secret = aktifkan2fa($user);

    masukkanPassword($user);
    $user->update(['is_active' => false]);

    $this->post('/two-factor-challenge', ['code' => otp($secret)])->assertRedirect(route('login'));
    $this->assertGuest();
});

it('kembali ke login bila 2FA direset di antara dua langkah', function () {
    $user = userDengan();
    aktifkan2fa($user);

    masukkanPassword($user);
    $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

    $this->post('/two-factor-challenge', ['code' => '000000'])->assertRedirect(route('login'));
    $this->assertGuest();
});

it('mengalihkan role wajib 2FA ke profil sampai aktif', function () {
    $user = userDengan(['dashboard' => ['view'], 'users' => ['view', 'update']]);
    $lain = userDengan();
    $this->actingAs($user);
    $snapshot = snapshotLivewire('/users');

    $user->role->update(['require_2fa' => true]);
    $this->actingAs($user->fresh());

    $this->get('/')->assertRedirect(route('profile'));
    $this->get('/users')->assertRedirect(route('profile'));
    kirimLivewire($snapshot, [['toggleActive', [$lain->id]]])->assertRedirect(route('profile'));
    expect($lain->fresh()->is_active)->toBeTrue();

    $this->get('/profil')->assertOk()->assertSee('Role Anda mewajibkan 2FA');
    $this->put('/tema', ['theme' => 'dark'])->assertNoContent();

    // Aksi di halaman profil tetap jalan.
    preg_match_all('/wire:snapshot="([^"]+)"/', $this->get('/profil')->getContent(), $cocok);
    $duaFaktor = collect($cocok[1])->map(fn ($isi) => html_entity_decode($isi, ENT_QUOTES))
        ->first(fn ($isi) => str_contains($isi, '"name":"two-factor"'));
    kirimLivewire($duaFaktor, [['enable', []]], ['password' => 'password'])->assertOk();
    expect($user->fresh()->two_factor_secret)->not->toBeNull();

    $user->fresh()->forceFill(['two_factor_confirmed_at' => now()])->save();
    $this->actingAs($user->fresh());
    $this->get('/')->assertOk();

    $this->post('/logout');
    $this->assertGuest();
});

it('tidak membiarkan role wajib 2FA mematikannya', function () {
    $user = userDengan();
    $user->role->update(['require_2fa' => true]);
    aktifkan2fa($user);
    $this->actingAs($user);

    Livewire::test(TwoFactor::class)->assertDontSeeHtml('wire:click="disable"')
        ->set('password', 'password')->call('disable')->assertForbidden();
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

it('mengizinkan hanya Super Admin mereset 2FA orang lain', function () {
    $admin = superAdmin();
    $target = userDengan();
    aktifkan2fa($target);

    $this->actingAs(userDengan(['users' => ['view', 'create', 'update', 'delete']]));
    Livewire::test(Users::class)->assertDontSeeHtml('resetTwoFactor')->call('resetTwoFactor', $target->id)->assertForbidden();
    expect($target->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();

    $this->actingAs($admin);
    Livewire::test(Users::class)->assertSeeHtml("resetTwoFactor($target->id)")->call('resetTwoFactor', $target->id)->assertHasNoErrors();
    expect($target->fresh()->two_factor_secret)->toBeNull();

    aktifkan2fa($admin);
    Livewire::test(Users::class)->assertDontSeeHtml("resetTwoFactor($admin->id)")->call('resetTwoFactor', $admin->id)->assertForbidden();
    expect($admin->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

it('tidak menaruh secret atau kode cadangan di log, riwayat, atau snapshot', function () {
    $user = userDengan();
    $this->actingAs($user);
    $komponen = Livewire::test(TwoFactor::class)->set('password', 'password')->call('enable');
    $secret = secretMilik($user);
    $rahasia = [$secret, $user->fresh()->two_factor_secret, $user->fresh()->two_factor_recovery_codes, ...$user->fresh()->recoveryCodes()];
    $snapshot = [json_encode($komponen->snapshot)];

    $komponen->set('code', otp($secret))->call('confirm');
    $snapshot[] = json_encode($komponen->snapshot);
    $komponen->set('password', 'password')->call('regenerate');
    $snapshot[] = json_encode($komponen->snapshot);
    array_push($rahasia, $user->fresh()->two_factor_recovery_codes, ...$user->fresh()->recoveryCodes());

    $isi = implode('', $snapshot).ActivityLog::all()->toJson().LoginHistory::all()->toJson().$user->fresh()->toJson();
    expect(ActivityLog::where('action', 'updated')->count())->toBeGreaterThan(0);

    foreach ($rahasia as $nilai) {
        expect($isi)->not->toContain($nilai);
    }
});
