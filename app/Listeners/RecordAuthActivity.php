<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\Activity;
use Illuminate\Auth\Events\CurrentDeviceLogout;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/** Terdaftar otomatis lewat event discovery. CurrentDeviceLogout: sesi diputus karena password berubah. */
class RecordAuthActivity
{
    public function handle(Login|Logout|CurrentDeviceLogout|Failed $event): void
    {
        if ($event instanceof Failed) {
            // Hanya email yang diambil dari kredensial: password tidak boleh sampai ke log.
            $email = $event->credentials['email'] ?? null;
            $email = is_string($email) ? $email : '';

            Activity::record('login_failed', "Login gagal untuk $email", module: 'auth', actor: User::where('email', $email)->first());

            return;
        }

        if ($event->user instanceof User) {
            $action = $event instanceof Login ? 'login' : 'logout';

            Activity::record($action, "{$event->user->name} $action", module: 'auth', actor: $event->user);
        }
    }
}
