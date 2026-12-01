@php
    $events = \App\Models\LoginHistory::EVENTS;
    $waktu = fn (?string $value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d-m-Y H:i') : '-';
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Sesi login" description="Sesi yang sedang aktif dan riwayat login. Hanya bisa dibaca." />

    <dl class="grid gap-3 sm:grid-cols-2">
        <x-ui.card>
            <dt class="text-sm text-muted">Sesi aktif</dt>
            <dd class="text-2xl font-bold">{{ $activeTotal }}</dd>
        </x-ui.card>
        <x-ui.card>
            <dt class="text-sm text-muted">Gagal login</dt>
            <dd class="text-2xl font-bold">{{ $failedTotal }}</dd>
        </x-ui.card>
    </dl>

    <section class="space-y-3">
        <h2 class="text-base font-semibold">Sesi aktif</h2>

        @if ($sessions->isEmpty())
            <x-ui.empty-state title="Tidak ada sesi aktif" icon="monitor-smartphone" />
        @else
            <x-ui.table label="Daftar sesi aktif">
                <x-slot:head>
                    <th scope="col">User</th>
                    <th scope="col">Terakhir login</th>
                    <th scope="col">Aktivitas terakhir</th>
                    <th scope="col">Browser</th>
                    <th scope="col">Sistem operasi</th>
                    <th scope="col">IP</th>
                </x-slot:head>

                @foreach ($sessions as $session)
                    @php($agent = \App\Support\UserAgent::describe($session->user_agent))
                    <tr wire:key="sesi-{{ $loop->index }}">
                        <td><span class="font-medium">{{ $session->name }}</span> <span class="block text-muted">{{ $session->email }}</span></td>
                        <td class="whitespace-nowrap">{{ $waktu($session->last_login) }}</td>
                        <td class="whitespace-nowrap">{{ \Illuminate\Support\Carbon::createFromTimestamp($session->last_activity, config('app.timezone'))->format('d-m-Y H:i') }}</td>
                        <td>{{ $agent['browser'] }}</td>
                        <td>{{ $agent['os'] }}</td>
                        <td class="whitespace-nowrap">{{ $session->ip_address ?? '-' }}</td>
                    </tr>
                @endforeach
            </x-ui.table>

            {{ $sessions->links() }}
        @endif
    </section>

    <section class="space-y-3">
        <h2 class="text-base font-semibold">Ringkasan per user</h2>

        <x-ui.table label="Ringkasan per user">
            <x-slot:head>
                <th scope="col">User</th>
                <th scope="col">Sesi aktif</th>
                <th scope="col">Gagal login</th>
                <th scope="col">Terakhir login</th>
            </x-slot:head>

            @foreach ($users as $row)
                <tr wire:key="user-{{ $row->id }}">
                    <td><span class="font-medium">{{ $row->name }}</span> <span class="block text-muted">{{ $row->email }}</span></td>
                    <td>{{ $row->active_sessions }}</td>
                    <td>{{ $row->failed_logins }}</td>
                    <td class="whitespace-nowrap">{{ $waktu($row->last_login) }}</td>
                </tr>
            @endforeach
        </x-ui.table>

        {{ $users->links() }}
    </section>

    <section class="space-y-3">
        <h2 class="text-base font-semibold">Riwayat login</h2>

        <div class="grid gap-3 sm:grid-cols-2">
            <x-ui.input wire:model.live.debounce.300ms="user" type="search" label="Nama atau email" />
            <x-ui.select wire:model.live="event" label="Jenis" placeholder="Semua jenis" :options="$events" />
        </div>

        @if ($history->isEmpty())
            <x-ui.empty-state title="Tidak ada riwayat" description="Longgarkan filter untuk melihat lebih banyak." icon="history" />
        @else
            <x-ui.table label="Riwayat login">
                <x-slot:head>
                    <th scope="col">Waktu</th>
                    <th scope="col">Email</th>
                    <th scope="col">Jenis</th>
                    <th scope="col">Browser</th>
                    <th scope="col">Sistem operasi</th>
                    <th scope="col">IP</th>
                </x-slot:head>

                @foreach ($history as $entry)
                    @php($agent = \App\Support\UserAgent::describe($entry->user_agent))
                    <tr wire:key="riwayat-{{ $entry->id }}">
                        <td class="whitespace-nowrap">{{ $entry->created_at->format('d-m-Y H:i:s') }}</td>
                        <td class="min-w-56 wrap-anywhere">{{ $entry->email ?: '-' }}</td>
                        <td><x-ui.badge :variant="match ($entry->event) { 'failed' => 'danger', 'success' => 'success', default => 'neutral' }">{{ $events[$entry->event] ?? $entry->event }}</x-ui.badge></td>
                        <td>{{ $agent['browser'] }}</td>
                        <td>{{ $agent['os'] }}</td>
                        <td class="whitespace-nowrap">{{ $entry->ip ?? '-' }}</td>
                    </tr>
                @endforeach
            </x-ui.table>

            {{ $history->links() }}
        @endif
    </section>
</div>
