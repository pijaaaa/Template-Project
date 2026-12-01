<?php

namespace App\Models;

use App\Models\Concerns\FlushesAccess;
use App\Models\Concerns\LogsActivity;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

#[Fillable(['name', 'is_superadmin', 'require_2fa'])]
class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use FlushesAccess, HasFactory, LogsActivity;

    protected $attributes = ['is_superadmin' => false, 'require_2fa' => false];

    protected static function booted(): void
    {
        // Status Super Admin hanya ditetapkan saat role dibuat oleh seeder.
        static::updating(function (Role $role) {
            if ($role->isDirty('is_superadmin')) {
                throw ValidationException::withMessages(['role' => 'Status Super Admin tidak bisa diubah.']);
            }
        });

        static::deleting(function (Role $role) {
            if ($role->is_superadmin) {
                throw ValidationException::withMessages(['role' => 'Role Super Admin tidak bisa dihapus.']);
            }

            if ($role->users()->exists()) {
                throw ValidationException::withMessages(['role' => 'Role masih dipakai user.']);
            }
        });
    }

    protected function casts(): array
    {
        return ['is_superadmin' => 'boolean', 'require_2fa' => 'boolean'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(RoleMenuPermission::class);
    }

    public function activityModule(): string
    {
        return 'roles';
    }

    public function activityCascade(): array
    {
        return ['permissions' => $this->permissions()->with('menu')->get()
            ->mapWithKeys(fn (RoleMenuPermission $row) => [$row->menu->key => $row->grantedActions()])
            ->filter()->all()];
    }
}
