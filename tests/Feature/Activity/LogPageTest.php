<?php

use App\Livewire\Logs\Index;
use App\Models\ActivityLog;
use App\Models\Menu;
use App\Models\User;
use App\Services\Access;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    menu('logs')->update(['route' => 'logs.index']);
});

function entri(array $attributes = []): ActivityLog
{
    $waktu = $attributes['waktu'] ?? '2026-05-10 12:00:00';
    unset($attributes['waktu']);

    $log = new ActivityLog([
        'action' => 'updated', 'module' => 'roles', 'description' => 'Entri uji', 'method' => 'POST', 'url' => 'http://localhost/uji',
        'user_name' => 'Sari', 'user_email' => 'sari@contoh.test', 'ip' => '10.0.0.1', ...$attributes,
    ]);
    $log->created_at = $waktu;
    $log->save();

    return $log;
}

function pembaca(): User
{
    $user = userDengan(['logs' => ['view']]);
    test()->actingAs($user);
    // Buang log yang lahir dari penyiapan data (lewat query: model log menolak dihapus).
    DB::table('activity_logs')->delete();

    return $user;
}

it('melindungi halaman log', function () {
    $this->actingAs(userDengan())->get('/logs')->assertForbidden();
    Livewire::test(Index::class)->assertForbidden();

    $this->flushSession();
    pembaca();
    $this->get('/logs')->assertOk()->assertSee('Log aktivitas');
});

it('menolak melihat detail tanpa hak walau dipanggil langsung', function () {
    $log = entri();
    $user = pembaca();
    $komponen = Livewire::test(Index::class);
    $user->role->permissions()->delete();
    app(Access::class)->flush();

    $komponen->call('show', $log->id)->assertForbidden();
});

it('menampilkan 20 entri terbaru per halaman', function () {
    pembaca();
    foreach (range(1, 25) as $ke) {
        entri(['description' => sprintf('Kejadian %02d', $ke), 'waktu' => sprintf('2026-05-%02d 08:00:00', $ke)]);
    }

    Livewire::test(Index::class)
        ->assertSeeInOrder(['Kejadian 25', 'Kejadian 24', 'Kejadian 06'])->assertDontSee('Kejadian 05')
        ->call('setPage', 2)->assertSee('Kejadian 05')->assertDontSee('Kejadian 06');
});

it('menyaring per filter', function (string $filter, string $value) {
    pembaca();
    entri(['description' => 'Yang dicari', 'user_name' => 'Budi', 'user_email' => 'budi@contoh.test', 'action' => 'deleted', 'module' => 'menus', 'ip' => '172.16.5.9', 'waktu' => '2026-03-15 23:59:30']);
    entri(['description' => 'Yang lain', 'waktu' => '2026-03-20 00:00:00']);

    $komponen = Livewire::test(Index::class)->set($filter, $value);

    $komponen->assertSee('Yang dicari')->assertDontSee('Yang lain');
})->with([
    'nama user' => ['user', 'Bud'],
    'email user' => ['user', 'budi@'],
    'aksi' => ['action', 'deleted'],
    'modul' => ['module', 'menus'],
    'ip' => ['ip', '172.16.'],
    'sampai tanggal, seluruh hari' => ['until', '2026-03-15'],
]);

it('menyaring dari tanggal, mencakup seluruh hari', function () {
    pembaca();
    entri(['description' => 'Dini hari', 'waktu' => '2026-03-20 00:00:00']);
    entri(['description' => 'Sebelumnya', 'waktu' => '2026-03-19 23:59:59']);

    Livewire::test(Index::class)->set('from', '2026-03-20')->assertSee('Dini hari')->assertDontSee('Sebelumnya');
});

it('mengabaikan tanggal tidak valid', function (string $value) {
    pembaca();
    entri(['description' => 'Tetap tampil']);

    Livewire::test(Index::class)->set('from', $value)->set('until', $value)->assertOk()->assertSee('Tetap tampil');
})->with(['bukan', '2026-13-45', '2026-02-30', '20260101']);

it('kembali ke halaman 1 saat filter diubah', function () {
    pembaca();
    foreach (range(1, 25) as $ke) {
        entri(['description' => "Baris $ke"]);
    }

    Livewire::test(Index::class)->call('setPage', 2)->set('module', 'roles')->assertSet('paginators.page', 1);
});

it('tetap menampilkan dan menyaring entri user yang sudah dihapus', function () {
    pembaca();
    $mantan = User::factory()->create(['name' => 'Mantan Pegawai']);
    entri(['user_id' => $mantan->id, 'user_name' => $mantan->name, 'description' => 'Jejak lama']);
    $mantan->delete();

    Livewire::test(Index::class)->set('user', 'Mantan')->assertSee('Jejak lama')->assertSee('Mantan Pegawai');
});

it('menampilkan perbandingan dan konteks, dengan HTML sebagai teks', function () {
    pembaca();
    $log = entri([
        'before' => ['name' => 'Lama', 'is_active' => true, 'permissions' => ['users' => ['view']]],
        'after' => ['name' => '<script>alert(1)</script>', 'is_active' => false],
        'user_agent' => 'Peramban Uji/2.0',
    ]);

    Livewire::test(Index::class)->call('show', $log->id)
        ->assertDispatched('open-modal', name: 'log-detail')
        ->assertSeeInOrder(['Sebelum', 'Sesudah'])
        ->assertSee('Lama')
        ->assertSee('<script>alert(1)</script>')
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSeeInOrder(['is_active', 'ya', 'tidak'])
        ->assertSee('permissions')->assertSee('Peramban Uji/2.0')->assertSee('http://localhost/uji')->assertSee('POST');
});

it('menolak id entri yang tidak ada', function () {
    pembaca();

    Livewire::test(Index::class)->call('show', 999999)->assertStatus(404);
});

it('tidak menyediakan cara mengubah atau menghapus log', function () {
    $this->actingAs(superAdmin());
    $log = entri();

    expect(array_intersect(get_class_methods(Index::class), ['save', 'delete', 'destroy', 'edit', 'update']))->toBe([]);
    Livewire::test(Index::class)->call('show', $log->id)->assertDontSee('Hapus')->assertDontSee('wire:click="delete', false);
});

it('menambah menu log pada instalasi lama saat seeder dijalankan lagi', function () {
    // Instalasi lama: sudah di-seed, tetapi belum punya menu log. Lewat query karena menu sistem dijaga model.
    Menu::query()->delete();
    $this->seed();
    Menu::where('key', 'logs')->delete();

    $this->seed();
    $this->seed();

    expect(Menu::where('key', 'logs')->count())->toBe(1);
});
