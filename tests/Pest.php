<?php

use App\Models\Menu;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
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
