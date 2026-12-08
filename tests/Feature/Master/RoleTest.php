<?php

use App\Livewire\Roles\Index;
use App\Livewire\Roles\Permissions;
use App\Models\Role;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    menu('roles')->update(['route' => 'roles.index']);
    menu('laporan')->update(['route' => 'dashboard']);
});

/** @param array<string, list<string>> $grants */
function pengaturRole(array $grants = []): User
{
    $user = userDengan(['roles' => ['view', 'create', 'update', 'delete'], ...$grants]);
    test()->actingAs($user);

    return $user;
}

function sel(string $menu, string $action): string
{
    return 'matrix.'.menu($menu)->id.".$action";
}

it('melindungi halaman role dan matriks', function (string $url) {
    $role = roleDengan();

    $this->actingAs(userDengan())->get(str_replace('{id}', $role->id, $url))->assertForbidden();
    $this->actingAs(userDengan(['roles' => ['view']]))->get(str_replace('{id}', $role->id, $url))->assertOk();
})->with(['/roles', '/roles/{id}/permissions']);

it('menambah dan mengubah role', function () {
    pengaturRole();

    $komponen = Livewire::test(Index::class)
        ->call('create')->assertDispatched('open-modal', name: 'role-form')
        ->set('form.name', 'Auditor')->set('form.require_2fa', true)
        ->call('save')->assertHasNoErrors()->assertDispatched('close-modal', name: 'role-form');

    $role = Role::firstWhere('name', 'Auditor');
    expect($role->require_2fa)->toBeTrue()->and($role->is_superadmin)->toBeFalse();

    $komponen->call('edit', $role->id)->assertSet('form.name', 'Auditor')
        ->set('form.name', 'Pemeriksa')->set('form.require_2fa', false)->call('save');

    expect($role->fresh()->only('name', 'require_2fa'))->toBe(['name' => 'Pemeriksa', 'require_2fa' => false]);
});

it('menolak nama role kosong atau kembar', function () {
    pengaturRole();
    $ada = roleDengan();

    Livewire::test(Index::class)->call('create')->call('save')
        ->assertHasErrors(['form.name' => 'required'])->assertSee('Kolom nama role wajib diisi.')
        ->set('form.name', $ada->name)->call('save')->assertHasErrors(['form.name' => 'unique']);
});

it('menghapus role yang tidak dipakai', function () {
    pengaturRole();
    $role = roleDengan();

    Livewire::test(Index::class)->call('delete', $role->id)->assertDispatched('toast');

    expect($role->fresh())->toBeNull();
});

it('memberi pesan jika role masih dipakai', function () {
    pengaturRole();
    $dipakai = userDengan()->role;

    Livewire::test(Index::class)->call('delete', $dipakai->id)
        ->assertDispatched('toast', message: 'Role masih dipakai user.', type: 'error');

    expect($dipakai->fresh())->not->toBeNull();
});

it('menolak aksi role tanpa hak', function (string $method) {
    $this->actingAs(userDengan(['roles' => ['view']]));
    $role = roleDengan();

    Livewire::test(Index::class)->call($method, $role->id)->assertForbidden();

    expect($role->fresh())->not->toBeNull();
})->with(['create', 'edit', 'save', 'delete']);

it('menolak simpan matriks tanpa hak ubah', function () {
    $this->actingAs(userDengan(['roles' => ['view'], 'laporan' => ['view']]));
    $role = roleDengan();

    Livewire::test(Permissions::class, ['role' => $role])->set(sel('laporan', 'view'), true)->call('save')->assertForbidden();

    expect($role->permissions()->count())->toBe(0);
});

it('tidak bisa mengelola role sendiri, Super Admin, atau yang lebih tinggi', function (string $method, Closure $target) {
    $saya = pengaturRole();
    $role = $target($saya);

    Livewire::test(Index::class)->call($method, $role->id)->assertForbidden();

    expect($role->fresh())->not->toBeNull();
})->with(['edit', 'delete'])->with([
    'role sendiri' => [fn (User $saya) => $saya->role],
    'super admin' => [fn () => superAdmin()->role],
    'lebih tinggi' => [fn () => roleDengan(['laporan' => ['view']])],
]);

it('tidak bisa menyimpan matriks role sendiri, Super Admin, atau yang lebih tinggi', function (Closure $target) {
    $saya = pengaturRole();
    $role = $target($saya);
    $sebelum = $role->permissions()->count();

    Livewire::test(Permissions::class, ['role' => $role])->call('save')->assertForbidden();

    expect($role->permissions()->count())->toBe($sebelum);
})->with([
    'role sendiri' => [fn (User $saya) => $saya->role],
    'super admin' => [fn () => superAdmin()->role],
    'lebih tinggi' => [fn () => roleDengan(['laporan' => ['view']])],
]);

it('tidak bisa mengubah matriks Super Admin walau sebagai Super Admin', function () {
    $admin = superAdmin();
    $this->actingAs($admin);

    Livewire::test(Permissions::class, ['role' => $admin->role])
        ->assertSee('Super Admin selalu memiliki semua hak.')->call('save')->assertForbidden();
});

it('hanya bisa memberi hak yang dimiliki', function () {
    pengaturRole(['laporan' => ['view']]);
    $role = roleDengan();

    Livewire::test(Permissions::class, ['role' => $role])
        ->set(sel('laporan', 'view'), true)->set(sel('laporan', 'delete'), true)
        ->call('save')->assertForbidden();

    expect($role->permissions()->count())->toBe(0);

    Livewire::test(Permissions::class, ['role' => $role])
        ->set(sel('laporan', 'view'), true)->call('save')->assertHasNoErrors()->assertDispatched('toast');

    expect($role->permissions()->whereRelation('menu', 'key', 'laporan')->sole()->can_view)->toBeTrue();
});

