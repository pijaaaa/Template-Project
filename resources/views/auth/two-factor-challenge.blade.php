<x-layouts::guest title="Kode 2FA">
    <div class="space-y-6">
        <div class="space-y-1">
            <h1 class="text-2xl font-bold">Kode 2FA</h1>
            <p class="text-sm text-muted">Masukkan 6 angka dari aplikasi autentikator Anda.</p>
        </div>

        <form method="POST" action="{{ route('two-factor.login.store') }}" class="space-y-4">
            @csrf
            <x-ui.input name="code" label="Kode dari aplikasi" inputmode="numeric" autocomplete="one-time-code" autofocus />

            <details class="space-y-3" @if ($errors->has('recovery_code')) open @endif>
                <summary class="cursor-pointer text-sm font-medium text-primary underline">Pakai kode cadangan</summary>
                <div class="pt-3">
                    <x-ui.input name="recovery_code" label="Kode cadangan" hint="Dipakai bila aplikasi autentikator tidak tersedia." autocomplete="off" spellcheck="false" />
                </div>
            </details>

            <x-ui.button type="submit" class="w-full">Verifikasi</x-ui.button>
        </form>

        <p class="text-sm"><a href="{{ route('login') }}" class="font-medium text-primary underline">Kembali ke login</a></p>
    </div>
</x-layouts::guest>
