<x-layouts::guest title="Masuk">
    <div class="space-y-6">
        <div class="space-y-1">
            <h1 class="text-2xl font-bold">Masuk</h1>
            <p class="text-sm text-muted">Gunakan akun yang diberikan administrator.</p>
        </div>

        @if (session('status'))
            <x-ui.alert variant="success" :title="session('status')" />
        @endif

        @if (\App\Support\Maintenance::active())
            <x-ui.alert variant="warning" :title="\App\Support\Maintenance::LOGIN_MESSAGE" />
        @endif

        @if (request()->boolean('nonaktif'))
            <x-ui.alert variant="danger" title="Akun Anda nonaktif." />
        @endif

        <form method="POST" action="{{ route('login') }}" class="space-y-4">
            @csrf
            <x-ui.input name="email" type="email" label="Email" :value="is_string(old('email')) ? old('email') : ''" autocomplete="username" required autofocus />
            <x-ui.input name="password" type="password" label="Password" autocomplete="current-password" required reveal />

            @if (\App\Support\SecuritySettings::captcha())
                <div class="space-y-2" x-data="{ src: '{{ url('/captcha/default') }}?' + Date.now() }">
                    <div class="flex flex-wrap items-center gap-2">
                        {{-- src awal dari server agar gambar tampil tanpa JavaScript. --}}
                        <img src="{{ url('/captcha/default') }}?{{ random_int(100000, 999999) }}" :src="src" alt="Kode gambar yang harus diketik" width="160" height="46" class="rounded-control border border-line">
                        <x-ui.button variant="ghost" size="sm" x-on:click="src = '{{ url('/captcha/default') }}?' + Date.now()">
                            <x-lucide-refresh-cw class="size-4" aria-hidden="true" /> Ganti gambar
                        </x-ui.button>
                    </div>
                    <x-ui.input name="captcha" label="Ketik kode pada gambar" autocomplete="off" spellcheck="false" required />
                </div>
            @endif

            <x-ui.button type="submit" class="w-full">Masuk</x-ui.button>
        </form>

        <p class="text-sm"><a href="{{ route('password.request') }}" class="font-medium text-primary underline">Lupa password?</a></p>
    </div>
</x-layouts::guest>
