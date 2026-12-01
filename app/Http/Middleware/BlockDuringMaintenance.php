<?php

namespace App\Http\Middleware;

use App\Support\Maintenance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pada seluruh grup web, jadi juga menutup update Livewire. Berjalan sebelum `auth` agar tamu pun melihat halamannya. */
class BlockDuringMaintenance
{
    /** Alur login: satu-satunya jalan Super Admin masuk. Login user lain ditolak sesudah passwordnya diperiksa. */
    private const OPEN = [
        'login', 'login.store', 'logout', 'captcha',
        'two-factor.login', 'two-factor.login.store',
        'password.request', 'password.email', 'password.reset', 'password.update',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs(...self::OPEN) && Maintenance::blocks($request->user())) {
            return response()->view('maintenance', [], 503);
        }

        return $next($request);
    }
}
