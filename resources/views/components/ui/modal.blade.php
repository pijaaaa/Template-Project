@props(['name', 'title'])

{{-- wire:ignore.self: morph Livewire tidak boleh menghapus atribut `open`; isinya tetap diperbarui.
     `pressed`: seleksi teks yang berakhir di latar tidak boleh menutup modal. --}}
<dialog
    wire:ignore.self
    x-data="{ pressed: false }"
    data-name="{{ $name }}"
    aria-labelledby="modal-{{ $name }}-title"
    x-on:open-modal.window="if ($event.detail.name === $el.dataset.name) $el.showModal()"
    x-on:close-modal.window="if ($event.detail.name === $el.dataset.name) $el.close()"
    x-on:mousedown="pressed = $event.target === $el"
    x-on:click="if (pressed && $event.target === $el) $el.close()"
    {{ $attributes->class('m-auto w-[calc(100%-2rem)] max-w-lg overflow-hidden rounded-card border border-line bg-surface p-0 text-ink shadow-xl backdrop:bg-sidebar/70') }}
>
    {{-- Gulir ada di sini, bukan di <dialog>, agar klik pada batang gulir tidak dianggap klik latar. --}}
    <div class="max-h-[calc(100dvh-4rem)] space-y-4 overflow-y-auto p-4 sm:p-5">
        <div class="flex items-start gap-3">
            <h2 id="modal-{{ $name }}-title" class="min-w-0 flex-1 py-2 text-base font-semibold wrap-break-word">{{ $title }}</h2>
            <button type="button" aria-label="Tutup" x-on:click="$el.closest('dialog').close()" class="inline-flex size-10 shrink-0 items-center justify-center rounded-control hover:bg-surface-2">
                <x-lucide-x class="size-5" aria-hidden="true" />
            </button>
        </div>

        <div class="min-w-0 wrap-break-word">{{ $slot }}</div>

        @isset($footer)
            <div class="flex flex-wrap items-center gap-2">{{ $footer }}</div>
        @endisset
    </div>
</dialog>
