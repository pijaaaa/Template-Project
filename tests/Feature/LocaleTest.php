<?php

use Illuminate\Support\Arr;

it('menerjemahkan semua kunci', function (string $file) {
    $keys = fn (string $locale) => array_keys(Arr::dot(
        Arr::except(require lang_path("$locale/$file.php"), ['custom', 'attributes'])
    ));

    expect(array_values(array_diff($keys('en'), $keys('id'))))->toBe([]);
})->with(['auth', 'pagination', 'passwords', 'validation']);

it('menampilkan pesan validasi berbahasa Indonesia', function () {
    expect(validator([], ['email' => 'required'])->errors()->first('email'))
        ->toBe('Kolom email wajib diisi.');
});
