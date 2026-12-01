@props(['label', 'icon', 'open' => false])

{{-- <details> native: bisa dibuka-tutup dengan keyboard tanpa JavaScript. --}}
<details class="group" @if ($open) open @endif>
    <summary title="{{ $label }}" class="flex min-h-10 cursor-pointer list-none items-center gap-3 rounded-control border-l-2 border-transparent px-3 py-2 text-sm font-medium hover:bg-sidebar-fg/10 focus-visible:outline-sidebar-fg [&::-webkit-details-marker]:hidden">
        <x-dynamic-component :component="'lucide-'.$icon" class="size-5 shrink-0" aria-hidden="true" />
        <span class="min-w-0 flex-1 truncate">{{ $label }}</span>
        <x-lucide-chevron-down class="size-4 shrink-0 transition-transform group-open:rotate-180" aria-hidden="true" />
    </summary>

    <div class="mt-1 ml-4 space-y-1">
        {{ $slot }}
    </div>
</details>
