<?php

namespace App\Http\Middleware;

use App\Support\SecuritySettings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Diperiksa sebelum password, sekali per request (jawaban captcha hangus saat dipakai,
 * sedangkan Fortify memanggil pemeriksaan kredensial dua kali).
 */
class ValidateLoginCaptcha
{
    public function handle(Request $request, Closure $next): Response
    {
        if (SecuritySettings::captcha()) {
            Validator::make(
                $request->only('captcha'),
                ['captcha' => ['bail', 'required', 'string', 'captcha']],
                ['captcha.captcha' => 'Kode pada gambar tidak cocok.'],
                ['captcha' => 'kode gambar'],
            )->validate();
        }

        return $next($request);
    }
}
