<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\StoredFile;

/** Nama sistem, logo, dan template yang diatur dari halaman Tampilan. */
class Brand
{
    public const LAYOUTS = [
        'sidebar' => 'Sidebar (bawaan)',
        'navbar' => 'Navbar (menu di atas)',
        'ringkas' => 'Ringkas (sidebar ikon saja)',
        'mengambang' => 'Mengambang (sidebar berupa kartu)',
    ];

    // Dari cache Setting saja: dipanggil di setiap halaman. Nilai tak dikenal jatuh ke sidebar.
    public static function layout(): string
    {
        $layout = rescue(fn () => Setting::get('layout'), report: false);

        return is_string($layout) && isset(self::LAYOUTS[$layout]) ? $layout : 'sidebar';
    }

    /** Timpa app.name (judul, sidebar, email). Dipanggil saat boot, jadi harus aman tanpa database. */
    public static function apply(): void
    {
        rescue(function () {
            $name = Setting::get('app_name');

            if (is_string($name) && $name !== '') {
                config(['app.name' => $name, 'mail.from.name' => $name]);
            }
        }, report: false);
    }

    public static function logo(): ?StoredFile
    {
        $uuid = Setting::get('logo_file');

        return is_string($uuid) ? StoredFile::firstWhere('uuid', $uuid) : null;
    }

    // Tanpa query atau dekripsi: dipanggil di setiap halaman. uuid di URL mengganti cache browser.
    public static function logoUrl(): ?string
    {
        $uuid = rescue(fn () => Setting::get('logo_file'), report: false);

        return is_string($uuid) ? route('brand.logo', ['v' => $uuid]) : null;
    }

    public static function favicon(): ?StoredFile
    {
        $uuid = Setting::get('favicon_file');

        return is_string($uuid) ? StoredFile::firstWhere('uuid', $uuid) : null;
    }

    // Tanpa query atau dekripsi, seperti logoUrl(). Tanpa ikon dipakai logo.
    public static function faviconUrl(): ?string
    {
        $uuid = rescue(fn () => Setting::get('favicon_file'), report: false);

        return is_string($uuid) ? route('brand.favicon', ['v' => $uuid]) : static::logoUrl();
    }
}
