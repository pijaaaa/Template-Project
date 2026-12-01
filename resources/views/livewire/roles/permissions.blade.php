@php
    $actions = \App\Services\Access::LABELS;
@endphp

<div class="space-y-6">
    <x-ui.page-header :title="'Hak akses: '.$role->name" description="Tanpa hak lihat, hak lain tidak berlaku.">
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('roles.index')" wire:navigate>Kembali</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($role->is_superadmin)
        <x-ui.alert title="Super Admin selalu memiliki semua hak." />
    @elseif (! $canSave)
        <x-ui.alert title="Anda hanya bisa melihat hak akses role ini." />
    @endif

    <form wire:submit="save" class="space-y-4">
        <x-ui.table label="Matriks hak akses">
            <x-slot:head>
                <th scope="col">Menu</th>
                @foreach ($actions as $label)
                    <th scope="col" class="text-center">{{ $label }}</th>
                @endforeach
            </x-slot:head>

            @foreach ($menus as $menu)
                <tr wire:key="menu-{{ $menu->id }}">
                    <th scope="row">
                        {{ $menu->name }}
                        @if ($menu->parent)
                            <span class="block text-xs font-normal text-muted">{{ $menu->parent->name }}</span>
                        @endif
                    </th>
                    @foreach ($actions as $action => $label)
                        <td class="text-center">
                            <input type="checkbox" wire:model="matrix.{{ $menu->id }}.{{ $action }}" aria-label="{{ $menu->name }}: {{ $label }}"
                                class="size-5 accent-button disabled:cursor-not-allowed"
                                @disabled(! $canSave || ! auth()->user()->hasAccess($menu->key, $action))>
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </x-ui.table>

        @if ($canSave)
            <x-ui.button type="submit">Simpan hak akses</x-ui.button>
        @endif
    </form>
</div>
