<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonImmutable;

/** Catatan kapan email uji terakhir diterima server email, untuk pengaturan yang sedang dipakai. */
class MailProof
{
    // Hanya menulis ke log atau memori, atau bisa diam-diam jatuh ke sana.
    private const NOT_SENDING = ['log', 'array', 'failover', 'roundrobin'];

    public static function sends(): bool
    {
        return ! in_array(config('mail.mailers.'.config('mail.default').'.transport'), self::NOT_SENDING, true);
    }

    public static function record(): void
    {
        if (! self::sends()) {
            return;
        }

        Setting::put('smtp_verified', ['at' => now()->getTimestamp(), 'fingerprint' => self::fingerprint()]);
    }

    /** Null bila belum pernah, atau pengaturan email sudah berubah sejak itu. */
    public static function at(): ?CarbonImmutable
    {
        $saved = Setting::get('smtp_verified');

        if (! is_array($saved) || ! is_int($saved['at'] ?? null) || ($saved['fingerprint'] ?? null) !== self::fingerprint()) {
            return null;
        }

        return CarbonImmutable::createFromTimestamp($saved['at'], config('app.timezone'));
    }

    // Ber-kunci APP_KEY: password ikut dibandingkan tanpa bisa ditebak dari nilai yang tersimpan.
    private static function fingerprint(): string
    {
        $mailer = config('mail.default');

        return hash_hmac('sha256', (string) json_encode([$mailer, config("mail.mailers.$mailer"), config('mail.from.address')]), (string) config('app.key'));
    }
}
