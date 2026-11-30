<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="antialiased">
        <a href="#konten" class="sr-only rounded-control bg-button text-sm font-semibold text-button-fg focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:px-4 focus:py-2">Lewati ke konten</a>

        <div
            x-data="{ open: false }"
            x-on:keydown.escape.window="open = false"
            x-on:resize.window="if (window.matchMedia('(min-width: 64rem)').matches) open = false"
        >
            <div x-show="open" x-cloak x-on:click="open = false" aria-hidden="true" class="fixed inset-0 z-30 bg-sidebar/70 lg:hidden"></div>

            @include('partials.sidebar')

            <div class="flex min-h-dvh min-w-0 flex-col lg:pl-64">
                <header class="flex items-center gap-3 border-b border-line bg-surface px-4 py-2 sm:px-6">
                    <button type="button" aria-label="Buka menu" aria-controls="sidebar" aria-expanded="false" :aria-expanded="open" x-on:click="open = true" class="inline-flex size-10 shrink-0 items-center justify-center rounded-control hover:bg-surface-2 lg:hidden">
                        <x-lucide-menu class="size-5" aria-hidden="true" />
                    </button>
                    <x-ui.theme-switcher class="ml-auto" />
                </header>

                <main id="konten" tabindex="-1" class="min-w-0 flex-1 space-y-6 p-4 sm:p-6">
                    {{ $slot }}
                </main>
            </div>
        </div>

        @livewireScripts
    </body>
</html>
