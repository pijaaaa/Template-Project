<x-layouts::guest title="Masuk">
    <div class="space-y-6">
        <div class="space-y-1">
            <h1 class="text-2xl font-bold">Masuk</h1>
            <p class="text-sm text-muted">Gunakan akun yang diberikan administrator.</p>
        </div>

        @if (request()->boolean('nonaktif'))
            <x-ui.alert variant="danger" title="Akun Anda nonaktif." />
        @endif

        <form method="POST" action="{{ route('login') }}" class="space-y-4">
            @csrf
            <x-ui.input name="email" type="email" label="Email" :value="is_string(old('email')) ? old('email') : ''" autocomplete="username" required autofocus />
            <x-ui.input name="password" type="password" label="Password" autocomplete="current-password" required />
            <x-ui.button type="submit" class="w-full">Masuk</x-ui.button>
        </form>
    </div>
</x-layouts::guest>
