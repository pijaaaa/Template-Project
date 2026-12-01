<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonInterface;

/** Jadwal dan retensi backup. Nilai yang tidak sah memakai bawaan. */
class BackupSettings
{
    public const DEFAULTS = ['schedule' => 'off', 'time' => '02:00', 'keep' => 7];

    public const SCHEDULES = ['off' => 'Mati', 'daily' => 'Harian', 'weekly' => 'Mingguan (Senin)'];

    public const TIME = '/^([01]\d|2[0-3]):[0-5]\d$/';

    public const KEEP = [1, 100];

    /** @return array{schedule: string, time: string, keep: int} */
    public static function values(): array
    {
        $saved = Setting::get('backup');
        $saved = is_array($saved) ? $saved : [];
        $values = self::DEFAULTS;

        if (is_string($saved['schedule'] ?? null) && isset(self::SCHEDULES[$saved['schedule']])) {
            $values['schedule'] = $saved['schedule'];
        }

        if (is_string($saved['time'] ?? null) && preg_match(self::TIME, $saved['time'])) {
            $values['time'] = $saved['time'];
        }

        if (is_int($saved['keep'] ?? null) && $saved['keep'] >= self::KEEP[0] && $saved['keep'] <= self::KEEP[1]) {
            $values['keep'] = $saved['keep'];
        }

        return $values;
    }

    // shortcut: menit yang terlewat saat scheduler mati tidak dikejar; tambahkan "terakhir jalan" bila itu perlu.
    public static function due(CarbonInterface $now): bool
    {
        $values = self::values();

        return $values['schedule'] !== 'off'
            && $now->format('H:i') === $values['time']
            && ($values['schedule'] === 'daily' || $now->isMonday());
    }
}
