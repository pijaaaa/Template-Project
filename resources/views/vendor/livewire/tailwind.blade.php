{{-- Salinan view pagination Livewire: struktur dan aksi sama, kelas token dan teks Indonesia. --}}
@php
if (! isset($scrollTo)) {
    $scrollTo = 'body';
}

$scrollIntoViewJsSnippet = ($scrollTo !== false)
    ? <<<JS
       (\$el.closest('{$scrollTo}') || document.querySelector('{$scrollTo}')).scrollIntoView()
    JS
    : '';

$base = 'inline-flex min-h-10 min-w-10 items-center justify-center rounded-control border px-3 text-sm font-medium';
$link = "{$base} border-line-strong bg-surface text-ink transition hover:bg-surface-2 disabled:opacity-60";
$inactive = "{$base} cursor-default border-line text-muted";
$current = "{$base} cursor-default border-button bg-button text-button-fg";
@endphp

<div>
    @if ($paginator->hasPages())
        <nav role="navigation" aria-label="Navigasi halaman" class="flex items-center justify-between">
            <div class="flex flex-1 justify-between gap-3 sm:hidden">
                <span>
                    @if ($paginator->onFirstPage())
                        <span aria-disabled="true" class="{{ $inactive }}">Sebelumnya</span>
                    @else
                        <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" dusk="previousPage{{ $paginator->getPageName() == 'page' ? '' : '.' . $paginator->getPageName() }}.before" class="{{ $link }}">Sebelumnya</button>
                    @endif
                </span>

                <span>
                    @if ($paginator->hasMorePages())
                        <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" dusk="nextPage{{ $paginator->getPageName() == 'page' ? '' : '.' . $paginator->getPageName() }}.before" class="{{ $link }}">Berikutnya</button>
                    @else
                        <span aria-disabled="true" class="{{ $inactive }}">Berikutnya</span>
                    @endif
                </span>
            </div>

            <div class="hidden sm:flex sm:flex-1 sm:flex-wrap sm:items-center sm:justify-between sm:gap-3">
                <div>
                    <p class="text-sm text-muted">Menampilkan <span class="font-medium text-ink">{{ $paginator->firstItem() }}</span> sampai <span class="font-medium text-ink">{{ $paginator->lastItem() }}</span> dari <span class="font-medium text-ink">{{ $paginator->total() }}</span> data</p>
                </div>

                <div>
                    <span class="flex flex-wrap items-center gap-1 rtl:flex-row-reverse">
                        <span>
                            {{-- Previous Page Link --}}
                            @if ($paginator->onFirstPage())
                                <span aria-disabled="true" class="{{ $inactive }}">
                                    <x-lucide-chevron-left class="size-5" aria-hidden="true" />
                                    <span class="sr-only">Sebelumnya</span>
                                </span>
                            @else
                                <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" dusk="previousPage{{ $paginator->getPageName() == 'page' ? '' : '.' . $paginator->getPageName() }}.after" class="{{ $link }}" aria-label="Sebelumnya">
                                    <x-lucide-chevron-left class="size-5" aria-hidden="true" />
                                </button>
                            @endif
                        </span>

                        {{-- Pagination Elements --}}
                        @foreach ($elements as $element)
                            {{-- "Three Dots" Separator --}}
                            @if (is_string($element))
                                <span aria-disabled="true">
                                    <span class="{{ $inactive }}">{{ $element }}</span>
                                </span>
                            @endif

                            {{-- Array Of Links --}}
                            @if (is_array($element))
                                @foreach ($element as $page => $url)
                                    <span wire:key="paginator-{{ $paginator->getPageName() }}-page{{ $page }}">
                                        @if ($page == $paginator->currentPage())
                                            <span aria-current="page">
                                                <span class="{{ $current }}">{{ $page }}</span>
                                            </span>
                                        @else
                                            <button type="button" wire:click="gotoPage({{ $page }}, '{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" class="{{ $link }}" aria-label="Ke halaman {{ $page }}">{{ $page }}</button>
                                        @endif
                                    </span>
                                @endforeach
                            @endif
                        @endforeach

                        <span>
                            {{-- Next Page Link --}}
                            @if ($paginator->hasMorePages())
                                <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" dusk="nextPage{{ $paginator->getPageName() == 'page' ? '' : '.' . $paginator->getPageName() }}.after" class="{{ $link }}" aria-label="Berikutnya">
                                    <x-lucide-chevron-right class="size-5" aria-hidden="true" />
                                </button>
                            @else
                                <span aria-disabled="true" class="{{ $inactive }}">
                                    <x-lucide-chevron-right class="size-5" aria-hidden="true" />
                                    <span class="sr-only">Berikutnya</span>
                                </span>
                            @endif
                        </span>
                    </span>
                </div>
            </div>
        </nav>
    @endif
</div>
