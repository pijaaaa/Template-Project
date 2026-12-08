<?php

use App\Livewire\Menus\Index;
use App\Models\Menu;
use App\Models\RoleMenuPermission;
use App\Models\User;
use App\Support\Navigation;
use Database\Seeders\MenuSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    $this->seed();
    $this->actingAs(User::sole());
});

function sistem(string $key): Menu
{
    return Menu::firstWhere('key', $key);
}

function urutan(?int $parent = null): array
{
    return Menu::where('parent_id', $parent)->orderBy('sort_order')->orderBy('id')->pluck('key')->all();
}

it('melindungi halaman menu', function () {
    $this->get('/menus')->assertOk()->assertSee('Tambah menu');

    // Sesi baru: AuthenticateSession menolak sesi yang masih menyimpan hash user sebelumnya.
    $this->flushSession();
    $this->actingAs(userDengan())->get('/menus')->assertForbidden();
});

it('menawarkan hanya route halaman yang butuh login', function () {
    expect(array_keys(Navigation::routeOptions()))
        ->toContain('dashboard', 'users.index', 'roles.index', 'menus.index')
        ->not->toContain('login', 'logout', 'roles.permissions', 'komponen.tamu');
});

it('menambah menu dengan key dari nama yang unik dan tetap', function () {
    $induk = sistem('master')->id;

    Livewire::test(Index::class)->call('create')->assertDispatched('open-modal', name: 'menu-form')
        ->set('form.name', 'Laporan Bulanan')->set('form.icon', 'file-text')->set('form.route', 'dashboard')->set('form.parent_id', $induk)
        ->call('save')->assertHasNoErrors()->assertRedirect(route('menus.index'));

    Livewire::test(Index::class)->call('create')->set('form.name', 'Laporan bulanan')->set('form.icon', 'circle')->call('save');

    $menu = sistem('kustom-laporan-bulanan');
    expect($menu->only('parent_id', 'route', 'sort_order', 'is_system'))->toBe(['parent_id' => $induk, 'route' => 'dashboard', 'sort_order' => 3, 'is_system' => false])
        ->and(sistem('kustom-laporan-bulanan-2')->route)->toBeNull();

    Livewire::test(Index::class)->call('edit', $menu->id)->set('form.name', 'Rekap')->call('save')->assertHasNoErrors();

    expect($menu->fresh()->only('key', 'name'))->toBe(['key' => 'kustom-laporan-bulanan', 'name' => 'Rekap']);
});

it('memvalidasi nama, ikon, route, dan induk', function (string $field, Closure $value) {
    Livewire::test(Index::class)->call('create')
        ->set('form.name', 'Uji')->set('form.icon', 'circle')
        ->set($field, $value())->call('save')->assertHasErrors($field);

    expect(Menu::count())->toBe(count(MenuSeeder::MENUS));
})->with([
    'nama kosong' => ['form.name', fn () => ''],
    'ikon tidak ada' => ['form.icon', fn () => 'tidak-ada-ikon'],
    'ikon berisi path' => ['form.icon', fn () => '../../.env'],
    'route tidak ada' => ['form.route', fn () => 'tidak.ada'],
    'route tamu' => ['form.route', fn () => 'login'],
    'induk tingkat dua' => ['form.parent_id', fn () => sistem('users')->id],
    'induk berhalaman' => ['form.parent_id', fn () => sistem('dashboard')->id],
    'induk tidak ada' => ['form.parent_id', fn () => 999],
]);

it('tidak membuat tingkat tiga atau menu menjadi induk dirinya', function () {
    $grup = Menu::factory()->create(['key' => 'grup']);
    $anak = Menu::factory()->create(['key' => 'anak', 'parent_id' => $grup->id]);

    Livewire::test(Index::class)->call('edit', $grup->id)
        ->set('form.parent_id', sistem('master')->id)->call('save')->assertHasErrors('form.parent_id')
        ->set('form.parent_id', $grup->id)->call('save')->assertHasErrors('form.parent_id')
        ->set('form.parent_id', '')->set('form.route', 'dashboard')->call('save')->assertHasErrors('form.route');

    expect($grup->fresh()->parent_id)->toBeNull();
});

