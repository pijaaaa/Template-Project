<div class="max-w-2xl space-y-6">
    <x-ui.page-header title="Profil" :description="auth()->user()->email" />

    <x-ui.card title="Nama">
        <form wire:submit="saveName" class="space-y-4">
            <x-ui.input wire:model="name" label="Nama" autocomplete="name" required />
            <x-ui.button type="submit">Simpan nama</x-ui.button>
        </form>
    </x-ui.card>

    <x-ui.card title="Password">
        <form wire:submit="savePassword" class="space-y-4">
            <x-ui.input wire:model="current_password" type="password" label="Password saat ini" autocomplete="current-password" required />
            <x-ui.input wire:model="password" type="password" label="Password baru" hint="Minimal 8 karakter." autocomplete="new-password" required />
            <x-ui.input wire:model="password_confirmation" type="password" label="Ulangi password baru" autocomplete="new-password" required />
            <x-ui.button type="submit">Ganti password</x-ui.button>
        </form>
    </x-ui.card>

    <livewire:two-factor />

    <x-ui.card title="Tampilan">
        <p class="mb-3 text-sm text-muted">Tersimpan di akun Anda dan berlaku di perangkat mana pun.</p>
        <x-ui.theme-switcher class="w-fit" />
    </x-ui.card>
</div>
