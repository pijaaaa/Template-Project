{{-- value dijadikan prop agar selalu di-escape tepat sekali. --}}
@props(['name' => null, 'label' => null, 'hint' => null, 'id' => null, 'value' => null])

@php
    [$name, $id, $control] = \App\Support\FormControl::make($attributes, $name, $id, $hint, $errors ?? null);
@endphp

<x-ui.field :$name :$id :$label :$hint :required="$control->get('required')">
    <input @if ($value !== null) value="{{ $value }}" @endif {{ $control->merge(['type' => 'text'])->class(\App\Support\FormControl::CLASSES) }}>
</x-ui.field>
