<?php

use App\Http\Controllers\BackupDownloadController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\LogoController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\VerifyEmailController;
use App\Http\Middleware\LogPageView;
use App\Livewire\Logs;
use App\Livewire\Menus;
use App\Livewire\Profile;
use App\Livewire\Roles;
use App\Livewire\Sessions;
use App\Livewire\Settings;
use App\Livewire\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Halaman contoh komponen, hanya untuk pengembangan. Diperiksa per request agar tetap berlaku dengan route cache.
$contoh = fn (string $view) => function () use ($view) {
    abort_unless(app()->environment('local', 'testing'), 404);

    return view($view);
};

require __DIR__.'/auth.php';

// Publik: logo tampil di halaman login.
// Tanpa grup web: balasan yang di-cache publik tidak boleh membawa cookie sesi.
Route::get('/logo', LogoController::class)->withoutMiddleware('web')->name('brand.logo');
Route::get('/favicon', [LogoController::class, 'favicon'])->withoutMiddleware('web')->name('brand.favicon');
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->withoutMiddleware('web')->name('pwa.manifest');
Route::get('/pwa/icon-{size}.png', [PwaController::class, 'icon'])->whereNumber('size')->withoutMiddleware('web')->name('pwa.icon');

// Unduhan dicatat sendiri sebagai "download", jadi di luar pencatat halaman.
Route::middleware(['auth', 'auth.session', 'active', '2fa'])->group(function () {
    Route::get('/files/{file:uuid}', [FileController::class, 'show'])->name('files.show');
    Route::get('/pengaturan/backup/{backup}/unduh', BackupDownloadController::class)
        ->whereNumber('backup')->middleware('access:backups,view')->name('backups.download');
    Route::get('/verifikasi-email/{id}/{hash}', VerifyEmailController::class)
        ->whereNumber('id')->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
});

// Semua halaman aplikasi masuk grup ini. Tambahkan middleware access:{menu},{aksi} per route.
Route::middleware(['auth', 'auth.session', 'active', '2fa', LogPageView::class])->group(function () use ($contoh) {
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
    Route::livewire('/sesi', Sessions\Index::class)->middleware('access:sessions,view')->name('sessions.index');
    Route::livewire('/pengaturan/tampilan', Settings\Appearance::class)->middleware('access:appearance,view')->name('settings.appearance');
    Route::livewire('/pengaturan/keamanan', Settings\Security::class)->middleware('access:security,view')->name('settings.security');
    Route::livewire('/pengaturan/notifikasi', Settings\Notifications::class)->middleware('access:notifications,view')->name('settings.notifications');
    Route::livewire('/pengaturan/maintenance', Settings\Maintenance::class)->middleware('access:maintenance,view')->name('settings.maintenance');
    Route::livewire('/pengaturan/backup', Settings\Backups::class)->middleware('access:backups,view')->name('settings.backups');
    Route::livewire('/pengaturan/env', Settings\Environment::class)->middleware('access:env,view')->name('settings.env');
    Route::livewire('/pengaturan/go-live', Settings\GoLive::class)->middleware('access:golive,view')->name('settings.golive');
});

Route::get('/komponen/tamu', $contoh('pages.komponen-tamu'))->name('komponen.tamu');
