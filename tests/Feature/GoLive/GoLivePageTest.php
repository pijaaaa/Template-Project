<?php

use App\Jobs\QueueHeartbeat;
use App\Livewire\Settings\GoLive;
use App\Models\ActivityLog;
use App\Models\GoLiveCheck;
use App\Models\Menu;
use App\Models\RoleMenuPermission;
use App\Models\User;
use App\Notifications\SmtpTest;
use App\Services\GoLive as GoLiveService;
use App\Support\MailProof;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    config(['app.seed_admin_password' => null]);
    menu('golive');
});

function peluncur(): User
{
    test()->actingAs($admin = superAdmin());

    return $admin;
}

/** @param list<string> $status */
function hasilPalsu(array $status): void
{
    $hasil = array_map(fn (string $satu, int $ke) => [
        'key' => "periksa$ke", 'label' => "Pemeriksaan $ke", 'status' => $satu === 'buta' ? 'warn' : $satu,
        'message' => "Pesan $ke", 'fix' => $satu === 'pass' ? '' : "Perbaikan $ke", 'unchecked' => $satu === 'buta',
    ], $status, array_keys($status));

    test()->mock(GoLiveService::class)->shouldReceive('run')->andReturn($hasil);
}

it('hanya untuk Super Admin, walau hak menunya diberikan', function () {
    $this->actingAs(userDengan(['golive' => ['view', 'create', 'update', 'delete']]));

    $this->get('/pengaturan/go-live')->assertForbidden();
    Livewire::test(GoLive::class)->assertForbidden();
});

it('menolak setiap aksi dari user yang bukan lagi Super Admin', function (string $method, array $parameter) {
    Notification::fake();
    Queue::fake();
    $admin = peluncur();
    superAdmin();
    $snapshot = snapshotLivewire('/pengaturan/go-live');
    $admin->update(['role_id' => roleDengan(['golive' => ['view', 'update']])->id]);
    $this->actingAs($admin->fresh());

    kirimLivewire($snapshot, [[$method, $parameter]])->assertForbidden();

    expect(GoLiveCheck::count())->toBe(0);
    Notification::assertNothingSent();
    Queue::assertNothingPushed();
})->with([
    'choose' => ['choose', ['production']],
    'check' => ['check', ['dns']],
    'uncheck' => ['uncheck', ['dns']],
    'testMail' => ['testMail', []],
    'pingQueue' => ['pingQueue', []],
]);

it('menampilkan halaman dengan semua pemeriksaan dan item manual', function () {
    peluncur();

    $halaman = $this->get('/pengaturan/go-live')->assertOk()->assertSee('Go-live')->assertSee('Kunci enkripsi file');

    foreach (GoLiveCheck::ITEMS as $item) {
        $halaman->assertSee($item['label']);
    }
});

it('memakai target sesuai APP_ENV, selain itu staging', function () {
    peluncur();
    Livewire::test(GoLive::class)->assertSet('target', 'staging');

    config(['app.env' => 'production']);
    Livewire::test(GoLive::class)->assertSet('target', 'production');
});

it('mengganti target dan menolak target palsu', function () {
    peluncur();

    Livewire::test(GoLive::class)->call('choose', 'production')->assertSet('target', 'production')
        ->call('choose', 'lokal')->assertNotFound();
    Livewire::test(GoLive::class)->call('choose', ['production'])->assertNotFound();

    expect(fn () => Livewire::test(GoLive::class)->set('target', 'lokal'))->toThrow(CannotUpdateLockedPropertyException::class);
});

it('menampilkan ringkasan, pesan, dan cara memperbaiki', function () {
    peluncur();
    hasilPalsu(['pass', 'pass', 'warn', 'fail']);

    Livewire::test(GoLive::class)
        ->assertSeeText('2 lolos')->assertSeeText('1 peringatan')->assertSeeText('1 gagal')
        ->assertSee('Pesan 3')->assertSee('Perbaikan 3')->assertSee('Belum siap untuk Staging');
});

it('menyatakan siap hanya bila tanpa gagal dan semua item manual dicentang', function () {
    peluncur();
    hasilPalsu(['pass', 'warn']);
    $halaman = Livewire::test(GoLive::class);
    $item = array_keys(GoLiveCheck::ITEMS);
    $terakhir = array_pop($item);

    foreach ($item as $satu) {
        $halaman->call('check', $satu);
    }

    $halaman->assertSee('Belum siap untuk Staging')->call('check', $terakhir)->assertSee('Siap untuk Staging')->assertDontSee('Belum siap');

    hasilPalsu(['pass', 'fail']);
    Livewire::test(GoLive::class)->assertSee('Belum siap untuk Staging');
});

