<?php

use App\Models\User;
use Illuminate\Foundation\Vite;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Uji & coba')]
class HalamanUji extends Component
{
    public function render()
    {
        return '<div>Isi halaman Livewire</div>';
    }
}

beforeEach(function () {
    $this->withoutVite();
    $this->seed();
    $this->actingAs(User::sole());
});

it('dashboard tampil dengan layout aplikasi', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('lang="id"', false)
        ->assertSee('<title>Dashboard - '.e(config('app.name')).'</title>', false)
        ->assertSee('<h1', false)
        ->assertSee('<main id="konten"', false)
        ->assertSee('href="#konten"', false)
        ->assertSee('Lewati ke konten')
        ->assertSee('aria-label="Buka menu"', false);

    expect(route('dashboard', absolute: false))->toBe('/');
});

it('script tema berada sebelum font dan stylesheet', function () {
    // Vite palsu: urutan bisa diperiksa tanpa public/build.
    $this->swap(Vite::class, new class extends Vite
    {
        public function __invoke($entrypoints, $buildDirectory = null)
        {
            return new HtmlString('<link rel="stylesheet" href="/build/assets/app.css">');
        }

        public function fonts($aliases = null)
        {
            return new HtmlString('<style data-font></style>');
        }
    });

    $this->get('/')->assertSeeInOrder([
        '<script data-navigate-once>',
        'window.theme',
        '<style data-font>',
        '/build/assets/app.css',
        '</head>',
    ], false);
});

it('memuat script Livewire walau halaman tanpa komponen Livewire', function () {
    $html = $this->get('/')->getContent();

    expect(preg_match_all('/<script[^>]+src="[^"]*\/livewire(\.min)?\.js/', $html))->toBe(1)
        ->and($html)->toContain('<!-- Livewire Styles -->');
});

it('hanya menu aktif yang diberi aria-current', function () {
    $html = $this->get('/')->getContent();

    expect(substr_count($html, 'aria-current="page"'))->toBe(1)
        ->and($html)->toMatch('/<a href="[^"]*"[^>]*wire:navigate[^>]*aria-current="page"/');
});

it('nav-item', function () {
    $this->blade('<x-ui.nav-item href="/a" icon="blocks">Laporan</x-ui.nav-item>')
        ->assertSee('href="/a"', false)
        ->assertSee('wire:navigate', false)
        ->assertSee('truncate', false)
        ->assertSee('<svg', false)
        ->assertDontSee('aria-current', false)
        ->assertDontSee('border-accent', false);

    $this->blade('<x-ui.nav-item href="/a" icon="blocks" :active="true">Laporan</x-ui.nav-item>')
        ->assertSee('aria-current="page"', false)
        ->assertSee('border-accent', false);
});

it('menu Komponen hanya ada bila route komponen ada di local atau testing', function (bool $adaRoute, string $env, bool $tampil) {
    if (! $adaRoute) {
        // Proyek turunan boleh menghapus halaman contoh.
        $routes = new RouteCollection;
        $routes->add(Route::getRoutes()->getByName('dashboard'));
        Route::setRoutes($routes);
    }

    app()->detectEnvironment(fn () => $env);

    expect(str_contains((string) $this->blade('@include("partials.sidebar")'), 'Komponen'))->toBe($tampil);
})->with([
    'tanpa route' => [false, 'testing', false],
    'testing' => [true, 'testing', true],
    'local' => [true, 'local', true],
    'production' => [true, 'production', false],
]);

// x-trap memfokus ~15ms setelah dibuka: visibility yang ditransisikan saat itu masih bisa `hidden`.
it('drawer tersembunyi sebelum Alpine dan visibility hanya ditransisikan saat menutup', function () {
    $html = (string) $this->blade('@include("partials.sidebar")');

    preg_match('/\sclass="([^"]*)"\s+:class="([^"]*)"/', $html, $aside);

    expect($aside[1] ?? '')->toContain('max-lg:invisible', 'max-lg:-translate-x-full')
        ->not->toContain('transition')
        ->and($aside[2] ?? '')
        ->toContain("'max-lg:invisible max-lg:-translate-x-full max-lg:transition-[translate,visibility]': ! open")
        ->toContain("'max-lg:transition-[translate]': open");
});

it('komponen Livewire full-page memakai layout aplikasi', function () {
    Route::livewire('/uji', HalamanUji::class);

    $this->get('/uji')
        ->assertOk()
        ->assertSee('<title>Uji &amp; coba - '.e(config('app.name')).'</title>', false)
        ->assertSee('<main id="konten"', false)
        ->assertSee('Isi halaman Livewire');
});

it('judul tab tanpa title memakai nama aplikasi saja', function () {
    $this->blade('<x-layouts::app>Isi</x-layouts::app>')
        ->assertSee('<title>'.e(config('app.name')).'</title>', false);
});

it('layout tamu merender slot, nama aplikasi, dan pengalih tema', function () {
    config(['app.name' => 'Sistem Arsip']);

    $this->blade('<x-layouts::guest title="Masuk"><form>Isian masuk</form></x-layouts::guest>')
        ->assertSee('<title>Masuk - Sistem Arsip</title>', false)
        ->assertSee('<form>Isian masuk</form>', false)
        ->assertSee('<main', false)
        ->assertSee('Sistem Arsip')
        ->assertSee('type="radio"', false);
});

it('pengalih tema punya tiga pilihan radio berlabel', function () {
    $html = (string) $this->blade('<x-ui.theme-switcher />');

    expect(substr_count($html, 'type="radio"'))->toBe(3);

    $this->blade('<x-ui.theme-switcher />')
        ->assertSee('<legend', false)
        ->assertSeeInOrder(['value="light"', 'Terang', 'value="dark"', 'Gelap', 'value="system"', 'Ikuti sistem'], false);
});
