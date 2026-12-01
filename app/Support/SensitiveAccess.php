<?php

namespace App\Support;

/** Password yang baru dimasukkan ulang, untuk halaman yang membuka rahasia (.env, unduhan backup). */
class SensitiveAccess
{
    private const KEY = 'sensitive_confirmed';

    public const MINUTES = 15;

    public static function confirm(): void
    {
        session()->put(self::KEY, ['user' => auth()->id(), 'at' => now()->timestamp]);
    }

    public static function confirmed(): bool
    {
        $value = session(self::KEY);

        return is_array($value)
            && ($value['user'] ?? null) === auth()->id()
            && now()->timestamp - (int) ($value['at'] ?? 0) < self::MINUTES * 60;
    }
}
