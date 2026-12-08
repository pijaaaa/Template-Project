@php
    $events = \App\Models\LoginHistory::EVENTS;
    $waktu = fn (?string $value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d-m-Y H:i') : '-';
    $aktivitas = fn (int $value) => \Illuminate\Support\Carbon::createFromTimestamp($value, config('app.timezone'))->format('d-m-Y H:i');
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
                    <th scope="col">Aksi</th>
                </x-slot:head>

                @foreach ($sessions as $session)
                    @php($agent = \App\Support\UserAgent::describe($session->user_agent))
                    <tr wire:key="sesi-{{ $loop->index }}">
                        <td><span class="font-medium">{{ $session->name }}</span> <span class="block text-muted">{{ $session->email }}</span></td>
                        <td class="whitespace-nowrap">{{ $waktu($session->last_login) }}</td>
                        <td class="whitespace-nowrap">{{ $aktivitas($session->last_activity) }}</td>
                        <td>{{ $agent['browser'] }}</td>
                        <td>{{ $agent['os'] }}</td>
                        <td class="whitespace-nowrap">{{ $session->ip_address ?? '-' }}</td>
                        <td><x-ui.button variant="ghost" size="sm" wire:click="detail({{ $session->user_id }})" aria-label="Detail {{ $session->name }}">Detail</x-ui.button></td>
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
                <th scope="col">Aksi</th>
            </x-slot:head>

            @foreach ($users as $row)
                <tr wire:key="user-{{ $row->id }}">
                    <td><span class="font-medium">{{ $row->name }}</span> <span class="block text-muted">{{ $row->email }}</span></td>
                    <td>{{ $row->active_sessions }}</td>
                    <td>{{ $row->failed_logins }}</td>
                    <td class="whitespace-nowrap">{{ $waktu($row->last_login) }}</td>
                    <td><x-ui.button variant="ghost" size="sm" wire:click="detail({{ $row->id }})" aria-label="Detail {{ $row->name }}">Detail</x-ui.button></td>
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

    <x-ui.modal name="user-detail" title="Detail user">
        @if ($detail)
            @php($akun = $detail['user'])
            <div class="space-y-4 text-sm">
                <dl class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div><dt class="text-muted">Nama</dt><dd class="font-medium">{{ $akun->name }}</dd></div>
                    <div>
                        <dt class="text-muted">Email</dt>
                        <dd class="wrap-anywhere">{{ $akun->email }} <x-ui.badge :variant="$akun->hasVerifiedEmail() ? 'success' : 'neutral'">{{ $akun->hasVerifiedEmail() ? 'Terverifikasi' : 'Belum terverifikasi' }}</x-ui.badge></dd>
                    </div>
                    <div><dt class="text-muted">Role</dt><dd>{{ $akun->role->name }}</dd></div>
                    <div><dt class="text-muted">Status akun</dt><dd>{{ $akun->is_active ? 'Aktif' : 'Nonaktif' }}</dd></div>
                    <div><dt class="text-muted">2FA</dt><dd>{{ $akun->hasEnabledTwoFactorAuthentication() ? 'Aktif' : 'Tidak aktif' }}</dd></div>
                    <div><dt class="text-muted">Terakhir login</dt><dd>{{ $waktu($detail['lastLogin']) }}</dd></div>
                    <div><dt class="text-muted">Gagal login</dt><dd>{{ $detail['failed'] }}</dd></div>
                </dl>

                <div>
                    <h3 class="font-semibold">Sesi aktif</h3>
                    <ul class="divide-y divide-line">
                        @forelse ($detail['sessions'] as $session)
                            @php($agent = \App\Support\UserAgent::describe($session->user_agent))
                            <li class="py-2">{{ $agent['browser'] }}, {{ $agent['os'] }} <span class="block text-muted">IP {{ $session->ip_address ?? '-' }}, aktivitas terakhir {{ $aktivitas($session->last_activity) }}</span></li>
                        @empty
                            <li class="py-2 text-muted">Tidak ada sesi aktif</li>
                        @endforelse
                    </ul>
                </div>

                <div>
                    <h3 class="font-semibold">5 riwayat login terakhir</h3>
                    <ul class="divide-y divide-line">
                        @forelse ($detail['history'] as $entry)
                            @php($agent = \App\Support\UserAgent::describe($entry->user_agent))
                            <li class="py-2">{{ $entry->created_at->format('d-m-Y H:i:s') }}: {{ $events[$entry->event] ?? $entry->event }} <span class="block text-muted">{{ $agent['browser'] }}, {{ $agent['os'] }}, IP {{ $entry->ip ?? '-' }}</span></li>
                        @empty
                            <li class="py-2 text-muted">Belum ada riwayat</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        @endif
    </x-ui.modal>
</div>
