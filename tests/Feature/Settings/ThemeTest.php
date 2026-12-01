<?php

use App\Livewire\Settings\Appearance;
use App\Models\Setting;
use App\Models\User;
use App\Support\Palette;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    $this->seed();
    $this->actingAs(User::sole());
});

it('tidak menambah blok style tanpa tema tersimpan', function () {
    $this->get('/')->assertDontSee('id="theme-vars"', false);
});

it('menyimpan tema dan memuatnya di semua halaman sesudah stylesheet', function () {
    Livewire::test(Appearance::class)
        ->set('theme.primary', '#7A1F5C')->set('theme.sidebar', '#2B1020')->set('theme.radius', 'bulat')
        ->call('saveTheme')->assertHasNoErrors()->assertRedirect(route('settings.appearance'));

    expect(Setting::get('theme')['primary'])->toBe('#7A1F5C');

    $html = $this->get('/')->getContent();
    expect($html)->toContain('<style id="theme-vars">html:root{', 'html.dark{', '--ui-primary:#7A1F5C', '--ui-sidebar:#2B1020', '--ui-radius-card:1.25rem')
        ->and(strpos($html, 'id="theme-vars"'))->toBeGreaterThan(strpos($html, 'window.theme ='));

    auth()->logout();
    $this->get('/login')->assertSee('--ui-primary:#7A1F5C', false);
});

it('memakai preset', function () {
    $nama = array_keys(Palette::PRESETS)[1];

    Livewire::test(Appearance::class)->set('theme.radius', 'tajam')->call('applyPreset', $nama)
        ->assertSet('theme.primary', Palette::PRESETS[$nama]['primary'])->assertSet('theme.radius', 'tajam');
});

it('menolak preset tidak dikenal', function () {
    Livewire::test(Appearance::class)->call('applyPreset', 'tidak-ada')->assertStatus(404);
});

it('menyimpan bawaan sebagai tanpa tema, dan reset menghapusnya', function () {
    Livewire::test(Appearance::class)->call('saveTheme');
    expect(Setting::get('theme'))->toBeNull();

    Livewire::test(Appearance::class)->set('theme.primary', '#7A1F5C')->call('saveTheme');
    Livewire::test(Appearance::class)->assertSet('theme.primary', '#7A1F5C')
        ->call('resetTheme')->assertRedirect(route('settings.appearance'));

    expect(Setting::get('theme'))->toBeNull();
    $this->get('/')->assertDontSee('id="theme-vars"', false);
});

it('menolak warna dan sudut yang tidak sah', function (string $field, string $value) {
    Livewire::test(Appearance::class)->set($field, $value)->call('saveTheme')->assertHasErrors($field);

    expect(Setting::get('theme'))->toBeNull();
})->with([
    ['theme.primary', 'red'], ['theme.button', '#fff'], ['theme.sidebar', ''], ['theme.accent', "#000000\n"],
    ['theme.secondary', '#000000;}</style><script>alert(1)</script>'], ['theme.radius', '9px;}'],
]);

it('mengabaikan nilai berbahaya yang sudah ada di database', function () {
    Setting::put('theme', ['primary' => '#000000;}</style><script>alert(1)</script>', 'sidebar' => '#2B1020', 'radius' => 'x']);

    $this->get('/')->assertOk()->assertDontSee('alert(1)', false)->assertSee('--ui-sidebar:#2B1020', false);

    Setting::put('theme', 'bukan-array');
    $this->get('/')->assertOk()->assertDontSee('id="theme-vars"', false);
});

it('menampilkan pratinjau dua mode dan memberi tahu warna yang digeser', function () {
    Livewire::test(Appearance::class)
        ->assertSee('Pratinjau terang')->assertSee('Pratinjau gelap')->assertDontSee('disesuaikan agar terbaca')
        ->set('theme.primary', '#FFFF00')->assertSee('disesuaikan agar terbaca')
        ->set('theme.primary', 'sedang diketik')->assertOk();
});

it('tidak mengizinkan ubah tema tanpa hak', function (string $method, array $params) {
    $this->actingAs(userDengan(['appearance' => ['view']]));

    Livewire::test(Appearance::class)->call($method, ...$params)->assertForbidden();

    expect(Setting::get('theme'))->toBeNull();
})->with([['applyPreset', ['Biru']], ['saveTheme', []], ['resetTheme', []]]);
