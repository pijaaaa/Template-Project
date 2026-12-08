<?php

namespace App\Livewire\Roles;

use App\Livewire\Concerns\ManagesMenu;
use App\Models\Menu;
use App\Models\Role;
use App\Models\User;
use App\Services\Access;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Hak akses role')]
class Permissions extends Component
{
    use ManagesMenu;

    private const MENU = 'roles';

    #[Locked]
    public int $roleId;

    /** @var array<int, array<string, bool>> menu_id => aksi => diizinkan */
    public array $matrix = [];

    public function mount(Role $role): void
    {
        $this->roleId = $role->id;
        $this->fillMatrix($role);
    }

    /** Hanya mengisi matriks; database baru berubah lewat save(). */
    public function toggleAll(bool $granted): void
    {
        $this->allow('update');
        abort_unless($this->editable(Role::findOrFail($this->roleId)), 403);

        foreach ($this->changeable() as [$menu, $action]) {
            $this->matrix[$menu][$action] = $granted;
        }
    }

    public function save(): void
    {
        $this->allow('update');
        $role = Role::findOrFail($this->roleId);
        abort_unless($this->editable($role), 403);

        $saved = $this->guarded(fn () => DB::transaction(function () use ($role) {
            $current = $role->permissions()->get()->keyBy('menu_id');
            $members = $role->users()->has('permissionOverrides')->get();
            $before = $members->mapWithKeys(fn (User $user) => [$user->id => app(Access::class)->permissions($user)]);

            foreach ($this->menus() as $menu) {
                $view = (bool) ($this->matrix[$menu->id]['view'] ?? false);
                $values = [];

                foreach (Access::ACTIONS as $action) {
                    $value = $view && (bool) ($this->matrix[$menu->id][$action] ?? false);
                    // Menambah maupun mencabut hanya boleh oleh yang memiliki hak itu.
                    abort_if($value !== (bool) $current->get($menu->id)?->{"can_$action"} && ! auth()->user()->hasAccess($menu->key, $action), 403);
                    $values["can_$action"] = $value;
                }

                // Baris tetap disimpan walau kosong, agar seeder tidak menganggapnya belum diatur.
                $role->permissions()->updateOrCreate(['menu_id' => $menu->id], $values);
            }

            $members->each(fn (User $user) => $this->forbidGains($user, $before[$user->id]));
        }));

        $this->fillMatrix($role);

        if ($saved) {
            $this->dispatch('toast', message: 'Hak akses disimpan.');
        }
    }

    /** Hak khusus yang tadinya tidak berlaku bisa hidup begitu role diberi hak lihat. */
    private function forbidGains(User $user, array $before): void
    {
        foreach (app(Access::class)->permissions($user) as $menu => $actions) {
            foreach (array_keys(array_filter($actions)) as $action) {
                if (! ($before[$menu][$action] ?? false) && ! auth()->user()->hasAccess($menu, $action)) {
                    throw ValidationException::withMessages([
                        'role' => "Perubahan ini menghidupkan hak khusus {$user->name} yang melampaui hak Anda. Minta Super Admin.",
                    ]);
                }
            }
        }
    }

    public function render()
    {
        $role = Role::findOrFail($this->roleId);

        return view('livewire.roles.permissions', [
            'role' => $role,
            'menus' => $this->menus(),
            'canSave' => $this->editable($role) && auth()->user()->hasAccess(self::MENU, 'update'),
            'changeable' => $this->changeable(),
        ]);
    }

    /** @return list<array{int, string}> sel [menu_id, aksi] yang boleh diubah user ini */
    private function changeable(): array
    {
        $cells = [];

        foreach ($this->menus() as $menu) {
            foreach (Access::ACTIONS as $action) {
                if (auth()->user()->hasAccess($menu->key, $action)) {
                    $cells[] = [$menu->id, $action];
                }
            }
        }

        return $cells;
    }

    private function editable(Role $role): bool
    {
        return ! $role->is_superadmin && app(Access::class)->canEditRole(auth()->user(), $role);
    }

    private function menus()
    {
        return Menu::with('parent')->whereNotNull('route')->orderBy('sort_order')->orderBy('id')->get();
    }

    private function fillMatrix(Role $role): void
    {
        $current = $role->permissions()->get()->keyBy('menu_id');

        foreach ($this->menus() as $menu) {
            foreach (Access::ACTIONS as $action) {
                $this->matrix[$menu->id][$action] = $role->is_superadmin || (bool) $current->get($menu->id)?->{"can_$action"};
            }
        }
    }
}
