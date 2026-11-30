@props(['name' => null, 'label' => null, 'hint' => null, 'id' => null])

@php
    [$name, $id, $control] = \App\Support\FormControl::make($attributes, $name, $id, $hint, $errors ?? null, idPerValue: true);
@endphp

<x-ui.field inline :$name :$id :$label :$hint :required="$control->get('required')">
    <span class="relative inline-flex shrink-0">
        <input type="checkbox" role="switch" {{ $control->class('peer h-6 w-11 appearance-none rounded-full border border-line-strong bg-surface-2 checked:border-button checked:bg-button disabled:cursor-not-allowed disabled:opacity-60 aria-[invalid=true]:border-danger') }}>
        {{-- Border transparan membuat bulatan tetap terlihat di mode kontras tinggi (forced colors). --}}
        <span aria-hidden="true" class="pointer-events-none absolute top-1 left-1 size-4 rounded-full border-8 border-transparent bg-line-strong transition-transform peer-checked:translate-x-5 peer-checked:bg-button-fg"></span>
    </span>
</x-ui.field>
