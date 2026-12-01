<x-layouts::guest title="Pemeliharaan">
    <div class="space-y-6">
        <div class="space-y-1">
            <h1 class="text-2xl font-bold">Sistem sedang dalam pemeliharaan</h1>
            <p class="text-sm text-muted">Silakan coba lagi beberapa saat lagi.</p>
        </div>

        @auth
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <x-ui.button type="submit" variant="secondary" class="w-full">Keluar</x-ui.button>
            </form>
        @else
            <p class="text-sm"><a href="{{ route('login') }}" class="font-medium text-primary underline">Masuk sebagai administrator</a></p>
        @endauth
    </div>
</x-layouts::guest>
