<?php

use App\Http\Middleware\BlockDuringMaintenance;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequireAccess;
use App\Http\Middleware\RequireTwoFactor;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['access' => RequireAccess::class, 'active' => EnsureUserIsActive::class, '2fa' => RequireTwoFactor::class]);
        $middleware->web(append: [BlockDuringMaintenance::class]);
        // Sebelum `auth`: tamu harus melihat halaman pemeliharaan, bukan dialihkan ke login.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: BlockDuringMaintenance::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Token reset password tidak boleh tersimpan di sesi saat isian ditolak.
        $exceptions->dontFlash(['token']);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
