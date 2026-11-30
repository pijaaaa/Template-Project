@props(['variant' => 'primary', 'size' => 'md', 'type' => 'button', 'href' => null])

@php
    $classes = [
        'inline-flex items-center justify-center gap-2 rounded-control py-1.5 text-sm font-semibold wrap-break-word transition disabled:cursor-not-allowed disabled:opacity-60',
        match ($variant) {
            'secondary' => 'bg-secondary text-secondary-fg hover:brightness-95',
            'danger' => 'bg-danger text-danger-fg hover:brightness-95',
            'ghost' => 'text-ink hover:bg-surface-2',
            default => 'bg-button text-button-fg hover:brightness-95',
        },
        $size === 'sm' ? 'min-h-9 px-3' : 'min-h-10 px-4',
    ];

    if ($type === 'submit' || $attributes->whereStartsWith('wire:click')->isNotEmpty()) {
        $attributes = $attributes->merge(['wire:loading.attr' => 'disabled']);
    }
@endphp

@if (filled($href))
    <a href="{{ $href }}" {{ $attributes->except('wire:loading.attr')->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
