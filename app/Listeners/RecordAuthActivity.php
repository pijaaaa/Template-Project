<?php

namespace App\Listeners;

use App\Models\LoginHistory;
use App\Models\User;
use App\Services\LoginLock;
use App\Support\Activity;
use Illuminate\Auth\Events\CurrentDeviceLogout;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/** Terdaftar otomatis lewat event discovery. CurrentDeviceLogout: sesi diputus karena password berubah. */
class RecordAuthActivity
{
    public function handle(Login|Logout|CurrentDeviceLogout|Failed|TwoFactorAuthenticationChallenged|TwoFactorAuthenticationFailed $event): void
    {
        if ($event instanceof TwoFactorAuthenticationChallenged) {
            app(LoginLock::class)->refund($event->user->email, (string) request()->ip());

            return;
        }

        if ($event instanceof TwoFactorAuthenticationFailed) {
            Activity::record('login_failed', "Kode 2FA salah: {$event->user->email}", module: 'auth', actor: $event->user);
            LoginHistory::record('failed', $event->user->email, $event->user);

            return;
        }

        if ($event instanceof Failed) {
            // Hanya email yang diambil dari kredensial: password tidak boleh sampai ke log.
            $email = $event->credentials['email'] ?? null;
            $email = is_string($email) ? $email : '';

            $user = User::where('email', $email)->first();
            Activity::record('login_failed', "Login gagal untuk $email", module: 'auth', actor: $user);
            LoginHistory::record('failed', $email, $user);

            return;
        }

        if ($event->user instanceof User) {
            $action = $event instanceof Login ? 'login' : 'logout';

            Activity::record($action, "{$event->user->name} $action", module: 'auth', actor: $event->user);
            LoginHistory::record($event instanceof Login ? 'success' : 'logout', $event->user->email, $event->user);

            // Hanya login yang percobaannya dihitung. Cookie "ingat saya" juga memancarkan Login,
            // dan tanpa batasan ini bisa dipakai berulang untuk menguras hitungan gagal.
            if ($event instanceof Login && request()->routeIs('login.store', 'two-factor.login.store')) {
                app(LoginLock::class)->succeed($event->user->email, (string) request()->ip());
            }
        }
    }
}
