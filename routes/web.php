<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'pages.dashboard')->name('dashboard');

// Halaman contoh komponen, hanya untuk pengembangan. Diperiksa per request agar tetap berlaku dengan route cache.
foreach (['komponen' => '/komponen', 'komponen.tamu' => '/komponen/tamu'] as $name => $uri) {
    Route::get($uri, function () use ($name) {
        abort_unless(app()->environment('local', 'testing'), 404);

        return view('pages.'.str_replace('.', '-', $name));
    })->name($name);
}
