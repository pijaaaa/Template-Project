<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Role yang mewajibkan 2FA hanya boleh membuka profil sampai 2FA-nya aktif. */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->role->require_2fa && ! $user->hasEnabledTwoFactorAuthentication() && ! $request->routeIs('profile', 'theme', 'verification.verify')) {
            return redirect()->route('profile');
        }

        return $next($request);
    }
}
