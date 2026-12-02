<div class="mx-auto max-w-3xl space-y-6">
    <x-ui.page-header title="Maintenance" description="Menutup sistem untuk semua orang kecuali Super Admin." />

    <x-ui.card title="Mode maintenance">
        <x-slot:actions>
            <x-ui.badge :variant="$active ? 'warning' : 'neutral'">{{ $active ? 'Aktif' : 'Mati' }}</x-ui.badge>
        </x-slot:actions>

        <div class="space-y-4">
            <p class="text-sm text-muted">Saat aktif, user lain (termasuk yang sudah login) melihat halaman pemeliharaan dan tidak bisa masuk.</p>

            @if ($active)
                <x-ui.button wire:click="deactivate">Matikan mode maintenance</x-ui.button>
            @else
                <x-ui.button variant="danger"
                    x-on:click="if (await ui.confirm({ title: 'Aktifkan mode maintenance?', text: 'Semua user selain Super Admin tidak bisa memakai sistem sampai dimatikan.', confirmText: 'Aktifkan', danger: true })) $wire.activate()">
                    Aktifkan mode maintenance
                </x-ui.button>
            @endif

            <div class="space-y-2 border-t border-line pt-4">
                <h3 class="text-sm font-semibold">Darurat</h3>
                <p class="text-sm text-muted">Bila terkunci, matikan dari server dengan <code class="font-mono">php artisan maintenance:off</code>.</p>
            </div>
        </div>
    </x-ui.card>
</div>
