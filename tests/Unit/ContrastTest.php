<?php

use App\Support\Palette;

// Rasio kontras WCAG 2.1 dihitung langsung dari tokens.css.

function uiTokens(string $mode): array
{
    $css = file_get_contents(__DIR__.'/../../resources/css/tokens.css');

    $block = function (string $selector) use ($css): array {
        preg_match('/^'.preg_quote($selector, '/').'\s*\{([^}]*)\}/m', $css, $match);
        preg_match_all('/--ui-([\w-]+)\s*:\s*([^;]+);/', $match[1] ?? '', $pairs);

        return array_combine($pairs[1], array_map('trim', $pairs[2]));
    };

    $light = $block(":root,\n.light");

    return $mode === 'gelap' ? array_merge($light, $block('.dark')) : $light;
}

function uiColor(array $tokens, string $name): string
{
    $value = $tokens[$name] ?? throw new RuntimeException("Token --ui-{$name} tidak ada.");

    return preg_match('/^var\(--ui-([\w-]+)\)$/', $value, $match) ? uiColor($tokens, $match[1]) : $value;
}

dataset('pasangan kontras', function () {
    $pairs = [];

    // Teks: minimal 4.5.
    foreach (['ink', 'muted'] as $text) {
        foreach (['canvas', 'surface', 'surface-2'] as $background) {
            $pairs[] = [$text, $background, 4.5];
        }
    }
    foreach (['primary', 'secondary', 'button', 'sidebar', 'accent', 'success', 'warning', 'danger'] as $name) {
        $pairs[] = ["{$name}-fg", $name, 4.5];
    }
    array_push($pairs, ['primary', 'surface', 4.5], ['primary', 'canvas', 4.5]);
    foreach (['success', 'warning', 'danger'] as $text) {
        $pairs[] = [$text, 'surface', 4.5];
    }

    // Elemen non-teks: minimal 3.0.
    array_push(
        $pairs,
        ['focus', 'canvas', 3.0],
        ['focus', 'surface', 3.0],
        ['line-strong', 'surface', 3.0],
        ['accent', 'sidebar', 3.0],
    );

    foreach (['terang', 'gelap'] as $mode) {
        foreach ($pairs as [$foreground, $background, $minimum]) {
            yield "{$mode}: {$foreground} di atas {$background}" => [$mode, $foreground, $background, $minimum];
        }
    }
});

test('penghitung kontras sesuai rumus WCAG', function () {
    expect(round(Palette::contrast('#000000', '#FFFFFF'), 2))->toBe(21.0)
        ->and(round(Palette::contrast('#777777', '#FFFFFF'), 2))->toBe(4.48);
});

test('mode gelap menimpa token terang', function () {
    expect(uiColor(uiTokens('gelap'), 'canvas'))->not->toBe(uiColor(uiTokens('terang'), 'canvas'));
});

test('kontras token memenuhi batas', function (string $mode, string $foreground, string $background, float $minimum) {
    $tokens = uiTokens($mode);

    expect(Palette::contrast(uiColor($tokens, $foreground), uiColor($tokens, $background)))
        ->toBeGreaterThanOrEqual($minimum);
})->with('pasangan kontras');
