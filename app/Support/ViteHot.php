<?php

namespace App\Support;

/** Vite yang dihentikan paksa (terminal ditutup) meninggalkan public/hot; tanpa server itu halaman tampil tanpa style. */
class ViteHot
{
    // shortcut: hanya memeriksa TCP dari PHP; server Vite yang hanya terjangkau dari browser (Docker) dianggap mati, hapus pemanggilannya bila perlu.
    public static function clearStale(string $path): void
    {
        if (! is_file($path)) {
            return;
        }

        $url = parse_url(trim((string) file_get_contents($path)));
        $server = isset($url['host']) ? @stream_socket_client('tcp://'.$url['host'].':'.($url['port'] ?? 5173), $code, $message, 0.3) : false;

        if ($server === false) {
            @unlink($path);

            return;
        }

        fclose($server);
    }
}
