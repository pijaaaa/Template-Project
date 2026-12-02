@php
    $canUpdate = auth()->user()->hasAccess('security', 'update');
    $limits = \App\Support\SecuritySettings::LIMITS;
@endphp

<div class="mx-auto max-w-3xl space-y-6">
    <x-ui.page-header title="Keamanan" description="Perlindungan halaman login." />

    @unless ($canUpdate)
        <x-ui.alert title="Anda hanya bisa melihat pengaturan ini." />
    @endunless

    <x-ui.card>
        <form wire:submit="save" class="space-y-6">
            <section class="space-y-4">
                <h2 class="text-base font-semibold">Captcha</h2>
                <x-ui.toggle wire:model="captcha" label="Captcha di halaman login" :disabled="! $canUpdate" />
            </section>

            <section class="space-y-4 border-t border-line pt-6">
                <h2 class="text-base font-semibold">Batas login</h2>
                <x-ui.input wire:model="max_attempts" type="number" label="Batas percobaan gagal" :min="$limits['max_attempts'][0]" :max="$limits['max_attempts'][1]"
                    :hint="'Antara '.$limits['max_attempts'][0].' dan '.$limits['max_attempts'][1].'. Satu alamat IP dibatasi 4 kali angka ini.'" :disabled="! $canUpdate" required />
                <x-ui.input wire:model="lock_minutes" type="number" label="Lama kunci (menit)" :min="$limits['lock_minutes'][0]" :max="$limits['lock_minutes'][1]"
                    :hint="'Antara '.$limits['lock_minutes'][0].' dan '.$limits['lock_minutes'][1].' menit.'" :disabled="! $canUpdate" required />
            </section>

            @if ($canUpdate)
                <x-ui.button type="submit">Simpan</x-ui.button>
            @endif
        </form>
    </x-ui.card>
</div>
