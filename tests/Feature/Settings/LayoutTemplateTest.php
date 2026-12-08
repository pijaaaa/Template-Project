<?php

use App\Livewire\Settings\Appearance;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    $this->seed();
    $this->actingAs(User::sole());
});

it('menyimpan tiap template dan menampilkan menu menurut hak', function (string $template) {
    Livewire::test(Appearance::class)->set('layout', $template)->call('saveLayout')
        ->assertHasNoErrors()->assertRedirect(route('settings.appearance'));

    expect(Setting::get('layout'))->toBe($template);

    $this->actingAs(userDengan(['dashboard' => ['view'], 'users' => ['view']]));
    DB::enableQueryLog();
    $html = $this->get('/')->assertOk()->getContent();
    $queryMenu = collect(DB::getQueryLog())->filter(fn ($q) => preg_match('/from .menus. order by/', $q['query']));

    // Navbar merender menu dua kali (laci HP dan bar atas) dari satu hasil query.
    $salinan = $template === 'navbar' ? 2 : 1;

    expect($queryMenu)->toHaveCount(1)
        ->and($html)->toContain('data-layout="'.$template.'"', 'id="sidebar"')
        ->not->toContain('href="'.route('menus.index').'"')
        ->and(substr_count($html, 'href="'.route('users.index').'"'))->toBe($salinan)
        ->and(substr_count($html, 'aria-current="page"'))->toBe($salinan)
        ->and(substr_count($html, 'aria-label="Menu utama"'))->toBe($salinan)
        // Dropdown yang bisa ditutup dengan Escape dan klik luar hanya ada di navbar.
        ->and(str_contains($html, 'x-on:keydown.escape="'))->toBe($template === 'navbar')
        ->and(str_contains($html, 'x-on:click.outside'))->toBe($template === 'navbar');
})->with(['sidebar', 'navbar', 'ringkas', 'mengambang']);

it('menolak template tak dikenal', function () {
    Livewire::test(Appearance::class)->set('layout', 'aneh')->call('saveLayout')->assertHasErrors('layout');

    expect(Setting::get('layout'))->toBeNull();
});

it('jatuh ke sidebar bila nilai tersimpan tak dikenal', function (mixed $nilai) {
    Setting::put('layout', $nilai);

    $this->get('/')->assertOk()->assertSee('data-layout="sidebar"', false);
    Livewire::test(Appearance::class)->assertSet('layout', 'sidebar');
})->with(['aneh', 7, [['navbar']], null]);

it('hanya pemegang hak ubah yang boleh mengganti template', function () {
    $this->actingAs(userDengan(['appearance' => ['view']]));

    Livewire::test(Appearance::class)->set('layout', 'navbar')->call('saveLayout')->assertForbidden();

    expect(Setting::get('layout'))->toBeNull();
});
