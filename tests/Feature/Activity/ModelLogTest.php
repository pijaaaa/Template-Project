<?php

use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->withoutVite());

function logTerakhir(?string $action = null): ActivityLog
{
    return ActivityLog::when($action, fn ($query) => $query->where('action', $action))->latest('id')->firstOrFail();
}

function isiTabelLog(): string
{
    return DB::table('activity_logs')->get()->toJson();
}

it('mencatat tambah, ubah, dan hapus tepat sekali dengan nilai sebelum dan sesudah', function () {
    $role = Role::create(['name' => 'Auditor']);
    expect(ActivityLog::count())->toBe(1)
        ->and(logTerakhir()->only('action', 'module', 'subject_label', 'description', 'before'))->toBe([
            'action' => 'created', 'module' => 'roles', 'subject_label' => 'Auditor', 'description' => 'Role Auditor ditambahkan', 'before' => null,
        ])
        ->and(logTerakhir()->after)->toMatchArray(['name' => 'Auditor', 'require_2fa' => false]);

    $role->update(['name' => 'Pemeriksa']);
    expect(ActivityLog::count())->toBe(2)
        ->and(logTerakhir()->before)->toBe(['name' => 'Auditor'])
        ->and(logTerakhir()->after)->toBe(['name' => 'Pemeriksa']);

    $role->update(['name' => 'Pemeriksa']);
    expect(ActivityLog::count())->toBe(2);

    $role->delete();
    expect(ActivityLog::count())->toBe(3)
        ->and(logTerakhir()->action)->toBe('deleted')
        ->and(logTerakhir()->before)->toMatchArray(['name' => 'Pemeriksa'])
        ->and(logTerakhir()->after)->toBeNull();
});

it('tidak mencatat remember_token dan updated_at', function () {
    $user = User::factory()->create();
    $jumlah = ActivityLog::count();

    $user->forceFill(['remember_token' => 'token-rahasia'])->save();
    expect(ActivityLog::count())->toBe($jumlah);

    $user->update(['name' => 'Baru']);
    expect(array_keys(logTerakhir()->after))->toBe(['name'])
        ->and(isiTabelLog())->not->toContain('token-rahasia', 'remember_token', 'updated_at');
});

it('menyamarkan password', function () {
    $user = User::factory()->create(['password' => 'rahasia-awal-123']);
    $user->update(['password' => 'rahasia-baru-456']);

    expect(logTerakhir()->before)->toBe(['password' => Activity::MASK])
        ->and(logTerakhir()->after)->toBe(['password' => Activity::MASK])
        ->and(isiTabelLog())->not->toContain('rahasia-awal-123', 'rahasia-baru-456', '$2y$');

    $user->delete();
    expect(logTerakhir()->before['password'])->toBe(Activity::MASK)->and(isiTabelLog())->not->toContain('$2y$');
});

it('menyamarkan setting rahasia, juga di dalam array', function () {
    Setting::put('smtp_password', 'kunci-smtp-1');
    Setting::put('smtp_password', 'kunci-smtp-2');
    Setting::put('layanan', ['url' => 'https://contoh.test', 'akun' => ['api_token' => 'kunci-api-3']]);

    expect(isiTabelLog())->not->toContain('kunci-smtp-1', 'kunci-smtp-2', 'kunci-api-3')
        ->and(logTerakhir()->module)->toBe('settings')
        ->and(logTerakhir()->after['value'])->toBe(['url' => 'https://contoh.test', 'akun' => ['api_token' => Activity::MASK]]);

    Setting::put('nama_sistem', 'Arsip');
    expect(logTerakhir()->after['value'])->toBe('Arsip')->and(logTerakhir()->subject_label)->toBe('nama_sistem');
});

it('mencatat perubahan hak dengan nama role atau user dan menunya', function () {
    $role = Role::create(['name' => 'Gudang']);
    $role->permissions()->create(['menu_id' => menu('laporan')->id]);
    expect(ActivityLog::where('description', 'like', 'Hak role%')->count())->toBe(0);

    $role->permissions()->sole()->update(['can_view' => true]);
    expect(logTerakhir()->only('module', 'description'))->toBe(['module' => 'roles', 'description' => 'Hak role Gudang pada menu Laporan diubah']);

    $user = User::factory()->create(['name' => 'Sari', 'role_id' => $role->id]);
    $user->permissionOverrides()->create(['menu_id' => menu('laporan')->id, 'can_delete' => false]);
    expect(logTerakhir()->only('module', 'description'))->toBe(['module' => 'users', 'description' => 'Hak khusus Sari pada menu Laporan ditambahkan']);
});

it('menyimpan hak yang ikut terhapus pada entri induknya', function () {
    $role = roleDengan(['laporan' => ['view', 'update']]);
    $role->delete();

    expect(logTerakhir()->before['permissions'])->toBe(['laporan' => ['view', 'update']]);
});

it('tidak meninggalkan log jika perubahan dibatalkan', function () {
    rescue(fn () => DB::transaction(function () {
        Role::create(['name' => 'Batal']);
        throw new RuntimeException('batal');
    }), report: false);

    expect(ActivityLog::count())->toBe(0);
});

