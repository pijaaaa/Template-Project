<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Warna pilihan admin menjadi variabel --ui-* untuk mode terang dan gelap.
 * Warna yang kurang terbaca digeser terang-gelapnya; warna teks di atasnya dihitung.
 */
class Palette
{
    public const KEYS = ['primary', 'secondary', 'button', 'sidebar', 'accent'];

    public const LABELS = ['primary' => 'Utama', 'secondary' => 'Sekunder', 'button' => 'Tombol', 'sidebar' => 'Sidebar', 'accent' => 'Penanda menu aktif'];

    /** Preset pertama harus sama dengan resources/css/tokens.css. */
    public const PRESETS = [
        'Petrol (bawaan)' => ['primary' => '#0F6E7A', 'secondary' => '#E1ECEE', 'button' => '#0F6E7A', 'sidebar' => '#0E2A33', 'accent' => '#E9A23B'],
        'Biru' => ['primary' => '#1D4ED8', 'secondary' => '#E0E7FF', 'button' => '#1D4ED8', 'sidebar' => '#111C3A', 'accent' => '#FBBF24'],
        'Hijau' => ['primary' => '#166534', 'secondary' => '#DCFCE7', 'button' => '#166534', 'sidebar' => '#0F2A1B', 'accent' => '#E9A23B'],
        'Ungu' => ['primary' => '#6D28D9', 'secondary' => '#EDE9FE', 'button' => '#6D28D9', 'sidebar' => '#231542', 'accent' => '#FBBF24'],
        'Merah bata' => ['primary' => '#9A3412', 'secondary' => '#FFEDD5', 'button' => '#9A3412', 'sidebar' => '#2A140C', 'accent' => '#F2B84B'],
        'Abu' => ['primary' => '#334155', 'secondary' => '#E2E8F0', 'button' => '#334155', 'sidebar' => '#111827', 'accent' => '#38BDF8'],
    ];

    /** nama => [sudut kontrol, sudut kartu] */
    public const RADII = ['tajam' => ['.125rem', '.25rem'], 'sedang' => ['.5rem', '.75rem'], 'bulat' => ['.875rem', '1.25rem']];

    /** [surface, canvas] dari tokens.css, latar tempat warna harus terbaca. */
    public const BACKGROUNDS = ['light' => ['#FFFFFF', '#F4F6F7'], 'dark' => ['#122229', '#0B161B']];

    private const WHITE = '#FFFFFF';

    private const BLACK = '#000000';

    public static function default(): array
    {
        return [...self::PRESETS['Petrol (bawaan)'], 'radius' => 'sedang'];
    }

    /** Tema lengkap; nilai yang tidak sah diganti bawaan. Hanya hasil ini yang boleh masuk ke CSS. */
    public static function valid(array $theme): array
    {
        $result = self::default();

        foreach (self::KEYS as $key) {
            // D: tanpa ini `$` menerima baris baru di akhir.
            if (is_string($theme[$key] ?? null) && preg_match('/^#[0-9a-f]{6}$/iD', $theme[$key])) {
                $result[$key] = strtoupper($theme[$key]);
            }
        }

        if (is_string($theme['radius'] ?? null) && isset(self::RADII[$theme['radius']])) {
            $result['radius'] = $theme['radius'];
        }

        return $result;
    }

    /** Tema tersimpan yang berbeda dari bawaan, atau null. */
    public static function saved(): ?array
    {
        $theme = rescue(fn () => Setting::get('theme'), report: false);

        if (! is_array($theme)) {
            return null;
        }

        $theme = self::valid($theme);

        return $theme === self::default() ? null : $theme;
    }

    /** @return array<string, string> variabel warna tanpa awalan --ui- */
    public static function tokens(array $theme, string $mode): array
    {
        $theme = self::valid($theme);
        $dark = $mode === 'dark';
        [$surface] = self::BACKGROUNDS[$mode];

        $primary = self::readable($theme['primary'], self::BACKGROUNDS[$mode], 4.5);
        $secondary = $dark ? self::mix($theme['secondary'], $surface, 0.8) : $theme['secondary'];
        $button = self::readable($theme['button'], [$surface], 3.0);
        $sidebar = $dark ? self::mix($theme['sidebar'], self::BLACK, 0.35) : $theme['sidebar'];
        $accent = self::readable($theme['accent'], [$sidebar], 3.0);

        $result = ['focus' => $primary];

        foreach (compact('primary', 'secondary', 'button', 'sidebar', 'accent') as $name => $color) {
            $result[$name] = $color;
            $result["$name-fg"] = self::foreground($color);
        }

        return $result;
    }

    /** @return list<string> label warna yang digeser di mode terang */
    public static function adjusted(array $theme): array
    {
        $theme = self::valid($theme);
        $tokens = self::tokens($theme, 'light');

        return array_values(array_map(
            fn (string $key) => self::LABELS[$key],
            array_filter(self::KEYS, fn (string $key) => $tokens[$key] !== $theme[$key]),
        ));
    }

    /** Variabel CSS satu mode, termasuk bentuk sudut. */
    public static function variables(array $theme, string $mode): string
    {
        [$control, $card] = self::RADII[self::valid($theme)['radius']];
        $variables = [...self::tokens($theme, $mode), 'radius-control' => $control, 'radius-card' => $card];

        return implode(';', array_map(fn (string $name, string $value) => "--ui-$name:$value", array_keys($variables), $variables));
    }

    // html:root dan html.dark menang atas tokens.css, juga saat vite dev menyisipkan CSS belakangan.
    public static function css(array $theme): string
    {
        return 'html:root{'.self::variables($theme, 'light').'}html.dark{'.self::variables($theme, 'dark').'}';
    }

    /** Rasio kontras WCAG 2.1. */
    public static function contrast(string $first, string $second): float
    {
        [$a, $b] = [self::luminance($first), self::luminance($second)];

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function (int $channel): float {
            $value = $channel / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, self::channels($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    // Hitam atau putih: selalu ada satu yang kontrasnya minimal 4.58.
    private static function foreground(string $background): string
    {
        return self::contrast($background, self::WHITE) >= self::contrast($background, self::BLACK) ? self::WHITE : self::BLACK;
    }

    /** Geser ke hitam atau putih sedikit demi sedikit sampai terbaca di semua latar. */
    private static function readable(string $color, array $backgrounds, float $minimum): string
    {
        $worst = fn (string $candidate) => min(array_map(fn (string $background) => self::contrast($candidate, $background), $backgrounds));
        // Arah yang paling jauh dari latar.
        $target = $worst(self::BLACK) >= $worst(self::WHITE) ? self::BLACK : self::WHITE;

        for ($step = 0; $step <= 50; $step++) {
            $candidate = self::mix($color, $target, $step / 50);

            if ($worst($candidate) >= $minimum) {
                return $candidate;
            }
        }

        return $target;
    }

    private static function mix(string $from, string $to, float $amount): string
    {
        $end = self::channels($to);

        return '#'.strtoupper(implode('', array_map(
            fn (int $start, int $finish) => sprintf('%02x', (int) round($start + ($finish - $start) * $amount)),
            self::channels($from),
            $end,
        )));
    }

    /** @return array{int, int, int} */
    private static function channels(string $hex): array
    {
        return array_map(hexdec(...), str_split(substr($hex, 1), 2));
    }
}
