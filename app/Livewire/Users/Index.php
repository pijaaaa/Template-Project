<?php

namespace App\Livewire\Users;

use App\Livewire\Concerns\LimitsPasswordTries;
use App\Livewire\Concerns\ManagesMenu;
use App\Models\Menu;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AccountCreated;
use App\Notifications\PasswordChanged;
use App\Services\Access;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('User')]
class Index extends Component
{
    use LimitsPasswordTries, ManagesMenu, WithPagination;

    private const MENU = 'users';

    private const EMPTY = ['name' => '', 'email' => '', 'password' => '', 'role_id' => '', 'is_active' => true];

    /** Nilai pilihan hak khusus => nilai kolom. */
    private const CHOICES = ['' => null, '1' => true, '0' => false];

    public string $search = '';

    public array $form = self::EMPTY;

    // Hanya untuk mengubah email atau password akun sendiri.
    public $currentPassword = '';

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $permissionsId = null;

    /** @var array<int, array<string, string>> menu_id => aksi => '' | '1' | '0' */
    public array $overrides = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->allow('create');
        $this->reset('form', 'editingId', 'currentPassword');
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'user-form');
    }

    public function edit(int $id): void
    {
        $this->allow('update');
        $user = $this->manageable($id);

        $this->editingId = $user->id;
        $this->form = [...$user->only('name', 'email', 'role_id', 'is_active'), 'password' => ''];
        $this->reset('currentPassword');
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'user-form');
    }

    public function save(): void
    {
        $this->allow($this->editingId ? 'update' : 'create');
        $user = $this->editingId ? $this->manageable($this->editingId) : new User;
        $self = $user->exists && $user->is(auth()->user());

        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:255'],
            'form.email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->editingId)],
            'form.password' => [$user->exists ? 'nullable' : 'required', 'string', Password::default()],
            'form.role_id' => ['required', 'integer', 'exists:roles,id'],
            'form.is_active' => ['required', 'boolean'],
        ])['form'];

        $roleChanged = ! $user->exists || $user->role_id !== (int) $data['role_id'];

        if ($self && ($roleChanged || ! $data['is_active'])) {
            throw ValidationException::withMessages(['form.role_id' => 'Anda tidak bisa mengubah role atau status akun sendiri.']);
        }

        if ($roleChanged) {
            abort_unless($this->access()->canAssignRole(auth()->user(), Role::findOrFail($data['role_id'])), 403);
        }

        if (blank($data['password'])) {
            unset($data['password']);
        }

        // Tanpa ini sesi yang dibajak bisa mengambil alih akunnya lewat halaman ini.
        if ($self && (isset($data['password']) || Str::lower($data['email']) !== Str::lower($user->email))) {
            try {
                $this->checkCurrentPassword('currentPassword');
            } finally {
                $this->reset('currentPassword');
            }
        }

        // Diri sendiri: ubah instance milik guard agar sesi ini memakai password terbaru.
        $user = $self ? auth()->user() : $user;

        $saved = $this->guarded(fn () => DB::transaction(function () use ($user, $data, $roleChanged) {
            $user->fill($data)->save();

            // Hak khusus yang tadinya tidak berlaku bisa hidup di role baru.
            if ($roleChanged && ! $this->access()->canManage(auth()->user(), $user)) {
                throw ValidationException::withMessages(['user' => 'Dengan role ini, hak khusus user tersebut melampaui hak Anda. Minta Super Admin.']);
            }
        }));

        if (! $saved) {
            return;
        }

        if ($self && isset($data['password'])) {
            $user->keepCurrentSession();
        }

        if ($this->editingId === null) {
            (new AccountCreated)->sendTo($user);
        } elseif (isset($data['password'])) {
            (new PasswordChanged)->sendTo($user);
        }

        $this->reset('form', 'editingId');
        $this->dispatch('close-modal', name: 'user-form');
        $this->dispatch('toast', message: 'User disimpan.');
    }

    public function toggleActive(int $id): void
    {
        $this->allow('update');
        $user = $this->other($id);

        if ($this->guarded(fn () => $user->update(['is_active' => ! $user->is_active]))) {
            $this->dispatch('toast', message: $user->is_active ? 'User diaktifkan.' : 'User dinonaktifkan.');
        }
    }

    public function delete(int $id): void
    {
        $this->allow('delete');
        $user = $this->other($id);

        if ($this->guarded(fn () => $user->delete())) {
            $this->dispatch('toast', message: 'User dihapus.');
        }
    }

    /** Untuk user yang kehilangan perangkat dan kode cadangannya. */
    public function resetTwoFactor(int $id, DisableTwoFactorAuthentication $disable): void
    {
        $this->allow('update');
        abort_unless(auth()->user()->role->is_superadmin, 403);

        $disable($this->other($id));
        $this->dispatch('toast', message: '2FA user direset.');
    }

    public function editPermissions(int $id): void
    {
        $this->allow('update');
        $user = $this->other($id);
        $current = $user->permissionOverrides()->get()->keyBy('menu_id');

        $this->permissionsId = $user->id;
        $this->overrides = [];

        foreach ($this->menus() as $menu) {
            foreach (Access::ACTIONS as $action) {
                $value = $current->get($menu->id)?->{"can_$action"};
                $this->overrides[$menu->id][$action] = $value === null ? '' : ($value ? '1' : '0');
            }
        }

        $this->resetValidation();
        $this->dispatch('open-modal', name: 'user-permissions');
    }

    public function savePermissions(): void
    {
        $this->allow('update');
        abort_unless($this->permissionsId !== null, 403);
        $user = $this->other($this->permissionsId);

        $this->validate(['overrides.*.*' => [Rule::in(array_keys(self::CHOICES))]]);

        DB::transaction(function () use ($user) {
            $current = $user->permissionOverrides()->get()->keyBy('menu_id');

            foreach ($this->menus() as $menu) {
                $values = [];

                foreach (Access::ACTIONS as $action) {
                    $value = self::CHOICES[$this->overrides[$menu->id][$action] ?? ''];
                    // Izin baru hanya boleh diberikan oleh yang memilikinya, walau belum berlaku tanpa hak lihat.
                    abort_if($value === true && $current->get($menu->id)?->{"can_$action"} !== true && ! auth()->user()->hasAccess($menu->key, $action), 403);
                    $values["can_$action"] = $value;
                }

                if (array_filter($values, fn ($value) => $value !== null) === []) {
                    $current->get($menu->id)?->delete();
                } else {
                    $user->permissionOverrides()->updateOrCreate(['menu_id' => $menu->id], $values);
                }
            }

            // "Ikuti role" juga bisa menambah hak: hasil akhirnya harus tetap tercakup, kalau tidak dibatalkan.
            $this->access()->flush();
            abort_unless($this->access()->canManage(auth()->user(), $user), 403);
        });

        $this->reset('permissionsId', 'overrides');
        $this->dispatch('close-modal', name: 'user-permissions');
        $this->dispatch('toast', message: 'Hak khusus disimpan.');
    }

    public function validationAttributes(): array
    {
        return ['form.name' => 'nama', 'form.email' => 'email', 'form.password' => 'password', 'form.role_id' => 'role', 'form.is_active' => 'status', 'overrides.*.*' => 'hak khusus'];
    }

    public function render()
    {
        $users = User::query()
            ->with('role')
            ->when(trim($this->search) !== '', fn ($query) => $query->where(
                fn ($query) => $query->whereLike('name', '%'.trim($this->search).'%')->orWhereLike('email', '%'.trim($this->search).'%')
            ))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10);

        $actor = auth()->user();
        $editedRole = $this->editingId ? User::whereKey($this->editingId)->value('role_id') : null;

        return view('livewire.users.index', [
            'users' => $users,
            'manageable' => $users->getCollection()->filter(fn (User $user) => $this->access()->canManage($actor, $user))->modelKeys(),
            'roles' => Role::orderBy('name')->get()
                ->filter(fn (Role $role) => $role->id === $editedRole || $this->access()->canAssignRole($actor, $role))
                ->pluck('name', 'id')->all(),
            'menus' => $this->permissionsId ? $this->menus() : collect(),
            'fromRole' => $this->permissionsId ? $this->access()->rolePermissions(User::findOrFail($this->permissionsId)) : [],
        ]);
    }

    private function menus()
    {
        return Menu::whereNotNull('route')->orderBy('sort_order')->orderBy('id')->get();
    }

    private function access(): Access
    {
        return app(Access::class);
    }

    /** User yang haknya tercakup hak pelaku. */
    private function manageable(int $id): User
    {
        $user = User::findOrFail($id);
        abort_unless($this->access()->canManage(auth()->user(), $user), 403);

        return $user;
    }

    /** Seperti manageable(), tetapi bukan akun sendiri. */
    private function other(int $id): User
    {
        $user = $this->manageable($id);
        abort_if($user->is(auth()->user()), 403);

        return $user;
    }
}
