<?php

use App\Livewire\TwoFactor;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    $this->withoutVite();
    keamanan();
    config(['session.driver' => 'database']);
});

function sesiTersimpan(User $user, string $id): void
{
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
}

/** @return list<string> */
function idSesi(User $user): array
{
    return DB::table('sessions')->where('user_id', $user->id)->orderBy('id')->pluck('id')->all();
}

/** Buang state request sebelumnya; tanpa ini sesi di memori membuat test lolos tanpa membaca database. */
function requestBersih(): void
{
    Auth::forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('auth.driver');
}

it('mengakhiri sesi lain milik akun yang login, bukan milik akun lain', function () {
    $user = userDengan();
    $lain = userDengan();
    sesiTersimpan($user, 'lama-1');
    sesiTersimpan($user, 'lama-2');
    sesiTersimpan($lain, 'milik-lain');

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');

    expect(idSesi($user))->toHaveCount(1)->not->toContain('lama-1', 'lama-2')
        ->and(idSesi($lain))->toBe(['milik-lain']);
});

it('tidak mengakhiri sesi pada login gagal atau pengecekan password tanpa login', function () {
    $user = userDengan();
    sesiTersimpan($user, 'lama');

    $this->post('/login', ['email' => $user->email, 'password' => 'salah-sekali']);
    $this->assertGuest();
    expect(Auth::validate(['email' => $user->email, 'password' => 'password']))->toBeTrue()
        ->and(idSesi($user))->toBe(['lama']);

    $this->actingAs($user);
    Livewire::test(TwoFactor::class)->set('password', 'password')->call('enable')->assertHasNoErrors();
    expect(idSesi($user))->toBe(['lama']);
});

it('baru mengakhiri sesi lain setelah kode 2FA lolos', function () {
    $user = userDengan();
    $secret = aktifkan2fa($user);
    sesiTersimpan($user, 'lama');

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $this->post('/two-factor-challenge', ['code' => '000000']);
    $this->assertGuest();
    expect(idSesi($user))->toBe(['lama']);

    $this->post('/two-factor-challenge', ['code' => app(Google2FA::class)->getCurrentOtp($secret)])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
    expect(idSesi($user))->toHaveCount(1)->not->toContain('lama');
});

it('mempertahankan sesi baru pada request berikutnya dan mengeluarkan perangkat lama', function () {
    $user = userDengan(['dashboard' => ['view']]);
    $nama = config('session.cookie');
    $masuk = function () use ($user, $nama) {
        requestBersih();

        return $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/')->getCookie($nama)->getValue();
    };

    $perangkatA = $masuk();
    requestBersih();
    $this->withCookie($nama, $perangkatA)->get('/')->assertOk();

    $this->defaultCookies = [];
    $perangkatB = $masuk();

    requestBersih();
    $this->withCookie($nama, $perangkatA)->get('/')->assertRedirect(route('login'));
    requestBersih();
    $this->withCookie($nama, $perangkatB)->get('/')->assertOk();
    expect(idSesi($user))->toBe([$perangkatB]);
});

it('tidak menyentuh tabel sesi bila driver bukan database', function () {
    config(['session.driver' => 'array']);
    $user = userDengan();
    sesiTersimpan($user, 'lama');

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');

    $this->assertAuthenticatedAs($user);
    expect(idSesi($user))->toBe(['lama']);
});

it('tidak menerbitkan cookie ingat-saya walau diminta', function (bool $duaFaktor) {
    $user = userDengan();
    $secret = $duaFaktor ? aktifkan2fa($user) : null;
    $recaller = auth()->guard()->getRecallerName();

    $respons = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => '1']);

    if ($duaFaktor) {
        $respons->assertRedirect(route('two-factor.login'))->assertSessionHas('login.remember', false);
        $respons = $this->post('/two-factor-challenge', ['code' => app(Google2FA::class)->getCurrentOtp($secret)]);
    }

    $respons->assertRedirect('/')->assertCookieMissing($recaller);
    $this->assertAuthenticatedAs($user);
})->with(['biasa' => false, '2FA' => true]);

it('mematikan cookie ingat-saya lama saat ada login baru', function () {
    $user = userDengan(['dashboard' => ['view']]);
    [$nama, $cookie] = cookieIngatSaya($user);

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');
    $sesiBaru = idSesi($user);

    requestBersih();
    $this->withCookie($nama, $cookie)->get('/')->assertRedirect(route('login'));
    expect(idSesi($user))->toBe($sesiBaru);
});

it('tidak mengakhiri sesi saat login ditolak', function (string $sebab) {
    $user = userDengan(attributes: ['is_active' => $sebab !== 'nonaktif']);
    Setting::put('maintenance', $sebab === 'maintenance');
    sesiTersimpan($user, 'lama');

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->assertGuest();
    expect(idSesi($user))->toBe(['lama']);
})->with(['nonaktif', 'maintenance']);
