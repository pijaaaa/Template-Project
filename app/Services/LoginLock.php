<?php

namespace App\Services;

use App\Support\SecuritySettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Penguncian login per email (terdaftar atau tidak) dan per IP.
 * Percobaan dihitung sebelum password diperiksa, jadi percobaan serentak tidak bisa melewati batas.
 */
class LoginLock
{
    /** Satu IP boleh gagal sekian kali lipat batas per email. */
    private const IP_FACTOR = 4;

    /** Transaksi yang kalah deadlock diulang, bukan menjadi error 500. */
    private const TRIES = 3;

    /** Catat satu percobaan. Hasil: 0 bila boleh diteruskan, atau sisa menit kunci. */
    public function hit(string $email, string $ip): int
    {
        return DB::transaction(function () use ($email, $ip) {
            $keys = [
                $this->emailKey($email) => SecuritySettings::maxAttempts(),
                $this->ipKey($ip) => SecuritySettings::maxAttempts() * self::IP_FACTOR,
            ];
            $rows = [];

            foreach (array_keys($keys) as $key) {
                // Upsert langsung mengunci baris secara eksklusif. INSERT IGNORE mengambil kunci bersama,
                // dan dua percobaan serentak saling menunggu saat menaikkannya (deadlock).
                DB::table('login_throttles')->upsert([['key' => $key, 'attempts' => 0, 'updated_at' => now()]], ['key'], ['key']);
                $rows[$key] = DB::table('login_throttles')->where('key', $key)->lockForUpdate()->first();
            }

            $locked = max(array_map($this->minutesLocked(...), $rows));

            // Percobaan saat terkunci tidak menambah hitungan dan tidak memperpanjang kunci.
            if ($locked > 0) {
                return $locked;
            }

            $minutes = SecuritySettings::lockMinutes();

            foreach ($keys as $key => $limit) {
                $row = $rows[$key];
                // Mulai dari nol bila kunci sudah lewat atau kegagalan terakhir sudah lama.
                $stale = $row->locked_until !== null || Carbon::parse($row->updated_at)->addMinutes($minutes)->isPast();
                $attempts = ($stale ? 0 : $row->attempts) + 1;

                DB::table('login_throttles')->where('key', $key)->update([
                    'attempts' => $attempts,
                    'locked_until' => $attempts >= $limit ? now()->addMinutes($minutes) : null,
                    'updated_at' => now(),
                ]);
            }

            return 0;
        }, self::TRIES);
    }

    /** Login berhasil: hitungan email dihapus, dan percobaan ini tidak dibebankan ke IP. */
    public function succeed(string $email, string $ip): void
    {
        DB::transaction(function () use ($email, $ip) {
            $this->clear($email);
            $this->release($this->ipKey($ip), SecuritySettings::maxAttempts() * self::IP_FACTOR);
        }, self::TRIES);
    }

    /**
     * Password benar tetapi masih menunggu kode 2FA: percobaan ini bukan kegagalan.
     * Kegagalan sebelumnya tetap dihitung sampai login selesai.
     */
    public function refund(string $email, string $ip): void
    {
        DB::transaction(function () use ($email, $ip) {
            $this->release($this->emailKey($email), SecuritySettings::maxAttempts());
            $this->release($this->ipKey($ip), SecuritySettings::maxAttempts() * self::IP_FACTOR);
        }, self::TRIES);
    }

    /** Sisa menit kunci untuk email ini; blokir IP tidak dihitung. */
    public function emailLockedMinutes(string $email): int
    {
        $row = DB::table('login_throttles')->where('key', $this->emailKey($email))->first();

        return $row ? $this->minutesLocked($row) : 0;
    }

    public function clear(string $email, ?string $ip = null): void
    {
        DB::table('login_throttles')
            ->whereIn('key', array_filter([$this->emailKey($email), $ip ? $this->ipKey($ip) : null]))
            ->delete();
    }

    /** Kurangi satu percobaan; kunci dibuka bila hitungan kembali di bawah batas. */
    private function release(string $key, int $limit): void
    {
        $row = DB::table('login_throttles')->where('key', $key)->lockForUpdate()->first();

        if ($row && $row->attempts > 0) {
            $attempts = $row->attempts - 1;
            DB::table('login_throttles')->where('key', $key)->update([
                'attempts' => $attempts,
                'locked_until' => $attempts >= $limit ? $row->locked_until : null,
            ]);
        }
    }

    private function minutesLocked(object $row): int
    {
        if ($row->locked_until === null) {
            return 0;
        }

        $seconds = now()->diffInSeconds(Carbon::parse($row->locked_until), false);

        return $seconds > 0 ? (int) ceil($seconds / 60) : 0;
    }

    // Aksen disamakan agar variannya tidak mendapat hitungan sendiri.
    private function emailKey(string $email): string
    {
        return hash('sha256', 'email:'.Str::lower(Str::transliterate(trim(mb_scrub($email)))));
    }

    private function ipKey(string $ip): string
    {
        return hash('sha256', 'ip:'.$ip);
    }
}
