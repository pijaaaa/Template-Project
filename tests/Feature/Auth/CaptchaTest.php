<?php

use Illuminate\Support\Facades\Route;

beforeEach(fn () => $this->withoutVite());

function cobaLogin(string $email, string $password = 'password', array $tambahan = [])
{
    return test()->post('/login', ['email' => $email, 'password' => $password, ...$tambahan]);
}

it('hanya mendaftarkan route auth yang dipakai', function (string $name) {
    expect(Route::has($name))->toBeFalse();
})->with([
    'register', 'user-profile-information.update', 'user-password.update', 'password.confirm',
    'two-factor.enable', 'two-factor.disable', 'two-factor.qr-code', 'passkey.login',
]);

it('menampilkan captcha berlabel saat menyala', function () {
    $this->get('/login')->assertOk()
        ->assertSee('/captcha/default', false)
        ->assertSee('for="captcha"', false)
        ->assertSee('name="captcha"', false)
        ->assertSee('Ganti gambar');
});

it('menolak login tanpa jawaban captcha yang benar', function (array $kiriman) {
    $user = userDengan();
    captchaBerjawaban();

    cobaLogin($user->email, 'password', $kiriman)->assertSessionHasErrors('captcha')->assertSessionDoesntHaveErrors('email');

    $this->assertGuest();
})->with([
    'tanpa jawaban' => [[]],
    'jawaban salah' => [['captcha' => 'zzzzz']],
    'array' => [['captcha' => ['abcde']]],
]);

it('menerima jawaban benar, sekali pakai', function () {
    $user = userDengan();
    captchaBerjawaban('kunci');

    // Huruf besar-kecil tidak dibedakan.
    cobaLogin($user->email, 'password', ['captcha' => 'KUNCI'])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);

    $this->post('/logout');
    cobaLogin($user->email, 'password', ['captcha' => 'kunci'])->assertSessionHasErrors('captcha');
});

it('tidak meminta captcha saat dimatikan', function () {
    keamanan();
    $user = userDengan();

    $this->get('/login')->assertDontSee('/captcha/default', false);
    cobaLogin($user->email)->assertRedirect('/');
});

it('menyajikan gambar captcha dengan pembatas', function () {
    $this->get('/captcha/default')->assertOk()->assertHeader('X-RateLimit-Limit', '30');
});

it('menutup route captcha bawaan paket yang lain', function (string $url) {
    $this->get($url)->assertNotFound();
})->with(['/captcha/disable', '/captcha/fontsDirectory', '/captcha/flat', '/captcha/api/default', '/captcha/api']);
