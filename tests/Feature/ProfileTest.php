<?php

use App\Livewire\Profile;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(fn () => $this->withoutVite());

it('bisa dibuka setiap user yang login, tanpa hak menu apa pun', function () {
    $this->get('/profil')->assertRedirect(route('login'));

    $this->actingAs(userDengan())->get('/profil')->assertOk()
        ->assertSee('<title>Profil - ', false)
        ->assertSee('aria-label="Profil"', false);
});

it('mengubah nama sendiri', function () {
    $this->actingAs($user = userDengan());

    Livewire::test(Profile::class)->assertSet('name', $user->name)
        ->set('name', '')->call('saveName')->assertHasErrors(['name' => 'required'])
        ->set('name', 'Nama Saya')->call('saveName')->assertHasNoErrors()->assertRedirect(route('profile'));

    expect($user->fresh()->name)->toBe('Nama Saya');
});

it('menolak ganti password yang tidak sah', function (string $current, string $new, string $confirmation, string $field) {
    $this->actingAs($user = userDengan());

    Livewire::test(Profile::class)
        ->set('current_password', $current)->set('password', $new)->set('password_confirmation', $confirmation)
        ->call('savePassword')->assertHasErrors($field);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
})->with([
    'password lama salah' => ['salah', 'Password-baru-123', 'Password-baru-123', 'current_password'],
    'terlalu pendek' => ['password', 'pendek', 'pendek', 'password'],
    'konfirmasi beda' => ['password', 'Password-baru-123', 'Password-lain-123', 'password'],
]);

it('mengganti password, mengosongkan field, dan sesi tetap login', function () {
    $this->actingAs($user = userDengan());
    $snapshot = snapshotLivewire('/profil');

    $balasan = kirimLivewire($snapshot, [['savePassword', []]], [
        'current_password' => 'password', 'password' => 'Password-baru-123', 'password_confirmation' => 'Password-baru-123',
    ])->assertOk();

    expect(Hash::check('Password-baru-123', $user->fresh()->password))->toBeTrue()
        ->and($balasan->json('components.0.snapshot'))->not->toContain('Password-baru-123');
    $this->get('/profil')->assertOk();
});

it('menyimpan tema untuk user yang login', function (string $theme) {
    $this->actingAs($user = userDengan());

    $this->putJson('/tema', ['theme' => $theme])->assertNoContent();

    expect($user->fresh()->theme)->toBe($theme);
})->with(['light', 'dark', 'system']);

it('menolak tema tidak dikenal dan tamu', function () {
    $this->putJson('/tema', ['theme' => 'dark'])->assertUnauthorized();

    $this->actingAs($user = userDengan());
    $this->putJson('/tema', ['theme' => 'ungu'])->assertUnprocessable();
    $this->putJson('/tema', [])->assertUnprocessable();

    expect($user->fresh()->theme)->toBe('system');
});

it('menyertakan pilihan tema dari server hanya untuk user login', function () {
    $this->get('/login')->assertDontSee('<meta name="theme-preference"', false);

    $this->actingAs(userDengan(attributes: ['theme' => 'dark']))->get('/profil')
        ->assertSeeInOrder(['<meta name="theme-preference" content="dark"', '<meta name="csrf-token"', 'window.theme ='], false);
});

function profilBelumTerverifikasi(): App\Models\User
{
    $user = userDengan();
    $user->forceFill(['email_verified_at' => null])->saveQuietly();
    test()->actingAs($user);

    return $user;
}

