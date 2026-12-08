{{-- value dijadikan prop agar selalu di-escape tepat sekali. --}}
{{-- reveal: tombol mata untuk melihat password yang diketik. --}}
{{-- meter: indikator kekuatan password baru (petunjuk saja, server yang memutuskan). --}}
@props(['name' => null, 'label' => null, 'hint' => null, 'id' => null, 'value' => null, 'reveal' => false, 'meter' => false])

@php
    [$name, $id, $control] = \App\Support\FormControl::make($attributes, $name, $id, $hint, $errors ?? null);
    $model = $attributes->whereStartsWith('wire:model')->first();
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

    @if ($meter)
        {{-- wire:model dibaca dari $wire agar ikut kosong saat server mereset form; form biasa lewat event input. --}}
        <div data-password-meter role="status" class="text-sm" x-data="{ value: '', common: {{ \Illuminate\Support\Js::from(\App\Providers\AppServiceProvider::COMMON_PASSWORDS) }}, get result() { return window.passwordStrength(this.value, this.common) } }"
            @if ($model) x-effect="value = $wire.{{ $model }} ?? ''" @else x-init="$el.previousElementSibling.addEventListener('input', (event) => value = event.target.value)" @endif>
            <template x-if="value">
                <p>
                    <span class="font-medium" x-bind:class="{ 'text-success': result.level === 'Kuat', 'text-warning': result.level === 'Kurang', 'text-danger': result.level === 'Lemah' }" x-text="'Kekuatan: ' + result.level"></span>
                    <span class="text-muted" x-show="result.missing.length" x-text="'. Belum ada: ' + result.missing.join(', ') + '.'"></span>
                </p>
            </template>
        </div>
    @endif
</x-ui.field>
