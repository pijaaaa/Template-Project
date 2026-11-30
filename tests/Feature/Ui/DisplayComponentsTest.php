<?php

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\File;

it('kartu merender judul dan slot actions', function () {
    // Spasi setelah </x-slot> wajib: teks yang menempel membuat Blade gagal menutup slot.
    $this->blade('<x-ui.card title="Ringkasan"><x-slot:actions><button>Ubah</button></x-slot:actions> Isi</x-ui.card>')
        ->assertSee('<h2', false)
        ->assertSee('Ringkasan')
        ->assertSee('<button>Ubah</button>', false)
        ->assertSee('Isi')
        ->assertDontSee('@endslot', false);
});

it('kartu tanpa judul tidak punya elemen heading', function () {
    expect((string) $this->blade('<x-ui.card>Isi</x-ui.card>'))->not->toMatch('/<h[1-6]/');
});

it('tabel bisa digulir mendatar, juga lewat keyboard', function () {
    $this->blade('<x-ui.table><x-slot:head><th scope="col">Nama</th></x-slot:head><tr><td>Budi</td></tr></x-ui.table>')
        ->assertSee('overflow-x-auto', false)
        ->assertSee('tabindex="0"', false)
        ->assertSee('<thead', false)
        ->assertSee('<tbody', false)
        ->assertSee('<th scope="col">Nama</th>', false)
        ->assertSee('<td>Budi</td>', false);
});

it('area gulir tabel punya role dan nama', function () {
    $this->blade('<x-ui.table><tr><td>Budi</td></tr></x-ui.table>')
        ->assertSee('role="region"', false)
        ->assertSee('aria-label="Tabel data"', false);

    $this->blade('<x-ui.table :label="$label"><tr><td>Budi</td></tr></x-ui.table>', ['label' => 'Akun "aktif"'])
        ->assertSee('aria-label="Akun &quot;aktif&quot;"', false)
        ->assertDontSee(' label=', false);

    $html = (string) $this->blade('<x-ui.table label="Pengguna" role="group" aria-label="Akun"><tr><td>Budi</td></tr></x-ui.table>');

    expect($html)->toContain('role="group"', 'aria-label="Akun"')
        ->not->toContain('role="region"', 'Pengguna');
});

it('aturan sel tabel tanpa spesifisitas dan hanya untuk sel tabel itu sendiri', function () {
    $this->blade('<x-ui.table><tr><td>Budi</td></tr></x-ui.table>')
        ->assertSee('[:where(&>*>tr>*)]:py-3', false)
        ->assertDontSee('[&_td]', false)
        ->assertDontSee('[&_th]', false);
});

it('kartu membungkus kata panjang', function () {
    $this->blade('<x-ui.card>Isi</x-ui.card>')->assertSee('wrap-anywhere', false);
    // Tabel di dalam kartu tetap digulir, bukan dipecah per huruf.
    $this->blade('<x-ui.table><tr><td>Budi</td></tr></x-ui.table>')->assertSee('wrap-normal', false);
});

it('badge', function (string $variant, string $class) {
    $this->blade('<x-ui.badge :variant="$variant">Aktif</x-ui.badge>', ['variant' => $variant])
        ->assertSee($class, false)
        ->assertSee('Aktif');
})->with([
    ['neutral', 'bg-surface-2'],
    ['primary', 'bg-primary'],
    ['success', 'bg-success'],
    ['warning', 'bg-warning'],
    ['danger', 'bg-danger'],
]);

it('alert: role dan ikon sesuai variant', function (string $variant, string $role) {
    $this->blade('<x-ui.alert :variant="$variant" title="Perhatian">Pesan</x-ui.alert>', ['variant' => $variant])
        ->assertSee("role=\"{$role}\"", false)
        ->assertSee('<svg', false)
        ->assertSee('aria-hidden="true"', false)
        ->assertSee('Perhatian')
        ->assertSee('Pesan');
})->with([
    ['info', 'status'],
    ['success', 'status'],
    ['warning', 'status'],
    ['danger', 'alert'],
]);

it('page-header merender judul, deskripsi, dan actions', function () {
    $this->blade('<x-ui.page-header title="Pengguna" description="Daftar akun"><x-slot:actions><button>Tambah</button></x-slot:actions></x-ui.page-header>')
        ->assertSee('<h1', false)
        ->assertSee('Pengguna')
        ->assertSee('Daftar akun')
        ->assertSee('<button>Tambah</button>', false);
});

