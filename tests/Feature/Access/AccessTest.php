<?php

use App\Services\Access;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

function access(): Access
{
    return app(Access::class);
}

function override($user, string $key, array $values): void
{
    $user->permissionOverrides()->updateOrCreate(
        ['menu_id' => menu($key)->id],
        collect($values)->mapWithKeys(fn ($value, $action) => ["can_$action" => $value])->all(),
    );
}

it('memberi Super Admin semua hak, termasuk menu baru', function () {
    $admin = superAdmin();
    menu('users');
    expect($admin->hasAccess('users', 'delete'))->toBeTrue();

    menu('laporan');
    expect($admin->hasAccess('laporan', 'create'))->toBeTrue();
});

it('menolak menu dan aksi yang tidak dikenal', function () {
    expect(superAdmin()->hasAccess('tidak-ada'))->toBeFalse()
        ->and(userDengan(['users' => ['view']])->hasAccess('users', 'terbang'))->toBeFalse();
});

it('mengikuti role, dan override menambah, mencabut, atau mengikuti', function () {
    $user = userDengan(['users' => ['view', 'update']]);
    expect(access()->permissions($user)['users'])->toBe(['view' => true, 'create' => false, 'update' => true, 'delete' => false]);

    override($user, 'users', ['create' => true, 'update' => false, 'delete' => null]);

    expect(access()->permissions($user)['users'])->toBe(['view' => true, 'create' => true, 'update' => false, 'delete' => false]);
});

it('tidak memberlakukan hak lain tanpa hak lihat', function () {
    $user = userDengan(['users' => ['view', 'create', 'update', 'delete']]);
    override($user, 'users', ['view' => false]);

    expect(array_filter(access()->permissions($user)['users']))->toBe([])
        ->and(userDengan(['roles' => ['create']])->hasAccess('roles', 'create'))->toBeFalse();
});

it('langsung memakai hak terbaru setelah role user diganti', function () {
    $user = userDengan(['users' => ['view']]);
    expect($user->hasAccess('users'))->toBeTrue();

    $user->update(['role_id' => roleDengan()->id]);

    expect($user->hasAccess('users'))->toBeFalse();
});

it('hanya mengizinkan mengelola user yang haknya tercakup', function () {
    $actor = userDengan(['users' => ['view', 'update']]);
    $setara = userDengan(['users' => ['view']]);
    $lebih = userDengan(['users' => ['view', 'delete']]);
    $lebihLewatOverride = userDengan(['users' => ['view']]);
    override($lebihLewatOverride, 'users', ['delete' => true]);

    expect(access()->canManage($actor, $setara))->toBeTrue()
        ->and(access()->canManage($actor, $actor))->toBeTrue()
        ->and(access()->canManage($actor, $lebih))->toBeFalse()
        ->and(access()->canManage($actor, $lebihLewatOverride))->toBeFalse()
        ->and(access()->canManage($actor, superAdmin()))->toBeFalse()
        ->and(access()->canManage(superAdmin(), $lebih))->toBeTrue();
});

it('tetap melindungi user nonaktif yang haknya lebih tinggi', function () {
    $actor = userDengan(['users' => ['view', 'update']]);

    expect(access()->canManage($actor, userDengan(['users' => ['view', 'delete']], ['is_active' => false])))->toBeFalse();
});

it('hanya mengizinkan memberi role yang haknya tercakup', function () {
    $actor = userDengan(['users' => ['view', 'update']]);

    expect(access()->canAssignRole($actor, roleDengan(['users' => ['view']])))->toBeTrue()
        ->and(access()->canAssignRole($actor, roleDengan(['users' => ['view', 'delete']])))->toBeFalse()
        ->and(access()->canAssignRole($actor, superAdmin()->role))->toBeFalse()
        ->and(access()->canAssignRole(superAdmin(), superAdmin()->role))->toBeTrue();
});

it('menyediakan gate access', function () {
    $user = userDengan(['users' => ['view']]);

    expect(Gate::forUser($user)->allows('access', ['users']))->toBeTrue()
        ->and(Gate::forUser($user)->allows('access', ['users', 'delete']))->toBeFalse();
});

it('melindungi route lewat middleware access', function () {
    Route::middleware(['web', 'auth', 'access:users,delete'])->get('/uji-akses', fn () => 'boleh');
    if (! Route::has('login')) {
        Route::get('/login', fn () => 'login')->name('login');
        Route::getRoutes()->refreshNameLookups();
    }

    $this->get('/uji-akses')->assertRedirect(route('login'));
    $this->actingAs(userDengan(['users' => ['view']]))->get('/uji-akses')->assertForbidden();
    $this->actingAs(userDengan(['users' => ['view', 'delete']]))->get('/uji-akses')->assertOk()->assertSee('boleh');
});
