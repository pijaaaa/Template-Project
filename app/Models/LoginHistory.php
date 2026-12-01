<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Riwayat login permanen (tabel sessions tidak menyimpan riwayat). */
#[Fillable(['user_id', 'email', 'event', 'ip', 'user_agent'])]
class LoginHistory extends Model
{
    public const UPDATED_AT = null;

    public const EVENTS = ['success' => 'Berhasil', 'failed' => 'Gagal', 'logout' => 'Logout'];

    public static function record(string $event, string $email, ?User $user): void
    {
        $request = request();

        static::create([
            'user_id' => $user?->getKey(),
            // Email diketik bebas: byte rusak dan teks panjang tidak boleh menggagalkan login.
            'email' => Str::substr(mb_scrub($email), 0, 255),
            'event' => $event,
            'ip' => $request->ip(),
            'user_agent' => Str::substr(mb_scrub((string) $request->userAgent()), 0, 1000),
        ]);
    }
}
