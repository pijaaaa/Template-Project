<?php

namespace App\Livewire\Concerns;

use App\Notifications\SmtpTest;
use App\Support\MailProof;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/** Email uji ke akun yang sedang masuk. Pemanggil memeriksa hak aksesnya lebih dulu. */
trait SendsTestMail
{
    protected function sendTestMail(): void
    {
        $user = auth()->user();

        if (! RateLimiter::attempt("smtp-test:$user->id", 3, fn () => true)) {
            $this->dispatch('toast', message: 'Terlalu sering. Coba lagi sebentar.', type: 'error');

            return;
        }

        try {
            $user->notifyNow(new SmtpTest);
        } catch (Throwable $exception) {
            // Pesan transport bisa memuat host dan nama akun SMTP: hanya ke log.
            report($exception);
            $this->dispatch('toast', message: 'Email uji gagal dikirim. Periksa pengaturan SMTP; rinciannya ada di storage/logs.', type: 'error');

            return;
        }

        MailProof::record();

        $this->dispatch('toast', message: "Email uji dikirim ke $user->email.");
    }
}