it('tidak menyatakan siap selagi ada yang tidak bisa diperiksa', function () {
    peluncur();
    hasilPalsu(['pass', 'buta']);
    $halaman = Livewire::test(GoLive::class);

    foreach (array_keys(GoLiveCheck::ITEMS) as $satu) {
        $halaman->call('check', $satu);
    }

    $halaman->assertSee('Belum siap untuk Staging');
});

it('mencatat siapa, kapan, dan catatannya, lalu bisa dibatalkan', function () {
    $admin = peluncur();
    $this->freezeSecond();

    $halaman = Livewire::test(GoLive::class)
        ->set('notes.dns', 'diarahkan ke 10.0.0.5')->call('check', 'dns')
        ->assertSee($admin->name)->assertSee('diarahkan ke 10.0.0.5')->assertSee(now()->format('d-m-Y H:i'));

    expect(GoLiveCheck::sole()->only('target', 'item', 'note', 'user_id', 'user_name'))->toBe([
        'target' => 'staging', 'item' => 'dns', 'note' => 'diarahkan ke 10.0.0.5', 'user_id' => $admin->id, 'user_name' => $admin->name,
    ])->and(ActivityLog::where('module', 'golive')->where('action', 'created')->count())->toBe(1);

    $halaman->call('uncheck', 'dns')->assertDontSee('diarahkan ke 10.0.0.5');
    // Membatalkan yang tidak dicentang tidak error.
    $halaman->call('uncheck', 'dns')->assertOk();

    expect(GoLiveCheck::count())->toBe(0)
        ->and(ActivityLog::where('module', 'golive')->where('action', 'deleted')->count())->toBe(1);
});

it('menyimpan centang terpisah per target dan tidak membawa catatan antar target', function () {
    peluncur();

    Livewire::test(GoLive::class)
        ->call('check', 'dns')
        ->set('notes.restore', 'dicoba di staging')
        ->call('choose', 'production')
        ->assertSet('notes', [])
        ->call('check', 'dns');

    expect(GoLiveCheck::orderBy('id')->pluck('target')->all())->toBe(['staging', 'production'])
        ->and(GoLiveCheck::whereNotNull('note')->count())->toBe(0);
});

it('menolak item palsu', function (mixed $item) {
    peluncur();

    Livewire::test(GoLive::class)->call('check', $item)->assertNotFound();
    Livewire::test(GoLive::class)->call('uncheck', $item)->assertNotFound();

    expect(GoLiveCheck::count())->toBe(0);
})->with(['palsu' => 'palsu', 'array' => [['dns']], 'titik' => 'dns.x']);

it('menolak catatan yang terlalu panjang atau bukan teks', function () {
    peluncur();

    Livewire::test(GoLive::class)->set('notes.dns', str_repeat('a', 501))->call('check', 'dns')->assertHasErrors('notes.dns');
    Livewire::test(GoLive::class)->set('notes.dns', ['a'])->call('check', 'dns')->assertHasErrors('notes.dns');
    Livewire::test(GoLive::class)->set('notes', 'teks')->call('check', 'dns')->assertHasErrors('notes');

    expect(GoLiveCheck::count())->toBe(0);

    Livewire::test(GoLive::class)->set('notes.dns', str_repeat('a', 500))->call('check', 'dns')->assertHasNoErrors();
    expect(GoLiveCheck::count())->toBe(1);
});

it('mengirim email uji, mencatat buktinya, dan membatasinya', function () {
    Notification::fake();
    config(['mail.default' => 'smtp']);
    $admin = peluncur();
    $halaman = Livewire::test(GoLive::class);

    foreach (range(1, 4) as $ke) {
        $halaman->call('testMail')->assertOk();
    }

    Notification::assertSentToTimes($admin, SmtpTest::class, 3);
    expect(MailProof::at())->not->toBeNull();
});

it('mengantrekan pemeriksaan worker', function () {
    Queue::fake();
    peluncur();

    Livewire::test(GoLive::class)->call('pingQueue')->assertDispatched('toast');

    Queue::assertPushed(QueueHeartbeat::class, 1);
});

it('memasang menu Go-live tanpa hak bawaan untuk role lain', function () {
    Menu::query()->delete();
    $this->seed(DatabaseSeeder::class);

    $menu = Menu::where('key', 'golive')->sole();

    expect($menu->only('route', 'is_system'))->toBe(['route' => 'settings.golive', 'is_system' => true])
        ->and($menu->parent_id)->toBe(Menu::where('key', 'settings')->value('id'))
        ->and(RoleMenuPermission::where('menu_id', $menu->id)->count())->toBe(0);
});
