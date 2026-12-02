<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Bukan ModuleNotification: tidak ada saklar yang berlaku, link ini harus selalu terkirim. Terenkripsi karena memuat link bertanda tangan. */
class VerifyEmailAddress extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Konfirmasi alamat email Anda')
            ->line('Konfirmasi bahwa alamat ini milik Anda agar bisa menerima notifikasi dan link reset password dari '.config('app.name').'.')
            ->action('Konfirmasi email', $notifiable->emailVerificationUrl())
            ->line('Link berlaku 60 menit. Abaikan email ini bila Anda tidak memintanya.');
    }
}
