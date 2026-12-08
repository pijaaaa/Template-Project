<?php

use App\Models\Menu;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Fortify;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

function menu(string $key): Menu
{
    return Menu::firstOrCreate(['key' => $key], ['name' => ucfirst($key), 'icon' => 'circle']);
}

/** @param array<string, list<string>> $grants misalnya ['users' => ['view', 'update']] */
function roleDengan(array $grants = []): Role
{
    $role = Role::factory()->create();

    foreach ($grants as $key => $actions) {
        $role->permissions()->create([
            'menu_id' => menu($key)->id,
            ...collect($actions)->mapWithKeys(fn ($action) => ["can_$action" => true])->all(),
        ]);
    }

    return $role;
}

/** @param array<string, list<string>> $grants */
function userDengan(array $grants = [], array $attributes = []): User
{
    return User::factory()->create(['role_id' => roleDengan($grants)->id, ...$attributes]);
}

function superAdmin(): User
{
    return User::factory()->superAdmin()->create();
}

/** Atur pengaturan keamanan; bawaan test lama: tanpa captcha. */
function keamanan(array $nilai = []): void
{
    Setting::put('security', ['captcha' => false, 'max_attempts' => 5, 'lock_minutes' => 15, ...$nilai]);
}

/** Cookie "ingat saya" yang masih sah; login tidak lagi menerbitkannya, jadi dirakit seperti buatan guard. */
function cookieIngatSaya(User $user): array
{
    $guard = auth()->guard('web');

    return [$guard->getRecallerName(), "$user->id|$user->remember_token|".$guard->hashPasswordForCookie($user->password)];
}

/** Pasang captcha yang jawabannya diketahui, seperti yang dibuat route gambar. */
function captchaBerjawaban(string $jawaban = 'abcde'): void
{
    $hash = app('hash')->driver('bcrypt')->make($jawaban);
    Cache::put('captcha_'.md5($hash), true, 60);
    test()->withSession(['captcha' => ['sensitive' => false, 'key' => $hash, 'encrypt' => false]]);
}

/** Pasang 2FA aktif langsung di database; hasilnya secret TOTP. */
function aktifkan2fa(User $user): string
{
    $secret = app(Google2FA::class)->generateSecretKey();
    $user->forceFill([
        'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
        'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt(json_encode(['cadangan-satu', 'cadangan-dua'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $secret;
}

/** Pesan yang benar-benar sampai ke mailer (MAIL_MAILER=array). */
function emailTerkirim(): int
{
    return Mail::mailer('array')->getSymfonyTransport()->messages()->count();
}

function saklarEmail(bool $global, array $modul = []): void
{
    Setting::put('mail', ['enabled' => $global, 'modules' => $modul]);
}

function snapshotLivewire(string $url): string
{
    preg_match('/wire:snapshot="([^"]+)"/', test()->get($url)->assertOk()->getContent(), $cocok);

    return html_entity_decode($cocok[1], ENT_QUOTES);
}

/**
 * Request update Livewire sungguhan (middleware persistent ikut berjalan, beda dari Livewire::test).
 *
 * @param  list<array{0: string, 1: array}>  $calls  [method, parameter]
 */
function kirimLivewire(string $snapshot, array $calls = [], array $updates = []): TestResponse
{
    // Di produksi tiap request adalah proses baru; di test state Livewire harus dibuang manual.
    Livewire::flushState();

    return test()->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), ['components' => [[
        'snapshot' => $snapshot,
        'updates' => (object) $updates,
        'calls' => array_map(fn ($call) => ['method' => $call[0], 'params' => $call[1], 'metadata' => (object) []], $calls),
    ]]]);
}
