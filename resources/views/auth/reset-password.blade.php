<x-layouts::guest title="Password baru">
    <div class="space-y-6">
        <div class="space-y-1">
            <h1 class="text-2xl font-bold">Password baru</h1>
            <p class="text-sm text-muted">Minimal 8 karakter dengan huruf besar, huruf kecil, angka, dan simbol.</p>
        </div>

        <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $request->route('token') }}">
            <x-ui.input name="email" type="email" label="Email" :value="is_string(old('email', $request->query('email'))) ? old('email', $request->query('email')) : ''" autocomplete="username" required />
            <x-ui.input name="password" type="password" label="Password baru" autocomplete="new-password" required autofocus meter />
            <x-ui.input name="password_confirmation" type="password" label="Ulangi password baru" autocomplete="new-password" required />
            <x-ui.button type="submit" class="w-full">Simpan password</x-ui.button>
        </form>

        <p class="text-sm"><a href="{{ route('password.request') }}" class="font-medium text-primary underline">Minta link baru</a></p>
    </div>
</x-layouts::guest>
