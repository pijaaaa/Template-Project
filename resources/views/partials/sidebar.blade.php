@php
    // Menu statis; Fase 2 menggantinya dengan tabel menu.
    $menu = [['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'route' => 'dashboard']];

    if (app()->environment('local', 'testing') && Route::has('komponen')) {
        $menu[] = ['label' => 'Komponen', 'icon' => 'blocks', 'route' => 'komponen'];
    }
@endphp

{{-- Satu elemen untuk dua tampilan: sidebar tetap mulai lg, drawer di bawahnya (state `open` dari layout).
     visibility hanya ditransisikan saat menutup: saat membuka harus langsung `visible` agar x-trap bisa memfokus. --}}
<aside
    id="sidebar"
    x-trap.noscroll="open"
    :role="open ? 'dialog' : null"
    :aria-modal="open ? 'true' : null"
    aria-label="Menu"
    class="fixed inset-y-0 left-0 z-40 flex w-64 max-w-[85vw] flex-col gap-4 overflow-y-auto bg-sidebar p-3 text-sidebar-fg max-lg:invisible max-lg:-translate-x-full max-lg:shadow-xl"
    :class="{ 'max-lg:invisible max-lg:-translate-x-full max-lg:transition-[translate,visibility]': ! open, 'max-lg:transition-[translate]': open }"
>
    <div class="flex items-center gap-2 pl-3">
        <p class="min-w-0 flex-1 py-2 text-lg font-bold wrap-break-word">{{ config('app.name') }}</p>
        <button type="button" aria-label="Tutup menu" x-on:click="open = false" class="inline-flex size-10 shrink-0 items-center justify-center rounded-control hover:bg-sidebar-fg/10 focus-visible:outline-sidebar-fg lg:hidden">
            <x-lucide-x class="size-5" aria-hidden="true" />
        </button>
    </div>

    <nav aria-label="Menu utama" class="space-y-1">
        @foreach ($menu as $item)
            <x-ui.nav-item :href="route($item['route'])" :icon="$item['icon']" :active="request()->routeIs($item['route'])">
                {{ $item['label'] }}
            </x-ui.nav-item>
        @endforeach
    </nav>
</aside>
