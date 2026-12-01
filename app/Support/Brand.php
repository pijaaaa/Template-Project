<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\StoredFile;

/** Nama sistem dan logo yang diatur dari halaman Tampilan. */
class Brand
{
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
}
