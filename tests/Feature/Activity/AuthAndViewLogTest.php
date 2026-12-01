<?php

use App\Models\ActivityLog;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutVite();
    keamanan();
});

function aksi(string ...$actions): array
{
    return ActivityLog::whereIn('action', $actions)->orderBy('id')->pluck('action')->all();
}

it('mencatat login berhasil dan logout', function () {
    $user = userDengan(['dashboard' => ['view']]);

    $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/logout');

    expect(aksi('login', 'logout', 'login_failed'))->toBe(['login', 'logout']);

    $login = ActivityLog::firstWhere('action', 'login');
    expect($login->only('module', 'user_id', 'ip', 'description'))->toBe([
        'module' => 'auth', 'user_id' => $user->id, 'ip' => '10.9.9.9', 'description' => "$user->name login",
    ])->and(ActivityLog::firstWhere('action', 'logout')->user_id)->toBe($user->id);
});

it('mencatat login gagal dengan email yang dicoba, tanpa password', function () {
    $user = userDengan();

    $this->post('/login', ['email' => $user->email, 'password' => 'tebakan-rahasia-1']);
    $this->post('/login', ['email' => 'asing@contoh.test', 'password' => 'tebakan-rahasia-2']);

    expect(aksi('login', 'login_failed'))->toBe(['login_failed', 'login_failed'])
        ->and(ActivityLog::where('action', 'login_failed')->orderBy('id')->pluck('description')->all())
        ->toBe(["Login gagal untuk $user->email", 'Login gagal untuk asing@contoh.test'])
        ->and(ActivityLog::where('action', 'login_failed')->orderBy('id')->pluck('user_id')->all())->toBe([$user->id, null])
        ->and(DB::table('activity_logs')->get()->toJson())->not->toContain('tebakan-rahasia');
});

it('tidak error oleh email berbentuk array atau sangat panjang', function () {
    $this->post('/login', ['email' => ['x'], 'password' => 'a'])->assertSessionHasErrors('email');
    $this->post('/login', ['email' => str_repeat('a', 3000).'@contoh.test', 'password' => 'a'])->assertRedirect();

    expect(strlen(ActivityLog::where('action', 'login_failed')->sole()->description))->toBeLessThanOrEqual(1000);
});

it('mencatat user nonaktif yang mencoba login sebagai gagal', function () {
    $user = userDengan(attributes: ['is_active' => false]);

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $log = ActivityLog::where('action', 'login_failed')->sole();
    expect($log->user_id)->toBe($user->id)->and($log->description)->toBe("Login ditolak, akun nonaktif: $user->email");
});

it('mencatat sesi yang diakhiri paksa', function (array $perubahan) {
    $this->actingAs($user = userDengan(['dashboard' => ['view']]))->get('/')->assertOk();

    $user->update($perubahan);
    $this->get('/')->assertRedirect();

    expect(ActivityLog::where('action', 'logout')->sole()->user_id)->toBe($user->id);
})->with([
    'dinonaktifkan' => [['is_active' => false]],
    'password diganti' => [['password' => 'password-baru-123']],
]);

it('mencatat halaman yang dibuka', function () {
    $this->actingAs($user = userDengan(['users' => ['view']]));

    $this->get('/users?q=budi')->assertOk();

    $log = ActivityLog::where('action', 'viewed')->sole();
    expect($log->only('user_id', 'module', 'route', 'method', 'description'))->toBe([
        'user_id' => $user->id, 'module' => 'users', 'route' => 'users.index', 'method' => 'GET', 'description' => 'Membuka halaman /users',
    ])->and($log->url)->toEndWith('/users?q=budi');
});

it('tidak mencatat yang bukan halaman terbuka', function () {
    $this->get('/login');
    $this->get('/users');
    $this->actingAs(userDengan())->get('/users')->assertForbidden();
    $this->putJson('/tema', ['theme' => 'dark'])->assertNoContent();

    expect(aksi('viewed'))->toBe([]);

    $snapshot = snapshotLivewire('/profil');
    expect(aksi('viewed'))->toBe(['viewed']);
    kirimLivewire($snapshot, [['saveName', []]], ['name' => 'X'])->assertOk();

    expect(aksi('viewed'))->toBe(['viewed']);
});
