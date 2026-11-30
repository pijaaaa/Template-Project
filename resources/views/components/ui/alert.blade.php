@props(['variant' => 'info', 'title' => null])

@php
    [$icon, $border, $color] = match ($variant) {
        'success' => ['circle-check', 'border-success', 'text-success'],
        'warning' => ['triangle-alert', 'border-warning', 'text-warning'],
        'danger' => ['circle-alert', 'border-danger', 'text-danger'],
        default => ['info', 'border-primary', 'text-primary'],
    };
@endphp

<div role="{{ $variant === 'danger' ? 'alert' : 'status' }}" {{ $attributes->class(['flex items-start gap-3 rounded-card border bg-surface p-4 text-sm', $border]) }}>
    <x-dynamic-component :component="'lucide-'.$icon" :class="'size-5 shrink-0 '.$color" aria-hidden="true" />
    <div class="min-w-0 space-y-1 wrap-break-word">
        @if (filled($title))
            <p class="font-semibold">{{ $title }}</p>
        @endif
        <div>{{ $slot }}</div>
    </div>
</div>
