@props(['title', 'description' => null, 'icon' => 'inbox'])

<div {{ $attributes->class('flex min-w-0 flex-col items-start gap-2 py-8 wrap-anywhere') }}>
    <x-dynamic-component :component="'lucide-'.$icon" class="size-8 text-muted" aria-hidden="true" />
    <p class="font-semibold">{{ $title }}</p>
    @if (filled($description))
        <p class="text-sm text-muted">{{ $description }}</p>
    @endif
    @isset($action)
        <div class="mt-2 flex flex-wrap items-center gap-2">{{ $action }}</div>
    @endisset
</div>
