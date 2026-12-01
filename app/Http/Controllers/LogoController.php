<?php

namespace App\Http\Controllers;

use App\Exceptions\VaultException;
use App\Services\FileVault;
use App\Support\Brand;
use Illuminate\Http\Response;

/** Publik karena tampil di halaman login: hanya file logo yang aktif. */
class LogoController extends Controller
{
    public const TYPES = ['image/png', 'image/jpeg', 'image/webp'];

    public function __invoke(FileVault $vault): Response
    {
        $file = Brand::logo();
        abort_unless($file !== null && $file->module === 'appearance', 404);

        try {
            $type = $file->mime;
            $contents = $vault->contents($file);
        } catch (VaultException $exception) {
            report($exception);
            abort(404);
        }

        abort_unless(in_array($type, self::TYPES, true), 404);

        return response($contents, 200, [
            'Content-Type' => $type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=31536000',
        ]);
    }
}
