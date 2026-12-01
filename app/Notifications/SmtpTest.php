<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Dikirim langsung (bukan antrean) agar kegagalan SMTP terlihat saat itu juga. Tidak mengikuti saklar. */
class SmtpTest extends Notification
{
    /** @param array{0: string, 1: string}|null $from alamat dan nama pengirim yang sedang diuji */
    public function __construct(private ?string $mailer = null, private ?array $from = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('Email uji '.config('app.name'))
            ->line('Pengaturan email berfungsi: pesan uji ini dikirim dari sistem.');

        if ($this->mailer) {
            $message->mailer($this->mailer);
        }

        return $this->from ? $message->from(...$this->from) : $message;
    }
}
