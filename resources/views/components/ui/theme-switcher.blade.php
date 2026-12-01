<fieldset x-data="{ mode: window.theme.get() }" x-id="['theme']" x-on:theme-changed.window="mode = $event.detail" {{ $attributes->class('flex min-w-0 gap-1 rounded-control border border-line p-0.5') }}>
    <legend class="sr-only">Tema</legend>

    @foreach (['light' => ['Terang', 'sun'], 'dark' => ['Gelap', 'moon'], 'system' => ['Ikuti sistem', 'monitor']] as $value => [$label, $icon])
        <label title="{{ $label }}" class="relative flex min-h-9 min-w-9 cursor-pointer items-center justify-center gap-1.5 rounded-control px-2 text-sm text-muted has-checked:bg-secondary has-checked:font-semibold has-checked:text-secondary-fg has-focus-visible:outline-2 has-focus-visible:outline-focus forced-colors:has-checked:outline-2">
            <input type="radio" value="{{ $value }}" x-model="mode" :name="$id('theme')" x-on:change="window.theme.set($el.value)" class="sr-only">
            <x-dynamic-component :component="'lucide-'.$icon" class="size-4 shrink-0" aria-hidden="true" />
            <span class="sr-only md:not-sr-only">{{ $label }}</span>
        </label>
    @endforeach
</fieldset>
