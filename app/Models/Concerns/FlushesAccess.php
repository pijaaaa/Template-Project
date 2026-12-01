<?php

namespace App\Models\Concerns;

use App\Services\Access;

/** Model yang memengaruhi hak akses membuang cache hak begitu berubah. */
trait FlushesAccess
{
    protected static function bootFlushesAccess(): void
    {
        $flush = fn () => app(Access::class)->flush();

        static::saved($flush);
        static::deleted($flush);
    }
}