it('tidak mengubah halaman menu sistem', function () {
    $users = sistem('users');

    Livewire::test(Index::class)->call('edit', $users->id)
        ->set('form.name', 'Pengguna')->set('form.icon', 'circle')->set('form.is_visible', false)
        ->set('form.route', 'dashboard')
        ->call('save')->assertHasNoErrors();

    expect($users->fresh()->only('name', 'icon', 'is_visible', 'route', 'parent_id', 'key'))->toBe([
        'name' => 'Pengguna', 'icon' => 'circle', 'is_visible' => false,
        'route' => 'users.index', 'parent_id' => sistem('master')->id, 'key' => 'users',
    ]);
});

it('menjaga menu di model', function () {
    $users = sistem('users');

    expect(fn () => $users->update(['route' => 'dashboard']))->toThrow(ValidationException::class)
        ->and(fn () => $users->fresh()->update(['key' => 'lain']))->toThrow(ValidationException::class)
        ->and(fn () => $users->fresh()->update(['is_system' => false]))->toThrow(ValidationException::class)
        ->and(fn () => $users->fresh()->delete())->toThrow(ValidationException::class);
});

it('menghapus menu buatan tetapi bukan menu sistem atau yang punya anak', function () {
    $grup = Menu::factory()->create(['key' => 'grup']);
    $anak = Menu::factory()->create(['key' => 'anak', 'parent_id' => $grup->id]);

    Livewire::test(Index::class)->call('delete', $grup->id)->assertDispatched('toast', type: 'error')
        ->call('delete', sistem('users')->id)->assertDispatched('toast', type: 'error');
    expect(Menu::count())->toBe(count(MenuSeeder::MENUS) + 2);

    Livewire::test(Index::class)->call('delete', $anak->id)->assertRedirect(route('menus.index'));
    expect($anak->fresh())->toBeNull();
});

it('menata ulang urutan hanya di antara saudara', function () {
    $induk = sistem('master')->id;
    $akar = urutan();

    Livewire::test(Index::class)->call('move', sistem('menus')->id, 0)->assertRedirect(route('menus.index'));
    expect(urutan($induk))->toBe(['menus', 'users', 'roles'])
        ->and(Menu::where('parent_id', $induk)->orderBy('sort_order')->pluck('sort_order')->all())->toBe([0, 1, 2])
        ->and(urutan())->toBe($akar);

    Livewire::test(Index::class)->call('move', sistem('menus')->id, 99);
    expect(urutan($induk))->toBe(['users', 'roles', 'menus']);

    Livewire::test(Index::class)->call('move', sistem('roles')->id, -5);
    expect(urutan($induk))->toBe(['roles', 'users', 'menus']);
});

it('menolak id yang tidak dikenal', function () {
    Livewire::test(Index::class)->call('move', 999, 0)->assertStatus(404);
});

it('menampilkan urutan baru di sidebar beserta pesannya', function () {
    Livewire::test(Index::class)->call('move', sistem('master')->id, 0);

    $this->get('/menus')->assertSeeInOrder(['aria-label="Menu utama"', 'Master data', 'Dashboard'], false)
        ->assertSee('data-message="Urutan menu disimpan."', false);
});

it('menolak aksi menu tanpa hak walau dipanggil langsung', function (string $method, array $params) {
    $this->actingAs(userDengan(['menus' => ['view']]));
    $sebelum = urutan(sistem('master')->id);

    Livewire::test(Index::class)->call($method, ...array_map(fn ($p) => $p === 'id' ? sistem('menus')->id : $p, $params))->assertForbidden();

    expect(urutan(sistem('master')->id))->toBe($sebelum)->and(Menu::count())->toBe(count(MenuSeeder::MENUS));
})->with([
    ['create', []], ['createParent', []], ['edit', ['id']], ['save', []], ['delete', ['id']], ['move', ['id', 0]],
]);

it('menolak induk berbentuk array tanpa error server', function () {
    Livewire::test(Index::class)->call('create')->set('form.name', 'Uji')
        ->set('form.parent_id', [sistem('master')->id])->call('save')->assertHasErrors('form.parent_id');

    expect(Menu::count())->toBe(count(MenuSeeder::MENUS));
});

it('menolak induk tanpa isian halaman tanpa error server', function () {
    Livewire::test(Index::class)->call('create')
        ->set('form', ['name' => 'Uji', 'icon' => 'circle', 'parent_id' => sistem('master')->id, 'is_visible' => true])
        ->call('save')->assertHasErrors('form.parent_id');

    expect(Menu::count())->toBe(count(MenuSeeder::MENUS));
});

