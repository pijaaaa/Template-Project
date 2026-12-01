<?php

use App\Livewire\Settings\Security;
use App\Models\ActivityLog;
use App\Models\Menu;
use App\Models\RoleMenuPermission;
use App\Models\Setting;
use App\Models\User;
use App\Support\Navigation;
use App\Support\SecuritySettings;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    $this->seed();
    $this->actingAs(User::sole());
});

it('memakai bawaan yang aman tanpa pengaturan', function () {
    expect([SecuritySettings::captcha(), SecuritySettings::maxAttempts(), SecuritySettings::lockMinutes()])->toBe([true, 5, 15]);
});

it('memakai bawaan untuk nilai rusak di database', function (mixed $nilai) {
    Setting::put('security', $nilai);

    expect([SecuritySettings::captcha(), SecuritySettings::maxAttempts(), SecuritySettings::lockMinutes()])->toBe([true, 5, 15]);
})->with([
    'bukan array' => ['x'],
    'di luar batas' => [['captcha' => 'tidak', 'max_attempts' => 0, 'lock_minutes' => 99999]],
    'tipe salah' => [['max_attempts' => '4', 'lock_minutes' => -1]],
]);

it('melindungi halaman dan penyimpanan', function () {
    $this->get('/pengaturan/keamanan')->assertOk();

    $this->actingAs(userDengan(['security' => ['view']]));
    Livewire::test(Security::class)->call('save')->assertForbidden();

    $this->actingAs(userDengan());
    Livewire::test(Security::class)->assertForbidden();
});

it('hanya menyorot menu halaman yang sedang dibuka', function () {
    $this->get('/pengaturan/keamanan')->assertOk();
    $aktif = collect(Navigation::for(User::sole()))->pluck('children')->flatten(1)->where('active', true)->pluck('label')->all();

    expect($aktif)->toBe(['Keamanan']);
});

it('menyimpan pengaturan dan mencatatnya', function () {
    Livewire::test(Security::class)
        ->assertSet('captcha', true)->assertSet('max_attempts', 5)->assertSet('lock_minutes', 15)
        ->set('captcha', false)->set('max_attempts', 3)->set('lock_minutes', 30)
        ->call('save')->assertHasNoErrors()->assertDispatched('toast');

    expect([SecuritySettings::captcha(), SecuritySettings::maxAttempts(), SecuritySettings::lockMinutes()])->toBe([false, 3, 30])
        ->and(ActivityLog::where('module', 'settings')->latest('id')->first()->subject_label)->toBe('security');
});

it('menolak nilai di luar batas', function (string $field, mixed $value) {
    Livewire::test(Security::class)->set($field, $value)->call('save')->assertHasErrors($field);

    expect(Setting::get('security'))->toBeNull();
})->with([
    ['max_attempts', 2], ['max_attempts', 21], ['max_attempts', ''], ['max_attempts', 'lima'],
    ['lock_minutes', 0], ['lock_minutes', 1441], ['lock_minutes', 1.5],
]);

it('menambah menu keamanan tanpa hak bawaan untuk Admin', function () {
    expect(Menu::firstWhere('key', 'security')->parent->key)->toBe('settings')
        ->and(RoleMenuPermission::whereRelation('menu', 'key', 'security')->count())->toBe(0);
});
