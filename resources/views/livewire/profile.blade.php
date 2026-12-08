<div class="mx-auto max-w-3xl space-y-6">
    <x-ui.page-header title="Profil" :description="auth()->user()->email" />

    <div class="space-y-6">
        <x-ui.card title="Nama">
            <form wire:submit="saveName" class="space-y-4">
                <x-ui.input wire:model="name" label="Nama" autocomplete="name" required />
                <x-ui.button type="submit">Simpan nama</x-ui.button>
            </form>
        </x-ui.card>

        <x-ui.card title="Email">
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <span class="min-w-0 break-all text-sm">{{ auth()->user()->email }}</span>
                @if (auth()->user()->hasVerifiedEmail())
                    <x-ui.badge variant="success">Terverifikasi</x-ui.badge>
                @else
                    <x-ui.badge variant="warning">Belum terverifikasi</x-ui.badge>
                    <x-ui.button type="button" variant="secondary" size="sm" wire:click="sendVerification">Kirim ulang link</x-ui.button>
                @endif
            </div>
            <form wire:submit="saveEmail" class="space-y-4">
                <x-ui.input wire:model="new_email" type="email" label="Email baru" hint="Link konfirmasi dikirim ke alamat baru." autocomplete="email" required />
                <x-ui.input wire:model="email_password" type="password" label="Password saat ini" autocomplete="current-password" required />
                <x-ui.button type="submit">Ganti email</x-ui.button>
            </form>
        </x-ui.card>

        <x-ui.card title="Password">
            <form wire:submit="savePassword" class="space-y-4">
                <x-ui.input wire:model="current_password" type="password" label="Password saat ini" autocomplete="current-password" required />
                <x-ui.input wire:model="password" type="password" label="Password baru" hint="Minimal 8 karakter dengan huruf besar, huruf kecil, angka, dan simbol." autocomplete="new-password" required meter />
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
</div>
