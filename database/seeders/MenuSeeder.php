<?php

namespace Database\Seeders;

use App\Models\Menu;
use App\Models\Role;
use Illuminate\Database\Seeder;

class MenuSeeder extends Seeder
{
    /** Menu bawaan: key => [induk, nama, ikon, route, urutan]. Proyek turunan menambah barisnya di sini. */
    private const MENUS = [
        'dashboard' => [null, 'Dashboard', 'layout-dashboard', 'dashboard', 0],
        'master' => [null, 'Master data', 'database', null, 1],
        'users' => ['master', 'User', 'users', 'users.index', 0],
        'roles' => ['master', 'Role', 'shield', 'roles.index', 1],
        'menus' => ['master', 'Menu', 'list-tree', 'menus.index', 2],
        'logs' => [null, 'Log aktivitas', 'history', 'logs.index', 2],
        'sessions' => [null, 'Sesi login', 'monitor-smartphone', 'sessions.index', 2],
        'settings' => [null, 'Pengaturan', 'settings', null, 3],
        'appearance' => ['settings', 'Tampilan', 'palette', 'settings.appearance', 0],
        'security' => ['settings', 'Keamanan', 'shield-check', 'settings.security', 1],
        'notifications' => ['settings', 'Notifikasi', 'mail', 'settings.notifications', 2],
        'maintenance' => ['settings', 'Maintenance', 'wrench', 'settings.maintenance', 3],
        'backups' => ['settings', 'Backup', 'database-backup', 'settings.backups', 4],
        'env' => ['settings', 'Environment', 'file-cog', 'settings.env', 5],
        'golive' => ['settings', 'Go-live', 'rocket', 'settings.golive', 6],
    ];

    /** Hak awal role contoh; Super Admin tidak butuh baris. */
    private const GRANTS = [
        'Admin' => [
            'dashboard' => ['view'],
            'users' => ['view', 'create', 'update', 'delete'],
            'roles' => ['view'],
            'menus' => ['view'],
            'logs' => ['view'],
            'sessions' => ['view'],
        ],
        'User' => ['dashboard' => ['view']],
    ];

    public function run(): void
    {
        foreach (self::MENUS as $key => [$parent, $name, $icon, $route, $order]) {
            $menu = Menu::firstOrCreate(['key' => $key], [
                'parent_id' => $parent ? Menu::where('key', $parent)->value('id') : null,
                'name' => $name,
                'icon' => $icon,
                'route' => $route,
                'sort_order' => $order,
                'is_system' => true,
            ]);

            // Hak hanya diberikan saat menu pertama kali dibuat, agar matriks yang diubah tidak ter-reset.
            if ($menu->wasRecentlyCreated) {
                $this->grant($menu);
            }
        }
    }

    private function grant(Menu $menu): void
    {
        foreach (self::GRANTS as $roleName => $grants) {
            $role = Role::firstWhere('name', $roleName);

            if ($role && isset($grants[$menu->key])) {
                $role->permissions()->create([
                    'menu_id' => $menu->id,
                    ...collect($grants[$menu->key])->mapWithKeys(fn ($action) => ["can_$action" => true])->all(),
                ]);
            }
        }
    }
}
