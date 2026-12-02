@php($canUpdate = auth()->user()->hasAccess('notifications', 'update'))

<div class="mx-auto max-w-3xl space-y-6">
    <x-ui.page-header title="Notifikasi" description="Email yang dikirim sistem." />

    @unless ($canUpdate)
        <x-ui.alert title="Anda hanya bisa melihat pengaturan ini." />
    @endunless

    <div class="space-y-6">
        <x-ui.card title="Email notifikasi">
            <form wire:submit="save" class="space-y-4">
                <x-ui.toggle wire:model="enabled" label="Kirim email notifikasi" hint="Saklar untuk seluruh sistem. Email reset password dan email uji tetap terkirim." :disabled="! $canUpdate" />

                <fieldset class="space-y-3 border-t border-line pt-4">
                    <legend class="sr-only">Saklar per modul</legend>
                    <p class="text-sm text-muted">Email terkirim hanya bila saklar di atas dan saklar modulnya sama-sama menyala.</p>
                    @foreach ($available as $key => $module)
                        <x-ui.toggle wire:key="modul-{{ $key }}" wire:model="modules.{{ $key }}" :label="$module['label']" :hint="$module['description']" :disabled="! $canUpdate" />
                    @endforeach
                </fieldset>

                @if ($canUpdate)
                    <x-ui.button type="submit">Simpan</x-ui.button>
                @endif
            </form>
        </x-ui.card>

        @if ($canUpdate)
            <x-ui.card title="Email uji">
                <div class="space-y-3">
                    <p class="text-sm text-muted">Mengirim satu email ke {{ auth()->user()->email }} dengan pengaturan SMTP saat ini.</p>
                    <x-ui.button variant="secondary" wire:click="sendTest">Kirim email uji</x-ui.button>
                </div>
            </x-ui.card>
        @endif
    </div>
</div>
