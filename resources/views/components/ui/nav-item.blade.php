@props(['href', 'icon', 'active' => false])

{{-- Penanda aktif berupa border (bukan latar) agar tetap terlihat di mode kontras tinggi. --}}
<a href="{{ $href }}" title="{{ html_entity_decode(trim($slot), ENT_QUOTES) }}" wire:navigate {{ $attributes->merge(['aria-current' => $active ? 'page' : false])->class([
    'relative flex min-h-10 min-w-0 items-center gap-3 rounded-control px-3 text-sm font-medium hover:bg-sidebar-fg/10 focus-visible:outline-sidebar-fg',
    'bg-sidebar-fg/15 font-semibold before:absolute before:inset-y-2 before:left-0 before:border-l-4 before:border-accent' => $active,
]) }}>
    <x-dynamic-component :component="'lucide-'.$icon" class="size-5 shrink-0" aria-hidden="true" />
    <span class="truncate">{{ $slot }}</span>
</a>