it('menolak ganti email dengan password salah dan menghitungnya ke batas bersama', function () {
    $user = userDengan();
    $this->actingAs($user);
    Illuminate\Support\Facades\RateLimiter::clear('confirm-password:'.$user->id);
    Illuminate\Support\Facades\Notification::fake();

    Livewire::test(Profile::class)->set('new_email', 'baru@contoh.test')->set('email_password', 'salah')
        ->call('saveEmail')->assertHasErrors('email_password')->assertSet('email_password', '');

    expect(Illuminate\Support\Facades\RateLimiter::attempts('confirm-password:'.$user->id))->toBe(1)
        ->and($user->fresh()->email)->not->toBe('baru@contoh.test');
    Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('menolak email yang dipakai user lain atau tidak valid', function (string $email) {
    App\Models\User::factory()->create(['email' => 'dipakai@contoh.test']);
    $this->actingAs($user = userDengan());

    Livewire::test(Profile::class)->set('new_email', $email)->set('email_password', 'password')
        ->call('saveEmail')->assertHasErrors('new_email');

    expect($user->fresh()->email)->not->toBe($email);
})->with(['dipakai@contoh.test', 'bukan-email', '']);

it('mengganti email, mengosongkan verifikasi, dan mengirim link ke alamat baru', function () {
    Illuminate\Support\Facades\Notification::fake();
    $this->actingAs($user = userDengan());

    Livewire::test(Profile::class)->set('new_email', 'baru@contoh.test')->set('email_password', 'password')
        ->call('saveEmail')->assertHasNoErrors()->assertDispatched('toast')
        ->assertSet('email_password', '')->assertSet('new_email', '');

    $user->refresh();
    expect($user->email)->toBe('baru@contoh.test')->and($user->hasVerifiedEmail())->toBeFalse();
    Illuminate\Support\Facades\Notification::assertSentTo($user, App\Notifications\VerifyEmailAddress::class,
        fn ($n, $channels, $notifiable) => $notifiable->email === 'baru@contoh.test');
});

it('email yang sama, beda huruf besar, tidak mengosongkan verifikasi dan tidak mengirim', function () {
    Illuminate\Support\Facades\Notification::fake();
    $this->actingAs($user = userDengan());

    Livewire::test(Profile::class)->set('new_email', strtoupper($user->email))->set('email_password', 'password')
        ->call('saveEmail')->assertHasNoErrors()->assertDispatched('toast', message: 'Email tidak berubah.');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('memberi tahu alamat lama yang terverifikasi saat email diganti, lewat penerima sekali pakai', function () {
    Illuminate\Support\Facades\Notification::fake();
    $this->actingAs($user = userDengan());
    $lama = $user->email;

    Livewire::test(Profile::class)->set('new_email', 'baru@contoh.test')->set('email_password', 'password')->call('saveEmail');

    Illuminate\Support\Facades\Notification::assertSentOnDemand(App\Notifications\EmailChanged::class,
        function (App\Notifications\EmailChanged $n, $channels, $notifiable) use ($lama) {
            $teks = $n->toMail($notifiable)->render()->toHtml();

            return $notifiable->routes['mail'] === $lama && $n instanceof Illuminate\Contracts\Queue\ShouldQueue
                && $n instanceof Illuminate\Contracts\Queue\ShouldBeEncrypted
                && str_contains($teks, 'baru@contoh.test') && str_contains($teks, 'administrator');
        });
});

it('tidak memberi tahu alamat lama yang belum terverifikasi atau bila email tidak berubah', function () {
    Illuminate\Support\Facades\Notification::fake();
    $user = profilBelumTerverifikasi();

    Livewire::test(Profile::class)->set('new_email', 'baru@contoh.test')->set('email_password', 'password')->call('saveEmail');

    $this->actingAs($sudah = userDengan());
    Livewire::test(Profile::class)->set('new_email', strtoupper($sudah->email))->set('email_password', 'password')->call('saveEmail');

    Illuminate\Support\Facades\Notification::assertSentOnDemandTimes(App\Notifications\EmailChanged::class, 0);
});

it('membatasi percobaan ganti email 5 kali per menit sesudah password benar', function () {
    Illuminate\Support\Facades\Notification::fake();
    $this->actingAs($user = userDengan());
    Illuminate\Support\Facades\RateLimiter::clear('email-change:'.$user->id);
    $email = $user->email;

    $page = Livewire::test(Profile::class);
    foreach (range(1, 5) as $_) {
        $page->set('new_email', '')->set('email_password', 'password')->call('saveEmail')->assertHasErrors('new_email');
    }
    $page->set('new_email', 'baru@contoh.test')->set('email_password', 'password')->call('saveEmail')->assertHasErrors('new_email');

    expect($page->errors()->first('new_email'))->toStartWith('Terlalu sering. Coba lagi dalam')
        ->and($user->fresh()->email)->toBe($email);
    Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('mengirim ulang link hanya bila belum terverifikasi', function () {
    Illuminate\Support\Facades\Notification::fake();
    $user = profilBelumTerverifikasi();

    Livewire::test(Profile::class)->call('sendVerification')->assertDispatched('toast');
    Illuminate\Support\Facades\Notification::assertSentTo($user, App\Notifications\VerifyEmailAddress::class);

    Illuminate\Support\Facades\Notification::fake();
    $this->actingAs(userDengan());
    Livewire::test(Profile::class)->call('sendVerification');
    Illuminate\Support\Facades\Notification::assertNothingSent();
});

it('membatasi kirim ulang link 3 kali per menit', function () {
    Illuminate\Support\Facades\Notification::fake();
    $user = profilBelumTerverifikasi();
    Illuminate\Support\Facades\RateLimiter::clear('email-verification:'.$user->id);

    $page = Livewire::test(Profile::class);
    foreach (range(1, 3) as $_) {
        $page->call('sendVerification')->assertDispatched('toast');
    }
    $page->call('sendVerification');

    Illuminate\Support\Facades\Notification::assertSentToTimes($user, App\Notifications\VerifyEmailAddress::class, 3);
});

it('menampilkan alamat, status, dan tombol sesuai keadaan', function () {
    $this->actingAs($user = userDengan());
    Livewire::test(Profile::class)->assertSee('Terverifikasi')->assertDontSee('Belum terverifikasi')->assertDontSee('Kirim ulang link');

    $user->forceFill(['email_verified_at' => null])->saveQuietly();
    Livewire::test(Profile::class)->assertSee($user->email)->assertSee('Belum terverifikasi')->assertSee('Kirim ulang link');
});
