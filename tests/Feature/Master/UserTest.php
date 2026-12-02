<?php

use App\Livewire\Users\Index;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    menu('users')->update(['route' => 'users.index']);
});

function pengelola(array $actions = ['view', 'create', 'update', 'delete']): User
{
    $user = userDengan(['users' => $actions]);
    test()->actingAs($user);

    return $user;
}

it('melindungi halaman user', function () {
    $this->actingAs(userDengan())->get('/users')->assertForbidden();

    pengelola(['view']);
    $this->get('/users')->assertOk()->assertSee('<title>User - ', false)->assertDontSee('wire:click="create"', false);
});

it('menampilkan 10 user per halaman dan mencari nama atau email', function () {
    pengelola(['view'])->update(['name' => 'Aaa Pengelola']);
    foreach (range(1, 12) as $i) {
        User::factory()->create(['name' => sprintf('Orang %02d', $i), 'email' => "orang$i@contoh.test"]);
    }

    Livewire::test(Index::class)
        ->assertSee('Orang 01')->assertDontSee('Orang 11')
        ->call('setPage', 2)->assertSee('Orang 11')
        ->set('search', 'Orang 12')->assertSee('Orang 12')->assertDontSee('Orang 11')
        ->set('search', 'orang7@')->assertSee('Orang 07')->assertDontSee('Orang 12');
});

it('menambah user dengan password ter-hash', function () {
    pengelola();
    $role = roleDengan();

    Livewire::test(Index::class)
        ->call('create')->assertDispatched('open-modal', name: 'user-form')
        ->set('form.name', 'Budi')->set('form.email', 'budi@contoh.test')
        ->set('form.password', 'rahasia-123')->set('form.role_id', $role->id)
        ->call('save')
        ->assertHasNoErrors()->assertDispatched('close-modal', name: 'user-form')->assertDispatched('toast')
        ->assertSet('form.password', '');

    $budi = User::firstWhere('email', 'budi@contoh.test');
    expect($budi->role_id)->toBe($role->id)->and($budi->is_active)->toBeTrue()
        ->and(Hash::check('rahasia-123', $budi->password))->toBeTrue();
});

it('memvalidasi form dengan nama berbahasa Indonesia', function () {
    pengelola()->update(['email' => 'ada@contoh.test']);

    Livewire::test(Index::class)->call('create')->call('save')
        ->assertHasErrors(['form.name', 'form.email', 'form.password', 'form.role_id'])
        ->assertSee('Kolom nama wajib diisi.')
        ->assertDontSee('form.name wajib')
        ->set('form.email', 'ada@contoh.test')->set('form.password', 'pendek')
        ->call('save')->assertHasErrors(['form.email' => 'unique', 'form.password' => 'min']);
});

it('tidak mengubah password jika dikosongkan', function () {
    pengelola();
    $target = userDengan();

    Livewire::test(Index::class)->call('edit', $target->id)
        ->assertSet('form.password', '')->assertSet('form.email', $target->email)
        ->set('form.name', 'Nama Baru')->call('save')->assertHasNoErrors();

    expect($target->fresh()->name)->toBe('Nama Baru')->and(Hash::check('password', $target->fresh()->password))->toBeTrue();
});

it('menghapus dan menonaktifkan user', function () {
    pengelola();
    $target = userDengan();

    Livewire::test(Index::class)->call('toggleActive', $target->id);
    expect($target->fresh()->is_active)->toBeFalse();

    Livewire::test(Index::class)->call('delete', $target->id)->assertDispatched('toast');
    expect($target->fresh())->toBeNull();
});

it('menolak aksi tanpa hak walau method dipanggil langsung', function (string $method) {
    pengelola(['view']);
    $target = userDengan();

    Livewire::test(Index::class)->call($method, $target->id)->assertForbidden();

    expect($target->fresh()?->is_active)->toBeTrue();
})->with(['edit', 'toggleActive', 'delete', 'editPermissions']);

it('menolak menyimpan tanpa hak', function (string $method) {
    pengelola(['view']);

    Livewire::test(Index::class)->call($method)->assertForbidden();
})->with(['create', 'save', 'savePermissions']);

it('tidak mengizinkan ubah bila hanya punya hak tambah', function () {
    pengelola(['view', 'create']);

    Livewire::test(Index::class)->call('edit', userDengan()->id)->assertForbidden();
});

