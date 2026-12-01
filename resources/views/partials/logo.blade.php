@if ($url = \App\Support\Brand::logoUrl())
    {{-- Nama sistem selalu tertulis di sebelahnya. onerror: logo yang tidak bisa dibuka tidak tampil sebagai gambar rusak. --}}
    <img src="{{ $url }}" alt="" onerror="this.remove()" class="{{ $class }} object-contain">
@endif
