<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Program mysqldump
    |--------------------------------------------------------------------------
    |
    | Sengaja hanya dari .env, bukan dari layar: ini program yang dijalankan
    | server. Contoh Laragon:
    | C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysqldump.exe
    |
    */

    'mysqldump' => env('MYSQLDUMP_PATH', 'mysqldump'),

    // Di luar folder publik dan diabaikan git.
    'path' => storage_path('app/backups'),

];
