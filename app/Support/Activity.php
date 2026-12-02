<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;

/** Satu-satunya pintu menulis log: konteks, pemotongan teks, dan penyamaran terjadi di sini. */
class Activity
{
    public const MASK = '[disamarkan]';

    /**
     * Bagian "user:password" (atau token) pada skema://...@host, termasuk password berisi "@" atau "/".
     * Titik dua yang diikuti angka dianggap port, jadi "@" di path sesudahnya tidak ikut.
     */
    public const URL_CREDENTIALS = '#(?<=://)(?:[^/\s:@]*:(?!\d+(?:/|$))\S*|[^/\s]*)(?=@)#';

    // Kolom `key` biasa (menu, pengaturan) tidak boleh cocok.
    private const SECRET = '/password|passwd|(^|_|\.)(pass|dsn)($|_|\.)|secret|token|signature|recovery_codes|credential'
        .'|(api|app|access|auth|private|encryption)[_.-]?key|(database|redis|mail)[_.-]?url/i';

    public static function record(
        string $action,
        string $description,
        ?Model $subject = null,
        ?array $before = null,
        ?array $after = null,
        ?string $module = null,
        ?User $actor = null,
    ): ActivityLog {
        $actor ??= auth()->user();
        $request = request();
        // Tanpa route berarti bukan dari web (artisan, queue, tinker).
        $web = $request->route() !== null;
        // Dikenali dari route, bukan header: hanya di route update snapshot (asal URL) sudah diverifikasi Livewire.
        $livewire = $web && app(HandleRequests::class)->isLivewireRoute();

        return ActivityLog::create([
            'user_id' => $actor?->getKey(),
            'user_name' => self::clip($actor?->name),
            'user_email' => self::clip($actor?->email),
            'action' => $action,
            'module' => $module,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => self::clip($subject && method_exists($subject, 'activityLabel') ? $subject->activityLabel() : null),
            'description' => self::clip($description, 1000),
            'before' => $before === null ? null : self::mask($before),
            'after' => $after === null ? null : self::mask($after),
            'method' => $web ? self::clip($request->method(), 10) : 'CLI',
            'url' => $web ? self::clip(self::url($request, $livewire), 2000) : '',
            'route' => $web && ! $livewire ? $request->route()->getName() : null,
            'ip' => $web ? $request->ip() : null,
            'user_agent' => $web ? self::clip($request->userAgent(), 2000) : null,
        ]);
    }

    public static function isSecret(string $key): bool
    {
        return preg_match(self::SECRET, $key) === 1;
    }

    /** Samarkan nilai berkunci rahasia, sedalam apa pun. */
    public static function mask(array $values): array
    {
        foreach ($values as $key => $value) {
            if (self::isSecret((string) $key)) {
                $values[$key] = $value === null ? null : self::MASK;
            } elseif (is_array($value)) {
                $values[$key] = self::mask($value);
            } elseif (is_string($value) && str_contains($value, '://')) {
                // Alamat berbentuk skema://user:password@host.
                $values[$key] = preg_replace(self::URL_CREDENTIALS, self::MASK, $value);
            }
        }

        return $values;
    }

    /** URL halaman asal, dengan parameter rahasia (misalnya token reset password) disamarkan. */
    private static function url(Request $request, bool $livewire): string
    {
        [$path, $query] = explode('?', $livewire ? Livewire::originalUrl() : $request->fullUrl(), 2) + [1 => ''];

        foreach ($request->route()->parameters() as $name => $value) {
            if (self::isSecret($name) && is_string($value) && $value !== '') {
                $path = str_replace($value, self::MASK, $path);
            }
        }

        parse_str($query, $parameters);

        return $parameters === [] ? $path : $path.'?'.http_build_query(self::mask($parameters));
    }

    // mb_scrub: byte rusak dari header atau form tidak boleh menggagalkan penyimpanan.
    private static function clip(?string $text, int $length = 255): ?string
    {
        return $text === null ? null : Str::substr(mb_scrub($text), 0, $length);
    }
}