it('melindungi user yang haknya lebih tinggi', function (string $method, Closure $target) {
    menu('laporan');
    pengelola();
    $korban = $target();

    Livewire::test(Index::class)->call($method, $korban->id)->assertForbidden();

    expect($korban->fresh()?->is_active)->toBeTrue();
})->with(['edit', 'toggleActive', 'delete', 'editPermissions'])->with([
    'super admin' => [fn () => superAdmin()],
    'hak lebih' => [fn () => userDengan(['laporan' => ['view']])],
]);

it('memeriksa ulang saat menyimpan jika target sudah lebih tinggi', function (string $buka, string $simpan) {
    menu('laporan');
    pengelola();
    $target = userDengan();
    $komponen = Livewire::test(Index::class)->call($buka, $target->id);

    $target->update(['role_id' => roleDengan(['laporan' => ['view']])->id]);

    $komponen->set('form.password', 'password-curian')->call($simpan)->assertForbidden();
    expect(Hash::check('password', $target->fresh()->password))->toBeTrue();
})->with([['edit', 'save'], ['editPermissions', 'savePermissions']]);

it('tidak mengizinkan id yang diedit diganti dari browser', function (string $property) {
    pengelola();

    Livewire::test(Index::class)->set($property, superAdmin()->id);
})->with(['editingId', 'permissionsId'])->throws(CannotUpdateLockedPropertyException::class);

it('tidak bisa memberi role yang lebih tinggi', function () {
    menu('laporan');
    pengelola();
    $tinggi = roleDengan(['laporan' => ['view']]);
    $target = userDengan();
    $asal = $target->role_id;

    Livewire::test(Index::class)->call('edit', $target->id)
        ->assertDontSee($tinggi->name)
        ->set('form.role_id', $tinggi->id)->call('save')->assertForbidden();

    Livewire::test(Index::class)->call('create')
        ->set('form.name', 'X')->set('form.email', 'x@contoh.test')->set('form.password', 'rahasia-123')
        ->set('form.role_id', superAdmin()->role_id)->call('save')->assertForbidden();

    expect($target->fresh()->role_id)->toBe($asal)->and(User::where('email', 'x@contoh.test')->exists())->toBeFalse();
});

it('tidak bisa mengubah diri sendiri lewat daftar user', function (string $method) {
    $saya = pengelola();

    Livewire::test(Index::class)->call($method, $saya->id)->assertForbidden();

    expect($saya->fresh()?->is_active)->toBeTrue();
})->with(['toggleActive', 'delete', 'editPermissions']);

it('boleh mengubah nama sendiri tetapi tidak role atau status', function (string $field, mixed $value) {
    $saya = pengelola();
    $asal = $saya->only('role_id', 'is_active');

    Livewire::test(Index::class)->call('edit', $saya->id)
        ->set('form.name', 'Saya')->call('save')->assertHasNoErrors()
        ->call('edit', $saya->id)
        ->set($field, $value instanceof Closure ? $value() : $value)->call('save')
        ->assertHasErrors('form.role_id');

    expect($saya->fresh()->only('role_id', 'is_active'))->toBe($asal)->and($saya->fresh()->name)->toBe('Saya');
})->with([
    'role' => ['form.role_id', fn () => roleDengan()->id],
    'status' => ['form.is_active', false],
]);

it('tetap login setelah mengganti password sendiri dari daftar user', function () {
    $saya = pengelola();
    $snapshot = snapshotLivewire('/users');

    $snapshot = kirimLivewire($snapshot, [['edit', [$saya->id]]])->assertOk()->json('components.0.snapshot');
    kirimLivewire($snapshot, [['save', []]], ['form.password' => 'password-baru-123', 'currentPassword' => 'password'])->assertOk();

    expect(Hash::check('password-baru-123', $saya->fresh()->password))->toBeTrue();
    $this->get('/users')->assertOk();
});

it('memberi pesan bila Super Admin aktif terakhir hendak dihapus', function () {
    $terakhir = superAdmin();
    $this->actingAs(User::factory()->superAdmin()->inactive()->create());

    Livewire::test(Index::class)->call('delete', $terakhir->id)
        ->assertDispatched('toast', type: 'error');

    expect($terakhir->fresh())->not->toBeNull();
});

