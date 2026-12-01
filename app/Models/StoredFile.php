<?php

namespace App\Models;

use App\Casts\VaultEncrypted;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Dibuat dan dihapus lewat App\Services\FileVault. */
#[Table(name: 'files')]
#[Fillable(['name', 'path', 'mime', 'size', 'module', 'is_public', 'uploaded_by'])]
class StoredFile extends Model
{
    use LogsActivity;

    protected static function booted(): void
    {
        static::creating(function (StoredFile $file): void {
            $file->uuid = (string) Str::uuid();
        });
    }

    protected function casts(): array
    {
        return [
            'name' => VaultEncrypted::class,
            'path' => VaultEncrypted::class,
            'mime' => VaultEncrypted::class,
            'size' => 'integer',
            'is_public' => 'boolean',
        ];
    }

    public function activityModule(): string
    {
        return $this->module;
    }

    public function activityType(): string
    {
        return 'File';
    }

    // Nama asli terenkripsi, jadi tidak boleh muncul di log.
    public function activityLabel(): string
    {
        return (string) $this->uuid;
    }
}
