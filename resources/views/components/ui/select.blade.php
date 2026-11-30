@props(['name' => null, 'label' => null, 'hint' => null, 'id' => null, 'options' => [], 'placeholder' => null])

@php
    [$name, $id, $control] = \App\Support\FormControl::make($attributes, $name, $id, $hint, $errors ?? null);
@endphp

<x-ui.field :$name :$id :$label :$hint :required="$control->get('required')">
    <select {{ $control->class(\App\Support\FormControl::CLASSES) }}>
        @if (filled($placeholder))
            <option value="">{{ $placeholder }}</option>
        @endif
        @forelse ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
        @empty
            {{ $slot }}
        @endforelse
    </select>
</x-ui.field>
