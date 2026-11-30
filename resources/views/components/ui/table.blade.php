@props(['label' => null])

{{-- tabindex: area gulir harus bisa digeser dengan keyboard. relative: elemen sr-only tidak melebarkan halaman. --}}
<div tabindex="0" {{ $attributes->merge(['role' => 'region', 'aria-label' => $label ?: 'Tabel data'])->class('relative min-w-0 wrap-normal overflow-x-auto rounded-card border border-line bg-surface') }}>
    {{-- :where() tanpa spesifisitas agar kelas pada sel menang; `>` menjaga tabel bersarang tidak ikut. --}}
    <table class="w-full text-left text-sm [:where(&>*>tr>*)]:px-4 [:where(&>*>tr>*)]:py-3 [:where(&>*>tr>th)]:font-semibold">
        @isset($head)
            <thead class="bg-surface-2">
                <tr>{{ $head }}</tr>
            </thead>
        @endisset
        <tbody class="divide-y divide-line">{{ $slot }}</tbody>
    </table>
</div>
