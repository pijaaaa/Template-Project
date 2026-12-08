<?php

use App\Livewire\Sessions\Index;
use App\Models\LoginHistory;
use App\Models\Menu;
use App\Models\RoleMenuPermission;
use App\Models\User;
use App\Support\UserAgent;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

const CHROME_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

beforeEach(fn () => $this->withoutVite());

function sesi(string $id, ?User $user, int $menitLalu = 1, ?string $agent = CHROME_WINDOWS, string $ip = '10.1.1.1'): void
{
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $user?->id, 'ip_address' => $ip, 'user_agent' => $agent,
        'payload' => 'x', 'last_activity' => now()->subMinutes($menitLalu)->timestamp,
    ]);
}

function riwayat(string $event, string $email, ?User $user = null, string $ip = '10.2.2.2'): void
{
    LoginHistory::create(['event' => $event, 'email' => $email, 'user_id' => $user?->id, 'ip' => $ip, 'user_agent' => CHROME_WINDOWS]);
}

it('menolak tanpa hak lihat', function () {
    $this->actingAs(userDengan(['dashboard' => ['view']]));
    $this->get('/sesi')->assertForbidden();
    Livewire::test(Index::class)->assertForbidden();

    $this->actingAs(userDengan(['sessions' => ['view']]));
    $this->get('/sesi')->assertOk()->assertSee('Sesi login');
});

it('meringkas sesi aktif dan gagal login, total dan per user', function () {
    $admin = userDengan(['sessions' => ['view']], ['name' => 'Ani']);
    $budi = userDengan(attributes: ['name' => 'Budi']);
    sesi('sesi-rahasia-1', $budi);
    sesi('sesi-rahasia-2', $budi, 60);
    sesi('sesi-rahasia-3', $budi, 121); // kedaluwarsa (batas 120 menit)
    sesi('sesi-rahasia-4', null);
    $this->travelTo(now()->setDate(2026, 12, 1)->setTime(8, 30), fn () => riwayat('success', $budi->email, $budi));
    riwayat('failed', $budi->email, $budi);
    riwayat('failed', $budi->email, $budi);
    riwayat('failed', 'asing@contoh.test');

    $this->actingAs($admin);
    $halaman = Livewire::test(Index::class)->assertViewHas('activeTotal', 2)->assertViewHas('failedTotal', 3);

    $baris = $halaman->viewData('users')->firstWhere('id', $budi->id);
    expect([(int) $baris->active_sessions, (int) $baris->failed_logins])->toBe([2, 2])
        ->and((string) $baris->last_login)->toContain('2026-12-01 08:30');
    $halaman->assertSee('01-12-2026 08:30');
});

it('menampilkan sesi aktif tanpa pernah menampilkan ID sesi', function () {
    $admin = userDengan(['sessions' => ['view']]);
    $budi = userDengan(attributes: ['name' => 'Budi Santoso']);
    sesi('sesi-rahasia-aktif', $budi, ip: '10.9.8.7');
    sesi('sesi-rahasia-lama', $budi, 500, ip: '10.6.6.6');

    $this->actingAs($admin);
    $this->get('/sesi')->assertOk()
        ->assertSee('Budi Santoso')->assertSee('10.9.8.7')->assertSee('Chrome 120')->assertSee('Windows 10')
        ->assertDontSee('10.6.6.6')->assertDontSee('sesi-rahasia')->assertDontSee('Putuskan');
});

it('menampilkan detail user tanpa ID sesi atau rahasia', function () {
    $admin = userDengan(['sessions' => ['view']]);
    $budi = userDengan(attributes: ['name' => 'Budi Santoso', 'email' => 'budi@contoh.test', 'is_active' => false, 'email_verified_at' => null]);
    $secret = aktifkan2fa($budi);
    sesi('sesi-rahasia-budi', $budi, ip: '10.9.8.7');
    sesi('sesi-rahasia-lama', $budi, 500, ip: '10.6.6.6');
    sesi('sesi-rahasia-lain', $admin, ip: '10.5.5.5');
    foreach (range(1, 6) as $ke) {
        $this->travelTo(now()->setDate(2026, 11, $ke)->setTime(8, 0), fn () => riwayat($ke === 6 ? 'success' : 'failed', $budi->email, $budi, "10.4.0.$ke"));
    }

    $this->actingAs($admin);
    $halaman = Livewire::test(Index::class)
        ->assertViewHas('detail', null)
        ->call('detail', $budi->id)
        ->assertDispatched('open-modal', name: 'user-detail')
        ->assertSeeInOrder(['Budi Santoso', 'budi@contoh.test', 'Belum terverifikasi', $budi->role->name, 'Nonaktif', '2FA', 'Aktif', 'Terakhir login', '06-11-2026 08:00', 'Gagal login', '5']);

    $detail = $halaman->viewData('detail');
    expect($detail['sessions']->pluck('ip_address')->all())->toBe(['10.9.8.7'])
        ->and($detail['history']->pluck('ip')->all())->toBe(['10.4.0.6', '10.4.0.5', '10.4.0.4', '10.4.0.3', '10.4.0.2']);

    $halaman->assertDontSee('sesi-rahasia')->assertDontSee($secret)->assertDontSee($budi->password);
    expect(json_encode($halaman->snapshot))->not->toContain('budi@contoh.test');
});

