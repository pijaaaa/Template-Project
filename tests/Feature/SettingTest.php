<?php

use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;

it('mengembalikan default jika kunci belum ada', function () {
    expect(Setting::get('x', 'bawaan'))->toBe('bawaan');
});

it('menyimpan nilai apa adanya', function (mixed $value) {
    Setting::put('x', $value);

    expect(Setting::get('x', 'bawaan'))->toBe($value);
})->with([false, true, 0, '', null, 'teks', [['a' => 1, 'b' => [2, 3]]]]);

it('memperbarui cache saat nilai diubah atau dihapus', function () {
    Setting::put('x', 'lama');
    expect(Setting::get('x'))->toBe('lama');

    Setting::put('x', 'baru');
    expect(Setting::get('x'))->toBe('baru');

    Setting::findOrFail('x')->delete();
    expect(Setting::get('x', 'bawaan'))->toBe('bawaan');
});

it('memperbarui cache saat event model dimatikan', function () {
    Setting::put('x', 'lama');
    expect(Setting::get('x'))->toBe('lama');

    Model::withoutEvents(fn () => Setting::put('x', 'baru'));

    expect(Setting::get('x'))->toBe('baru');
});

it('tidak query ulang setelah ter-cache', function () {
    Setting::put('x', 1);
    Setting::get('x');
    DB::enableQueryLog();

    Setting::get('x');

    expect(DB::getQueryLog())->toBe([]);
});
