<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="antialiased">
        <a href="#konten" class="sr-only rounded-control bg-button text-sm font-semibold text-button-fg focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:px-4 focus:py-2">Lewati ke konten</a>

        @php
            $layout = \App\Support\Brand::layout();
            $menu = \App\Support\Navigation::current();
        @endphp

        <div
            data-layout="{{ $layout }}"
            x-data="{ open: false }"
            x-on:keydown.escape.window="open = false"
            x-on:resize.window="if (window.matchMedia('(min-width: 64rem)').matches) open = false"
        >
            <div x-show="open" x-cloak x-on:click="open = false" aria-hidden="true" class="fixed inset-0 z-30 bg-sidebar/70 lg:hidden"></div>

            @include('partials.sidebar')

            <div class="flex min-h-dvh min-w-0 flex-col {{ ['sidebar' => 'lg:pl-64', 'ringkas' => 'lg:pl-18', 'mengambang' => 'lg:pl-70'][$layout] ?? '' }}">
                @if ($layout === 'navbar')
                    @include('partials.navbar')
                @endif

                <header class="flex flex-wrap items-center gap-3 border-b border-line bg-surface px-4 py-2 sm:px-6">
                    <button type="button" aria-label="Buka menu" aria-controls="sidebar" aria-expanded="false" :aria-expanded="open" x-on:click="open = true" class="inline-flex size-10 shrink-0 items-center justify-center rounded-control hover:bg-surface-2 lg:hidden">
                        <x-lucide-menu class="size-5" aria-hidden="true" />
                    </button>
                    <x-ui.theme-switcher class="ml-auto" />

                    @auth
                        <span class="hidden max-w-40 truncate text-sm font-medium sm:block" title="{{ auth()->user()->name }}">{{ auth()->user()->name }}</span>

                        @if (Route::has('profile'))
                            <a href="{{ route('profile') }}" wire:navigate aria-label="Profil" title="Profil" class="inline-flex size-10 shrink-0 items-center justify-center rounded-control hover:bg-surface-2">
                                <x-lucide-circle-user class="size-5" aria-hidden="true" />
                            </a>
                        @endif

                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" title="Keluar" class="inline-flex min-h-10 min-w-10 items-center justify-center gap-2 rounded-control px-2 text-sm font-medium hover:bg-surface-2">
                                <x-lucide-log-out class="size-5" aria-hidden="true" />
                                <span class="max-sm:sr-only">Keluar</span>
                            </button>
                        </form>
                    @endauth
                </header>

                <main id="konten" tabindex="-1" class="min-w-0 flex-1 space-y-6 p-4 sm:p-6">
                    @if (\App\Support\Maintenance::active())
                        <x-ui.alert variant="warning" title="Mode maintenance aktif">Hanya Super Admin yang bisa memakai sistem.</x-ui.alert>
                    @endif

                    {{ $slot }}
                </main>
            </div>
        </div>

        {{-- Pesan dari halaman sebelumnya (redirect); dihapus agar tidak muncul lagi saat tombol Back. --}}
        @if (session('toast'))
            <div x-data data-message="{{ session('toast') }}" x-init="ui.toast($el.dataset.message); $el.remove()"></div>
        @endif

        @livewireScripts
    </body>
</html>
