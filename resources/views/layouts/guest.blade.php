<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="antialiased">
        <div class="flex min-h-dvh">
            <div class="hidden w-2/5 max-w-lg shrink-0 flex-col justify-center bg-sidebar p-12 text-sidebar-fg lg:flex">
                @include('partials.logo', ['class' => 'mb-6 max-h-24 max-w-full self-start'])
                <p class="text-3xl font-bold wrap-break-word">{{ config('app.name') }}</p>
            </div>

            <div class="flex min-w-0 flex-1 flex-col">
                <div class="flex justify-end p-4">
                    <x-ui.theme-switcher />
                </div>

                <main class="flex flex-1 flex-col justify-center px-4 pb-12 sm:px-12">
                    <div class="w-full max-w-sm space-y-6">
                        {{-- Panel kiri hilang di bawah lg, jadi nama aplikasi dipindah ke sini. --}}
                        @include('partials.logo', ['class' => 'max-h-16 max-w-48 lg:hidden'])
                        <p class="text-lg font-bold wrap-break-word lg:hidden">{{ config('app.name') }}</p>
                        {{ $slot }}
                    </div>
                </main>
            </div>
        </div>

        @livewireScripts
    </body>
</html>
