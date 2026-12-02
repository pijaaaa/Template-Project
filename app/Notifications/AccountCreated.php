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

    // Pengecualian satu-satunya: email ini membawa link untuk membuktikan alamatnya.
    public function requiresVerifiedEmail(): bool
    {
        return false;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Akun Anda sudah dibuat')
            ->line('Akun Anda di '.config('app.name').' sudah dibuat dengan email '.$notifiable->email.'.')
            ->line('Password awal disampaikan oleh administrator.')
            ->line('Konfirmasi dulu bahwa alamat ini milik Anda; link berlaku 60 menit.')
            ->action('Konfirmasi email', $notifiable->emailVerificationUrl())
            ->line('Setelah itu masuk di '.route('login').'.');
    }
}
