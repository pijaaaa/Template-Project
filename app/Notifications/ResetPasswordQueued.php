<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Lewat antrean agar SMTP yang lambat atau mati tidak memengaruhi balasan halaman.
 * Terenkripsi karena payload antrean memuat token reset.
 */
class ResetPasswordQueued extends ResetPassword implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    // Diperiksa lagi oleh worker: alamat bisa diganti atau user dinonaktifkan sesudah email diantrekan.
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $notifiable->is_active && $notifiable->hasVerifiedEmail();
    }
}
