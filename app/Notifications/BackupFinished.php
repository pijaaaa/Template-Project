<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Tanpa detail kesalahan: email bukan tempat pesan server. */
class BackupFinished extends ModuleNotification
{
    public function __construct(private bool $successful, private string $filename) {}

    public function module(): string
    {
        return 'backup';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $result = $this->successful ? 'berhasil' : 'gagal';
        $message = (new MailMessage)
            ->subject("Backup database $result")
            ->line("Backup database $result: $this->filename.");

        return $this->successful ? $message : $message->error()->line('Rinciannya ada di halaman Backup.');
    }
}
