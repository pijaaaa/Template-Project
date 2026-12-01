<?php

namespace App\Livewire\Concerns;

use App\Support\SensitiveAccess;

/** Form <x-confirm-password /> beserta penjaganya. */
trait ConfirmsPassword
{
    use LimitsPasswordTries;

    public $currentPassword = '';

    public function confirmPassword(): void
    {
        try {
            $this->checkCurrentPassword('currentPassword', 'password');
            SensitiveAccess::confirm();
        } finally {
            // Tidak boleh ikut tersimpan di snapshot, juga saat salah.
            $this->reset('currentPassword');
        }
    }

    protected function requireConfirmedPassword(): void
    {
        abort_unless(SensitiveAccess::confirmed(), 403);
    }
}
