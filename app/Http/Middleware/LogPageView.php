<?php

namespace App\Http\Middleware;

use App\Support\Activity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mencatat halaman yang berhasil dibuka user.
 * shortcut: wire:navigate mengambil halaman saat tombol ditekan (tekan tanpa klik ikut tercatat) dan
 * tombol Back memakai cache (tidak tercatat); pakai pencatatan dari browser bila angka harus persis.
 */
class LogPageView
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && $request->user() && $response->getStatusCode() === 200) {
            // Log yang gagal ditulis dilaporkan, tidak membuat halaman error.
            rescue(fn () => Activity::record(
                'viewed',
                'Membuka halaman /'.ltrim($request->path(), '/'),
                module: Str::before((string) $request->route()?->getName(), '.') ?: null,
            ));
        }

        return $response;
    }
}
