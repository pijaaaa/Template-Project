<?php

namespace App\Support;

use DeviceDetector\DeviceDetector;
use Illuminate\Support\Str;

class UserAgent
{
    private const UNKNOWN = 'Tidak dikenal';

    /** @return array{browser: string, os: string} */
    public static function describe(?string $agent): array
    {
        // Diketik bebas oleh pengirim: dirapikan dan dibatasi sebelum dicocokkan.
        $agent = trim(Str::substr(mb_scrub((string) $agent), 0, 500));

        return once(function () use ($agent) {
            $detector = new DeviceDetector($agent);
            $detector->skipBotDetection();
            $detector->parse();

            return ['browser' => self::label($detector->getClient()), 'os' => self::label($detector->getOs())];
        });
    }

    private static function label(mixed $found): string
    {
        $name = is_array($found) ? ($found['name'] ?? '') : '';

        return $name === '' ? self::UNKNOWN : trim($name.' '.($found['version'] ?? ''));
    }
}
