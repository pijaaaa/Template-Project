<?php

namespace App\Models;

use App\Models\Concerns\FlushesAccess;
use App\Models\Concerns\LogsActivity;
use Database\Factories\MenuFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

#[Fillable(['parent_id', 'key', 'name', 'icon', 'route', 'sort_order', 'is_visible', 'is_system'])]
class Menu extends Model
{
    /** @use HasFactory<MenuFactory> */
    use FlushesAccess, HasFactory, LogsActivity;

    protected $attributes = ['sort_order' => 0, 'is_visible' => true, 'is_system' => false];

    protected static function booted(): void
    {
        static::updating(function (Menu $menu) {
            // key dipakai kode sebagai nama hak akses.
            if ($menu->isDirty('key') || ($menu->getOriginal('is_system') && $menu->isDirty(['route', 'parent_id', 'is_system']))) {
                throw ValidationException::withMessages(['menu' => 'Bagian menu ini tidak bisa diubah.']);
            }
        });

        static::deleting(function (Menu $menu) {
            if ($menu->is_system) {
                throw ValidationException::withMessages(['menu' => 'Menu bawaan sistem tidak bisa dihapus.']);
            }

            if ($menu->children()->exists()) {
                throw ValidationException::withMessages(['menu' => 'Pindahkan atau hapus anak menu ini dulu.']);
            }
        });
    }

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_visible' => 'boolean', 'is_system' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    public function activityModule(): string
    {
        return 'menus';
    }

    public function activityCascade(): array
    {
        return ['permissions' => RoleMenuPermission::with('role')->where('menu_id', $this->id)->get()
            ->mapWithKeys(fn (RoleMenuPermission $row) => [$row->role->name => $row->grantedActions()])
            ->filter()->all(),
            'overrides' => UserMenuPermission::with('user')->where('menu_id', $this->id)->get()
                ->mapWithKeys(fn (UserMenuPermission $row) => [$row->user->email => $row->only('can_view', 'can_create', 'can_update', 'can_delete')])->all()];
    }
}
