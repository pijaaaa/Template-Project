{{-- inline: kontrol di samping label (checkbox, toggle). --}}
@props(['name' => null, 'label' => null, 'hint' => null, 'required' => false, 'id' => null, 'inline' => false])

@php
    $id = \App\Support\FormControl::id($name, $id);
    $error = \App\Support\FormControl::error($name, $errors ?? null);
@endphp

<div {{ $attributes->class('space-y-1.5') }}>
    @if ($inline)
        {{-- for="" memutus hubungan label dengan kontrol di dalamnya, jadi hanya ditulis bila ada id. --}}
        <label @if ($id) for="{{ $id }}" @endif class="flex min-h-10 items-center gap-3 text-sm text-ink">
            {{ $slot }}
            <span class="min-w-0 wrap-break-word">{{ $label }}@if ($required)<span aria-hidden="true" class="text-danger"> *</span>@endif</span>
        </label>
    @else
        @if (filled($label))
            <label @if ($id) for="{{ $id }}" @endif class="block text-sm font-medium text-ink">{{ $label }}@if ($required)<span aria-hidden="true" class="text-danger"> *</span>@endif</label>
        @endif
        {{ $slot }}
    @endif

    @if (filled($hint))
        <p @if ($id) id="{{ $id }}-hint" @endif class="text-sm text-muted">{{ $hint }}</p>
    @endif

    @if ($error !== '')
        <p @if ($id) id="{{ $id }}-error" @endif class="text-sm text-danger">{{ $error }}</p>
    @endif
</div>
