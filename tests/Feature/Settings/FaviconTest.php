<?php

use App\Livewire\Settings\Appearance;
use App\Models\Setting;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    $this->seed();
    $this->actingAs(User::sole());
});

function gambarIkon(string $nama = 'ikon.png', int $lebar = 64, int $tinggi = 64): UploadedFile
{
    return UploadedFile::fake()->image($nama, $lebar, $tinggi);
}

function simpanIkon(?UploadedFile $berkas = null): StoredFile
{
    Livewire::test(Appearance::class)->set('favicon', $berkas ?? gambarIkon())->call('saveFavicon')->assertHasNoErrors();

    return StoredFile::firstWhere('uuid', Setting::get('favicon_file'));
}

it('menyimpan ikon terenkripsi tanpa meninggalkan unggahan sementara', function (string $nama) {
    $ikon = gambarIkon($nama);
    $asli = file_get_contents($ikon->getRealPath());

    $file = simpanIkon($ikon);

    expect($file->only('module', 'is_public'))->toBe(['module' => 'appearance', 'is_public' => true])
        ->and(Storage::disk('local')->get($file->path))->not->toBe($asli)
        ->and(Storage::disk(FileUploadConfiguration::disk())->allFiles(FileUploadConfiguration::directory()))->toBe([]);

    auth()->logout();
    $balasan = $this->get('/favicon')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($balasan->getContent())->toBe($asli)->and($balasan->headers->get('Cache-Control'))->toContain('public');
})->with(['ikon.png', 'ikon.jpg', 'ikon.webp']);

it('menolak ikon yang bukan gambar kecil yang diizinkan', function (Closure $berkas) {
    Livewire::test(Appearance::class)->set('favicon', $berkas())->call('saveFavicon')->assertHasErrors('favicon');

    expect(StoredFile::count())->toBe(0)->and(Setting::get('favicon_file'))->toBeNull();
})->with([
    'svg' => [fn () => UploadedFile::fake()->createWithContent('ikon.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')],
    'html bernama png' => [fn () => UploadedFile::fake()->createWithContent('ikon.png', '<!DOCTYPE html><script>alert(1)</script>')],
    'gif' => [fn () => gambarIkon('ikon.gif')],
    'lebih dari 512 KB' => [fn () => gambarIkon()->size(600)],
    'terlalu lebar' => [fn () => gambarIkon('ikon.png', 513, 10)],
    'terlalu tinggi' => [fn () => gambarIkon('ikon.png', 10, 513)],
]);

it('menghapus file lama saat ikon diganti, dan hapus mengembalikan ke logo lalu ke tanpa ikon', function () {
    $lama = simpanIkon();
    $pathLama = $lama->path;

    $baru = simpanIkon(gambarIkon('baru.png', 32, 32));
    expect($baru->uuid)->not->toBe($lama->uuid)
        ->and(Storage::disk('local')->exists($pathLama))->toBeFalse()
        ->and(StoredFile::count())->toBe(1);

    Livewire::test(Appearance::class)->set('logo', UploadedFile::fake()->image('logo.png', 80, 30))->call('saveIdentity');
    $logo = StoredFile::firstWhere('uuid', Setting::get('logo_file'));

    Livewire::test(Appearance::class)->call('removeFavicon')->assertRedirect(route('settings.appearance'));
    expect(Setting::get('favicon_file'))->toBeNull()->and(StoredFile::sole()->uuid)->toBe($logo->uuid);
    auth()->logout();
    $this->get('/favicon')->assertNotFound();
    $this->get('/login')->assertSee('rel="icon"', false)->assertSee('/logo?v='.$logo->uuid, false);
});

it('menjawab 404 untuk ikon yang tidak ada dan tidak memasang tag ikon tanpa ikon dan logo', function () {
    $this->get('/favicon')->assertNotFound();

    auth()->logout();
    $this->get('/login')->assertOk()->assertDontSee('rel="icon"', false);
    $this->actingAs(User::sole());
    $this->get('/')->assertOk()->assertDontSee('rel="icon"', false);
});

it('memasang tag ikon di halaman login dan halaman aplikasi', function () {
    $file = simpanIkon();

    $this->get('/')->assertSee('rel="icon"', false)->assertSee('/favicon?v='.$file->uuid, false);
    auth()->logout();
    $this->get('/login')->assertSee('rel="icon"', false)->assertSee('/favicon?v='.$file->uuid, false);
});

it('tidak mengizinkan semua aksi ikon tanpa hak ubah', function () {
    $this->actingAs(userDengan(['appearance' => ['view']]));

    Livewire::test(Appearance::class)->call('saveFavicon')->assertForbidden();
    Livewire::test(Appearance::class)->call('removeFavicon')->assertForbidden();
    Livewire::test(Appearance::class)
        ->call('_startUpload', 'favicon', [['name' => 'a.png', 'size' => 10, 'type' => 'image/png']], false)
        ->assertForbidden();
});

it('menghapus setting ikon yang berkasnya sudah hilang', function () {
    Setting::put('favicon_file', (string) Str::uuid());

    Livewire::test(Appearance::class)->call('removeFavicon')->assertRedirect(route('settings.appearance'));

    expect(Setting::get('favicon_file'))->toBeNull();
    auth()->logout();
    $this->get('/login')->assertOk()->assertDontSee('/favicon', false);
});

it('menghapus setting logo yang berkasnya sudah hilang', function () {
    Setting::put('logo_file', (string) Str::uuid());

    Livewire::test(Appearance::class)->call('removeLogo')->assertRedirect(route('settings.appearance'));

    expect(Setting::get('logo_file'))->toBeNull();
});

it('memberi petunjuk di kartu ikon tab hanya saat belum ada ikon', function () {
    $teks = 'Belum ada ikon; logo dipakai bila ada.';

    Livewire::test(Appearance::class)->assertSee($teks);
    simpanIkon();
    Livewire::test(Appearance::class)->assertDontSee($teks);

    Setting::put('favicon_file', null);
    $this->actingAs(userDengan(['appearance' => ['view']]));
    Livewire::test(Appearance::class)->assertSee($teks);
});
