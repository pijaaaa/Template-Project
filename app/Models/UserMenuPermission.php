<?php

namespace App\Models;

use App\Models\Concerns\FlushesAccess;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'menu_id', 'can_view', 'can_create', 'can_update', 'can_delete'])]
class UserMenuPermission extends Model
{
    use FlushesAccess, LogsActivity;

    // Cast boolean mempertahankan null (= ikuti role).
    protected function casts(): array
    {
        return ['can_view' => 'boolean', 'can_create' => 'boolean', 'can_update' => 'boolean', 'can_delete' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    public function activityModule(): string
    {
        return 'users';
    }

    public function activityType(): string
    {
        return 'Hak khusus';
    }

    public function activityLabel(): string
    {
        return $this->user()->value('name').' pada menu '.$this->menu()->value('name');
    }
}
