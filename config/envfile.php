<?php

return [

    // File yang diubah dari halaman Environment.
    'path' => base_path('.env'),

    // Salinan sebelum tiap perubahan: berisi rahasia, di luar folder publik, diabaikan git.
    'snapshots' => storage_path('app/env-snapshots'),

    'keep' => 20,

];
