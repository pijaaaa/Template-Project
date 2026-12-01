<?php

use App\Livewire\Showcase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    $this->actingAs(superAdmin());
});

it('halaman komponen tampil di testing', function (string $url) {
    $this->get($url)->assertOk();
})->with(['/komponen', '/komponen/tamu']);

it('halaman komponen 404 di luar local dan testing', function (string $url) {
    app()->detectEnvironment(fn () => 'production');

    $this->get($url)->assertNotFound();
})->with(['/komponen', '/komponen/tamu']);

it('menu Komponen tidak tampil di production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->get('/')->assertOk()->assertDontSee('Komponen');
});

it('nama wajib diisi', function () {
    Livewire::test(Showcase::class)
        ->call('save')
        ->assertHasErrors(['form.name' => 'required'])
        ->assertSee('nama wajib diisi')
        ->assertNotDispatched('toast');
});

it('simpan dengan nama mengirim toast', function () {
    Livewire::test(Showcase::class)
        ->set('form.name', 'Budi')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast');
});

it('simpan di modal menutup modal dan mengirim toast', function () {
    Livewire::test(Showcase::class)
        ->call('saveModal')
        ->assertDispatched('close-modal', name: 'contoh')
        ->assertDispatched('toast');
});

it('halaman kedua tabel menampilkan baris ke-11', function () {
    Livewire::test(Showcase::class)
        ->assertSee('Data contoh 01')
        ->assertDontSee('Data contoh 11')
        ->call('setPage', 2)
        ->assertSee('Data contoh 11')
        ->assertDontSee('Data contoh 01');
});

it('modal memakai dialog native berjudul', function () {
    // Spasi sebelum penutup slot wajib: teks yang menempel membuat Blade gagal menutup slot.
    $this->blade('<x-ui.modal name="hapus" title="Hapus data">Isi modal <x-slot:footer><button>Batal</button> </x-slot:footer> </x-ui.modal>')
        ->assertSee('<dialog', false)
        ->assertSee('data-name="hapus"', false)
        ->assertSee('aria-labelledby="modal-hapus-title"', false)
        ->assertSee('id="modal-hapus-title"', false)
        // Tanpa ini morph Livewire menghapus atribut `open` saat dialog terbuka.
        ->assertSee('wire:ignore.self', false)
        ->assertSee('aria-label="Tutup"', false)
        ->assertSee('Isi modal')
        ->assertSee('<button>Batal</button>', false);
});

// Proyek tidak punya test JavaScript: ini hanya pagar sumber, perilakunya diperiksa di browser.
it('ui.js menjaga kontrak popup', function (string $source) {
    expect(File::get(resource_path('js/ui.js')))->toContain($source);
})->with([
    'confirm selalu boolean' => ['return isConfirmed === true;'],
    'popup bertahan saat render ulang' => ["Livewire.hook('morph.removing'"],
    'popup ditutup sebelum snapshot riwayat' => ['Swal?.close();'],
    'animasi tutup diselesaikan seketika' => ["Swal?.getPopup()?.dispatchEvent(new Event('animationend'));"],
]);

it('Livewire masih menyediakan hook yang dipakai ui.js', function () {
    expect(File::get(base_path('vendor/livewire/livewire/dist/livewire.js')))
        ->toContain('"morph.removing"', '"livewire:init"', '"livewire:navigating"');
});

it('halaman komponen memakai setiap komponen x-ui', function () {
    // theme-switcher sengaja hanya ada di layout: dua pengalih tidak saling sinkron.
    $source = File::get(resource_path('views/livewire/showcase.blade.php'))
        .File::get(resource_path('views/layouts/app.blade.php'))
        .File::get(resource_path('views/partials/sidebar.blade.php'));

    $missing = collect(File::files(resource_path('views/components/ui')))
        ->map(fn ($file) => str_replace('.blade.php', '', $file->getFilename()))
        ->reject(fn ($name) => preg_match('/<x-ui\.'.preg_quote($name, '/').'[\s\/>]/', $source))
        ->values()
        ->all();

    expect($missing)->toBe([]);
});
