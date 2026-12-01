<?php

use App\Livewire\Settings\Appearance;
use App\Models\Menu;
use App\Models\RoleMenuPermission;
use App\Models\Setting;
use App\Models\StoredFile;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    $this->seed();
    $this->admin = User::sole();
    $this->actingAs($this->admin);
});

function gambar(string $nama = 'logo.png', int $lebar = 120, int $tinggi = 40): UploadedFile
{
    return UploadedFile::fake()->image($nama, $lebar, $tinggi);
}

function unggahanSementara(): array
{
    return Storage::disk(FileUploadConfiguration::disk())->allFiles(FileUploadConfiguration::directory());
}

it('melindungi halaman dan aksinya', function () {
    $this->get('/pengaturan/tampilan')->assertOk()->assertSee('Tampilan');

    $this->actingAs(userDengan(['appearance' => ['view']]));
    Livewire::test(Appearance::class)->call('saveIdentity')->assertForbidden();
    Livewire::test(Appearance::class)->call('removeLogo')->assertForbidden();

    $this->actingAs(userDengan());
    Livewire::test(Appearance::class)->assertForbidden();
});

it('menyimpan nama sistem dan memakainya di halaman dan email', function () {
    Livewire::test(Appearance::class)->set('name', 'Arsip Daerah')->call('saveIdentity')
        ->assertHasNoErrors()->assertRedirect(route('settings.appearance'));

    expect(config('app.name'))->toBe('Arsip Daerah')->and(config('mail.from.name'))->toBe('Arsip Daerah');

    // Request berikutnya boot dari awal.
    config(['app.name' => 'Template', 'mail.from.name' => 'Template']);
    Brand::apply();

    $this->get('/')->assertSee('<title>Dashboard - Arsip Daerah</title>', false)->assertSee('Arsip Daerah');
    auth()->logout();
    $this->get('/login')->assertSee('Arsip Daerah');
    expect(config('mail.from.name'))->toBe('Arsip Daerah');
});

it('mewajibkan nama paling panjang 60 karakter', function (string $nama) {
    Livewire::test(Appearance::class)->set('name', $nama)->call('saveIdentity')->assertHasErrors('name');

    expect(Setting::get('app_name'))->toBeNull();
})->with(['', fn () => str_repeat('a', 61)]);

it('tetap boot saat database tidak bisa dibaca', function () {
    $asal = config('database.default');
    config(['database.default' => 'tidak-ada']);

    Brand::apply();

    config(['database.default' => $asal]);
    expect(config('app.name'))->toBe('Template');
});

it('menyimpan logo terenkripsi tanpa meninggalkan unggahan sementara', function (string $nama) {
    $logo = gambar($nama);
    $asli = file_get_contents($logo->getRealPath());

    Livewire::test(Appearance::class)->set('logo', $logo)->call('saveIdentity')->assertHasNoErrors();

    $file = StoredFile::sole();
    expect(Setting::get('logo_file'))->toBe($file->uuid)
        ->and($file->only('module', 'is_public'))->toBe(['module' => 'appearance', 'is_public' => true])
        ->and(Storage::disk('local')->get($file->path))->not->toBe($asli)
        ->and(unggahanSementara())->toBe([]);

    auth()->logout();
    $balasan = $this->get('/logo')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($balasan->getContent())->toBe($asli)->and($balasan->headers->get('Content-Type'))->toStartWith('image/');

    $this->get('/login')->assertSee('/logo?v='.$file->uuid, false);
})->with(['logo.png', 'logo.jpg', 'logo.webp']);

