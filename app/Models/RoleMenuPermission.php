<?php

namespace App\Models;

use App\Models\Concerns\FlushesAccess;
use App\Models\Concerns\LogsActivity;
use App\Services\Access;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['role_id', 'menu_id', 'can_view', 'can_create', 'can_update', 'can_delete'])]
class RoleMenuPermission extends Model
{
    use FlushesAccess, LogsActivity;

    protected function casts(): array
    {
        return ['can_view' => 'boolean', 'can_create' => 'boolean', 'can_update' => 'boolean', 'can_delete' => 'boolean'];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function activityModule(): string
    {
        return 'roles';
    }

    public function activityType(): string
    {
        return 'Hak role';
    }

    public function activityLabel(): string
    {
        return $this->role()->value('name').' pada menu '.$this->menu()->value('name');
    }

    /** @return list<string> */
    public function grantedActions(): array
    {
        return array_values(array_filter(Access::ACTIONS, fn (string $action) => $this->getAttribute("can_$action")));
    }

    // Matriks menyimpan semua baris; baris kosong yang baru bukan perubahan.
    protected function shouldLogActivity(string $action): bool
    {
        return $action !== 'created' || $this->grantedActions() !== [];
    }
}
