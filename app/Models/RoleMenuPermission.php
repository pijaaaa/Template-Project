<?php

namespace App\Models;

use App\Models\Concerns\FlushesAccess;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['role_id', 'menu_id', 'can_view', 'can_create', 'can_update', 'can_delete'])]
class RoleMenuPermission extends Model
{
    use FlushesAccess;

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
}
