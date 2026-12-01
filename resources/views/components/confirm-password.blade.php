@props(['description'])

<x-ui.card title="Konfirmasi password">
    <form wire:submit="confirmPassword" class="space-y-4">
        <p class="text-sm text-muted">{{ $description }} Berlaku {{ \App\Support\SensitiveAccess::MINUTES }} menit.</p>
        <x-ui.input wire:model="currentPassword" type="password" label="Password Anda" autocomplete="current-password" required />
        <x-ui.button type="submit">Konfirmasi</x-ui.button>
    </form>
</x-ui.card>
