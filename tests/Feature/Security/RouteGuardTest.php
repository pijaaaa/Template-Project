<?php

use Illuminate\Routing\Route as Rute;
use Illuminate\Support\Facades\Route;

/*
 * Setiap route baru harus dijaga atau ditulis di sini beserta alasannya.
 * Test ini sengaja gagal bila ada route yang belum diputuskan.
 */

/** Terbuka tanpa login. */
const ROUTE_PUBLIK = [
    'login', 'login.store', 'password.request', 'password.email', 'password.reset', 'password.update',
    'two-factor.login', 'two-factor.login.store', // hanya jalan sesudah password benar
    'captcha', 'captcha/api/{config?}',           // gambar captcha; varian api selalu 404
    'brand.logo',                                 // logo tampil di halaman login
    'brand.favicon',                              // ikon tab tampil di halaman login
    'pwa.manifest',                               // manifest PWA, dibaca browser sebelum login
    'pwa.icon',                                   // ikon PWA
    'komponen.tamu',                              // contoh komponen, 404 di luar local dan testing
    'up',                                         // pemeriksaan hidup
];

/** Cukup login: isinya milik user sendiri, atau haknya diperiksa di dalam. */
const ROUTE_TANPA_HAK_MENU = [
    'dashboard',
    'komponen',    // 404 di luar local dan testing
    'profile', 'theme',
    'files.show',  // FileController memeriksa hak menu pemilik file
    'verification.verify', // hanya untuk akun yang sedang login sendiri
];

/** @return array<string, Rute> route milik aplikasi, tanpa route internal Livewire */
function routeAplikasi(): array
{
    return collect(Route::getRoutes()->getRoutes())
        // Livewire menandatangani unggahan dan memeriksa komponennya sendiri.
        ->reject(fn (Rute $route) => str_starts_with($route->getActionName(), 'Livewire\\') && ! str_contains($route->getActionName(), 'LivewirePageController'))
        ->reject(fn (Rute $route) => str_starts_with($route->uri(), 'livewire-'))
        ->keyBy(fn (Rute $route) => $route->getName() ?? $route->uri())
        ->all();
}

it('menjaga setiap route yang tidak dinyatakan publik', function () {
    $routes = routeAplikasi();
    expect(count($routes))->toBeGreaterThan(20);

    foreach ($routes as $nama => $route) {
        if (in_array($nama, ROUTE_PUBLIK, true)) {
            continue;
        }

        $penjaga = $route->gatherMiddleware();

        if ($nama === 'logout') {
            expect($penjaga)->toContain('auth');

            continue;
        }

        foreach (['auth', 'auth.session', 'active', '2fa'] as $wajib) {
            expect(in_array($wajib, $penjaga, true))->toBeTrue("Route \"$nama\" tidak memakai middleware $wajib");
        }
    }
});

it('memasang hak menu pada setiap halaman kelola', function () {
    foreach (routeAplikasi() as $nama => $route) {
        if (in_array($nama, [...ROUTE_PUBLIK, ...ROUTE_TANPA_HAK_MENU, 'logout'], true)) {
            continue;
        }

        $hak = array_filter($route->gatherMiddleware(), fn ($satu) => is_string($satu) && str_starts_with($satu, 'access:'));

        expect($hak)->not->toBeEmpty("Route \"$nama\" tidak memakai access:{menu},{aksi}");
    }
});

it('tidak menyimpan nama yang sudah tidak ada di daftar pengecualian', function () {
    $ada = array_keys(routeAplikasi());

    expect(array_values(array_diff([...ROUTE_PUBLIK, ...ROUTE_TANPA_HAK_MENU, 'logout'], $ada)))->toBe([]);
});
