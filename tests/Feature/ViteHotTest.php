<?php

use App\Support\ViteHot;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->hot = storage_path('framework/testing/hot-'.bin2hex(random_bytes(4)));
    File::ensureDirectoryExists(dirname($this->hot));
});

afterEach(fn () => File::delete($this->hot));

it('menghapus file hot yang servernya sudah mati', function (string $alamat) {
    File::put($this->hot, $alamat);

    ViteHot::clearStale($this->hot);

    expect(file_exists($this->hot))->toBeFalse();
})->with(['IPv4' => 'http://127.0.0.1:1', 'IPv6' => 'http://[::1]:1', 'rusak' => 'bukan alamat']);

it('membiarkan file hot yang servernya hidup', function () {
    $server = stream_socket_server('tcp://127.0.0.1:0');
    File::put($this->hot, 'http://'.stream_socket_get_name($server, false));

    ViteHot::clearStale($this->hot);

    expect(file_exists($this->hot))->toBeTrue();
    fclose($server);
});

it('tidak error bila file hot tidak ada', function () {
    ViteHot::clearStale($this->hot);

    expect(file_exists($this->hot))->toBeFalse();
});
