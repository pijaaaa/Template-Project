<?php

namespace App\Http\Controllers;

use App\Services\FileVault;
use App\Support\Brand;
use App\Support\Palette;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Manifest dan ikon agar sistem bisa dipasang sebagai aplikasi di HP. Publik, tanpa data pengguna. */
class PwaController extends Controller
{
    public const SIZES = [192, 512];

    public static function themeColor(): string
    {
        return rescue(fn () => (Palette::saved() ?? Palette::default())['primary'], '#1d4ed8', report: false);
    }

    public function manifest(): JsonResponse
    {
        $icons = array_map(fn (int $size) => [
            'src' => route('pwa.icon', ['size' => $size, 'v' => substr(md5((string) Brand::faviconUrl()), 0, 8)]),
            'sizes' => "{$size}x{$size}",
            'type' => 'image/png',
            'purpose' => 'any',
        ], self::SIZES);

        return response()->json([
            'name' => config('app.name'),
            'short_name' => mb_substr(config('app.name'), 0, 12),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'theme_color' => self::themeColor(),
            'background_color' => '#ffffff',
            'icons' => $icons,
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600']);
    }

    // Ikon tab (atau logo) diperkecil ke persegi; tanpa keduanya, kotak warna utama.
    public function icon(FileVault $vault, int $size): Response
    {
        abort_unless(in_array($size, self::SIZES, true), 404);

        $canvas = imagecreatetruecolor($size, $size);
        imagesavealpha($canvas, true);
        sscanf(self::themeColor(), '#%02x%02x%02x', $r, $g, $b);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, $r, $g, $b));

        $file = Brand::favicon() ?? Brand::logo();
        $source = $file ? rescue(fn () => @imagecreatefromstring($vault->contents($file)), false, report: false) : false;

        if ($source) {
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
            $ratio = min($size / imagesx($source), $size / imagesy($source));
            $w = max(1, (int) round(imagesx($source) * $ratio));
            $h = max(1, (int) round(imagesy($source) * $ratio));
            imagecopyresampled($canvas, $source, intdiv($size - $w, 2), intdiv($size - $h, 2), 0, 0, $w, $h, imagesx($source), imagesy($source));
        }

        ob_start();
        imagepng($canvas);

        return response(ob_get_clean(), 200, [
            'Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
