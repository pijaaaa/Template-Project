<?php

use App\Models\Menu;
use App\Models\User;
use App\Support\Navigation;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->withoutVite();
    Route::middleware(['web', 'auth', 'access:laporan,view'])->get('/uji-laporan', fn () => 'ok')->name('uji.laporan');
    Route::middleware(['web', 'auth'])->get('/uji-bebas', fn () => 'ok')->name('uji.bebas');
    Route::middleware(['web', 'auth'])->get('/uji-detail/{id}', fn () => 'ok')->name('uji.detail');
    Route::getRoutes()->refreshNameLookups();
});

function buatMenu(string $key, array $attributes = []): Menu
{
    return Menu::factory()->create(['key' => $key, 'name' => ucfirst($key), 'route' => 'uji.bebas', ...$attributes]);
}

function label(array $items): array
{
    return collect($items)->mapWithKeys(fn ($item) => [$item['label'] => label($item['children'])])->all();
}

it('hanya menampilkan menu yang boleh dilihat dan tidak disembunyikan, urut sort_order', function () {
    buatMenu('beta', ['sort_order' => 2]);
    buatMenu('alfa', ['sort_order' => 1]);
    buatMenu('sembunyi', ['is_visible' => false]);
    buatMenu('rahasia');
    $user = userDengan(['alfa' => ['view'], 'beta' => ['view'], 'sembunyi' => ['view']]);

    expect(array_column(Navigation::for($user), 'label'))->toBe(['Alfa', 'Beta']);
});

it('menampilkan grup hanya jika punya anak yang tampil', function () {
    $grup = buatMenu('grup', ['route' => null]);
    buatMenu('anak', ['parent_id' => $grup->id]);
    $kosong = buatMenu('kosong', ['route' => null, 'sort_order' => 1]);
    buatMenu('terlarang', ['parent_id' => $kosong->id]);
    $tersembunyi = buatMenu('tersembunyi', ['route' => null, 'is_visible' => false]);
    buatMenu('cucu', ['parent_id' => $tersembunyi->id]);

    $user = userDengan(['anak' => ['view'], 'cucu' => ['view']]);

    expect(label(Navigation::for($user)))->toBe(['Grup' => ['Anak' => []]]);
});

it('melewati route yang tidak ada atau butuh parameter', function () {
    buatMenu('hilang', ['route' => 'sudah.dihapus']);
    buatMenu('detail', ['route' => 'uji.detail']);

    expect(Navigation::for(superAdmin()))->toBe([]);
});

it('menyembunyikan menu yang route-nya dilindungi hak yang tidak dimiliki', function () {
    buatMenu('pintasan', ['route' => 'uji.laporan']);
    menu('laporan');

    expect(Navigation::for(userDengan(['pintasan' => ['view']])))->toBe([])
        ->and(array_column(Navigation::for(userDengan(['pintasan' => ['view'], 'laporan' => ['view']])), 'label'))->toBe(['Pintasan']);
});

it('mengganti ikon yang tidak dikenal tanpa merusak halaman', function () {
    $this->seed();
    Menu::firstWhere('key', 'dashboard')->update(['icon' => 'tidak-ada-ikon-ini']);
    $admin = User::sole();

    expect(Navigation::for($admin)[0]['icon'])->toBe('circle');
    $this->actingAs($admin)->get('/')->assertOk()->assertSee('title="Dashboard"', false);
});
