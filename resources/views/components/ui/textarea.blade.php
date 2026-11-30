@props(['name' => null, 'label' => null, 'hint' => null, 'id' => null])

@php
    [$name, $id, $control] = \App\Support\FormControl::make($attributes, $name, $id, $hint, $errors ?? null);
@endphp

<x-ui.field :$name :$id :$label :$hint :required="$control->get('required')">
    <textarea {{ $control->merge(['rows' => 4])->class(\App\Support\FormControl::CLASSES) }}>{{ $slot }}</textarea>
</x-ui.field>
