{{-- value dijadikan prop agar selalu di-escape tepat sekali. --}}
{{-- reveal: tombol mata untuk melihat password yang diketik. --}}
@props(['name' => null, 'label' => null, 'hint' => null, 'id' => null, 'value' => null, 'reveal' => false])

@php
    [$name, $id, $control] = \App\Support\FormControl::make($attributes, $name, $id, $hint, $errors ?? null);
@endphp

<x-ui.field :$name :$id :$label :$hint :required="$control->get('required')">
    @if ($reveal)
        {{-- Kembali tersembunyi saat form dikirim, agar browser tidak menyimpannya sebagai teks biasa. --}}
        <div class="relative" x-data="{ shown: false }" x-init="$el.closest('form')?.addEventListener('submit', () => shown = false)">
            <input @if ($value !== null) value="{{ $value }}" @endif {{ $control->merge(['type' => 'password', 'spellcheck' => 'false', 'autocapitalize' => 'off'])->class([\App\Support\FormControl::CLASSES, 'pr-12']) }} x-bind:type="shown ? 'text' : 'password'">
            <button type="button" aria-label="Tampilkan password" aria-pressed="false" x-bind:aria-pressed="shown.toString()" x-on:click="shown = ! shown" title="Tampilkan password"
                class="absolute inset-y-0 right-0 inline-flex w-11 items-center justify-center rounded-control text-muted hover:text-ink">
                {{-- x-show pada span: pada <svg> ikon tidak berganti. --}}
                <span x-show="! shown" aria-hidden="true"><x-lucide-eye class="size-5" /></span>
                <span x-show="shown" aria-hidden="true" style="display: none"><x-lucide-eye-off class="size-5" /></span>
            </button>
        </div>
    @else
        <input @if ($value !== null) value="{{ $value }}" @endif {{ $control->merge(['type' => 'text'])->class(\App\Support\FormControl::CLASSES) }}>
    @endif
</x-ui.field>
