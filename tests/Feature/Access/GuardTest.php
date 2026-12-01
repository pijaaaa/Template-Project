<?php

use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;

dataset('penghilang super admin', [
    'dihapus' => [fn ($admin) => $admin->delete()],
    'dinonaktifkan' => [fn ($admin) => $admin->update(['is_active' => false])],
    'diganti rolenya' => [fn ($admin) => $admin->update(['role_id' => Role::factory()->create()->id])],
]);

it('menjaga Super Admin aktif terakhir', function (Closure $hilangkan) {
    $admin = superAdmin();
    User::factory()->superAdmin()->inactive()->create();

    expect(fn () => $hilangkan($admin))->toThrow(ValidationException::class);

    $segar = $admin->fresh();
    expect($segar)->not->toBeNull()
        ->and($segar->is_active)->toBeTrue()
        ->and($segar->role->is_superadmin)->toBeTrue();
})->with('penghilang super admin');

it('mengizinkannya jika masih ada Super Admin aktif lain', function (Closure $hilangkan) {
    $admin = superAdmin();
    superAdmin();

    $hilangkan($admin);

    expect(User::query()->where('is_active', true)->whereRelation('role', 'is_superadmin', true)->count())->toBe(1);
})->with('penghilang super admin');

it('tetap bisa mengubah data lain Super Admin terakhir', function () {
    $admin = superAdmin();

    $admin->update(['name' => 'Nama Baru']);

    expect($admin->fresh()->name)->toBe('Nama Baru');
});

it('melindungi role Super Admin', function () {
    $role = Role::create(['name' => 'Super Admin', 'is_superadmin' => true]);

    expect(fn () => $role->delete())->toThrow(ValidationException::class)
        ->and(fn () => $role->fresh()->update(['is_superadmin' => false]))->toThrow(ValidationException::class)
        ->and($role->fresh()->is_superadmin)->toBeTrue();
});

it('tidak mengizinkan role biasa dijadikan Super Admin', function () {
    expect(fn () => Role::factory()->create()->update(['is_superadmin' => true]))->toThrow(ValidationException::class);
});

it('menolak menghapus role yang masih dipakai', function () {
    $user = User::factory()->create();

    expect(fn () => $user->role->delete())->toThrow(ValidationException::class, 'Role masih dipakai user.')
        ->and(Role::find($user->role_id))->not->toBeNull();
});

it('menghapus role yang tidak dipakai beserta haknya', function () {
    $role = roleDengan(['users' => ['view']]);

    $role->delete();

    $this->assertDatabaseCount('role_menu_permissions', 0);
});