it('menyimpan matriks, mengosongkan aksi lain tanpa hak lihat, dan langsung berlaku', function () {
    $this->actingAs(superAdmin());
    $target = userDengan(['laporan' => ['view', 'update']]);

    $komponen = Livewire::test(Permissions::class, ['role' => $target->role])
        ->assertSet(sel('laporan', 'view'), true)->assertSet(sel('laporan', 'delete'), false)
        ->set(sel('laporan', 'delete'), true)->call('save');

    expect($target->hasAccess('laporan', 'delete'))->toBeTrue();

    $komponen->set(sel('laporan', 'view'), false)->call('save')->assertSet(sel('laporan', 'update'), false);

    $baris = $target->role->permissions()->whereRelation('menu', 'key', 'laporan')->sole();
    expect($baris->only('can_view', 'can_update', 'can_delete'))->toBe(['can_view' => false, 'can_update' => false, 'can_delete' => false])
        ->and($target->hasAccess('laporan', 'update'))->toBeFalse();
});

it('memberi dan mencabut semua hak sebagai Super Admin, baru tersimpan setelah Simpan', function () {
    $this->actingAs(superAdmin());
    $role = roleDengan();

    $komponen = Livewire::test(Permissions::class, ['role' => $role])
        ->assertSee('Beri semua hak')->assertSee('Hanya hak yang Anda miliki. Tekan Simpan hak akses.')
        ->assertSeeHtml('aria-describedby="beri-semua-bantuan"')->call('toggleAll', true)
        ->assertSet(sel('laporan', 'delete'), true)->assertSet(sel('roles', 'view'), true);

    expect($role->permissions()->count())->toBe(0);

    $komponen->call('save')->assertDispatched('toast', message: 'Hak akses disimpan.');
    expect($role->permissions()->whereRelation('menu', 'key', 'laporan')->sole()->can_delete)->toBeTrue();

    $komponen->call('toggleAll', false)->assertSet(sel('laporan', 'view'), false)->call('save');
    expect($role->permissions()->where('can_view', true)->count())->toBe(0);
});

it('hanya memberi semua hak yang dimiliki penyimpan', function () {
    pengaturRole(['laporan' => ['view', 'update']]);
    $role = roleDengan();

    // Sel di luar hak penyimpan dipertahankan apa adanya.
    $komponen = Livewire::test(Permissions::class, ['role' => $role])->call('toggleAll', true)
        ->assertSet(sel('laporan', 'view'), true)->assertSet(sel('laporan', 'update'), true)
        ->assertSet(sel('laporan', 'create'), false)->assertSet(sel('laporan', 'delete'), false)
        ->call('save')->assertDispatched('toast', message: 'Hak akses disimpan.');

    expect($role->permissions()->whereRelation('menu', 'key', 'laporan')->sole()->only('can_view', 'can_create', 'can_update', 'can_delete'))
        ->toBe(['can_view' => true, 'can_create' => false, 'can_update' => true, 'can_delete' => false]);

    $komponen->set(sel('laporan', 'delete'), true)->call('toggleAll', false)
        ->assertSet(sel('laporan', 'view'), false)->assertSet(sel('laporan', 'delete'), true);
});

it('menolak beri semua hak bila tidak bisa menyimpan', function (Closure $siapkan) {
    [$aktor, $role] = $siapkan();
    $this->actingAs($aktor);

    Livewire::test(Permissions::class, ['role' => $role])
        ->assertDontSee('Beri semua hak')->call('toggleAll', true)->assertForbidden();
})->with([
    'tanpa hak ubah' => [fn () => [userDengan(['roles' => ['view']]), roleDengan()]],
    'role Super Admin' => [function () {
        $admin = superAdmin();

        return [$admin, $admin->role];
    }],
]);

// Override tanpa hak lihat tidak berlaku, tetapi hidup lagi begitu role diberi hak lihat.
it('tidak menghidupkan hak khusus tidur lewat matriks role', function () {
    pengaturRole(['laporan' => ['view']]);
    $role = roleDengan();
    $anggota = User::factory()->create(['role_id' => $role->id]);
    $anggota->permissionOverrides()->create(['menu_id' => menu('laporan')->id, 'can_delete' => true]);

    Livewire::test(Permissions::class, ['role' => $role])
        ->set(sel('laporan', 'view'), true)->call('save')
        ->assertDispatched('toast', type: 'error')->assertSet(sel('laporan', 'view'), false);

    expect($role->permissions()->where('can_view', true)->count())->toBe(0)
        ->and($anggota->hasAccess('laporan', 'delete'))->toBeFalse();
});

it('tetap bisa mengubah role bila anggotanya sudah punya hak khusus lebih tinggi', function () {
    pengaturRole(['laporan' => ['view']]);
    $role = roleDengan(['laporan' => ['view']]);
    $anggota = User::factory()->create(['role_id' => $role->id]);
    $anggota->permissionOverrides()->create(['menu_id' => menu('laporan')->id, 'can_view' => true, 'can_delete' => true]);

    Livewire::test(Permissions::class, ['role' => $role])
        ->set(sel('laporan', 'view'), false)->call('save')->assertNotDispatched('toast', type: 'error');

    expect($role->permissions()->where('can_view', true)->count())->toBe(0);
});
