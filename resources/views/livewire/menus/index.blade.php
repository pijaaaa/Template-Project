@php
    $canUpdate = auth()->user()->hasAccess('menus', 'update');
    $canDelete = auth()->user()->hasAccess('menus', 'delete');
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Menu" description="Atur isi dan urutan menu. Menu baru hanya terlihat oleh role yang diberi hak lihat.">
        @can('access', ['menus', 'create'])
            <x-slot:actions>
                <x-ui.button variant="secondary" wire:click="createParent"><x-lucide-folder-plus class="size-4" aria-hidden="true" /> Tambah menu induk</x-ui.button>
                <x-ui.button wire:click="create"><x-lucide-plus class="size-4" aria-hidden="true" /> Tambah menu</x-ui.button>
            </x-slot:actions>
        @endcan
    </x-ui.page-header>

    <ul class="space-y-2" @if ($canUpdate) wire:sort="move" @endif>
        @foreach ($tree as $menu)
            <li wire:key="menu-{{ $menu->id }}" @if ($canUpdate) wire:sort:item="{{ $menu->id }}" @endif class="space-y-2">
                @include('livewire.menus.row', ['menu' => $menu, 'position' => $loop->index, 'last' => $loop->last])

                @if ($childrenOf->has($menu->id))
                    <ul class="ml-6 space-y-2" @if ($canUpdate) wire:sort="move" @endif>
                        @foreach ($childrenOf[$menu->id] as $child)
                            <li wire:key="menu-{{ $child->id }}" @if ($canUpdate) wire:sort:item="{{ $child->id }}" @endif>
                                @include('livewire.menus.row', ['menu' => $child, 'position' => $loop->index, 'last' => $loop->last])
                            </li>
                        @endforeach
                    </ul>
                @endif
            </li>
        @endforeach
    </ul>

    <x-ui.modal name="menu-form" :title="$editingId ? 'Ubah menu' : ($parentOnly ? 'Tambah menu induk' : 'Tambah menu')">
        <form id="menu-form" wire:submit="save" class="space-y-4">
            <x-ui.input wire:model="form.name" label="Nama menu" autocomplete="off" required />
            <x-ui.input wire:model="form.icon" label="Ikon" hint="Nama ikon dari lucide.dev, misalnya file-text." autocomplete="off" required />
            @if ($parentOnly)
                <p class="text-sm text-muted">Menu induk belum tampil di menu sampai diisi: ubah menu lain, lalu pilih induk ini.</p>
            @else
                <x-ui.select wire:model="form.route" label="Halaman" placeholder="Tanpa halaman (grup)" :options="$routes" :disabled="$locked" />
                <x-ui.select wire:model="form.parent_id" label="Induk" placeholder="Tingkat atas" :options="$parents" :disabled="$locked && blank($form['route'])" />
                @if ($locked)
                    <p class="text-sm text-muted">Menu bawaan sistem: halamannya tidak bisa diubah.</p>
                @endif
            @endif
            <x-ui.toggle wire:model="form.is_visible" label="Tampilkan di menu" />
        </form>

        <x-slot:footer>
            <x-ui.button type="submit" form="menu-form">Simpan</x-ui.button>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'menu-form' })">Batal</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
