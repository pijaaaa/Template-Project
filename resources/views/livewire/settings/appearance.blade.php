@php
    $canUpdate = auth()->user()->hasAccess('appearance', 'update');
@endphp

<div class="mx-auto max-w-3xl space-y-6">
    <x-ui.page-header title="Tampilan" description="Nama sistem dan logo yang dilihat semua pengguna." />

    @unless ($canUpdate)
        <x-ui.alert title="Anda hanya bisa melihat pengaturan ini." />
    @endunless

    <div class="space-y-6">
        <x-ui.card title="Identitas sistem">
            <form wire:submit="saveIdentity" class="space-y-4">
                <x-ui.input wire:model="name" label="Nama sistem" maxlength="60" :disabled="! $canUpdate" required />

                @if ($logoUrl)
                    <div class="flex flex-wrap items-center gap-3">
                        <img src="{{ $logoUrl }}" alt="Logo saat ini" class="max-h-16 max-w-48 rounded-control border border-line object-contain p-1">
                        @if ($canUpdate)
                            <x-ui.button variant="secondary" size="sm"
                                x-on:click="if (await ui.confirm({ title: 'Hapus logo?', text: 'Sistem kembali menampilkan nama saja.', confirmText: 'Hapus', danger: true })) $wire.removeLogo()">Hapus logo</x-ui.button>
                        @endif
                    </div>
                @endif

                @if ($canUpdate)
                    <x-ui.file wire:model="logo" label="Ganti logo" accept="image/png,image/jpeg,image/webp" hint="PNG, JPG, atau WebP. Maksimal 1 MB dan 2000 x 2000 piksel." />
                    <p wire:loading wire:target="logo" role="status" class="text-sm text-muted">Mengunggah...</p>

                    <x-ui.button type="submit" wire:target="saveIdentity, logo">Simpan identitas</x-ui.button>
                @endif
            </form>
        </x-ui.card>

        <x-ui.card title="Ikon tab">
            <form wire:submit="saveFavicon" class="space-y-4">
                @if ($faviconUrl)
                    <div class="flex flex-wrap items-center gap-3">
                        <img src="{{ $faviconUrl }}" alt="Ikon tab saat ini" class="size-12 rounded-control border border-line object-contain p-1">
                        @if ($canUpdate && $hasFavicon)
                            <x-ui.button variant="secondary" size="sm"
                                x-on:click="if (await ui.confirm({ title: 'Hapus ikon?', text: 'Tab kembali memakai logo, atau ikon bawaan browser bila tanpa logo.', confirmText: 'Hapus', danger: true })) $wire.removeFavicon()">Hapus ikon</x-ui.button>
                        @endif
                    </div>
                @endif

                @unless ($hasFavicon)
                    <p class="text-sm text-muted">Belum ada ikon; logo dipakai bila ada.</p>
                @endunless

                @if ($canUpdate)
                    <x-ui.file wire:model="favicon" label="Ganti ikon" accept="image/png,image/jpeg,image/webp" hint="PNG, JPG, atau WebP. Maksimal 512 KB dan 512 x 512 piksel; gambar persegi disarankan. Tanpa ikon, logo dipakai." />
                    <p wire:loading wire:target="favicon" role="status" class="text-sm text-muted">Mengunggah...</p>

                    <x-ui.button type="submit" wire:target="saveFavicon, favicon">Simpan ikon</x-ui.button>
                @endif
            </form>
        </x-ui.card>

        <x-ui.card title="Template">
            <form wire:submit="saveLayout" class="space-y-4">
                <x-ui.select wire:model="layout" label="Tata letak menu" :options="\App\Support\Brand::LAYOUTS" :disabled="! $canUpdate" />
                <p class="text-sm text-muted">Berlaku untuk semua pengguna. Di layar sempit semua template memakai menu geser yang sama.</p>

                @if ($canUpdate)
                    <x-ui.button type="submit">Simpan template</x-ui.button>
                @endif
            </form>
        </x-ui.card>

        <x-ui.card title="Warna">
            <form wire:submit="saveTheme" class="space-y-5">
                @if ($canUpdate)
                    <fieldset class="flex flex-wrap gap-2">
                        <legend class="mb-2 text-sm font-medium">Palet siap pakai</legend>
                        @foreach (\App\Support\Palette::PRESETS as $preset => $colors)
                            <x-ui.button variant="ghost" size="sm" class="border border-line" wire:click="applyPreset('{{ $preset }}')">
                                <span aria-hidden="true" class="size-4 rounded-full border border-line" style="background: {{ $colors['primary'] }}"></span>
                                {{ $preset }}
                            </x-ui.button>
                        @endforeach
                    </fieldset>
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach (\App\Support\Palette::LABELS as $key => $label)
                        <div class="flex items-end gap-2">
                            <div class="min-w-0 flex-1">
                                <x-ui.input wire:model.live.debounce.400ms="theme.{{ $key }}" :label="$label" maxlength="7" spellcheck="false" :disabled="! $canUpdate" />
                            </div>
                            <input type="color" wire:model.live="theme.{{ $key }}" aria-label="Pemilih warna {{ strtolower($label) }}" @disabled(! $canUpdate)
                                class="h-10 w-12 shrink-0 cursor-pointer rounded-control border border-line-strong bg-surface p-1 disabled:cursor-not-allowed">
                        </div>
                    @endforeach
                    <x-ui.select wire:model.live="theme.radius" label="Bentuk sudut" :options="['tajam' => 'Tajam', 'sedang' => 'Sedang', 'bulat' => 'Bulat']" :disabled="! $canUpdate" />
                </div>

                @if ($adjusted !== [])
                    <x-ui.alert variant="warning" title="Sebagian warna disesuaikan agar terbaca">
                        Terang-gelapnya digeser untuk: {{ implode(', ', $adjusted) }}. Pratinjau menunjukkan warna yang akan dipakai.
                    </x-ui.alert>
                @endif

                <div class="grid gap-3 md:grid-cols-2">
                    @foreach (['light' => 'Pratinjau terang', 'dark' => 'Pratinjau gelap'] as $mode => $title)
                        {{-- Variabel di elemen ini hanya berlaku untuk pratinjau, belum untuk sistem. --}}
                        <div class="{{ $mode }} overflow-hidden rounded-card border border-line bg-canvas text-ink" style="{{ \App\Support\Palette::variables($theme, $mode) }}">
                            <p class="px-3 pt-3 text-sm font-semibold">{{ $title }}</p>
                            <div class="flex gap-3 p-3" aria-hidden="true">
                                <div class="w-28 shrink-0 space-y-1 rounded-control bg-sidebar p-2 text-xs text-sidebar-fg">
                                    <p class="border-l-4 border-accent bg-sidebar-fg/15 px-2 py-1 font-semibold">Aktif</p>
                                    <p class="px-3 py-1">Menu</p>
                                </div>
                                <div class="min-w-0 flex-1 space-y-2 rounded-control border border-line bg-surface p-3 text-sm">
                                    <p class="font-semibold text-primary">Teks utama</p>
                                    <p class="text-muted">Teks biasa</p>
                                    <div class="flex flex-wrap gap-2">
                                        <span class="rounded-control bg-button px-3 py-1 font-semibold text-button-fg">Tombol</span>
                                        <span class="rounded-control bg-secondary px-3 py-1 text-secondary-fg">Sekunder</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($canUpdate)
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button type="submit">Simpan warna</x-ui.button>
                        <x-ui.button variant="secondary"
                            x-on:click="if (await ui.confirm({ title: 'Kembalikan warna bawaan?', text: 'Pilihan warna saat ini akan dihapus.', confirmText: 'Kembalikan' })) $wire.resetTheme()">Kembalikan ke bawaan</x-ui.button>
                    </div>
                @endif
            </form>
        </x-ui.card>
    </div>
</div>
