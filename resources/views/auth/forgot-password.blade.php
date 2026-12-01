<x-layouts::guest title="Lupa password">
    <div class="space-y-6">
        <div class="space-y-1">
            <h1 class="text-2xl font-bold">Lupa password</h1>
            <p class="text-sm text-muted">Masukkan email akun Anda. Link untuk membuat password baru dikirim ke sana.</p>
        </div>

        @if (session('status'))
            <x-ui.alert variant="success" :title="session('status')" />
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
            @csrf
            <x-ui.input name="email" type="email" label="Email" :value="is_string(old('email')) ? old('email') : ''" autocomplete="username" required autofocus />
            <x-ui.button type="submit" class="w-full">Kirim link</x-ui.button>
        </form>

        <p class="text-sm"><a href="{{ route('login') }}" class="font-medium text-primary underline">Kembali ke halaman masuk</a></p>
    </div>
</x-layouts::guest>
