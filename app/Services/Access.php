<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\Role;
use App\Models\RoleMenuPermission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya tempat menghitung hak akses. Hasil di-cache per request saja,
 * agar perubahan hak langsung berlaku.
 */
class Access
{
    public const ACTIONS = ['view', 'create', 'update', 'delete'];

    public const LABELS = ['view' => 'Lihat', 'create' => 'Tambah', 'update' => 'Ubah', 'delete' => 'Hapus'];

    /** @var array<string, array<string, array<string, bool>>> */
    private array $memo = [];

    /** @return array<string, array{view: bool, create: bool, update: bool, delete: bool}> */
    public function permissions(User $user): array
    {
        return $this->memo["user.{$user->getKey()}"] ??= $this->resolve(
            (int) $user->role_id,
            $user->permissionOverrides()->get()->keyBy('menu_id')->all(),
        );
    }

    /** Hak dari role saja, tanpa hak khusus. */
    public function rolePermissions(User $user): array
    {
        return $this->resolve((int) $user->role_id);
    }

    public function can(User $user, string $menu, string $action = 'view'): bool
    {
        return $this->permissions($user)[$menu][$action] ?? false;
    }

    public function canManage(User $actor, User $target): bool
    {
        if ($this->isSuperAdmin((int) $actor->role_id)) {
            return true;
        }

        return ! $this->isSuperAdmin((int) $target->role_id)
            && $this->covers($actor, $this->permissions($target));
    }

    public function canAssignRole(User $actor, Role $role): bool
    {
        if ($this->isSuperAdmin((int) $actor->role_id)) {
            return true;
        }

        return ! $role->is_superadmin && $this->covers($actor, $this->resolve((int) $role->getKey()));
    }

    /** Role sendiri dan role yang haknya tidak tercakup hanya bisa dikelola Super Admin. */
    public function canEditRole(User $actor, Role $role): bool
    {
        if ($this->isSuperAdmin((int) $actor->role_id)) {
            return true;
        }

        return (int) $actor->role_id !== (int) $role->getKey() && $this->canAssignRole($actor, $role);
    }

    /** Panggil di dalam transaksi: baris yang dibaca dikunci sampai commit. */
    public function isLastActiveSuperAdmin(User $user): bool
    {
        $ids = DB::table('users')
            ->join('roles', 'roles.id', '=', 'users.role_id')
            ->where('users.is_active', true)
            ->where('roles.is_superadmin', true)
            ->lockForUpdate()
            ->pluck('users.id');

        return $ids->count() === 1 && (int) $ids->first() === (int) $user->getKey();
    }

    public function flush(): void
    {
        $this->memo = [];
    }

    /** Apakah semua hak dalam $permissions juga dimiliki $actor. */
    private function covers(User $actor, array $permissions): bool
    {
        foreach ($permissions as $menu => $actions) {
            foreach (array_keys(array_filter($actions)) as $action) {
                if (! $this->can($actor, $menu, $action)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function isSuperAdmin(int $roleId): bool
    {
        return Role::whereKey($roleId)->where('is_superadmin', true)->exists();
    }

    /** @param array<int, object> $overrides override per menu_id */
    private function resolve(int $roleId, array $overrides = []): array
    {
        $menus = Menu::query()->pluck('key', 'id');

        if ($this->isSuperAdmin($roleId)) {
            return $menus->flip()->map(fn () => array_fill_keys(self::ACTIONS, true))->all();
        }

        $fromRole = RoleMenuPermission::where('role_id', $roleId)->get()->keyBy('menu_id');
        $result = [];

        foreach ($menus as $id => $key) {
            foreach (self::ACTIONS as $action) {
                $column = "can_$action";
                $result[$key][$action] = (bool) (($overrides[$id] ?? null)?->$column ?? $fromRole->get($id)?->$column ?? false);
            }

            if (! $result[$key]['view']) {
                $result[$key] = array_fill_keys(self::ACTIONS, false);
            }
        }

        return $result;
    }
}
