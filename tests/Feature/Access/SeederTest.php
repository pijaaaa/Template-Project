<?php

use App\Models\Menu;
use App\Models\Role;
use App\Models\RoleMenuPermission;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

beforeEach(fn () => config()->set('app.seed_admin_password', 'rahasia-awal-123'));

function matriks(string $role): array
{
    return RoleMenuPermission::query()
        ->whereRelation('role', 'name', $role)
        ->with('menu')
        ->get()
        ->mapWithKeys(fn ($p) => [$p->menu->key => collect(['view', 'create', 'update', 'delete'])->filter(fn ($a) => $p->{"can_$a"})->values()->all()])
        ->all();
}

it('membuat role, menu, matriks, dan satu Super Admin aktif', function () {
    $this->seed();

    expect(Role::orderBy('id')->pluck('name')->all())->toBe(['Super Admin', 'Admin', 'User'])
        ->and(Role::where('is_superadmin', true)->pluck('name')->all())->toBe(['Super Admin'])
        ->and(Menu::orderBy('id')->pluck('key')->all())->toBe(array_keys(MenuSeeder::MENUS))
        ->toContain('dashboard', 'master', 'users', 'roles', 'menus', 'logs', 'sessions', 'settings', 'appearance', 'security', 'notifications', 'maintenance', 'backups', 'env', 'golive')
        ->and(Menu::where('is_system', true)->count())->toBe(count(MenuSeeder::MENUS))
        ->and(Menu::firstWhere('key', 'users')->parent->key)->toBe('master')
        ->and(Menu::firstWhere('key', 'master')->route)->toBeNull();

    // Hanya hak bawaan template; modul tambahan boleh punya baris lain.
    expect(Arr::only(matriks('Admin'), ['dashboard', 'users', 'roles', 'menus', 'logs', 'sessions', 'appearance', 'security', 'notifications', 'maintenance', 'backups', 'env', 'golive']))->toEqualCanonicalizing([
        'dashboard' => ['view'],
        'users' => ['view', 'create', 'update', 'delete'],
        'roles' => ['view'],
        'menus' => ['view'],
        'logs' => ['view'],
        'sessions' => ['view'],
    ])->and(matriks('User'))->toBe(['dashboard' => ['view']]);

    $admin = User::sole();
    expect($admin->email)->toBe('superadmin@template.test')
        ->and($admin->is_active)->toBeTrue()
        ->and($admin->role->is_superadmin)->toBeTrue()
        ->and(Hash::check('rahasia-awal-123', $admin->password))->toBeTrue();
});

it('membuat password acak dan mencetaknya jika tidak diatur', function () {
    config()->set('app.seed_admin_password', null);

    Artisan::call('db:seed', ['--force' => true]);

    expect(preg_match('/Password Super Admin \(hanya ditampilkan sekali\): (\S+)/', Artisan::output(), $cocok))->toBe(1)
        ->and(strlen($cocok[1]))->toBeGreaterThanOrEqual(16)
        ->and(Hash::check($cocok[1], User::sole()->password))->toBeTrue();
});

it('tidak menimpa perubahan saat dijalankan ulang', function () {
    $this->seed();

    User::sole()->update(['password' => 'password-baru-99']);
    Menu::firstWhere('key', 'users')->update(['name' => 'Pengguna', 'sort_order' => 9]);
    RoleMenuPermission::query()->whereRelation('role', 'name', 'Admin')->whereRelation('menu', 'key', 'users')->update(['can_delete' => false]);
    RoleMenuPermission::query()->whereRelation('role', 'name', 'User')->delete();
    Role::where('is_superadmin', true)->update(['name' => 'Pemilik']);
    Role::firstWhere('name', 'Admin')->update(['name' => 'Operator']);
    config()->set('app.seed_admin_password', 'lain-sama-sekali-1');

    $this->seed();

    expect([Role::count(), Menu::count(), User::count()])->toBe([3, count(MenuSeeder::MENUS), 1])
        ->and(Hash::check('password-baru-99', User::sole()->password))->toBeTrue()
        ->and(Menu::firstWhere('key', 'users')->only('name', 'sort_order'))->toBe(['name' => 'Pengguna', 'sort_order' => 9])
        ->and(matriks('Operator')['users'])->toBe(['view', 'create', 'update'])
        ->and(matriks('User'))->toBe([]);
});
