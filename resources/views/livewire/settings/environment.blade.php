@php
    $secretHint = fn (string $key) => ($filled[$key] ?? false) ? 'Sudah terisi. Kosongkan isian ini bila tidak diubah.' : 'Belum diisi.';
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Environment" description="Pengaturan di file .env. Nilai yang salah bisa membuat sistem tidak bisa dibuka." />

    <x-ui.alert variant="warning" title="Jalan darurat">
        Bila sistem tidak bisa dibuka sesudah perubahan, jalankan di server: <code class="font-mono wrap-anywhere">php scripts/env-rollback.php latest</code>
    </x-ui.alert>

    @if (! $confirmed)
        <x-confirm-password description="Halaman ini membuka pengaturan server, jadi meminta password." />
    @elseif ($error)
        <x-ui.alert variant="danger" :title="$error" />
    @else
        <x-ui.columns>
            <div class="space-y-6">
                <x-ui.card title="Aplikasi">
                    <form wire:submit="saveApp" class="space-y-4">
                        <x-ui.select wire:model="form.APP_ENV" label="APP_ENV" :options="['local' => 'local', 'staging' => 'staging', 'production' => 'production']" />
                        <x-ui.select wire:model="form.APP_DEBUG" label="APP_DEBUG" :options="['false' => 'false (disarankan di server)', 'true' => 'true (tampilkan detail error)']" />
                        <x-ui.input wire:model="form.APP_URL" label="APP_URL" required />
                        <x-ui.button type="submit">Simpan aplikasi</x-ui.button>
                    </form>
                </x-ui.card>

                <x-ui.card title="Database">
                    <form wire:submit="saveDatabase" class="space-y-4">
                        <p class="text-sm text-muted">Disimpan hanya bila tujuannya bisa dihubungi, sudah dimigrasi, dan punya Super Admin aktif. Mengganti database membuat semua user login ulang.</p>
                        <x-ui.input wire:model="form.DB_HOST" label="DB_HOST" required />
                        <x-ui.input wire:model="form.DB_PORT" label="DB_PORT" inputmode="numeric" required />
                        <x-ui.input wire:model="form.DB_DATABASE" label="DB_DATABASE" required />
                        <x-ui.input wire:model="form.DB_USERNAME" label="DB_USERNAME" autocomplete="off" required />
                        <x-ui.input wire:model="form.DB_PASSWORD" type="password" label="DB_PASSWORD" autocomplete="new-password" :hint="$secretHint('DB_PASSWORD')" />
                        <x-ui.checkbox wire:model="clear.DB_PASSWORD" label="Kosongkan DB_PASSWORD" />
                        <x-ui.button type="submit">Simpan database</x-ui.button>
                    </form>
                </x-ui.card>
            </div>

            <div class="space-y-6">
                <x-ui.card title="Email (SMTP)">
                    <form wire:submit="saveMail" class="space-y-4">
                        <x-ui.select wire:model="form.MAIL_MAILER" label="MAIL_MAILER" :options="['smtp' => 'smtp', 'log' => 'log (hanya ditulis ke storage/logs)']" />
                        <x-ui.select wire:model="form.MAIL_SCHEME" label="MAIL_SCHEME" :options="['' => 'otomatis', 'smtp' => 'smtp (STARTTLS bila tersedia)', 'smtps' => 'smtps (TLS, biasanya port 465)']" />
                        <x-ui.input wire:model="form.MAIL_HOST" label="MAIL_HOST" required />
                        <x-ui.input wire:model="form.MAIL_PORT" label="MAIL_PORT" inputmode="numeric" required />
                        <x-ui.input wire:model="form.MAIL_USERNAME" label="MAIL_USERNAME" autocomplete="off" />
                        <x-ui.input wire:model="form.MAIL_PASSWORD" type="password" label="MAIL_PASSWORD" autocomplete="new-password" :hint="$secretHint('MAIL_PASSWORD')" />
                        <x-ui.checkbox wire:model="clear.MAIL_PASSWORD" label="Kosongkan MAIL_PASSWORD" />
                        <x-ui.input wire:model="form.MAIL_FROM_ADDRESS" type="email" label="MAIL_FROM_ADDRESS" required />
                        <x-ui.input wire:model="form.MAIL_FROM_NAME" label="MAIL_FROM_NAME" hint="Nama sistem dari halaman Tampilan dipakai lebih dulu bila diisi." required />
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button type="submit">Simpan email</x-ui.button>
                            <x-ui.button variant="secondary" wire:click="testMail">Uji tanpa menyimpan</x-ui.button>
                        </div>
                    </form>
                </x-ui.card>
            </div>
        </x-ui.columns>

        <section class="space-y-3">
            <h2 class="text-base font-semibold">Riwayat perubahan</h2>

            @if ($snapshots === [])
                <x-ui.empty-state title="Belum ada riwayat" description="Setiap perubahan menyimpan isi sebelumnya di sini." icon="history" />
            @else
                <x-ui.table label="Riwayat perubahan .env">
                    <x-slot:head>
                        <th scope="col">Waktu</th>
                        <th scope="col">Oleh</th>
                        <th scope="col">Yang diubah</th>
                        <th scope="col"><span class="sr-only">Aksi</span></th>
                    </x-slot:head>

                    @foreach ($snapshots as $snapshot)
                        <tr wire:key="snapshot-{{ $snapshot['id'] }}">
                            <td class="whitespace-nowrap">{{ $snapshot['created_at'] ?: '-' }}</td>
                            <td>{{ $snapshot['actor'] ?: '-' }}</td>
                            <td class="min-w-48 wrap-anywhere">{{ implode(', ', $snapshot['keys']) ?: '-' }}</td>
                            <td>
                                <x-ui.button variant="ghost" size="sm" data-time="{{ $snapshot['created_at'] }}" aria-label="Kembalikan keadaan sebelum perubahan {{ $snapshot['created_at'] }}"
                                    x-on:click="if (await ui.confirm({ title: 'Kembalikan pengaturan?', text: 'Nilai akan kembali seperti sebelum perubahan ' + $el.dataset.time + '.', confirmText: 'Kembalikan', danger: true })) $wire.rollback('{{ $snapshot['id'] }}')">
                                    Kembalikan
                                </x-ui.button>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </section>
    @endif
</div>