it('menolak logo yang bukan gambar kecil yang diizinkan', function (Closure $berkas) {
    Livewire::test(Appearance::class)->set('logo', $berkas())->call('saveIdentity')->assertHasErrors('logo');

    expect(StoredFile::count())->toBe(0);
})->with([
    'svg' => [fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')],
    'html bernama png' => [fn () => UploadedFile::fake()->createWithContent('logo.png', '<!DOCTYPE html><script>alert(1)</script>')],
    'gif' => [fn () => gambar('logo.gif')],
    'lebih dari 1 MB' => [fn () => gambar()->size(1500)],
    'terlalu lebar' => [fn () => gambar('logo.png', 2001, 10)],
    'terlalu tinggi' => [fn () => gambar('logo.png', 10, 2001)],
]);

it('menghapus file lama saat logo diganti, dan bisa menghapus logo', function () {
    Livewire::test(Appearance::class)->set('logo', gambar())->call('saveIdentity');
    $lama = StoredFile::sole();
    $pathLama = $lama->path;

    Livewire::test(Appearance::class)->set('logo', gambar('baru.png', 50, 50))->call('saveIdentity');
    $baru = StoredFile::sole();
    expect($baru->uuid)->not->toBe($lama->uuid)->and(Storage::disk('local')->exists($pathLama))->toBeFalse();

    Livewire::test(Appearance::class)->call('removeLogo')->assertRedirect(route('settings.appearance'));
    expect(StoredFile::count())->toBe(0)->and(Setting::get('logo_file'))->toBeNull();
    $this->get('/logo')->assertNotFound();
});

it('menjawab 404 untuk logo dan tetap menampilkan login bila kunci hilang', function () {
    Livewire::test(Appearance::class)->set('logo', gambar())->call('saveIdentity');
    unlink(config('files.key_path'));
    auth()->logout();

    $this->get('/logo')->assertNotFound();
    $this->get('/login')->assertOk()->assertSee('Template');
});

it('menjelaskan bila logo tidak bisa disimpan karena kunci tidak ada', function () {
    unlink(config('files.key_path'));

    Livewire::test(Appearance::class)->set('logo', gambar())->call('saveIdentity')
        ->assertHasErrors('logo')->assertSee('Kunci enkripsi file tidak tersedia');

    expect(Setting::get('logo_file'))->toBeNull();
});

it('hanya menyajikan file logo yang aktif', function () {
    $this->get('/logo')->assertNotFound();
});

it('membersihkan unggahan sementara yang lebih dari satu jam', function () {
    $disk = Storage::fake(FileUploadConfiguration::disk());
    $disk->put(FileUploadConfiguration::path('lama.bin'), 'x');
    $disk->put(FileUploadConfiguration::path('baru.bin'), 'x');
    touch($disk->path(FileUploadConfiguration::path('lama.bin')), now()->subMinutes(61)->getTimestamp());

    $this->artisan('files:clean-temp')->assertSuccessful();

    expect(unggahanSementara())->toBe([FileUploadConfiguration::path('baru.bin')]);
});

it('menjadwalkan pembersihan tiap jam', function () {
    $jadwal = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'files:clean-temp'));

    expect($jadwal?->expression)->toBe('0 * * * *');
});

it('menambah menu pengaturan tanpa hak bawaan untuk Admin', function () {
    expect(Menu::firstWhere('key', 'appearance')->parent->key)->toBe('settings')
        ->and(RoleMenuPermission::whereRelation('menu', 'key', 'appearance')->count())->toBe(0);

    // Semua anak dulu, baru grupnya.
    Menu::whereNotNull('parent_id')->whereIn('parent_id', Menu::where('key', 'settings')->pluck('id'))->delete();
    Menu::where('key', 'settings')->delete();
    $this->seed();

    expect(Menu::whereIn('key', ['settings', 'appearance'])->count())->toBe(2);
});

it('tidak mengirim cookie sesi pada logo yang di-cache publik', function () {
    Livewire::test(Appearance::class)->set('logo', gambar())->call('saveIdentity');
    auth()->logout();

    $balasan = $this->get('/logo')->assertOk();

    expect($balasan->headers->getCookies())->toBe([])
        ->and($balasan->headers->get('Cache-Control'))->toContain('public');
});

it('tidak mengizinkan unggah tanpa hak ubah', function () {
    $this->actingAs(userDengan(['appearance' => ['view']]));

    Livewire::test(Appearance::class)
        ->call('_startUpload', 'logo', [['name' => 'a.png', 'size' => 10, 'type' => 'image/png']], false)
        ->assertForbidden();
});

it('tidak menyimpan identitas setengah jalan bila penggantian logo gagal', function () {
    Livewire::test(Appearance::class)->set('logo', gambar())->call('saveIdentity');
    $lama = StoredFile::sole();
    $pathLama = $lama->path;
    // Penghapusan logo lama gagal di tengah penggantian.
    StoredFile::deleting(fn () => throw new RuntimeException('gagal'));

    expect(fn () => Livewire::test(Appearance::class)->set('logo', gambar('baru.png'))->call('saveIdentity'))->toThrow(RuntimeException::class)
        ->and(Setting::get('logo_file'))->toBe($lama->uuid)
        ->and(Storage::disk('local')->exists($pathLama))->toBeTrue();
});
