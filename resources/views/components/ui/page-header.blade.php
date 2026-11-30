@props(['title', 'description' => null])

<div {{ $attributes->class('flex flex-wrap items-start justify-between gap-4') }}>
    <div class="min-w-0 space-y-1 wrap-break-word">
        <h1 class="text-2xl font-bold">{{ $title }}</h1>
        @if (filled($description))
            <p class="text-sm text-muted">{{ $description }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
