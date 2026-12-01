<?php

namespace App\Support;

use App\Models\Setting;

/** Pengaturan keamanan login. Nilai yang tidak sah selalu jatuh ke bawaan yang aman. */
class SecuritySettings
{
    public const DEFAULTS = ['captcha' => true, 'max_attempts' => 5, 'lock_minutes' => 15];

    /** @var array<string, array{int, int}> */
    public const LIMITS = ['max_attempts' => [3, 20], 'lock_minutes' => [1, 1440]];

    public static function values(): array
    {
        $saved = Setting::get('security');
        $saved = is_array($saved) ? $saved : [];
        $values = self::DEFAULTS;

        if (is_bool($saved['captcha'] ?? null)) {
            $values['captcha'] = $saved['captcha'];
        }

        foreach (self::LIMITS as $key => [$min, $max]) {
            $value = $saved[$key] ?? null;

            if (is_int($value) && $value >= $min && $value <= $max) {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    public static function captcha(): bool
    {
        return self::values()['captcha'];
    }

    public static function maxAttempts(): int
    {
        return self::values()['max_attempts'];
    }

    public static function lockMinutes(): int
    {
        return self::values()['lock_minutes'];
    }
}
