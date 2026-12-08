<?php

namespace App\Livewire\Menus;

use App\Livewire\Concerns\ManagesMenu;
use App\Models\Menu;
use App\Support\Navigation;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Menu')]
class Index extends Component
{
    use ManagesMenu;

    private const MENU = 'menus';

    private const EMPTY = ['name' => '', 'icon' => 'circle', 'parent_id' => '', 'route' => '', 'is_visible' => true];

    public array $form = self::EMPTY;

    #[Locked]
    public ?int $editingId = null;

    /** Form "menu induk": tanpa halaman dan tanpa induk. */
    #[Locked]
    public bool $parentOnly = false;

    public function createParent(): void
    {
        $this->create();
        $this->parentOnly = true;
        $this->form['icon'] = 'folder';
    }

    public function create(): void
    {
        $this->allow('create');
        $this->reset('form', 'editingId', 'parentOnly');
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'menu-form');
    }

    public function edit(int $id): void
    {
        $this->allow('update');
        $menu = $this->find($id);

        $this->reset('parentOnly');
        $this->editingId = $menu->id;
        $this->form = [
            'name' => $menu->name,
            'icon' => $menu->icon,
            'parent_id' => $menu->parent_id ?? '',
            'route' => $menu->route ?? '',
            'is_visible' => $menu->is_visible,
        ];
        $this->resetValidation();
        $this->dispatch('open-modal', name: 'menu-form');
    }

    public function save(): void
    {
        $this->allow($this->editingId ? 'update' : 'create');
        $menu = $this->editingId ? $this->find($this->editingId) : new Menu;
        $hasChildren = $menu->exists && $menu->children()->exists();

        $rules = [
            'form.name' => ['required', 'string', 'max:255'],
            // Regex dulu: nama ikon dipakai sebagai nama file.
            'form.icon' => ['bail', 'required', 'string', 'regex:/^[a-z0-9-]+$/', function (string $attribute, mixed $value, Closure $fail) {
                if (! Navigation::iconExists($value)) {
                    $fail('Ikon tidak ada di daftar Lucide.');
                }
            }],
            'form.is_visible' => ['boolean'],
        ];

        // Menu sistem dipakai kode: halamannya tidak bisa diubah.
        if (! $this->parentOnly && ! $menu->is_system) {
            $rules['form.route'] = ['nullable', Rule::in(array_keys(Navigation::routeOptions())), Rule::prohibitedIf($hasChildren)];
        }

        // Tanpa rule, nilai kiriman client tidak ikut tersimpan.
        if (! $this->parentOnly) {
            // Induk harus grup tingkat atas, bukan diri sendiri; menu yang punya anak tidak bisa diberi induk.
            $rules['form.parent_id'] = ['bail', 'nullable', 'integer', Rule::prohibitedIf($hasChildren), Rule::exists('menus', 'id')
                ->whereNull('parent_id')->whereNull('route')->whereNot('id', $menu->id ?? 0),
                function (string $attribute, mixed $value, Closure $fail) use ($menu) {
                    $route = $menu->is_system ? $menu->route : ($this->form['route'] ?? '');
                    // Data lama (grup yang sudah jadi anak) tetap bisa disimpan selama halaman dan induknya tidak berubah.
                    $unchanged = $menu->exists && $menu->route === null && $menu->parent_id === (int) $value;

                    if (blank($route) && ! $unchanged) {
                        $fail('Menu tanpa halaman (grup) tidak bisa diberi induk.');
                    }
                }];
        }

        $data = $this->validate($rules)['form'];

        foreach (['route', 'parent_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = blank($data[$field]) ? null : $data[$field];
            }
        }

        DB::transaction(function () use ($menu, $data) {
            $menu->fill($data);

            if (! $menu->exists) {
                $menu->key = $this->uniqueKey($data['name']);
            }

            if (! $menu->exists || $menu->isDirty('parent_id')) {
                $menu->sort_order = (int) Menu::where('parent_id', $menu->parent_id)->max('sort_order') + 1;
            }

            $menu->save();
        });

        $this->reload('Menu disimpan.');
    }

    public function delete(int $id): void
    {
        $this->allow('delete');
        $menu = $this->find($id);

        if ($this->guarded(fn () => $menu->delete())) {
            $this->reload('Menu dihapus.');
        }
    }

    /** Pindahkan ke posisi (mulai 0) di antara menu yang seinduk. */
    public function move(int $id, int $position): void
    {
        $this->allow('update');
        $menu = $this->find($id);

        DB::transaction(function () use ($menu, $position) {
            $siblings = Menu::where('parent_id', $menu->parent_id)->orderBy('sort_order')->orderBy('id')->get();
            $others = $siblings->reject(fn (Menu $other) => $other->is($menu))->values();
            $others->splice(max(0, min($position, $others->count())), 0, [$siblings->find($menu->id)]);

            $others->each(fn (Menu $item, int $order) => $item->update(['sort_order' => $order]));
        });

        $this->reload('Urutan menu disimpan.');
    }

    public function validationAttributes(): array
    {
        return ['form.name' => 'nama menu', 'form.icon' => 'ikon', 'form.route' => 'halaman', 'form.parent_id' => 'induk', 'form.is_visible' => 'tampil'];
    }

    public function render()
    {
        $menus = Menu::orderBy('sort_order')->orderBy('id')->get();
        $editing = $menus->find($this->editingId);

        return view('livewire.menus.index', [
            'tree' => $menus->whereNull('parent_id')->values(),
            'childrenOf' => $menus->whereNotNull('parent_id')->groupBy('parent_id'),
            'parents' => $menus->whereNull('parent_id')->whereNull('route')->where('id', '!=', $this->editingId)->pluck('name', 'id')->all(),
            'routes' => Navigation::routeOptions(),
            'locked' => (bool) $editing?->is_system,
        ]);
    }

    private function find(int $id): Menu
    {
        $menu = Menu::find($id);
        abort_unless($menu !== null, 404);

        return $menu;
    }

    private function uniqueKey(string $name): string
    {
        // Berawalan agar tidak bentrok dengan key menu bawaan yang kelak ditambahkan seeder.
        $base = 'kustom-'.(Str::slug($name) ?: 'menu');

        for ($key = $base, $number = 2; Menu::where('key', $key)->exists(); $number++) {
            $key = "$base-$number";
        }

        return $key;
    }

    // Sidebar ada di luar komponen: muat ulang halaman agar ikut berubah.
    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('menus.index', navigate: true);
    }
}
