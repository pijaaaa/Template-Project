<?php

use App\Models\ActivityLog;
use App\Notifications\ResetPasswordQueued;
use App\Services\LoginLock;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function () {
    $this->withoutVite();
    keamanan();
    Notification::fake();
});

const BALASAN = 'Jika email terdaftar dan aktif, link reset password sudah dikirim.';

function minta(string $email)
{
    return test()->from('/forgot-password')->post('/forgot-password', ['email' => $email]);
}

function kirimReset(string $token, string $email, string $password = 'Password-baru-123', ?string $ulang = null)
{
    return test()->from("/reset-password/$token")->post('/reset-password', [
        'token' => $token, 'email' => $email, 'password' => $password, 'password_confirmation' => $ulang ?? $password,
    ]);
}

it('menampilkan form dan tautan dari halaman login', function () {
    $this->get('/login')->assertSee(route('password.request'), false)->assertSee('Lupa password?');
    $this->get('/forgot-password')->assertOk()->assertSee('for="email"', false);
    $this->get('/reset-password/abc?email=a%40b.test')->assertOk()
        ->assertSee('value="a@b.test"', false)->assertSee('name="token"', false)->assertSee('for="password_confirmation"', false);
});

it('membalas sama untuk semua email', function (Closure $email) {
    $alamat = $email();

    foreach (range(1, 2) as $ke) {
        minta($alamat)->assertRedirect('/forgot-password')->assertSessionHasNoErrors()->assertSessionHas('status', BALASAN);
    }
})->with([
    'terdaftar' => [fn () => userDengan()->email],
    'tidak terdaftar' => [fn () => 'tidak.ada@contoh.test'],
    'nonaktif' => [fn () => userDengan(attributes: ['is_active' => false])->email],
]);

it('hanya mengirim ke user aktif yang terdaftar, sekali per menit, lewat antrean terenkripsi', function () {
    $aktif = userDengan();
    $nonaktif = userDengan(attributes: ['is_active' => false]);

    minta($aktif->email);
    minta($aktif->email);
    minta($nonaktif->email);
    minta('tidak.ada@contoh.test');

    Notification::assertSentToTimes($aktif, ResetPasswordQueued::class, 1);
    Notification::assertNotSentTo($nonaktif, ResetPasswordQueued::class);
    expect(new ResetPasswordQueued('x'))->toBeInstanceOf(ShouldQueue::class)->toBeInstanceOf(ShouldBeEncrypted::class);
});

it('menulis email dalam bahasa Indonesia dengan link', function () {
    config(['app.name' => 'Arsip Daerah']);
    $user = userDengan();

    $surat = (new ResetPasswordQueued('token-uji'))->toMail($user);
    $isi = (string) $surat->render();

    expect($surat->subject)->toBe('Atur ulang password Anda')
        ->and($isi)->toContain('Halo!', 'Atur ulang password', '60 menit', 'reset-password/token-uji', 'Arsip Daerah', 'Salam')
        ->not->toContain('You are receiving', 'Regards', 'All rights reserved', "you're having trouble");
});

it('mengganti password sekali, membuka kunci, mengakhiri sesi, dan mencatatnya', function () {
    $user = userDengan(['dashboard' => ['view']]);
    DB::table('sessions')->insert(['id' => 'sesi-lama', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    foreach (range(1, 6) as $ke) {
        app(LoginLock::class)->hit($user->email, '10.0.0.1');
    }
    $token = Password::createToken($user);

    kirimReset($token, $user->email)->assertRedirect(route('login'))->assertSessionHasNoErrors();

    expect(Hash::check('Password-baru-123', $user->fresh()->password))->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and(app(LoginLock::class)->hit($user->email, '10.0.0.9'))->toBe(0)
        ->and(ActivityLog::where('action', 'password_reset')->sole()->user_id)->toBe($user->id)
        ->and(ActivityLog::get()->toJson())->not->toContain($token, 'Password-baru-123');

    kirimReset($token, $user->email, 'Password-lain-456')->assertSessionHasErrors('email');
    expect(Hash::check('Password-baru-123', $user->fresh()->password))->toBeTrue();
});

it('memberi pesan sama untuk token salah, kedaluwarsa, atau email asing', function () {
    $user = userDengan();
    $token = Password::createToken($user);
    $pesan = 'Link reset password tidak berlaku. Minta link baru.';

    kirimReset('token-salah', $user->email)->assertSessionHasErrors(['email' => $pesan]);
    kirimReset($token, 'tidak.ada@contoh.test')->assertSessionHasErrors(['email' => $pesan]);
    $this->travel(61)->minutes();
    kirimReset($token, $user->email)->assertSessionHasErrors(['email' => $pesan]);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('tidak mereset password user nonaktif', function () {
    $user = userDengan(attributes: ['is_active' => false]);

    kirimReset(Password::createToken($user), $user->email)->assertSessionHasErrors(['email' => 'Link reset password tidak berlaku. Minta link baru.']);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
});

it('mewajibkan password minimal 8 dan terkonfirmasi', function (string $password, string $ulang) {
    $user = userDengan();

    kirimReset(Password::createToken($user), $user->email, $password, $ulang)->assertSessionHasErrors('password');
})->with([['pendek', 'pendek'], ['Password-baru-123', 'Password-beda-123']]);

it('membatasi permintaan per IP', function () {
    foreach (range(1, 5) as $ke) {
        minta("a$ke@contoh.test")->assertRedirect();
    }

    minta('a6@contoh.test')->assertTooManyRequests();
});

it('tidak menganggap email berbentuk array sebagai error server', function () {
    $this->post('/forgot-password', ['email' => ['x']])->assertSessionHasErrors('email');
});
