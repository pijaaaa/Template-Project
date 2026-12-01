<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Dikirim langsung (bukan antrean) agar kegagalan SMTP terlihat saat itu juga. Tidak mengikuti saklar. */
class SmtpTest extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Email uji '.config('app.name'))
            ->line('Pengaturan email berfungsi: pesan ini dikirim dari halaman Notifikasi.');
    }
}
