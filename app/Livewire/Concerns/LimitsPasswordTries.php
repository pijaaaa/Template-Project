<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Setiap isian "password saat ini" lewat sini: sesi yang dibajak tidak boleh menebak tanpa batas. */
trait LimitsPasswordTries
{
    private const PASSWORD_TRIES = 5;

    /** Satu hitungan per user untuk semua halaman; hanya tebakan yang salah yang tertinggal. */
    protected function checkCurrentPassword(string $field, string $label = 'password saat ini'): void
    {
        $key = 'confirm-password:'.auth()->id();

        if (RateLimiter::tooManyAttempts($key, self::PASSWORD_TRIES)) {
            throw ValidationException::withMessages([$field => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.']);
        }

        RateLimiter::hit($key, 60);
        $this->validate([$field => ['required', 'string', 'current_password']], attributes: [$field => $label]);
        RateLimiter::clear($key);
    }
}
