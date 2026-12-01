@if ($theme = \App\Support\Palette::saved())
    {{-- Aman tanpa escape: css() hanya memuat warna #RRGGBB hasil validasi dan konstanta. --}}
    <style id="theme-vars">{!! \App\Support\Palette::css($theme) !!}</style>
@endif
