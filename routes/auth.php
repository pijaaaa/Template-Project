<?php

use App\Http\Middleware\CountTwoFactorAttempt;
use App\Http\Middleware\ValidateLoginCaptcha;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\NewPasswordController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;
use Mews\Captcha\Captcha;

// Hanya route yang dipakai: Fortify::ignoreRoutes() mematikan daftar bawaannya (profil, 2FA, konfirmasi password).
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware(['throttle:login', ValidateLoginCaptcha::class])->name('login.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:5,1,forgot')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:5,1,reset')->name('password.update');

    Route::get('/two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'create'])->name('two-factor.login');
    Route::post('/two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'store'])
        ->middleware(['throttle:two-factor', CountTwoFactorAttempt::class])->name('two-factor.login.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth')->name('logout');

// Menimpa route bawaan mews/captcha: tanpa pembatas, dan nama config bebas bisa memicu error 500.
Route::get('/captcha/{config?}', fn (Captcha $captcha) => $captcha->create('default'))
    ->whereIn('config', ['default'])->middleware('throttle:30,1')->name('captcha');
Route::get('/captcha/api/{config?}', fn () => abort(404));
