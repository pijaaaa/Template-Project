{{-- Isi menu untuk sidebar/laci dan navbar. $dropdown: grup membuka ke bawah, bukan di dalam daftar. --}}
@foreach ($menu as $item)
    @if ($item['children'] === [])
        <x-ui.nav-item :href="$item['url']" :icon="$item['icon']" :active="$item['active']">{{ $item['label'] }}</x-ui.nav-item>
    @else
        <x-ui.nav-group :label="$item['label']" :icon="$item['icon']" :active="$item['active']" :dropdown="$dropdown">
            @foreach ($item['children'] as $child)
                <x-ui.nav-item :href="$child['url']" :icon="$child['icon']" :active="$child['active']">{{ $child['label'] }}</x-ui.nav-item>
            @endforeach
        </x-ui.nav-group>
    @endif
@endforeach
