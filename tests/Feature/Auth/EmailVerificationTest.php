<?php

use App\Livewire\Users\Index as Users;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AccountCreated;
use App\Notifications\ResetPasswordQueued;
use App\Notifications\VerifyEmailAddress;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    keamanan();
});

function belumTerverifikasi(): User
{
    return User::factory()->unverified()->create(['role_id' => roleDengan()->id]);
}

it('mengosongkan verifikasi saat email diganti, bukan saat kolom lain', function () {
    $user = userDengan();

    $user->update(['name' => 'Nama Baru']);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    $user->update(['email' => 'baru@contoh.test']);
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('mempertahankan verifikasi yang diisi bersamaan dengan email', function () {
    $user = belumTerverifikasi();
    $waktu = now()->startOfSecond();

    $user->forceFill(['email' => 'lain@contoh.test', 'email_verified_at' => $waktu])->save();

    expect($user->fresh()->email_verified_at->equalTo($waktu))->toBeTrue();
});

it('menandai terverifikasi tanpa log perubahan ganda', function () {
    $user = belumTerverifikasi();

    $user->markEmailAsVerified();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and(ActivityLog::where('action', 'updated')->where('subject_id', $user->id)->count())->toBe(0);
});

it('tidak mengirim notifikasi modul ke user belum terverifikasi', function () {
    Notification::fake();
    $baru = new App\Notifications\PasswordChanged;

    $baru->sendTo(belumTerverifikasi());
    Notification::assertNothingSent();

    $baru->sendTo(userDengan());
    Notification::assertCount(1);
});

it('menahan job yang sudah di antrean bila email berubah sesudahnya', function () {
    $user = userDengan();
    $notifikasi = new App\Notifications\PasswordChanged;
    expect($notifikasi->shouldSend($user, 'mail'))->toBeTrue();

    $user->update(['email' => 'ganti@contoh.test']);

    expect($notifikasi->shouldSend($user->fresh(), 'mail'))->toBeFalse();
});

it('mengirim akun dibuat ke alamat belum terverifikasi lengkap dengan link konfirmasi', function () {
    $user = belumTerverifikasi();
    $notifikasi = new AccountCreated;

    expect($notifikasi->shouldSend($user, 'mail'))->toBeTrue();

    $isi = $notifikasi->toMail($user)->actionUrl;
    expect($isi)->toBe($user->emailVerificationUrl())
        ->and($notifikasi->toMail($user)->render()->toHtml())->toContain('Konfirmasi email');

    Notification::fake();
    $notifikasi->sendTo($user);
    Notification::assertSentTo($user, AccountCreated::class);
});

it('mengirim akun dibuat saat admin membuat user', function () {
    Notification::fake();
    menu('users');
    $this->actingAs(superAdmin());

    Livewire::test(Users::class)->call('create')
        ->set('form', ['name' => 'Baru', 'email' => 'baru@contoh.test', 'password' => 'awal-rahasia-77', 'role_id' => roleDengan()->id, 'is_active' => true])
        ->call('save')->assertHasNoErrors();

    Notification::assertSentTo(User::firstWhere('email', 'baru@contoh.test'), AccountCreated::class);
});

it('mengantrekan link konfirmasi terenkripsi ke alamat user', function () {
    Notification::fake();
    $user = belumTerverifikasi();

    $user->sendEmailVerificationLink();

    Notification::assertSentTo($user, VerifyEmailAddress::class, function ($n) use ($user) {
        $mail = $n->toMail($user);

        return $n instanceof ShouldQueue && $n instanceof ShouldBeEncrypted
            && $mail->actionUrl === $user->emailVerificationUrl() && $mail->actionText === 'Konfirmasi email';
    });
});

it('lupa password: hanya yang terverifikasi menerima, balasan identik', function () {
    Notification::fake();
    $belum = belumTerverifikasi();
    $sudah = userDengan();
    $balasan = 'Jika email terdaftar dan aktif, link reset password sudah dikirim.';

    foreach ([$belum, $sudah] as $user) {
        $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect('/forgot-password')->assertSessionHas('status', $balasan);
    }

    Notification::assertNotSentTo($belum, ResetPasswordQueued::class);
    Notification::assertSentTo($sudah, ResetPasswordQueued::class);
});

it('mengonfirmasi lewat link bertanda tangan dan mencatatnya', function () {
    $user = belumTerverifikasi();

    $this->actingAs($user)->get($user->emailVerificationUrl())
        ->assertRedirect(route('profile'))->assertSessionHas('toast', 'Email terkonfirmasi.');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $log = ActivityLog::firstWhere('action', 'email_verified');
    expect($log->module)->toBe('users')->and($log->user_id)->toBe($user->id)
        ->and($log->description)->not->toContain($user->email);
});

it('tidak mengubah apa pun bila sudah terverifikasi', function () {
    $user = userDengan();
    $waktu = $user->email_verified_at;

    $this->actingAs($user)->get($user->emailVerificationUrl())->assertRedirect(route('profile'));

    expect($user->fresh()->email_verified_at->equalTo($waktu))->toBeTrue()
        ->and(ActivityLog::where('action', 'email_verified')->count())->toBe(0);
});

it('menolak link untuk user lain', function () {
    $pemilik = belumTerverifikasi();

    $this->actingAs(userDengan())->get($pemilik->emailVerificationUrl())->assertForbidden();

    expect($pemilik->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('menolak hash salah, tanda tangan rusak, dan link kedaluwarsa', function () {
    $user = belumTerverifikasi();
    $this->actingAs($user);

    $salah = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $user->id, 'hash' => sha1('lain@contoh.test')]);
    $this->get($salah)->assertForbidden();

    $this->get($user->emailVerificationUrl().'x')->assertForbidden();

    $url = $user->emailVerificationUrl();
    $this->travel(61)->minutes();
    $this->get($url)->assertForbidden();
    $this->travelBack();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('menolak link untuk alamat yang sudah diganti sejak dikirim', function () {
    $user = belumTerverifikasi();
    $lama = $user->emailVerificationUrl();
    $user->update(['email' => 'pindah@contoh.test']);

    $this->actingAs($user->fresh())->get($lama)->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('membiarkan user dengan role wajib 2FA yang belum mengaturnya memakai link konfirmasi', function () {
    $user = User::factory()->unverified()->create(['role_id' => Role::factory()->create(['require_2fa' => true])->id]);

    $this->actingAs($user)->get($user->emailVerificationUrl())->assertRedirect(route('profile'))
        ->assertSessionHas('toast', 'Email terkonfirmasi.');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

it('mengarahkan tamu ke login lalu kembali ke link', function () {
    $user = belumTerverifikasi();
    $url = $user->emailVerificationUrl();

    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($user)->get($url)->assertRedirect(route('profile'));
});

it('tidak mencatat kunjungan halaman untuk link konfirmasi', function () {
    $user = belumTerverifikasi();

    $this->actingAs($user)->get($user->emailVerificationUrl());

    expect(ActivityLog::where('action', 'page_view')->count())->toBe(0);
});

it('menahan email reset yang sudah di antrean bila alamat diganti atau user dinonaktifkan', function (Closure $ubah, int $terkirim) {
    config(['queue.default' => 'database']);
    $user = userDengan();
    $sebelum = emailTerkirim();

    $user->notify(new ResetPasswordQueued('token-rahasia'));
    $ubah($user);
    $this->artisan('queue:work', ['--once' => true, '--queue' => 'default'])->run();

    expect(emailTerkirim() - $sebelum)->toBe($terkirim);
})->with([
    'email diganti' => [fn (User $u) => $u->update(['email' => 'pindah@contoh.test']), 0],
    'dinonaktifkan' => [fn (User $u) => $u->update(['is_active' => false]), 0],
    'tidak berubah' => [fn (User $u) => null, 1],
]);
