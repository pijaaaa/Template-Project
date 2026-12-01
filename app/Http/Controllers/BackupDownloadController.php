<?php

namespace App\Http\Controllers;

use App\Models\Backup;
use App\Support\Activity;
use App\Support\SensitiveAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** File backup berisi seluruh data: hanya Super Admin yang baru mengonfirmasi password. */
class BackupDownloadController extends Controller
{
    public function __invoke(Request $request, int $backup): BinaryFileResponse|RedirectResponse
    {
        abort_unless($request->user()->role->is_superadmin, 403);

        if (! SensitiveAccess::confirmed()) {
            return redirect()->route('settings.backups')->with('toast', 'Konfirmasi password dulu untuk mengunduh.');
        }

        $row = Backup::where('status', 'success')->findOrFail($backup);
        abort_unless(is_file($row->path()), 404);

        Activity::record('download', "Mengunduh backup $row->filename", $row, module: 'backups');

        $response = response()->download($row->path(), $row->filename, ['Content-Type' => 'application/gzip', 'X-Content-Type-Options' => 'nosniff']);
        // Bawaan balasan file adalah "public": dump database tidak boleh disimpan proxy atau browser.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
