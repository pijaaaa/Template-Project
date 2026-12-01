<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Password awal sengaja tidak dikirim: admin menyampaikannya sendiri. */
class AccountCreated extends ModuleNotification
{
    public function module(): string
    {
        return 'account';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Akun Anda sudah dibuat')
            ->line('Akun Anda di '.config('app.name').' sudah dibuat dengan email '.$notifiable->email.'.')
            ->line('Password awal disampaikan oleh administrator.')
            ->action('Masuk', route('login'));
    }
}
