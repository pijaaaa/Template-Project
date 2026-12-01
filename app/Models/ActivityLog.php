<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Hanya ditambah: dibuat lewat App\Support\Activity. */
#[Fillable([
    'user_id', 'user_name', 'user_email', 'action', 'module', 'subject_type', 'subject_id', 'subject_label',
    'description', 'before', 'after', 'method', 'url', 'route', 'ip', 'user_agent',
])]
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = [
        'viewed' => 'Buka halaman',
        'created' => 'Penambahan',
        'updated' => 'Perubahan',
        'deleted' => 'Penghapusan',
        'login' => 'Login',
        'login_failed' => 'Login gagal',
        'logout' => 'Logout',
        'password_reset' => 'Reset password',
        'download' => 'Unduhan',
    ];

    protected static function booted(): void
    {
        $tolak = fn () => throw new LogicException('Log aktivitas tidak boleh diubah atau dihapus.');

        static::updating($tolak);
        static::deleting($tolak);
    }

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }
}
