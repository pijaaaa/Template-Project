@props(['variant' => 'neutral'])

<span {{ $attributes->class([
    'inline-block max-w-full rounded-full border px-2.5 py-0.5 text-xs font-semibold wrap-break-word',
    match ($variant) {
        'primary' => 'border-primary bg-primary text-primary-fg',
        'success' => 'border-success bg-success text-success-fg',
        'warning' => 'border-warning bg-warning text-warning-fg',
        'danger' => 'border-danger bg-danger text-danger-fg',
        default => 'border-line bg-surface-2 text-ink',
    },
]) }}>{{ $slot }}</span>
