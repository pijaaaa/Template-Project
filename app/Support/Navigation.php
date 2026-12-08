<?php

namespace App\Support;

use App\Livewire\Concerns\SuperAdminOnly;
use App\Models\Menu;
use App\Models\User;
use BladeUI\Icons\Exceptions\SvgNotFound;
use BladeUI\Icons\Factory as Icons;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/** Sidebar dari tabel menu, disaring menurut hak user. */
class Navigation
{
    /** @return list<array{label: string, icon: string, url: ?string, active: bool, children: array}> */
    public static function for(User $user): array
    {
        $menus = Menu::query()->orderBy('sort_order')->orderBy('id')->get();
        $items = [];

        foreach ($menus->whereNull('parent_id') as $menu) {
            if (! $menu->is_visible) {
                continue;
            }

            $own = $menus->where('parent_id', $menu->id);

            if ($own->isEmpty()) {
                $item = self::link($menu, $user);
            } else {
                // Grup tampil hanya jika masih punya anak yang boleh dibuka.
                $children = $own->where('is_visible', true)->map(fn (Menu $child) => self::link($child, $user))->filter()->values()->all();
                $item = $children === [] ? null : self::item($menu, null, in_array(true, array_column($children, 'active'), true), $children);
            }

            if ($item) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /** Menu untuk layout: milik user yang login, ditambah halaman contoh saat pengembangan. */
    public static function current(): array
    {
        $menu = auth()->check() ? self::for(auth()->user()) : [];

        // Halaman contoh bukan bagian dari tabel menu: hanya ada saat pengembangan.
        if (app()->environment('local', 'testing') && Route::has('komponen')) {
            $menu[] = ['label' => 'Komponen', 'icon' => 'blocks', 'url' => route('komponen'), 'active' => request()->routeIs('komponen'), 'children' => []];
        }

        return $menu;
    }

    /** Halaman yang bisa dipasang pada menu: GET bernama, tanpa parameter wajib, butuh login. */
    public static function routeOptions(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route) => $route->getName() !== null && self::linkable($route) && in_array('auth', $route->gatherMiddleware(), true))
            ->mapWithKeys(fn (RoutingRoute $route) => [$route->getName() => $route->getName().' (/'.ltrim($route->uri(), '/').')'])
            ->all();
    }

    private static function linkable(RoutingRoute $route): bool
    {
        return in_array('GET', $route->methods(), true) && ! preg_match('/\{[^}?]+\}/', $route->uri());
    }

    public static function iconExists(string $icon): bool
    {
        try {
            app(Icons::class)->svg("lucide-$icon");

            return true;
        } catch (SvgNotFound) {
            return false;
        }
    }

    private static function link(Menu $menu, User $user): ?array
    {
        $route = $menu->route ? Route::getRoutes()->getByName($menu->route) : null;

        // Route yang sudah dihapus dari kode atau butuh parameter dilewati, bukan membuat halaman error.
        if (! $route || ! self::linkable($route)) {
            return null;
        }

        if (! $user->hasAccess($menu->key) || ! self::mayOpen($route, $user)) {
            return null;
        }

        $name = $menu->route;
        // Hanya halaman daftar yang menaungi halaman turunannya; settings.* adalah halaman-halaman yang setara.
        $patterns = str_ends_with($name, '.index') ? [$name, Str::beforeLast($name, '.').'.*'] : [$name];

        return self::item($menu, route($name), request()->routeIs(...$patterns), []);
    }

    private static function mayOpen(RoutingRoute $route, User $user): bool
    {
        $component = $route->getAction('livewire_component');

        if (! $user->role->is_superadmin && is_string($component) && class_exists($component) && in_array(SuperAdminOnly::class, class_uses_recursive($component), true)) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'access:')) {
                [$menu, $action] = array_pad(explode(',', Str::after($middleware, 'access:')), 2, 'view');

                if (! $user->hasAccess($menu, $action)) {
                    return false;
                }
            }
        }

        return true;
    }

    private static function item(Menu $menu, ?string $url, bool $active, array $children): array
    {
        return [
            'label' => $menu->name,
            'icon' => self::iconExists($menu->icon) ? $menu->icon : 'circle',
            'url' => $url,
            'active' => $active,
            'children' => $children,
        ];
    }
}
