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

    /** Hanya email yang memuat link konfirmasi (akun dibuat) boleh ke alamat belum terverifikasi. */
    public function requiresVerifiedEmail(): bool
    {
        return true;
    }

    public function via(object $notifiable): array
    {
        return MailSettings::allows($this->module()) ? ['mail'] : [];
    }

    // Diperiksa lagi oleh worker: saklar bisa dimatikan, usernya dinonaktifkan, atau emailnya diganti, sesudah email diantrekan.
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return (! $notifiable instanceof User || $this->deliverableTo($notifiable)) && MailSettings::allows($this->module());
    }

    /** Hanya ke user aktif (dan terverifikasi bila perlu). Kegagalan email dilaporkan, tidak menggagalkan aksi pemicunya. */
    public function sendTo(User $user): void
    {
        if ($this->deliverableTo($user)) {
            rescue(fn () => $user->notify($this));
        }
    }

    private function deliverableTo(User $user): bool
    {
        return $user->is_active && (! $this->requiresVerifiedEmail() || $user->hasVerifiedEmail());
    }
}