it('menolak detail untuk id tidak ada, tanpa hak lihat, dan id yang diubah klien', function () {
    $admin = userDengan(['sessions' => ['view']]);
    $budi = userDengan();
    $this->actingAs($admin);

    Livewire::test(Index::class)->call('detail', 999999)->assertNotFound();
    expect(fn () => Livewire::test(Index::class)->set('detailId', $budi->id))->toThrow(CannotUpdateLockedPropertyException::class);

    $halaman = Livewire::test(Index::class);
    $this->actingAs(userDengan(['dashboard' => ['view']]));
    $halaman->call('detail', $budi->id)->assertForbidden();
});

it('menyaring riwayat menurut user dan jenis, berhalaman', function () {
    $admin = userDengan(['sessions' => ['view']]);
    $budi = userDengan(attributes: ['name' => 'Budi Santoso', 'email' => 'budi@contoh.test']);
    riwayat('success', 'budi@contoh.test', $budi, '10.0.0.11');
    riwayat('failed', 'budi@contoh.test', $budi, '10.0.0.12');
    riwayat('failed', 'asing@contoh.test', null, '10.0.0.13');

    $this->actingAs($admin);
    Livewire::test(Index::class)
        ->set('user', 'Santoso')->assertSee('10.0.0.11')->assertSee('10.0.0.12')->assertDontSee('10.0.0.13')
        ->set('event', 'failed')->assertDontSee('10.0.0.11')->assertSee('10.0.0.12')
        ->set('user', 'asing@')->assertSee('10.0.0.13')->assertDontSee('10.0.0.12')
        ->set('event', ['bukan teks'])->assertOk();

    foreach (range(1, 25) as $ke) {
        riwayat('logout', "orang$ke@contoh.test", null, "10.3.0.$ke");
    }

    $halaman = Livewire::test(Index::class);
    expect($halaman->viewData('history')->count())->toBe(20)->and($halaman->viewData('history')->total())->toBe(28);
    $halaman->call('gotoPage', 2, 'riwayat')->assertSee('10.0.0.11')
        ->set('event', 'logout')->assertSee('10.3.0.25');
});

it('menghitung penolakan saat terkunci pada user yang bersangkutan', function () {
    keamanan(['max_attempts' => 3]);
    $budi = userDengan();

    foreach (range(1, 5) as $ke) {
        $this->post('/login', ['email' => $budi->email, 'password' => 'salah-sekali']);
    }

    expect(LoginHistory::where('event', 'failed')->where('user_id', $budi->id)->count())->toBe(5);
});

it('menjelaskan user agent, juga yang kosong atau aneh', function (?string $agent, string $browser, string $os) {
    expect(UserAgent::describe($agent))->toBe(['browser' => $browser, 'os' => $os]);
})->with([
    'chrome' => [CHROME_WINDOWS, 'Chrome 120.0', 'Windows 10'],
    'kosong' => [null, 'Tidak dikenal', 'Tidak dikenal'],
    'spasi' => ['   ', 'Tidak dikenal', 'Tidak dikenal'],
    'aneh' => [str_repeat('?;(', 2000), 'Tidak dikenal', 'Tidak dikenal'],
    'byte rusak' => ["\xff\xfe", 'Tidak dikenal', 'Tidak dikenal'],
]);

it('menambah menu sesi untuk Admin tetapi tidak untuk User', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Menu::firstWhere('key', 'sessions')->route)->toBe('sessions.index')
        ->and(RoleMenuPermission::whereRelation('menu', 'key', 'sessions')->with('role')->get()->map(fn ($row) => [$row->role->name, $row->can_view, $row->can_delete])->all())
        ->toBe([['Admin', true, false]]);
});
