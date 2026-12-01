<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/** Mode maintenance aplikasi: hanya Super Admin yang bisa memakai sistem. Terpisah dari `php artisan down`. */
class Maintenance
{
    public const LOGIN_MESSAGE = 'Sistem sedang dalam pemeliharaan. Hanya administrator yang bisa masuk.';

    // Persis true: nilai rusak tidak boleh menutup sistem.
    public static function active(): bool
    {
        return Setting::get('maintenance') === true;
    }

    public static function blocks(?User $user): bool
    {
        return self::active() && ! $user?->role->is_superadmin;
    }
}
