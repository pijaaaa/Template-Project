<?php

use App\Livewire\Profile;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(fn () => $this->withoutVite());

it('bisa dibuka setiap user yang login, tanpa hak menu apa pun', function () {
    $this->get('/profil')->assertRedirect(route('login'));

    $this->actingAs(userDengan())->get('/profil')->assertOk()
        ->assertSee('<title>Profil - ', false)
        ->assertSee('aria-label="Profil"', false);
});

it('mengubah nama sendiri', function () {
    $this->actingAs($user = userDengan());

    Livewire::test(Profile::class)->assertSet('name', $user->name)
        ->set('name', '')->call('saveName')->assertHasErrors(['name' => 'required'])
        ->set('name', 'Nama Saya')->call('saveName')->assertHasNoErrors()->assertRedirect(route('profile'));

    expect($user->fresh()->name)->toBe('Nama Saya');
});

it('menolak ganti password yang tidak sah', function (string $current, string $new, string $confirmation, string $field) {
    $this->actingAs($user = userDengan());

    Livewire::test(Profile::class)
        ->set('current_password', $current)->set('password', $new)->set('password_confirmation', $confirmation)
        ->call('savePassword')->assertHasErrors($field);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
})->with([
    'password lama salah' => ['salah', 'password-baru-123', 'password-baru-123', 'current_password'],
    'terlalu pendek' => ['password', 'pendek', 'pendek', 'password'],
    'konfirmasi beda' => ['password', 'password-baru-123', 'password-lain-123', 'password'],
]);

it('mengganti password, mengosongkan field, dan sesi tetap login', function () {
    $this->actingAs($user = userDengan());
    $snapshot = snapshotLivewire('/profil');

    $balasan = kirimLivewire($snapshot, [['savePassword', []]], [
        'current_password' => 'password', 'password' => 'password-baru-123', 'password_confirmation' => 'password-baru-123',
    ])->assertOk();

    expect(Hash::check('password-baru-123', $user->fresh()->password))->toBeTrue()
        ->and($balasan->json('components.0.snapshot'))->not->toContain('password-baru-123');
    $this->get('/profil')->assertOk();
});

it('menyimpan tema untuk user yang login', function (string $theme) {
    $this->actingAs($user = userDengan());

    $this->putJson('/tema', ['theme' => $theme])->assertNoContent();

    expect($user->fresh()->theme)->toBe($theme);
})->with(['light', 'dark', 'system']);

it('menolak tema tidak dikenal dan tamu', function () {
    $this->putJson('/tema', ['theme' => 'dark'])->assertUnauthorized();

    $this->actingAs($user = userDengan());
    $this->putJson('/tema', ['theme' => 'ungu'])->assertUnprocessable();
    $this->putJson('/tema', [])->assertUnprocessable();

    expect($user->fresh()->theme)->toBe('system');
});

it('menyertakan pilihan tema dari server hanya untuk user login', function () {
    $this->get('/login')->assertDontSee('<meta name="theme-preference"', false);

    $this->actingAs(userDengan(attributes: ['theme' => 'dark']))->get('/profil')
        ->assertSeeInOrder(['<meta name="theme-preference" content="dark"', '<meta name="csrf-token"', 'window.theme ='], false);
});
