@php
    $statuses = ['pass' => ['success', 'Lolos'], 'warn' => ['warning', 'Peringatan'], 'fail' => ['danger', 'Gagal']];
@endphp

<div class="space-y-6">
    <x-ui.page-header title="Go-live" description="Kesiapan sistem sebelum dipakai di staging atau production. Pemeriksaan membaca pengaturan server ini.">
        <x-slot:actions>
            <x-ui.button variant="secondary" wire:click="$refresh">
                <x-lucide-refresh-cw class="size-4" aria-hidden="true" /> Periksa ulang
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.columns>
        <x-ui.card title="Target" class="xl:col-span-2">
            <div class="space-y-3">
                <div role="group" aria-label="Target" class="flex flex-wrap gap-2">
                    @foreach ($targets as $key => $label)
                        <x-ui.button :variant="$target === $key ? 'primary' : 'secondary'" wire:click="choose('{{ $key }}')" aria-pressed="{{ $target === $key ? 'true' : 'false' }}">{{ $label }}</x-ui.button>
                    @endforeach
                </div>

                <div role="status" class="space-y-2">
                    <p class="font-semibold">{{ $ready ? 'Siap' : 'Belum siap' }} untuk {{ $targets[$target] }}</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($statuses as $status => [$variant, $label])
                            <x-ui.badge :variant="$variant">{{ $counts[$status] }} {{ strtolower($label) }}</x-ui.badge>
                        @endforeach
                        <x-ui.badge>{{ $pending }} item manual belum dicentang</x-ui.badge>
                    </div>
                    <p class="text-sm text-muted">Siap berarti tidak ada yang gagal, semua pemeriksaan bisa dijalankan, dan semua item manual dicentang. Peringatan lain tetap perlu dibaca.</p>
                </div>
            </div>
        </x-ui.card>

        <x-ui.card title="Pemeriksaan otomatis">
            <ul class="divide-y divide-line">
                @foreach ($results as $result)
                    <li wire:key="periksa-{{ $target }}-{{ $result['key'] }}" class="space-y-1 py-3 first:pt-0 last:pb-0">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-medium">{{ $result['label'] }}</h3>
                            <x-ui.badge :variant="$statuses[$result['status']][0]">{{ $statuses[$result['status']][1] }}</x-ui.badge>
                        </div>
                        <p class="text-sm text-muted">{{ $result['message'] }}</p>
                        @if ($result['fix'] !== '')
                            <p class="text-sm"><span class="font-medium">Cara memperbaiki:</span> {{ $result['fix'] }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>

            <div class="mt-4 flex flex-wrap gap-2 border-t border-line pt-4">
                <x-ui.button variant="secondary" wire:click="testMail">Kirim email uji</x-ui.button>
                <x-ui.button variant="secondary" wire:click="pingQueue">Periksa worker</x-ui.button>
            </div>
        </x-ui.card>

        <x-ui.card title="Item manual">
            <ul class="divide-y divide-line">
                @foreach (\App\Models\GoLiveCheck::ITEMS as $key => $item)
                    @php($check = $checks->get($key))
                    <li wire:key="manual-{{ $target }}-{{ $key }}" class="space-y-2 py-3 first:pt-0 last:pb-0">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="font-medium">{{ $item['label'] }}</h3>
                            <x-ui.badge :variant="$check ? 'success' : 'neutral'">{{ $check ? 'Selesai' : 'Belum' }}</x-ui.badge>
                        </div>
                        <p class="text-sm text-muted">{{ $item['hint'] }}</p>

                        @if ($check)
                            <p class="text-sm">Dicentang {{ $check->user_name }} pada {{ $check->updated_at->format('d-m-Y H:i') }}.</p>
                            @if ($check->note)
                                <p class="text-sm whitespace-pre-line">{{ $check->note }}</p>
                            @endif
                            <x-ui.button variant="ghost" size="sm" wire:click="uncheck('{{ $key }}')" aria-label="Batalkan centang: {{ $item['label'] }}">Batalkan centang</x-ui.button>
                        @else
                            <form wire:submit="check('{{ $key }}')" class="space-y-2">
                                <x-ui.input wire:model="notes.{{ $key }}" label="Catatan (opsional)" maxlength="500" aria-label="Catatan (opsional): {{ $item['label'] }}" />
                                <x-ui.button type="submit" size="sm" aria-label="Tandai selesai: {{ $item['label'] }}">Tandai selesai</x-ui.button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    </x-ui.columns>
</div>
