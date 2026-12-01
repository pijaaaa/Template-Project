<?php

/**
 * Memulihkan .env dari snapshot saat aplikasi tidak bisa boot. PHP murni, tanpa pustaka apa pun.
 *
 *   php scripts/env-rollback.php            daftar snapshot
 *   php scripts/env-rollback.php latest     pulihkan yang terbaru
 *   php scripts/env-rollback.php <id>       pulihkan snapshot tertentu
 *
 * Opsi: --env=<file>  --snapshots=<folder>
 * Nilai di dalam .env tidak pernah dicetak.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$env = "$root/.env";
$snapshots = "$root/storage/app/env-snapshots";
$choice = null;

foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--env=')) {
        $env = substr($argument, 6);
    } elseif (str_starts_with($argument, '--snapshots=')) {
        $snapshots = substr($argument, 12);
    } else {
        $choice = $argument;
    }
}

function stop(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

$ids = [];

foreach (is_dir($snapshots) ? scandir($snapshots) : [] as $file) {
    if (preg_match('/^(\d{8}-\d{6}-[a-f0-9]{8})\.env$/', $file, $found)) {
        $ids[] = $found[1];
    }
}

rsort($ids);

if ($ids === []) {
    stop("Belum ada snapshot di $snapshots.");
}

if ($choice === null) {
    echo "Snapshot (terbaru dulu). Isinya adalah .env sebelum perubahan itu.\n";

    foreach ($ids as $id) {
        $meta = json_decode((string) @file_get_contents("$snapshots/$id.json"), true);
        echo "$id  ".($meta['created_at'] ?? '?').'  oleh '.($meta['actor'] ?? '?').'  mengubah: '.implode(', ', (array) ($meta['keys'] ?? [])).PHP_EOL;
    }

    echo "\nPulihkan: php scripts/env-rollback.php latest\n";
    exit(0);
}

$id = $choice === 'latest' ? $ids[0] : $choice;

if (! in_array($id, $ids, true)) {
    stop('Snapshot tidak ditemukan. Jalankan tanpa argumen untuk melihat daftarnya.');
}

// Isi sekarang disimpan dulu, dengan nama yang tidak ikut terdaftar sebagai snapshot.
if (is_file($env) && ! copy($env, "$snapshots/sebelum-rollback-".date('Ymd-His').'.env')) {
    stop('Isi .env sekarang tidak bisa disalin. Tidak ada yang diubah.');
}

$temp = "$env.tmp-rollback";

if (! copy("$snapshots/$id.env", $temp) || ! rename($temp, $env)) {
    @unlink($temp);
    stop('.env tidak bisa ditulis. Periksa hak akses filenya.');
}

// Konfigurasi yang ter-cache masih memuat nilai lama yang salah.
$cache = dirname($env).'/bootstrap/cache/config.php';

if (is_file($cache) && ! unlink($cache)) {
    stop(".env dipulihkan, tetapi $cache tidak bisa dihapus. Hapus manual.");
}

echo "Dipulihkan dari snapshot $id.\n";
echo "Selanjutnya: php artisan queue:restart (di server juga php artisan config:cache).\n";
