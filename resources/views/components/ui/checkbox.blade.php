@props(['name' => null, 'label' => null, 'hint' => null, 'id' => null])

@php
    [$name, $id, $control] = \App\Support\FormControl::make($attributes, $name, $id, $hint, $errors ?? null, idPerValue: true);
@endphp

<x-ui.field inline :$name :$id :$label :$hint :required="$control->get('required')">
    <input type="checkbox" {{ $control->class('size-5 shrink-0 accent-button disabled:cursor-not-allowed') }}>
</x-ui.field>
