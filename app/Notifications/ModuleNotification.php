<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\MailSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Dasar email milik modul: mengikuti saklar, lewat antrean terenkripsi. Kirim dengan sendTo(). */
abstract class ModuleNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** Kunci pada config notifications.modules. */
    abstract public function module(): string;

    abstract public function toMail(object $notifiable): MailMessage;

    public function via(object $notifiable): array
    {
        return MailSettings::allows($this->module()) ? ['mail'] : [];
    }

    // Diperiksa lagi oleh worker: saklar bisa dimatikan, atau usernya dinonaktifkan, sesudah email diantrekan.
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return (! $notifiable instanceof User || $notifiable->is_active) && MailSettings::allows($this->module());
    }

    /** Hanya ke user aktif. Kegagalan email dilaporkan, tidak menggagalkan aksi pemicunya. */
    public function sendTo(User $user): void
    {
        if ($user->is_active) {
            rescue(fn () => $user->notify($this));
        }
    }
}
