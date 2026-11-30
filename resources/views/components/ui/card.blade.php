@props(['title' => null])

<div {{ $attributes->class('min-w-0 wrap-anywhere rounded-card border border-line bg-surface p-4 sm:p-5') }}>
    @if (filled($title) || isset($actions))
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            @if (filled($title))
                <h2 class="min-w-0 text-base font-semibold wrap-break-word">{{ $title }}</h2>
            @endif
            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    {{ $slot }}
</div>
