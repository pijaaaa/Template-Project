<div class="flex flex-wrap items-center gap-2 rounded-card border border-line bg-surface p-2">
    @if ($canUpdate)
        <span wire:sort:handle class="inline-flex size-10 shrink-0 cursor-grab items-center justify-center text-muted" title="Seret untuk mengurutkan" aria-hidden="true">
            <x-lucide-grip-vertical class="size-5" />
        </span>
    @endif

    <x-dynamic-component :component="'lucide-'.(\App\Support\Navigation::iconExists($menu->icon) ? $menu->icon : 'circle')" class="size-5 shrink-0" aria-hidden="true" />
    {{-- min-w: di layar sempit tombol turun ke baris baru, bukan menjepit nama. --}}
    <span class="min-w-32 flex-1 font-medium wrap-break-word">{{ $menu->name }}</span>

    @if ($menu->is_system)
        <x-ui.badge>Sistem</x-ui.badge>
    @endif
    @unless ($menu->is_visible)
        <x-ui.badge variant="warning">Disembunyikan</x-ui.badge>
    @endunless

    <div class="ml-auto flex gap-1" wire:sort:ignore>
        @if ($canUpdate)
            {{-- Tombol naik/turun: cara mengurutkan dengan keyboard. --}}
            <x-ui.button variant="ghost" size="sm" wire:click="move({{ $menu->id }}, {{ $position - 1 }})" :disabled="$position === 0" aria-label="Naikkan {{ $menu->name }}" title="Naikkan">
                <x-lucide-arrow-up class="size-4" aria-hidden="true" />
            </x-ui.button>
            <x-ui.button variant="ghost" size="sm" wire:click="move({{ $menu->id }}, {{ $position + 1 }})" :disabled="$last" aria-label="Turunkan {{ $menu->name }}" title="Turunkan">
                <x-lucide-arrow-down class="size-4" aria-hidden="true" />
            </x-ui.button>
            <x-ui.button variant="ghost" size="sm" wire:click="edit({{ $menu->id }})" aria-label="Ubah {{ $menu->name }}" title="Ubah">
                <x-lucide-pencil class="size-4" aria-hidden="true" />
            </x-ui.button>
        @endif

        @if ($canDelete && ! $menu->is_system)
            <x-ui.button variant="ghost" size="sm" data-name="{{ $menu->name }}" aria-label="Hapus {{ $menu->name }}" title="Hapus"
                x-on:click="if (await ui.confirm({ title: 'Hapus menu?', text: $el.dataset.name + ' akan dihapus beserta haknya.', confirmText: 'Hapus', danger: true })) $wire.delete({{ $menu->id }})">
                <x-lucide-trash-2 class="size-4 text-danger" aria-hidden="true" />
            </x-ui.button>
        @endif
    </div>
</div>
