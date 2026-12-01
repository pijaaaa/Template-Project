<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/** Tanda hidup proses latar (`scheduler`, `queue`). */
class Heartbeat
{
    public const MINUTES = 5;

    public static function beat(string $name): void
    {
        Cache::forever("heartbeat:$name", now()->getTimestamp());
    }

    public static function lastSeen(string $name): ?CarbonImmutable
    {
        $at = Cache::get("heartbeat:$name");

        // Cache Redis mengembalikan angka sebagai teks.
        return is_numeric($at) ? CarbonImmutable::createFromTimestamp((int) $at, config('app.timezone')) : null;
    }

    public static function alive(string $name): bool
    {
        return self::lastSeen($name)?->greaterThanOrEqualTo(now()->subMinutes(self::MINUTES)->startOfSecond()) ?? false;
    }
}