it('mencatat pelaku dan konteks request', function () {
    $admin = superAdmin();

    $this->actingAs($admin)
        ->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])
        ->withHeaders(['User-Agent' => 'Peramban Uji/1.0'])
        ->putJson('/tema?token=jangan-disimpan&q=1', ['theme' => 'dark'])->assertNoContent();

    expect(logTerakhir('updated')->only('user_id', 'user_name', 'user_email', 'ip', 'user_agent', 'method', 'route'))->toBe([
        'user_id' => $admin->id, 'user_name' => $admin->name, 'user_email' => $admin->email,
        'ip' => '10.1.2.3', 'user_agent' => 'Peramban Uji/1.0', 'method' => 'PUT', 'route' => 'theme',
    ])->and(logTerakhir()->url)->toContain('/tema?', 'q=1')->not->toContain('jangan-disimpan');
});

it('mencatat URL halaman asal untuk aksi Livewire', function () {
    $this->actingAs($user = userDengan());
    $snapshot = snapshotLivewire('/profil');

    kirimLivewire($snapshot, [['saveName', []]], ['name' => 'Lewat Livewire'])->assertOk();

    $log = logTerakhir('updated');
    expect($log->url)->toEndWith('/profil')->and($log->method)->toBe('POST')->and($log->user_id)->toBe($user->id);
});

it('mencatat perubahan dari luar web sebagai CLI tanpa pelaku', function () {
    Role::create(['name' => 'Konsol']);

    expect(logTerakhir()->only('method', 'url', 'user_id', 'ip', 'user_agent'))
        ->toBe(['method' => 'CLI', 'url' => '', 'user_id' => null, 'ip' => null, 'user_agent' => null]);
});

it('tidak error oleh teks panjang atau byte rusak', function () {
    $this->actingAs($user = userDengan())
        ->withHeaders(['User-Agent' => str_repeat('A', 5000)."\xff"])
        ->putJson('/tema?q='.str_repeat('b', 5000), ['theme' => 'dark'])->assertNoContent();

    $user->update(['name' => str_repeat('n', 255)]);

    expect(strlen(logTerakhir()->subject_label))->toBe(255)
        ->and(ActivityLog::whereNotNull('user_agent')->first()->user_agent)->toStartWith('AAAA');
});

it('tidak bisa diubah atau dihapus, dan bertahan setelah user dihapus', function () {
    $this->actingAs($user = userDengan());
    Activity::record('download', 'Mengunduh berkas', module: 'files');
    $log = logTerakhir('download');

    expect(fn () => $log->update(['description' => 'lain']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);

    auth()->logout();
    $user->delete();

    expect($log->fresh()->only('user_id', 'user_name'))->toBe(['user_id' => $user->id, 'user_name' => $user->name]);
});

it('mengenali kunci rahasia yang umum', function (string $key) {
    expect(Activity::isSecret($key))->toBeTrue();
})->with([
    'password', 'DB_PASSWORD', 'db_pass', 'mail_api_key', 'OPENAI_API_KEY', 'APP_KEY', 'AWS_SECRET_ACCESS_KEY', 'aws_access_key_id',
    'private_key', 'DATABASE_URL', 'REDIS_URL', 'MAIL_URL', 'sentry_dsn', 'smtp_credentials', 'api_token', 'two_factor_recovery_codes', 'mail.password', 'signature',
]);

it('tidak menyamarkan kunci biasa', function (string $key) {
    expect(Activity::isSecret($key))->toBeFalse();
})->with(['key', 'name', 'email', 'APP_URL', 'avatar_url', 'passenger_count', 'require_2fa', 'monkey', 'sort_order']);

it('menyamarkan atribut tersembunyi dan terenkripsi pada model apa pun', function () {
    $model = new class extends Setting
    {
        protected $table = 'settings';

        protected $hidden = ['kode_pin'];

        protected function casts(): array
        {
            return ['nomor_rahasia' => 'encrypted', 'catatan' => 'encrypted:array'];
        }
    };
    $model->forceFill(['key' => 'x', 'kode_pin' => '4321', 'nomor_rahasia' => '3210', 'catatan' => ['isi' => 'sensitif'], 'judul' => 'Boleh']);

    expect($model->activityValues(['kode_pin', 'nomor_rahasia', 'catatan', 'judul']))->toBe([
        'kode_pin' => Activity::MASK, 'nomor_rahasia' => Activity::MASK, 'catatan' => Activity::MASK, 'judul' => 'Boleh',
    ]);
});

it('tidak bisa dipalsukan URL-nya dengan berpura-pura sebagai Livewire', function () {
    $this->actingAs(userDengan());
    $palsu = ['components' => [['snapshot' => json_encode(['memo' => ['path' => 'palsu/halaman']])]]];

    $this->withHeaders(['X-Livewire' => '1'])->putJson('/tema', ['theme' => 'dark', ...$palsu])->assertNoContent();

    expect(logTerakhir('updated')->only('route'))->toBe(['route' => 'theme'])
        ->and(logTerakhir('updated')->url)->toEndWith('/tema');
});

it('mencatat hak khusus yang ikut terhapus bersama menu', function () {
    $menu = menu('laporan');
    $user = userDengan();
    $user->permissionOverrides()->create(['menu_id' => $menu->id, 'can_view' => true, 'can_delete' => false]);

    $menu->delete();

    // toEqual: kolom JSON MySQL mengubah urutan kunci.
    expect(logTerakhir('deleted')->before['overrides'])->toEqual([
        $user->email => ['can_view' => true, 'can_create' => null, 'can_update' => null, 'can_delete' => false],
    ]);
});
