<?php

namespace App\Support;

use App\Models\Setting;

/** Saklar email notifikasi. Reset password dan email uji tidak melewati kelas ini. */
class MailSettings
{
    /** @return array<string, array{label: string, description: string}> */
    public static function modules(): array
    {
        return config('notifications.modules', []);
    }

    /** @return array{enabled: bool, modules: array<string, bool>} Yang belum diatur atau rusak dianggap menyala. */
    public static function values(): array
    {
        $saved = Setting::get('mail');
        $saved = is_array($saved) ? $saved : [];
        $modules = [];

        foreach (array_keys(self::modules()) as $key) {
            $value = $saved['modules'][$key] ?? null;
            $modules[$key] = is_bool($value) ? $value : true;
        }

        return ['enabled' => is_bool($saved['enabled'] ?? null) ? $saved['enabled'] : true, 'modules' => $modules];
    }

    public static function allows(string $module): bool
    {
        $values = self::values();

        return $values['enabled'] && ($values['modules'][$module] ?? false);
    }
}
