@props(['name' => null, 'label' => null, 'hint' => null, 'id' => null])

@php
    [$name, $id, $control] = \App\Support\FormControl::make($attributes, $name, $id, $hint, $errors ?? null);
@endphp

<x-ui.field :$name :$id :$label :$hint :required="$control->get('required')">
    <input type="file" {{ $control->class([
        \App\Support\FormControl::CLASSES,
        'file:mr-3 file:rounded-control file:border-0 file:bg-secondary file:px-3 file:py-0.5 file:font-medium file:text-secondary-fg',
    ]) }}>
</x-ui.field>
