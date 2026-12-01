<?php

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Session\Middleware\AuthenticateSession;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    keamanan();
});

function masuk(string $email, string $password)
{
    return test()->post('/login', ['email' => $email, 'password' => $password]);
}

it('mengarahkan tamu ke halaman login', function () {
    $this->get('/')->assertRedirect(route('login'));
    $this->get('/komponen')->assertRedirect(route('login'));
});

it('menampilkan form login berlabel', function () {
    $this->get('/login')->assertOk()
        ->assertSee('for="email"', false)
        ->assertSee('for="password"', false)
        ->assertSee('type="password"', false)
        ->assertSee('Masuk');
});

it('memasukkan user dengan kredensial benar', function () {
    $user = userDengan(['dashboard' => ['view']]);

    masuk($user->email, 'password')->assertRedirect('/');

    $this->assertAuthenticatedAs($user);
});

it('memberi pesan yang sama untuk password salah dan email tak terdaftar', function () {
    $user = userDengan();

    masuk($user->email, 'salah-sekali')->assertSessionHasErrors(['email' => __('auth.failed')]);
    masuk('tidak.ada@contoh.test', 'salah-sekali')->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
});

it('menolak user nonaktif hanya setelah password benar', function () {
    $user = userDengan(attributes: ['is_active' => false]);

    masuk($user->email, 'salah-sekali')->assertSessionHasErrors(['email' => __('auth.failed')]);
    masuk($user->email, 'password')->assertSessionHasErrors(['email' => 'Akun Anda nonaktif.']);

    $this->assertGuest();
});

it('menolak email berbentuk array tanpa error server', function () {
    $this->post('/login', ['email' => ['x'], 'password' => 'password'])->assertSessionHasErrors('email');
});

it('membatasi percobaan login per menit', function () {
    // Penguncian per akun diuji di LockoutTest; ini pelindung banjir per IP.
    foreach (range(1, 30) as $ke) {
        masuk("target$ke@contoh.test", 'salah')->assertStatus(302);
    }

    masuk('target@contoh.test', 'salah')->assertTooManyRequests();
});

it('mengeluarkan user yang dinonaktifkan pada request berikutnya', function () {
    $user = userDengan(['dashboard' => ['view']]);
    $this->actingAs($user)->get('/')->assertOk();

    $user->update(['is_active' => false]);

    $this->get('/')->assertRedirect(route('login', ['nonaktif' => 1]));
    $this->assertGuest();

    // Dua kali: pada aksi Livewire, fetch mengikuti redirect dulu, lalu browser memuat URL itu lagi.
    foreach (range(1, 2) as $ke) {
        $this->get('/login?nonaktif=1')->assertSee('Akun Anda nonaktif.');
    }

    $this->get('/login')->assertDontSee('Akun Anda nonaktif.');
});

it('mengeluarkan sesi lama setelah password diganti', function () {
    $user = userDengan(['dashboard' => ['view']]);
    $this->actingAs($user)->get('/')->assertOk();

    $user->update(['password' => 'password-baru-123']);

    $this->get('/')->assertRedirect(route('login'));
});

it('menolak aksi Livewire dari user yang sudah dinonaktifkan', function () {
    $user = userDengan(['dashboard' => ['view']]);
    $halaman = $this->actingAs($user)->get('/komponen')->assertOk()->getContent();
    preg_match('/wire:snapshot="([^"]+)"/', $halaman, $cocok);
    $payload = ['components' => [['snapshot' => html_entity_decode($cocok[1], ENT_QUOTES), 'updates' => (object) [], 'calls' => []]]];

    $kirim = function () use ($payload) {
        // Di produksi tiap request adalah proses baru; di test state Livewire harus dibuang manual.
        Livewire::flushState();

        return $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), $payload);
    };

    $kirim()->assertOk();
    $user->update(['is_active' => false]);

    expect($kirim()->getStatusCode())->not->toBe(200);
    $this->assertGuest();
});

it('mendaftarkan penjaga sesi sebagai persistent middleware Livewire', function () {
    expect(Livewire::getPersistentMiddleware())->toContain(EnsureUserIsActive::class, AuthenticateSession::class);
});

it('tetap menutup registrasi', function () {
    $this->get('/register')->assertNotFound();
});

it('keluar lewat tombol Keluar', function () {
    $user = userDengan(['dashboard' => ['view']]);

    $this->actingAs($user)->get('/')->assertSee('Keluar')->assertSee($user->name);
    $this->post('/logout')->assertRedirect('/');

    $this->assertGuest();
});

it('menyediakan tombol mata hanya pada password di halaman masuk', function () {
    $isi = $this->withoutVite()->get('/login')->assertOk()->getContent();

    // Tetap password sampai diminta; tombolnya tidak boleh mengirim form.
    expect($isi)->toMatch('/<input[^>]*type="password"[^>]*name="password"|<input[^>]*name="password"[^>]*type="password"/')
        ->toContain('aria-label="Tampilkan password"')
        ->and(substr_count($isi, 'aria-label="Tampilkan password"'))->toBe(1)
        ->and($isi)->toMatch('/<button type="button"[^>]*aria-label="Tampilkan password"/');
});
