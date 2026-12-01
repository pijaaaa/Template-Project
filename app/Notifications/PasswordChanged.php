<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

class PasswordChanged extends ModuleNotification
{
    private string $at;

    public function __construct()
    {
        // Waktu perubahan, bukan waktu worker mengirimnya.
        $this->at = now()->format('d-m-Y H:i');
    }

    public function module(): string
    {
        return 'security';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Password akun Anda diubah')
            ->line("Password akun Anda diubah pada $this->at.")
            ->line('Jika Anda tidak mengubahnya dan tidak memintanya, segera hubungi administrator.');
    }
}
