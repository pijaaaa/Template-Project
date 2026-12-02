@php
    $size = fn (int $bytes) => $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', '.').' MB' : number_format(max($bytes, 0) / 1024, 1, ',', '.').' KB';
@endphp

<div class="space-y-6" @if ($running) wire:poll.5s @endif>
    <x-ui.page-header title="Backup" description="Salinan penuh database. File unggahan dan kunci enkripsi tidak termasuk.">
        <x-slot:actions>
            <x-ui.button wire:click="create" :disabled="$running">
                <x-lucide-database-backup class="size-4" aria-hidden="true" /> {{ $running ? 'Sedang berjalan' : 'Buat backup' }}
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mx-auto max-w-3xl space-y-6">
        @unless ($confirmed)
            <x-confirm-password description="File backup berisi seluruh data, jadi mengunduh, menghapus, dan mengubah jadwalnya meminta password." />
        @endunless

        <x-ui.card title="Jadwal dan penyimpanan">
            <form wire:submit="saveSettings" class="space-y-4">
                <x-ui.select wire:model="schedule" label="Jadwal" :options="\App\Support\BackupSettings::SCHEDULES" :disabled="! $confirmed" />
                <x-ui.input wire:model="time" type="time" label="Jam" hint="Menurut zona waktu aplikasi ({{ config('app.timezone') }}). Butuh scheduler dan queue worker yang hidup." :disabled="! $confirmed" required />
                <x-ui.input wire:model="keep" type="number" label="Backup yang disimpan" :min="\App\Support\BackupSettings::KEEP[0]" :max="\App\Support\BackupSettings::KEEP[1]" hint="Yang lebih lama dihapus otomatis." :disabled="! $confirmed" required />
                @if ($confirmed)
                    <x-ui.button type="submit">Simpan</x-ui.button>
                @else
                    <p class="text-sm text-muted">Masukkan password pada kartu konfirmasi untuk mengubahnya.</p>
                @endif
            </form>
        </x-ui.card>
    </div>

    @if ($backups->isEmpty())
        <x-ui.empty-state title="Belum ada backup" description="Buat yang pertama atau atur jadwalnya." icon="database-backup" />
    @else
        <x-ui.table label="Daftar backup">
            <x-slot:head>
                <th scope="col">Waktu</th>
                <th scope="col">File</th>
                <th scope="col">Ukuran</th>
                <th scope="col">Status</th>
                <th scope="col">Pembuat</th>
                <th scope="col"><span class="sr-only">Aksi</span></th>
            </x-slot:head>

            @foreach ($backups as $backup)
                <tr wire:key="backup-{{ $backup->id }}">
                    <td class="whitespace-nowrap">{{ $backup->created_at->format('d-m-Y H:i') }}</td>
                    <td class="min-w-56 wrap-anywhere">{{ $backup->filename }}</td>
                    <td class="whitespace-nowrap">{{ $backup->status === 'success' ? $size($backup->size) : '-' }}</td>
                    <td class="min-w-40">
                        <x-ui.badge :variant="match ($backup->status) { 'success' => 'success', 'failed' => 'danger', default => 'warning' }">{{ \App\Models\Backup::STATUSES[$backup->status] ?? $backup->status }}</x-ui.badge>
                        @if ($backup->error)
                            <span class="mt-1 block text-xs text-muted wrap-anywhere">{{ $backup->error }}</span>
                        @endif
                    </td>
                    <td>{{ $backup->source === 'schedule' ? 'Jadwal' : ($backup->user_name ?? 'Terminal') }}</td>
                    <td>
                        <div class="flex justify-end gap-1">
                            @if ($confirmed && $backup->status === 'success')
                                <x-ui.button variant="ghost" size="sm" :href="route('backups.download', $backup->id)" aria-label="Unduh {{ $backup->filename }}" title="Unduh">
                                    <x-lucide-download class="size-4" aria-hidden="true" />
                                </x-ui.button>
                            @endif

                            @if ($confirmed && $backup->status !== 'running')
                                <x-ui.button variant="ghost" size="sm" data-name="{{ $backup->filename }}" aria-label="Hapus {{ $backup->filename }}" title="Hapus"
                                    x-on:click="if (await ui.confirm({ title: 'Hapus backup?', text: $el.dataset.name + ' akan dihapus permanen.', confirmText: 'Hapus', danger: true })) $wire.delete({{ $backup->id }})">
                                    <x-lucide-trash-2 class="size-4 text-danger" aria-hidden="true" />
                                </x-ui.button>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>

        {{ $backups->links() }}
    @endif
</div>
