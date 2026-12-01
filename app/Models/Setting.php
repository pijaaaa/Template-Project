<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Support\Activity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

#[Table(key: 'key', keyType: 'string', incrementing: false)]
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    use LogsActivity { activityValues as baseActivityValues; }

    /**
     * shortcut: only put() and model events clear the cache; query-builder writes and muted deletes
     * bypass it, and a read inside an open transaction can cache uncommitted data.
     */
    protected static function booted(): void
    {
        $forget = fn () => Cache::forget('settings');

        static::saved($forget);
        static::deleted($forget);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $settings = Cache::rememberForever('settings', fn () => static::pluck('value', 'key')->all());

        return array_key_exists($key, $settings) ? $settings[$key] : $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);

        // Seeders using WithoutModelEvents never fire `saved`.
        Cache::forget('settings');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }

    public function activityModule(): string
    {
        return 'settings';
    }

    public function activityType(): string
    {
        return 'Pengaturan';
    }

    public function activityLabel(): string
    {
        return $this->key;
    }

    // Nama pengaturan ada di kolom `key`, jadi nilai rahasia dikenali dari sana.
    public function activityValues(array $keys, bool $original = false): array
    {
        $values = $this->baseActivityValues($keys, $original);

        if (array_key_exists('value', $values) && Activity::isSecret($this->key)) {
            $values['value'] = Activity::MASK;
        }

        return $values;
    }
}
