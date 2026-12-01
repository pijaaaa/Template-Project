<div>
    <x-ui.card title="Autentikasi dua faktor (2FA)">
        <x-slot:actions>
            <x-ui.badge :variant="$enabled ? 'success' : 'neutral'">{{ $enabled ? 'Aktif' : 'Belum aktif' }}</x-ui.badge>
        </x-slot:actions>

        <div class="space-y-4">
            @if ($required && ! $enabled)
                <x-ui.alert variant="warning" title="Role Anda mewajibkan 2FA">Aktifkan dulu untuk membuka halaman lain.</x-ui.alert>
            @endif

            <p class="text-sm text-muted">Setelah aktif, login meminta kode dari aplikasi autentikator (misalnya Google Authenticator).</p>

            @if ($codes !== [])
                <x-ui.alert variant="warning" title="Simpan kode cadangan ini sekarang">
                    <p>Tiap kode bisa dipakai sekali bila ponsel Anda tidak tersedia. Kode tidak akan ditampilkan lagi.</p>
                    <ul class="grid gap-1 font-mono sm:grid-cols-2">
                        @foreach ($codes as $item)
                            <li>{{ $item }}</li>
                        @endforeach
                    </ul>
                </x-ui.alert>
            @endif

            @if ($secret !== null)
                <div class="space-y-3">
                    <p class="text-sm">Pindai QR ini dengan aplikasi autentikator, lalu masukkan 6 angka yang muncul.</p>
                    <div data-qr class="w-fit max-w-full rounded-control border border-line bg-qr p-3" role="img" aria-label="QR untuk aplikasi autentikator">{!! $qr !!}</div>
                    <p class="text-sm">Tidak bisa memindai? Ketik kode ini: <code class="font-mono font-semibold break-all">{{ $secret }}</code></p>
                </div>

                <form wire:submit="confirm" class="space-y-4">
                    <x-ui.input wire:model="code" label="Kode dari aplikasi" inputmode="numeric" autocomplete="one-time-code" required />
                    <x-ui.button type="submit">Konfirmasi</x-ui.button>
                </form>
            @else
                <form wire:submit="{{ $enabled ? 'regenerate' : 'enable' }}" class="space-y-4">
                    <x-ui.input wire:model="password" type="password" label="Password saat ini" id="two-factor-password" autocomplete="current-password" required />

                    <div class="flex flex-wrap gap-2">
                        <x-ui.button type="submit">{{ $enabled ? 'Buat kode cadangan baru' : 'Aktifkan 2FA' }}</x-ui.button>

                        @if ($enabled && ! $required)
                            <x-ui.button variant="danger" wire:click="disable">Matikan 2FA</x-ui.button>
                        @endif
                    </div>
                </form>
            @endif
        </div>
    </x-ui.card>
</div>
