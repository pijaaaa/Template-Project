<?php

use App\Http\Middleware\LogPageView;
use App\Livewire\Logs;
use App\Livewire\Menus;
use App\Livewire\Profile;
use App\Livewire\Roles;
use App\Livewire\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Halaman contoh komponen, hanya untuk pengembangan. Diperiksa per request agar tetap berlaku dengan route cache.
$contoh = fn (string $view) => function () use ($view) {
    abort_unless(app()->environment('local', 'testing'), 404);

    return view($view);
};

// Semua halaman aplikasi masuk grup ini. Tambahkan middleware access:{menu},{aksi} per route.
Route::middleware(['auth', 'auth.session', 'active', LogPageView::class])->group(function () use ($contoh) {
    Route::view('/', 'pages.dashboard')->name('dashboard');
    Route::get('/komponen', $contoh('pages.komponen'))->name('komponen');

    Route::livewire('/profil', Profile::class)->name('profile');
    Route::put('/tema', function (Request $request) {
        $request->user()->update($request->validate(['theme' => ['required', 'in:light,dark,system']]));

        return response()->noContent();
    })->name('theme');

    Route::livewire('/users', Users\Index::class)->middleware('access:users,view')->name('users.index');
    Route::livewire('/roles', Roles\Index::class)->middleware('access:roles,view')->name('roles.index');
    Route::livewire('/roles/{role}/permissions', Roles\Permissions::class)->middleware('access:roles,view')->name('roles.permissions');
    Route::livewire('/menus', Menus\Index::class)->middleware('access:menus,view')->name('menus.index');
    Route::livewire('/logs', Logs\Index::class)->middleware('access:logs,view')->name('logs.index');
});

Route::get('/komponen/tamu', $contoh('pages.komponen-tamu'))->name('komponen.tamu');
