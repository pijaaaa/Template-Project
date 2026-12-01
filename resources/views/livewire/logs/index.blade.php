@php
    $actions = \App\Models\ActivityLog::ACTIONS;

    $show = fn (mixed $value) => match (true) {
        $value === null => '(kosong)',
        is_bool($value) => $value ? 'ya' : 'tidak',
        is_array($value) => json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        default => (string) $value,
    };
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Log aktivitas" description="Siapa melakukan apa, kapan, dan dari mana. Hanya bisa dibaca." />

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <x-ui.input wire:model.live.debounce.300ms="user" type="search" label="Nama atau email user" />
        <x-ui.select wire:model.live="action" label="Aksi" placeholder="Semua aksi" :options="$actions" />
        <x-ui.select wire:model.live="module" label="Modul" placeholder="Semua modul" :options="$modules" />
        <x-ui.input wire:model.live.debounce.300ms="ip" type="search" label="Alamat IP" />
        <x-ui.input wire:model.live="from" type="date" label="Dari tanggal" />
        <x-ui.input wire:model.live="until" type="date" label="Sampai tanggal" />
    </div>

    @if ($logs->isEmpty())
        <x-ui.empty-state title="Tidak ada entri" description="Longgarkan filter untuk melihat lebih banyak." icon="history" />
    @else
        <x-ui.table label="Daftar log aktivitas">
            <x-slot:head>
                <th scope="col">Waktu</th>
                <th scope="col">User</th>
                <th scope="col">Aksi</th>
                <th scope="col">Keterangan</th>
                <th scope="col">IP</th>
                <th scope="col"><span class="sr-only">Detail</span></th>
            </x-slot:head>

            @foreach ($logs as $log)
                <tr wire:key="log-{{ $log->id }}">
                    <td class="whitespace-nowrap">{{ $log->created_at->format('d-m-Y H:i:s') }}</td>
                    <td>{{ $log->user_name ?? ($log->method === 'CLI' ? 'Sistem' : 'Tamu') }}</td>
                    <td><x-ui.badge :variant="match ($log->action) { 'deleted', 'login_failed' => 'danger', 'created' => 'success', 'updated' => 'warning', default => 'neutral' }">{{ $actions[$log->action] ?? $log->action }}</x-ui.badge></td>
                    <td class="min-w-60">{{ $log->description }}</td>
                    <td class="whitespace-nowrap">{{ $log->ip ?? '-' }}</td>
                    <td>
                        <x-ui.button variant="ghost" size="sm" wire:click="show({{ $log->id }})" aria-label="Detail: {{ $log->description }}" title="Detail">
                            <x-lucide-eye class="size-4" aria-hidden="true" />
                        </x-ui.button>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>

        {{ $logs->links() }}
    @endif

    <x-ui.modal name="log-detail" title="Detail aktivitas" class="sm:max-w-3xl">
        @if ($detail)
            <div class="space-y-4">
                <dl class="grid gap-x-4 gap-y-2 text-sm sm:grid-cols-[8rem_1fr]">
                    @foreach ([
                        'Waktu' => $detail->created_at->format('d-m-Y H:i:s'),
                        'User' => trim(($detail->user_name ?? ($detail->method === 'CLI' ? 'Sistem' : 'Tamu')).' '.($detail->user_email ? "($detail->user_email)" : '')),
                        'Aksi' => $actions[$detail->action] ?? $detail->action,
                        'Modul' => $detail->module,
                        'Keterangan' => $detail->description,
                        'Alamat IP' => $detail->ip,
                        'Metode' => $detail->method,
                        'URL' => $detail->url,
                        'Route' => $detail->route,
                        'User agent' => $detail->user_agent,
                    ] as $label => $value)
                        <dt class="font-semibold">{{ $label }}</dt>
                        <dd class="min-w-0 wrap-anywhere">{{ filled($value) ? $value : '-' }}</dd>
                    @endforeach
                </dl>

                @if ($detail->before !== null || $detail->after !== null)
                    <x-ui.table label="Perbandingan sebelum dan sesudah">
                        <x-slot:head>
                            <th scope="col">Field</th>
                            <th scope="col">Sebelum</th>
                            <th scope="col">Sesudah</th>
                        </x-slot:head>

                        @foreach (array_keys(($detail->before ?? []) + ($detail->after ?? [])) as $field)
                            <tr>
                                <th scope="row" class="align-top">{{ $field }}</th>
                                @foreach ([$detail->before, $detail->after] as $side)
                                    <td class="align-top"><span class="block max-w-xs whitespace-pre-wrap wrap-anywhere">{{ array_key_exists($field, $side ?? []) ? $show($side[$field]) : '-' }}</span></td>
                                @endforeach
                            </tr>
                        @endforeach
                    </x-ui.table>
                @endif
            </div>
        @endif
    </x-ui.modal>
</div>
