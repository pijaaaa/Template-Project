<?php

use App\Livewire\Profile;
use App\Livewire\Users\Index as Users;
use App\Models\ActivityLog;
use App\Models\LoginHistory;
use App\Models\User;
use App\Notifications\AccountCreated;
use App\Notifications\AccountLocked;
use App\Notifications\PasswordChanged;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    keamanan(['max_attempts' => 3, 'lock_minutes' => 10]);
});

function admin(): User
{
    menu('users');
    test()->actingAs($admin = superAdmin());

    return $admin;
}

function buatUser(array $ubah = [])
{
    $form = ['name' => 'Baru', 'email' => 'baru@contoh.test', 'password' => 'Awal-rahasia-77', 'role_id' => roleDengan()->id, 'is_active' => true, ...$ubah];

    return Livewire::test(Users::class)->call('create')->set('form', $form)->call('save')->assertHasNoErrors();
}

function tebak(User|string $user, string $password = 'salah-sekali', string $ip = '10.0.0.1')
{
    $email = is_string($user) ? $user : $user->email;

    return test()->withServerVariables(['REMOTE_ADDR' => $ip])->post('/login', ['email' => $email, 'password' => $password]);
}

it('mengirim email akun baru sekali, tanpa password', function () {
    Notification::fake();
    admin();

    buatUser();
    $baru = User::firstWhere('email', 'baru@contoh.test');

    Notification::assertSentToTimes($baru, AccountCreated::class, 1);
    Notification::assertNotSentTo($baru, PasswordChanged::class);
    $isi = (string) (new AccountCreated)->toMail($baru)->render();
    expect($isi)->toContain(route('login'), 'baru@contoh.test')->not->toContain('Awal-rahasia-77');
});

it('tidak mengirim email akun baru untuk user nonaktif atau hasil seeder', function () {
    Notification::fake();
    $this->seed(DatabaseSeeder::class);
    $this->actingAs(User::sole());

    buatUser(['is_active' => false]);

    Notification::assertNothingSent();
});

it('memberi tahu pemilik saat password diganti dari profil', function () {
    Notification::fake();
    $user = userDengan();
    $this->actingAs($user);

    Livewire::test(Profile::class)->set('current_password', 'password')
        ->set('password', 'Baru-sekali-123')->set('password_confirmation', 'Baru-sekali-123')
        ->call('savePassword')->assertHasNoErrors();

    Notification::assertSentToTimes($user, PasswordChanged::class, 1);
    expect((string) (new PasswordChanged)->toMail($user)->render())->not->toContain('Baru-sekali-123');
});

it('memberi tahu pemilik saat password direset lewat email', function () {
    Notification::fake();
    $user = userDengan();

    $this->post('/reset-password', [
        'token' => Password::createToken($user), 'email' => $user->email,
        'password' => 'Baru-sekali-123', 'password_confirmation' => 'Baru-sekali-123',
    ])->assertSessionHasNoErrors();

    Notification::assertSentToTimes($user, PasswordChanged::class, 1);
});

it('memberi tahu hanya saat admin benar-benar mengisi password', function () {
    Notification::fake();
    admin();
    $user = userDengan();
    $halaman = Livewire::test(Users::class);

    $halaman->call('edit', $user->id)->set('form.name', 'Ganti Nama')->call('save')->assertHasNoErrors();
    Notification::assertNothingSent();

    $halaman->call('edit', $user->id)->set('form.password', 'Dari-admin-123')->call('save')->assertHasNoErrors();
    Notification::assertSentToTimes($user, PasswordChanged::class, 1);
    Notification::assertNotSentTo($user, AccountCreated::class);
});

it('memberi tahu sekali saat akun terkunci', function () {
    Notification::fake();
    $user = userDengan();

    tebak($user);
    tebak($user);
    Notification::assertNothingSent();

    tebak($user);
    tebak($user);
    tebak($user, 'password');

    Notification::assertSentToTimes($user, AccountLocked::class, 1);
    expect((string) (new AccountLocked(10))->toMail($user)->render())->toContain('10 menit');
});

it('memberi tahu saat kode 2FA yang salah mengunci akun', function () {
    Notification::fake();
    $user = userDengan();
    aktifkan2fa($user);

    tebak($user, 'password');
    Notification::assertNothingSent();

    foreach (range(1, 4) as $ke) {
        $this->post('/two-factor-challenge', ['code' => '000000']);
    }

    Notification::assertSentToTimes($user, AccountLocked::class, 1);
});

it('tidak memberi alarm saat password benar pada percobaan terakhir user ber-2FA', function () {
    Notification::fake();
    $user = userDengan();
    aktifkan2fa($user);

    tebak($user);
    tebak($user);
    tebak($user, 'password')->assertRedirect(route('two-factor.login'));

    Notification::assertNothingSent();
});

it('tidak mengirim untuk email asing, user nonaktif, atau blokir IP', function () {
    Notification::fake();
    $nonaktif = userDengan(attributes: ['is_active' => false]);
    foreach (range(1, 4) as $ke) {
        tebak('asing@contoh.test');
        tebak($nonaktif, ip: '10.0.0.2');
    }

    foreach (range(1, 12) as $ke) {
        tebak("lain$ke@contoh.test", ip: '10.0.0.3');
    }
    tebak(userDengan(), ip: '10.0.0.3');

    Notification::assertNothingSent();
});

it('tidak mengirim apa pun bila modulnya dimatikan', function () {
    saklarEmail(true, ['account' => false, 'security' => false]);
    admin();
    buatUser();
    $user = User::firstWhere('email', 'baru@contoh.test');
    Livewire::test(Users::class)->call('edit', $user->id)->set('form.password', 'Dari-admin-123')->call('save');
    auth()->logout();
    foreach (range(1, 3) as $ke) {
        tebak($user);
    }

    expect(emailTerkirim())->toBe(0);
});

it('mengirim email sungguhan saat saklar menyala', function () {
    admin();
    buatUser();

    expect(emailTerkirim())->toBe(1);
});

// Antrean sync + SMTP mati: kegagalan terburuk, tidak boleh menjadi error 500.
it('tidak menggagalkan aksi saat email gagal dikirim', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    Mail::purge('smtp');
    admin();

    buatUser();
    $user = User::firstWhere('email', 'baru@contoh.test');
    expect($user)->not->toBeNull();

    $this->actingAs($user);
    Livewire::test(Profile::class)->set('current_password', 'Awal-rahasia-77')
        ->set('password', 'Baru-sekali-123')->set('password_confirmation', 'Baru-sekali-123')
        ->call('savePassword')->assertHasNoErrors();

    auth()->logout();
    tebak($user);
    tebak($user);
    tebak($user)->assertRedirect()->assertSessionHasErrors('email');
});

it('tidak mencatat email beraksen atas nama user asli', function () {
    Notification::fake();
    userDengan(attributes: ['email' => 'sasaran@contoh.test']);

    foreach (range(1, 3) as $ke) {
        tebak('sásaran@contoh.test');
    }

    expect(LoginHistory::whereNotNull('user_id')->count())->toBe(0)
        ->and(ActivityLog::where('action', 'login_failed')->whereNotNull('user_id')->count())->toBe(0);
    Notification::assertNothingSent();
});
