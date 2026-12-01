<?php

namespace App\Http\Controllers;

use App\Models\StoredFile;
use App\Services\FileVault;
use App\Support\Activity;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FileController extends Controller
{
    /** Gambar boleh tampil di browser; jenis lain selalu diunduh agar tidak pernah dijalankan. */
    private const INLINE = ['image/png', 'image/jpeg', 'image/webp'];

    /** Hak mengikuti hak lihat menu pemilik file. Aturan per data: buat route sendiri yang memakai FileVault. */
    public function show(Request $request, StoredFile $file, FileVault $vault): StreamedResponse
    {
        abort_unless($file->is_public || $request->user()->hasAccess($file->module), 403);

        // Dibuka dulu: file rusak gagal sebelum ada byte terkirim dan sebelum tercatat sebagai unduhan.
        $plain = $vault->open($file);
        Activity::record('download', "Mengunduh file $file->uuid", $file, module: $file->module);

        $name = str_replace(['/', '\\', "\r", "\n"], '-', $file->name);

        return response()->streamDownload(
            function () use ($plain) {
                fpassthru($plain);
                fclose($plain);
            },
            Str::ascii($name) === '' ? 'file' : $name,
            ['Content-Type' => $file->mime, 'X-Content-Type-Options' => 'nosniff'],
            in_array($file->mime, self::INLINE, true) ? 'inline' : 'attachment',
        );
    }
}
