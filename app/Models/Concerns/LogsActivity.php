<?php

namespace App\Models\Concerns;

use App\Support\Activity;
use Illuminate\Database\Eloquent\Model;

/**
 * Mencatat tambah, ubah, dan hapus beserta nilai sebelum/sesudah.
 * Hanya perubahan lewat model: Model::query()->update()/delete() tidak memancarkan event.
 */
trait LogsActivity
{
    /** Data yang ikut hilang lewat cascade database, ditangkap sebelum dihapus. */
    protected array $activityCascaded = [];

    protected static function bootLogsActivity(): void
    {
        static::created(fn (Model $model) => $model->logActivity('created', null, $model->activityValues(array_keys($model->getAttributes()))));

        static::updated(function (Model $model) {
            $changed = array_diff(array_keys($model->getChanges()), $model->activityIgnored());

            if ($changed !== []) {
                $model->logActivity('updated', $model->activityValues($changed, original: true), $model->activityValues($changed));
            }
        });

        // Tidak boleh mengembalikan nilai: listener `deleting` yang mengembalikan sesuatu melewati penjaga berikutnya.
        static::deleting(function (Model $model): void {
            $model->activityCascaded = $model->activityCascade();
        });

        static::deleted(fn (Model $model) => $model->logActivity(
            'deleted',
            $model->activityValues(array_keys($model->getAttributes()), original: true) + $model->activityCascaded,
            null,
        ));
    }

    /** Kunci menu tempat perubahan ini berada. */
    abstract public function activityModule(): string;

    public function activityType(): string
    {
        return class_basename($this);
    }

    public function activityLabel(): string
    {
        return (string) ($this->getAttribute('name') ?? $this->getAttribute('key') ?? $this->getKey());
    }

    public function activityCascade(): array
    {
        return [];
    }

    public function activityValues(array $keys, bool $original = false): array
    {
        $values = [];

        foreach (array_diff($keys, $this->activityIgnored()) as $key) {
            // Yang disembunyikan atau dienkripsi model tidak boleh tersalin polos ke log, bahkan tidak dibaca:
            // menghapus baris harus tetap bisa walau kunci dekripsinya hilang.
            if ($this->isConcealedFromLog($key)) {
                $raw = $original ? $this->getRawOriginal($key) : ($this->getAttributes()[$key] ?? null);
                $values[$key] = $raw === null ? null : Activity::MASK;
            } else {
                $values[$key] = $original ? $this->getOriginal($key) : $this->getAttribute($key);
            }
        }

        return $values;
    }

    protected function shouldLogActivity(string $action): bool
    {
        return true;
    }

    private function isConcealedFromLog(string $key): bool
    {
        return in_array($key, $this->getHidden(), true)
            || str_contains(strtolower((string) ($this->getCasts()[$key] ?? '')), 'encrypted');
    }

    private function activityIgnored(): array
    {
        return ['id', 'created_at', 'updated_at', 'remember_token'];
    }

    private function logActivity(string $action, ?array $before, ?array $after): void
    {
        if (! $this->shouldLogActivity($action)) {
            return;
        }

        $verb = ['created' => 'ditambahkan', 'updated' => 'diubah', 'deleted' => 'dihapus'][$action];

        Activity::record($action, "{$this->activityType()} {$this->activityLabel()} $verb", $this, $before, $after, $this->activityModule());
    }
}