it('empty-state merender judul, ikon, dan action', function () {
    $this->blade('<x-ui.empty-state title="Belum ada data" description="Tambahkan dulu"><x-slot:action><button>Tambah</button></x-slot:action></x-ui.empty-state>')
        ->assertSee('Belum ada data')
        ->assertSee('Tambahkan dulu')
        ->assertSee('<svg', false)
        ->assertSee('<button>Tambah</button>', false);
});

it('pagination bergaya token dan berbahasa Indonesia', function () {
    $paginator = new LengthAwarePaginator(range(11, 20), 30, 10, 2);

    $this->blade('{{ $paginator->links(\'livewire::tailwind\') }}', ['paginator' => $paginator])
        ->assertSee('aria-label="Navigasi halaman"', false)
        ->assertSee('Sebelumnya')
        ->assertSee('Berikutnya')
        ->assertSeeText('Menampilkan 11 sampai 20 dari 30 data')
        ->assertSee('wire:click="previousPage(\'page\')"', false)
        ->assertSee('wire:click="nextPage(\'page\')"', false)
        ->assertSee('wire:click="gotoPage(3, \'page\')"', false)
        ->assertSee('wire:key="paginator-page-page3"', false)
        ->assertSee('aria-label="Ke halaman 3"', false)
        ->assertSee('aria-current="page"', false)
        ->assertSee('bg-button', false)
        ->assertDontSee('Showing');
});

function adaWarnaMentah(string $blade): bool
{
    // Komentar Blade dan anchor (href="#add", url(#id)) bukan warna.
    $blade = preg_replace('/\{\{--.*?--\}\}|\bhref\s*=\s*(?:"[^"]*"|\'[^\']*\')|url\(#[^)]*\)/s', '', $blade);

    $rawColor = '/\b(?:bg|text|border(?:-(?:x|y|s|e|t|r|b|l|bs|be))?|ring(?:-offset)?|from|to|via|fill|stroke|outline|divide|placeholder|accent|shadow|decoration|caret)-(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|white|black)(?:-\d{2,3})?\b'
        // Hex 3, 4, 6, atau 8 digit; "&#039;" adalah entitas HTML.
        .'|(?<!&)#(?:[0-9a-f]{8}|[0-9a-f]{6}|[0-9a-f]{3,4})(?![\w-])'
        .'|\b(?:rgba?|hsla?|oklch)\('
        .'|\bdark:/i';

    return preg_match($rawColor, $blade) === 1;
}

it('pemeriksa warna mentah menangkap', function (string $blade) {
    expect(adaWarnaMentah($blade))->toBeTrue();
})->with([
    'bg-red-500', 'text-white', 'dark:bg-surface',
    'border-t-red-500', 'border-x-gray-200', 'border-s-black', 'border-be-sky-50', 'ring-offset-white', 'inset-ring-rose-300', 'divide-slate-100',
    'text-[#fff]', 'fill="#FFFA"', 'color: #a1b2c3', 'bg-[#a1b2c3d4]', 'href="/x" style="color:#abc"',
    'rgb(0 0 0)', 'bg-[rgba(0,0,0,.5)]', 'color: hsl(0 0% 0%)', 'hsla(0,0%,0%,.5)', 'text-[oklch(0.5_0.1_20)]',
]);

it('pemeriksa warna mentah meloloskan', function (string $blade) {
    expect(adaWarnaMentah($blade))->toBeFalse();
})->with([
    'href="#add"', "href='#bad'", ':href="$url.\'#face\'"', 'href="{{ route(\'x\') }}#decade"', 'xlink:href="#bed"', 'fill="url(#fade)"',
    'Don&#039;t', '{{-- lihat #123 --}}', '#bagian-satu', 'border-t-line', 'ring-offset-surface', 'bg-surface text-ink',
]);

it('tidak ada warna mentah di view', function () {
    $views = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($file) => str_ends_with($file->getFilename(), '.blade.php'));

    $offenders = $views
        ->filter(fn ($file) => adaWarnaMentah($file->getContents()))
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($views)->not->toBeEmpty()
        ->and($offenders)->toBe([]);
});
