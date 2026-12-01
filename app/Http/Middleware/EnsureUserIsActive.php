<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Mengeluarkan user yang dinonaktifkan saat sesinya masih terbuka. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // Lewat query, bukan flash: pada aksi Livewire halaman login diminta dua kali.
            return redirect()->route('login', ['nonaktif' => 1]);
        }

        return $next($request);
    }
}
