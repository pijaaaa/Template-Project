<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pemakaian: ->middleware('access:users,delete') */
class RequireAccess
{
    public function handle(Request $request, Closure $next, string $menu, string $action = 'view'): Response
    {
        abort_unless($request->user()?->hasAccess($menu, $action), 403);

        return $next($request);
    }
}
