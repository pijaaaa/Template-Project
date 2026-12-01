<?php

namespace App\Livewire\Concerns;

/** Untuk halaman yang selalu hanya Super Admin, walau hak menunya diberikan lewat matriks. */
trait SuperAdminOnly
{
    // Berjalan pada setiap request komponen, termasuk setiap aksi.
    public function bootSuperAdminOnly(): void
    {
        abort_unless(auth()->user()?->role->is_superadmin, 403);
    }
}
