<?php

namespace App\Listeners;

use App\Models\LoginHistory;
use App\Models\User;
use App\Notifications\AccountLocked;
use App\Services\LoginLock;
use App\Support\Activity;
use Illuminate\Auth\Events\CurrentDeviceLogout;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
            $this->write('login_failed', "Kode 2FA salah: {$event->user->email}", 'failed', $event->user->email, $event->user);
            $this->warnIfLocked($event->user);

            return;
        }

        if ($event instanceof Failed) {
            // Hanya email yang diambil dari kredensial: password tidak boleh sampai ke log.
            $email = $event->credentials['email'] ?? null;
            $email = is_string($email) ? $email : '';

            $user = User::findByEmail($email);
            $this->write('login_failed', "Login gagal untuk $email", 'failed', $email, $user);

            if ($user) {
                $this->warnIfLocked($user);
            }

            return;
        }

        if ($event->user instanceof User) {
            // Cookie recaller yang terlanjur terbit ikut mati, agar tidak bisa merebut sesi baru.
            if ($event instanceof Login) {
                Auth::guard($event->guard)->getProvider()->updateRememberToken($event->user, Str::random(60));
            }

            // Satu akun satu sesi. Aman bagi sesi baru: ID-nya sudah diganti dan barisnya baru ditulis di akhir request.
            // shortcut: dua login yang benar-benar bersamaan bisa sama-sama bertahan; bila itu penting, kunci per user.
            if ($event instanceof Login && config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table'))
                    ->where('user_id', $event->user->id)->delete();
            }

            $action = $event instanceof Login ? 'login' : 'logout';

            $this->write($action, "{$event->user->name} $action", $event instanceof Login ? 'success' : 'logout', $event->user->email, $event->user);

            // Hanya login yang percobaannya dihitung. Cookie "ingat saya" juga memancarkan Login,
            // dan tanpa batasan ini bisa dipakai berulang untuk menguras hitungan gagal.
            if ($event instanceof Login && request()->routeIs('login.store', 'two-factor.login.store')) {
                app(LoginLock::class)->succeed($event->user->email, (string) request()->ip());
            }
        }
    }

    // Pencatatan yang gagal dilaporkan, tidak menggagalkan login atau melewati hitungan kunci.
    private function write(string $action, string $description, string $history, string $email, ?User $user): void
    {
        rescue(fn () => Activity::record($action, $description, module: 'auth', actor: $user));
        rescue(fn () => LoginHistory::record($history, $email, $user));
    }

    /**
     * Dipanggil hanya sesudah password atau kode 2FA terbukti salah, jadi password benar tidak memicu alarm.
     * Satu email per penguncian, juga bila dua percobaan terakhir datang bersamaan.
     */
    private function warnIfLocked(User $user): void
    {
        $minutes = app(LoginLock::class)->emailLockedMinutes($user->email);

        if ($minutes > 0 && Cache::add("account-locked:$user->id", true, now()->addMinutes($minutes))) {
            (new AccountLocked($minutes))->sendTo($user);
        }
    }
}