it('menyimpan hak khusus dan menghapus baris yang mengikuti role', function () {
    menu('laporan')->update(['route' => 'dashboard']);
    $this->actingAs(superAdmin());
    $target = userDengan(['laporan' => ['view']]);
    $id = menu('laporan')->id;

    $komponen = Livewire::test(Index::class)->call('editPermissions', $target->id)
        ->assertDispatched('open-modal', name: 'user-permissions')
        ->assertSet("overrides.$id.view", '')
        ->set("overrides.$id.create", '1')->set("overrides.$id.view", '0')
        ->call('savePermissions')->assertHasNoErrors()->assertDispatched('close-modal', name: 'user-permissions');

    expect($target->permissionOverrides()->sole()->only('can_view', 'can_create', 'can_update'))
        ->toBe(['can_view' => false, 'can_create' => true, 'can_update' => null]);

    $komponen->call('editPermissions', $target->id)
        ->assertSet("overrides.$id.view", '0')
        ->set("overrides.$id.view", '')->set("overrides.$id.create", '')
        ->call('savePermissions');

    expect($target->permissionOverrides()->count())->toBe(0);
});

it('menolak nilai hak khusus yang tidak dikenal', function () {
    $this->actingAs(superAdmin());
    $id = menu('users')->id;

    Livewire::test(Index::class)->call('editPermissions', userDengan()->id)
        ->set("overrides.$id.view", 'ya')->call('savePermissions')->assertHasErrors("overrides.$id.view");
});

it('tidak bisa memberi hak khusus yang tidak dimiliki', function () {
    menu('laporan')->update(['route' => 'dashboard']);
    pengelola();
    $target = userDengan();
    $id = menu('laporan')->id;

    // 'view' membuat hak efektif; 'delete' tanpa view hanya tersimpan, dan tetap harus ditolak.
    foreach (['view', 'delete'] as $action) {
        Livewire::test(Index::class)->call('editPermissions', $target->id)
            ->set("overrides.$id.$action", '1')->call('savePermissions')->assertForbidden();
    }

    expect($target->permissionOverrides()->count())->toBe(0);
});

it('tidak bisa memulihkan hak role yang tidak dimiliki lewat ikuti role', function () {
    menu('laporan')->update(['route' => 'dashboard']);
    pengelola();
    $target = userDengan(['laporan' => ['view']]);
    $target->permissionOverrides()->create(['menu_id' => menu('laporan')->id, 'can_view' => false]);
    $id = menu('laporan')->id;

    Livewire::test(Index::class)->call('editPermissions', $target->id)
        ->set("overrides.$id.view", '')->call('savePermissions')->assertForbidden();

    expect($target->permissionOverrides()->sole()->can_view)->toBeFalse();
});

// Override tanpa hak lihat tidak berlaku, tetapi hidup lagi begitu sesuatu memberi hak lihat.
it('tidak menghidupkan hak khusus tidur lewat penggantian role', function () {
    $actor = pengelola(['view', 'update']);
    $actor->role->permissions()->create(['menu_id' => menu('laporan')->id, 'can_view' => true]);
    $baru = roleDengan(['laporan' => ['view']]);
    $target = userDengan();
    $target->permissionOverrides()->create(['menu_id' => menu('laporan')->id, 'can_delete' => true]);
    $asal = $target->role_id;

    Livewire::test(Index::class)->call('edit', $target->id)
        ->set('form.role_id', $baru->id)->call('save')
        ->assertDispatched('toast', type: 'error')->assertNotDispatched('close-modal');

    expect($target->fresh()->role_id)->toBe($asal)->and($target->fresh()->hasAccess('laporan', 'delete'))->toBeFalse();
});

it('menolak simpan diri sendiri tanpa field status', function () {
    $saya = pengelola();

    Livewire::test(Index::class)->call('edit', $saya->id)
        ->set('form', ['name' => 'Saya', 'email' => $saya->email, 'password' => '', 'role_id' => $saya->role_id])
        ->call('save')->assertHasErrors('form.is_active');

    expect($saya->fresh()->name)->toBe($saya->name);
});

it('menandai user yang emailnya belum terverifikasi', function () {
    pengelola(['view']);
    User::factory()->unverified()->create(['name' => 'Belum Ada']);

    Livewire::test(Index::class)->assertSee('Belum terverifikasi');

    User::query()->update(['email_verified_at' => now()]);
    Livewire::test(Index::class)->assertDontSee('Belum terverifikasi');
});

it('admin mengganti email orang lain: kembali belum terverifikasi dan tidak mengirim link', function () {
    Illuminate\Support\Facades\Notification::fake();
    pengelola();
    $target = User::factory()->create(['role_id' => roleDengan()->id]);

    Livewire::test(Index::class)->call('edit', $target->id)
        ->set('form.email', 'ganti@contoh.test')->call('save')->assertHasNoErrors();

    expect($target->fresh()->email)->toBe('ganti@contoh.test')->and($target->fresh()->hasVerifiedEmail())->toBeFalse();
    Illuminate\Support\Facades\Notification::assertNothingSent();
});