it('menambah menu induk tanpa halaman dan tanpa induk walau request dipalsukan', function () {
    Livewire::test(Index::class)->call('createParent')->assertDispatched('open-modal', name: 'menu-form')
        ->assertSee('belum tampil di menu')->assertDontSee('Tanpa halaman (grup)')
        ->set('form.name', 'Laporan')->set('form.icon', 'folder')
        ->set('form.route', 'dashboard')->set('form.parent_id', sistem('master')->id)
        ->call('save')->assertHasNoErrors();

    expect(sistem('kustom-laporan')->only('route', 'parent_id', 'is_system'))->toBe(['route' => null, 'parent_id' => null, 'is_system' => false]);

    // Mode induk tidak terbawa ke form berikutnya.
    Livewire::test(Index::class)->call('createParent')->call('create')->assertSee('Tanpa halaman (grup)')
        ->call('createParent')->call('edit', sistem('users')->id)->assertSee('Tanpa halaman (grup)');
});

it('memindahkan menu sistem ke induk lain tanpa mengubah hak, dan seeder tidak mengembalikannya', function () {
    $induk = Menu::factory()->create(['key' => 'grup']);
    $users = sistem('users');
    $hak = fn () => RoleMenuPermission::orderBy('id')->get()->toArray();
    $sebelum = $hak();

    Livewire::test(Index::class)->call('edit', $users->id)->set('form.parent_id', $induk->id)->call('save')->assertHasNoErrors();
    Livewire::test(Index::class)->call('edit', sistem('dashboard')->id)->set('form.parent_id', $induk->id)->call('save')->assertHasNoErrors();
    $this->seed(MenuSeeder::class);

    expect($users->fresh()->only('parent_id', 'route', 'key'))->toBe(['parent_id' => $induk->id, 'route' => 'users.index', 'key' => 'users'])
        ->and(sistem('dashboard')->parent_id)->toBe($induk->id)
        ->and($hak())->toBe($sebelum);

    Livewire::test(Index::class)->call('edit', $users->id)->set('form.parent_id', '')->call('save')->assertHasNoErrors();
    expect($users->fresh()->parent_id)->toBeNull();
});

it('menolak menu tanpa halaman menjadi anak', function () {
    $induk = sistem('master')->id;
    $kosong = Menu::factory()->create(['key' => 'kosong']);
    $anak = Menu::factory()->create(['key' => 'anak', 'parent_id' => $induk, 'route' => 'dashboard']);

    Livewire::test(Index::class)->call('create')->set('form.name', 'Uji')->set('form.parent_id', $induk)
        ->call('save')->assertHasErrors('form.parent_id');
    Livewire::test(Index::class)->call('edit', $kosong->id)->set('form.parent_id', $induk)->call('save')->assertHasErrors('form.parent_id');
    Livewire::test(Index::class)->call('edit', $anak->id)->set('form.route', '')->call('save')->assertHasErrors('form.parent_id');
    // Grup bawaan juga: kalau jadi anak, anak barunya dari seeder akan menjadi tingkat tiga.
    $grupBawaan = Menu::factory()->create(['key' => 'grup']);
    Menu::where('parent_id', sistem('settings')->id)->update(['parent_id' => null]);
    Livewire::test(Index::class)->call('edit', sistem('settings')->id)->set('form.parent_id', $grupBawaan->id)
        ->call('save')->assertHasErrors('form.parent_id');

    expect($kosong->fresh()->parent_id)->toBeNull()->and($anak->fresh()->route)->toBe('dashboard')
        ->and(sistem('settings')->parent_id)->toBeNull();
});

it('tetap bisa mengubah nama menu tanpa halaman yang sudah menjadi anak', function () {
    $lama = Menu::factory()->create(['key' => 'lama', 'parent_id' => sistem('master')->id]);

    Livewire::test(Index::class)->call('edit', $lama->id)->set('form.name', 'Baru')->set('form.icon', 'folder')
        ->call('save')->assertHasNoErrors();
    Livewire::test(Index::class)->call('edit', $lama->id)->set('form.parent_id', sistem('settings')->id)
        ->call('save')->assertHasErrors('form.parent_id');

    expect($lama->fresh()->only('name', 'icon', 'parent_id'))->toBe(['name' => 'Baru', 'icon' => 'folder', 'parent_id' => sistem('master')->id]);
});
