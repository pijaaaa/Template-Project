<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Modul Pengirim Email
    |--------------------------------------------------------------------------
    |
    | Tiap modul punya saklar di Pengaturan > Notifikasi. Modul baru cukup
    | menambah satu baris di sini, lalu notifikasinya mewarisi
    | App\Notifications\ModuleNotification dan mengembalikan kunci yang sama.
    |
    */

    'modules' => [
        'account' => ['label' => 'Akun', 'description' => 'Saat akun baru dibuat.'],
        'security' => ['label' => 'Keamanan', 'description' => 'Saat akun terkunci atau password diubah.'],
        'backup' => ['label' => 'Backup', 'description' => 'Saat backup database berhasil atau gagal.'],
    ],

];
