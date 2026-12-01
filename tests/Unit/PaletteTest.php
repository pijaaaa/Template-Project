<?php

use App\Support\Palette;

function latar(string $mode, string $nama): string
{
    $css = file_get_contents(__DIR__.'/../../resources/css/tokens.css');
    $selector = $mode === 'light' ? ':root,\s*\.light' : '\.dark';
    preg_match('/^'.$selector.'\s*\{([^}]*)\}/m', $css, $blok);
    preg_match('/--ui-'.$nama.'\s*:\s*(#[0-9A-Fa-f]{6})/', $blok[1] ?? '', $nilai);

    return $nilai[1] ?? throw new RuntimeException("Token $nama ($mode) tidak ditemukan");
}

dataset('warna ekstrem', ['#FFFFFF', '#000000', '#FFFF00', '#FF0000', '#00FF00', '#808080', '#0000FF', '#777777', '#122229']);

it('tetap terbaca untuk warna apa pun di semua isian', function (string $warna) {
    $theme = array_fill_keys(Palette::KEYS, $warna);

    foreach (['light', 'dark'] as $mode) {
        $t = Palette::tokens($theme, $mode);
        $surface = latar($mode, 'surface');
        $canvas = latar($mode, 'canvas');

        foreach (['primary', 'secondary', 'button', 'sidebar', 'accent'] as $nama) {
            expect(Palette::contrast($t["$nama-fg"], $t[$nama]))->toBeGreaterThanOrEqual(4.5, "$mode $nama-fg");
        }

        expect(Palette::contrast($t['primary'], $surface))->toBeGreaterThanOrEqual(4.5, "$mode primary/surface")
            ->and(Palette::contrast($t['primary'], $canvas))->toBeGreaterThanOrEqual(4.5, "$mode primary/canvas")
            ->and(Palette::contrast($t['focus'], $surface))->toBeGreaterThanOrEqual(3)
            ->and(Palette::contrast($t['focus'], $canvas))->toBeGreaterThanOrEqual(3)
            ->and(Palette::contrast($t['button'], $surface))->toBeGreaterThanOrEqual(3, "$mode button/surface")
            ->and(Palette::contrast($t['accent'], $t['sidebar']))->toBeGreaterThanOrEqual(3, "$mode accent/sidebar");
    }
})->with('warna ekstrem');

it('hanya menghasilkan warna heksadesimal', function (string $warna) {
    foreach (['light', 'dark'] as $mode) {
        foreach (Palette::tokens(array_fill_keys(Palette::KEYS, $warna), $mode) as $nilai) {
            expect($nilai)->toMatch('/^#[0-9A-F]{6}$/');
        }
    }
})->with('warna ekstrem');

it('tidak mengubah warna yang sudah terbaca', function () {
    $bawaan = Palette::default();
    $terang = Palette::tokens($bawaan, 'light');

    expect(array_intersect_key($terang, array_flip(Palette::KEYS)))->toBe(array_intersect_key($bawaan, array_flip(Palette::KEYS)));
});

it('preset pertama sama dengan tokens.css', function () {
    $bawaan = Palette::default();

    foreach (Palette::KEYS as $nama) {
        expect($bawaan[$nama])->toBe(latar('light', $nama === 'button' ? 'primary' : $nama), $nama);
    }
});

it('menghitung keterbacaan terhadap latar yang sama dengan tokens.css', function () {
    foreach (['light', 'dark'] as $mode) {
        expect(Palette::BACKGROUNDS[$mode])->toBe([latar($mode, 'surface'), latar($mode, 'canvas')]);
    }
});

it('setiap preset terbaca tanpa perlu digeser di mode terang', function (string $nama) {
    $preset = [...Palette::default(), ...Palette::PRESETS[$nama]];

    expect(Palette::adjusted($preset))->toBe([]);
})->with(fn () => array_keys(Palette::PRESETS));

it('mengganti nilai tidak sah dengan bawaan', function (mixed $nilai) {
    $hasil = Palette::valid(['primary' => $nilai, 'radius' => $nilai]);

    expect($hasil)->toBe(Palette::default());
})->with(['red', '#fff', "#000000\n", '#000000;}</style><script>', 123, null, [['x']]]);
