<?php

namespace App\Livewire\Concerns;

use App\Support\SensitiveAccess;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Form <x-confirm-password /> beserta penjaganya. */
trait ConfirmsPassword
{
    private const PASSWORD_TRIES = 5;

    public $currentPassword = '';

    public function confirmPassword(): void
    {
        $key = 'confirm-password:'.auth()->id();

        try {
            if (RateLimiter::tooManyAttempts($key, self::PASSWORD_TRIES)) {
                throw ValidationException::withMessages(['currentPassword' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.']);
            }

            RateLimiter::hit($key, 60);
            $this->validate(['currentPassword' => ['required', 'string', 'current_password']], attributes: ['currentPassword' => 'password']);
            RateLimiter::clear($key);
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
