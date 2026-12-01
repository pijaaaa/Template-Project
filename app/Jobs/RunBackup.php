<?php

namespace App\Jobs;

use App\Models\Backup;
use App\Services\DatabaseBackup;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class RunBackup implements ShouldQueue
{
    use Queueable;

    // Dump yang gagal tidak diulang otomatis: hasilnya sudah tercatat gagal.
    public int $tries = 1;

    // Lebih lama dari batas proses dump: proses yang habis waktu masih sempat membersihkan file opsinya,
    // sedangkan worker yang habis waktu mematikan dirinya tanpa membersihkan apa pun.
    public int $timeout = DatabaseBackup::TIMEOUT + 120;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Backup $backup) {}

    public function handle(DatabaseBackup $service): void
    {
        if ($this->backup->status === 'running') {
            $service->run($this->backup);
        }
    }

    /** Worker mematikan atau kehilangan job ini. */
    public function failed(?Throwable $exception): void
    {
        $backup = $this->backup->fresh();

        if ($backup?->status === 'running') {
            app(DatabaseBackup::class)->abort($backup, 'Proses backup berhenti sebelum selesai.');
        }
    }
}
