<?php

use App\Livewire\Profile;
use App\Livewire\Users\Index;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    menu('users'); // tanpa baris menu, halaman user 403 juga untuk Super Admin
});

dataset('password lemah', [
    'terlalu pendek' => ['Ab1!xyz', 'Kolom :a harus berisi minimal 8 karakter.'],
    'tanpa huruf besar' => ['kuda-laut-71', 'Kolom :a harus berisi minimal satu huruf besar dan satu huruf kecil.'],
    'tanpa huruf kecil' => ['KUDA-LAUT-71', 'Kolom :a harus berisi minimal satu huruf besar dan satu huruf kecil.'],
    'tanpa angka' => ['Kuda-Laut-biru', 'Kolom :a harus berisi minimal satu angka.'],
    'tanpa simbol' => ['KudaLaut71', 'Kolom :a harus berisi minimal satu simbol.'],
    'umum' => ['Password1!', 'Kolom :a terlalu umum dan mudah ditebak.'],
    'umum berhias' => ['!!Bismillah-2026', 'Kolom :a terlalu umum dan mudah ditebak.'],
    'umum ejaan angka' => ['P@ssw0rd', 'Kolom :a terlalu umum dan mudah ditebak.'],
    'umum abc' => ['Abc12345!', 'Kolom :a terlalu umum dan mudah ditebak.'],
    'umum superadmin' => ['Superadmin1!', 'Kolom :a terlalu umum dan mudah ditebak.'],
    'umum admn' => ['Admn1234!', 'Kolom :a terlalu umum dan mudah ditebak.'],
]);

it('menolak password lemah di profil', function (string $lemah, string $pesan) {
    $this->actingAs($user = userDengan());

    Livewire::test(Profile::class)
        ->set('current_password', 'password')->set('password', $lemah)->set('password_confirmation', $lemah)
        ->call('savePassword')->assertHasErrors('password')->assertSee(str_replace(':a', 'password baru', $pesan));

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
})->with('password lemah');

it('menolak password lemah di form user, saat menambah dan mengubah', function (string $lemah, string $pesan) {
    $this->actingAs(superAdmin());
    $target = userDengan();
    $pesan = str_replace(':a', 'password', $pesan);

    Livewire::test(Index::class)->call('create')
        ->set('form.name', 'Budi')->set('form.email', 'budi@contoh.test')->set('form.role_id', $target->role_id)
        ->set('form.password', $lemah)->call('save')->assertHasErrors('form.password')->assertSee($pesan);

    Livewire::test(Index::class)->call('edit', $target->id)
        ->set('form.password', $lemah)->call('save')->assertHasErrors('form.password')->assertSee($pesan);

    expect(User::where('email', 'budi@contoh.test')->exists())->toBeFalse()
        ->and(Hash::check('password', $target->fresh()->password))->toBeTrue();
})->with('password lemah');

it('menolak password lemah saat reset', function (string $lemah, string $pesan) {
    $user = userDengan();

    $this->post('/reset-password', [
        'token' => Password::createToken($user), 'email' => $user->email, 'password' => $lemah, 'password_confirmation' => $lemah,
    ])->assertSessionHasErrors(['password' => str_replace(':a', 'password', $pesan)]);

    expect(Hash::check('password', $user->fresh()->password))->toBeTrue();
})->with('password lemah');

it('menerima password kuat di tiga jalur', function () {
    $user = userDengan();
    $this->post('/reset-password', [
        'token' => Password::createToken($user), 'email' => $user->email, 'password' => 'Kuda-Laut-71', 'password_confirmation' => 'Kuda-Laut-71',
    ])->assertSessionHasNoErrors();
    expect(Hash::check('Kuda-Laut-71', $user->fresh()->password))->toBeTrue();

    $this->actingAs($admin = superAdmin());
    Livewire::test(Profile::class)
        ->set('current_password', 'password')->set('password', 'Kuda-Laut-72')->set('password_confirmation', 'Kuda-Laut-72')
        ->call('savePassword')->assertHasNoErrors();
    expect(Hash::check('Kuda-Laut-72', $admin->fresh()->password))->toBeTrue();

    Livewire::test(Index::class)->call('edit', $user->id)->set('form.password', 'Kuda-Laut-73')->call('save')->assertHasNoErrors();
    expect(Hash::check('Kuda-Laut-73', $user->fresh()->password))->toBeTrue();
});

it('menampilkan indikator kekuatan hanya pada isian password baru', function () {
    $reset = $this->get('/reset-password/abc')->assertOk()->getContent();
    expect(substr_count($reset, 'data-password-meter'))->toBe(1)->and($reset)->toContain('bismillah');
    $this->get('/login')->assertDontSee('data-password-meter', false);

    $this->actingAs(superAdmin());
    foreach (['/profil' => 'password', '/users' => 'form.password'] as $url => $model) {
        $isi = $this->get($url)->assertOk()->getContent();
        expect(substr_count($isi, 'data-password-meter'))->toBe(1)
            ->and($isi)->toContain('$wire.'.$model);
    }
});
