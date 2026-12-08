{{-- Template navbar, mulai lg; di bawahnya laci dari partials.sidebar. Menu yang banyak membungkus ke baris baru. --}}
<div class="relative z-20 hidden items-center gap-4 bg-sidebar px-6 py-2 text-sidebar-fg lg:flex">
    <div class="flex max-w-64 shrink-0 items-center gap-2">
        @include('partials.logo', ['class' => 'max-h-10 max-w-16 shrink-0'])
        <p class="min-w-0 text-lg font-bold wrap-break-word">{{ config('app.name') }}</p>
    </div>

    <nav aria-label="Menu utama" class="flex min-w-0 flex-1 flex-wrap items-center gap-1">
        @include('partials.menu', ['dropdown' => true])
    </nav>
</div>
