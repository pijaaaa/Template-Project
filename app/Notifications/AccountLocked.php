<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class AccountLocked extends ModuleNotification
{
    public function __construct(private int $minutes) {}

    public function module(): string
    {
        return 'security';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Akun Anda terkunci sementara')
            ->line("Terlalu banyak percobaan login yang gagal. Login ke akun Anda dikunci selama $this->minutes menit.")
            ->line('Jika itu bukan Anda, ganti password lewat "Lupa password?" di halaman masuk; mengganti password juga membuka kunci.');
    }
}
