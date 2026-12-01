<?php

namespace App\Livewire\Roles;

use App\Livewire\Concerns\ManagesMenu;
use App\Models\Role;
use App\Services\Access;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Role')]
class Index extends Component
{
    use ManagesMenu, WithPagination;

    private const MENU = 'roles';

    private const EMPTY = ['name' => '', 'require_2fa' => false];

    public array $form = self::EMPTY;

    #[Locked]
    public ?int $editingId = null;

    public function create(): void
    {
        $this->allow('create');
        $this->reset('form', 'editingId');
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'role-form');
    }

    public function edit(int $id): void
    {
        $this->allow('update');
        $role = $this->editable($id);

        $this->editingId = $role->id;
        $this->form = $role->only('name', 'require_2fa');
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'role-form');
    }

    public function save(): void
    {
        $this->allow($this->editingId ? 'update' : 'create');
        $role = $this->editingId ? $this->editable($this->editingId) : new Role;

        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')->ignore($this->editingId)],
            'form.require_2fa' => ['boolean'],
        ])['form'];

        $role->fill($data)->save();

        $this->reset('form', 'editingId');
        $this->dispatch('close-modal', name: 'role-form');
        $this->dispatch('toast', message: 'Role disimpan.');
    }

    public function delete(int $id): void
    {
        $this->allow('delete');
        $role = $this->editable($id);

        if ($this->guarded(fn () => $role->delete())) {
            $this->dispatch('toast', message: 'Role dihapus.');
        }
    }

    public function validationAttributes(): array
    {
        return ['form.name' => 'nama role', 'form.require_2fa' => 'wajib 2FA'];
    }

    public function render()
    {
        $roles = Role::withCount('users')->orderBy('name')->orderBy('id')->paginate(10);

        return view('livewire.roles.index', [
            'roles' => $roles,
            'editable' => $roles->getCollection()->filter(fn (Role $role) => app(Access::class)->canEditRole(auth()->user(), $role))->modelKeys(),
        ]);
    }

    private function editable(int $id): Role
    {
        $role = Role::findOrFail($id);
        abort_unless(app(Access::class)->canEditRole(auth()->user(), $role), 403);

        return $role;
    }
}
