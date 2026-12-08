@props(['label', 'icon', 'active' => false, 'dropdown' => false])

{{-- <details> native: bisa dibuka-tutup dengan keyboard tanpa JavaScript. --}}
{{-- Dropdown (navbar): tertutup di awal; ditutup dengan Escape, klik luar, fokus keluar, dan pindah halaman.
     relatedTarget kosong diabaikan agar klik tautan tidak hilang di browser yang tidak memfokus saat klik. --}}
<details class="group{{ $dropdown ? ' relative' : '' }}" @if ($active && ! $dropdown) open @endif
    @if ($dropdown)
        x-data
        x-on:keydown.escape="if ($el.open) { $el.open = false; $el.querySelector('summary').focus() }"
        x-on:click.outside="$el.open = false"
        x-on:focusout="if ($event.relatedTarget && ! $el.contains($event.relatedTarget)) $el.open = false"
        x-on:livewire:navigating.document="$el.open = false"
        x-on:toggle="const panel = $el.lastElementChild; panel.style.translate = ''; if ($el.open) panel.style.translate = Math.min(0, document.documentElement.clientWidth - 8 - panel.getBoundingClientRect().right) + 'px'"
    @endif
>
    <summary title="{{ $label }}" @class([
        'flex min-h-10 cursor-pointer list-none items-center gap-3 rounded-control px-3 py-2 text-sm hover:bg-sidebar-fg/10 focus-visible:outline-sidebar-fg [&::-webkit-details-marker]:hidden',
        'border-l-2 border-transparent font-medium' => ! ($dropdown && $active),
        'border-l-4 border-accent bg-sidebar-fg/15 font-semibold' => $dropdown && $active,
    ])>
        <x-dynamic-component :component="'lucide-'.$icon" class="size-5 shrink-0" aria-hidden="true" />
        <span class="min-w-0 flex-1 truncate">{{ $label }}</span>
        <x-lucide-chevron-down class="size-4 shrink-0 transition-transform group-open:rotate-180" aria-hidden="true" />
    </summary>

    <div class="{{ $dropdown ? 'absolute top-full left-0 z-20 mt-1 w-60 rounded-card border border-sidebar-fg/20 bg-sidebar p-2 shadow-lg' : 'mt-1 ml-4' }} space-y-1">
        {{ $slot }}
    </div>
</details>
