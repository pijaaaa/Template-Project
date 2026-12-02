<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Ke alamat LAMA lewat Notification::route; bukan ModuleNotification agar tidak bergantung saklar atau verifikasi. */
class EmailChanged extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(private string $newEmail) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Email akun Anda diganti')
            ->line('Email akun Anda di '.config('app.name').' diganti ke '.$this->newEmail.'.')
            ->line('Bila bukan Anda, segera hubungi administrator.');
    }
}
