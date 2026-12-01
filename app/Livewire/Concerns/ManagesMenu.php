<?php

namespace App\Livewire\Concerns;

use Closure;
use Illuminate\Validation\ValidationException;

/** Dasar halaman kelola: komponen mendefinisikan const MENU (kunci menu hak aksesnya). */
trait ManagesMenu
{
    // Berjalan pada setiap request komponen, termasuk setiap aksi.
    public function bootManagesMenu(): void
    {
        $this->allow('view');
    }

    protected function allow(string $action): void
    {
        abort_unless(auth()->user()?->hasAccess(self::MENU, $action), 403);
    }

    /** Pesan penjaga model (misalnya Super Admin terakhir) ditampilkan sebagai toast. */
    protected function guarded(Closure $change): bool
    {
        try {
            $change();

            return true;
        } catch (ValidationException $exception) {
            $this->dispatch('toast', message: $exception->validator->errors()->first(), type: 'error');

            return false;
        }
    }
}
