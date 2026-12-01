<?php

namespace App\Jobs;

use App\Support\Heartbeat;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Dijalankan worker: bukti bahwa antrean benar-benar diproses. */
class QueueHeartbeat implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // Selama worker mati yang menunggu paling banyak satu per jam; kunci job yang hilang lepas sendiri.
    public int $uniqueFor = 3600;

    public function handle(): void
    {
        Heartbeat::beat('queue');
    }
}
