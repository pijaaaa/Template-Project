<?php

use App\Livewire\Concerns\SuperAdminOnly;
use App\Livewire\Logs;
use App\Livewire\Profile;
use App\Livewire\Roles\Permissions;
use App\Livewire\Sessions;
use App\Livewire\Settings;
use App\Livewire\Showcase;
use App\Livewire\TwoFactor;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * Menyembunyikan tombol bukan pengaman: setiap method publik komponen bisa dipanggil dari browser.
 * Method baru tanpa pemeriksaan hak menggagalkan test ini.
 */

/** Selalu tentang user yang sedang login (tanpa parameter id), atau contoh tanpa data. */
const KOMPONEN_MILIK_SENDIRI = [Profile::class, TwoFactor::class, Showcase::class];

/** Aksi yang cukup dengan hak lihat, beserta alasannya. */
const HANYA_MEMBACA = [
    Logs\Index::class => ['show'], // membuka rincian log
    Sessions\Index::class => ['detail'], // membuka rincian user; tanpa hak lihat diuji di SessionPageTest
];

const HALAMAN_SUPER_ADMIN = [Settings\Backups::class, Settings\Environment::class, Settings\GoLive::class, Settings\Maintenance::class];

/** Bagian siklus hidup Livewire, bukan aksi. */
const BUKAN_AKSI = '/^(mount|render|boot|booted|hydrate|dehydrate|validationAttributes|(boot|hydrate|dehydrate|updating|updated)([A-Z]\w*)?)$/';

/** @return list<class-string> */
function semuaKomponen(): array
{
    // Tanpa app_path(): daftar ini juga dibaca saat aplikasi belum dijalankan (dataset).
    $folder = dirname(__DIR__, 3).DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'Livewire';
    $kelas = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
        $nama = str_replace(['/', '\\'], '\\', substr($file->getPathname(), strlen($folder) + 1, -4));

        if (! str_starts_with($nama, 'Concerns\\')) {
            $kelas[] = "App\\Livewire\\$nama";
        }
    }

    sort($kelas);

    return $kelas;
}

/** @return list<class-string> */
function komponenKelola(): array
{
    return array_values(array_diff(semuaKomponen(), KOMPONEN_MILIK_SENDIRI));
}

function menuKomponen(string $kelas): ?string
{
    $konstanta = (new ReflectionClass($kelas))->getReflectionConstant('MENU');

    return $konstanta ? $konstanta->getValue() : null;
}

/** @return list<ReflectionMethod> method publik yang ditulis di app/, termasuk dari trait aplikasi */
function aksiKomponen(string $kelas): array
{
    $app = str_replace('\\', '/', app_path()).'/';

    return array_values(array_filter(
        (new ReflectionClass($kelas))->getMethods(ReflectionMethod::IS_PUBLIC),
        fn (ReflectionMethod $method) => str_starts_with(str_replace('\\', '/', (string) $method->getFileName()), $app)
            && ! $method->isStatic()
            && ! preg_match(BUKAN_AKSI, $method->getName()),
    ));
}

/** Isian seadanya: penjaga harus menolak sebelum nilainya dipakai. */
function isianAksi(ReflectionMethod $method): array
{
    $isian = [];

    foreach ($method->getParameters() as $parameter) {
        $tipe = $parameter->getType();

        // Kelas diisi container.
        if ($tipe instanceof ReflectionNamedType && ! $tipe->isBuiltin()) {
            continue;
        }

        $isian[] = match ($tipe?->getName()) {
            'int' => 1,
            'bool' => false,
            'array' => [],
            default => 'x',
        };
    }

    return $isian;
}

function bukaKomponen(string $kelas)
{
    return Livewire::test($kelas, $kelas === Permissions::class ? ['role' => roleDengan()] : []);
}

function userHak(string $menu, array $aksi): User
{
    return userDengan([$menu => $aksi]);
}

beforeEach(fn () => $this->withoutVite());

it('mengenal setiap komponen Livewire', function () {
    expect(count(komponenKelola()))->toBeGreaterThan(10);

    foreach (komponenKelola() as $kelas) {
        expect(menuKomponen($kelas))->not->toBeNull("$kelas tidak punya const MENU dan tidak terdaftar sebagai milik sendiri");
    }
});

// Komponen satu file (di folder view) tidak terjangkau test ini, jadi tidak dipakai di template.
it('membuat komponen Livewire sebagai kelas, dan tidak ada yang tersembunyi di folder view', function () {
    expect(config('livewire.make_command.type'))->toBe('class');

    $luput = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($file) => str_contains($file->getPathname(), '⚡') || preg_match('/new\b.{0,200}?class\s+extends\s+[\w\\\\]*Component\b/s', $file->getContents()))
        ->map(fn ($file) => $file->getRelativePathname())->values()->all();

    expect($luput)->toBe([]);
});

it('menjaga daftar halaman khusus Super Admin', function () {
    $dipakai = array_values(array_filter(komponenKelola(), fn (string $kelas) => in_array(SuperAdminOnly::class, class_uses_recursive($kelas), true)));

    expect($dipakai)->toEqualCanonicalizing(HALAMAN_SUPER_ADMIN);
});

it('menolak membuka halaman tanpa hak lihat', function (string $kelas) {
    menu(menuKomponen($kelas));
    $this->actingAs(userDengan());

    bukaKomponen($kelas)->assertForbidden();
})->with(fn () => komponenKelola());

it('menolak role dengan semua hak pada halaman Super Admin', function (string $kelas) {
    $this->actingAs(userHak(menuKomponen($kelas), ['view', 'create', 'update', 'delete']));

    bukaKomponen($kelas)->assertForbidden();
})->with(HALAMAN_SUPER_ADMIN);

it('menolak setiap aksi dari pemegang hak lihat saja', function (string $kelas) {
    $this->actingAs(userHak(menuKomponen($kelas), ['view']));
    $bocor = [];

    foreach (aksiKomponen($kelas) as $method) {
        if (in_array($method->getName(), HANYA_MEMBACA[$kelas] ?? [], true)) {
            continue;
        }

        try {
            bukaKomponen($kelas)->call($method->getName(), ...isianAksi($method))->assertForbidden();
        } catch (Throwable $kesalahan) {
            // Bukan 403: lolos, atau error sebelum sampai ke penjaga.
            $bocor[] = $method->getName().' ('.Str::limit($kesalahan->getMessage(), 120).')';
        }
    }

    expect($bocor)->toBe([], "$kelas: aksi tanpa penjaga hak");
})->with(fn () => array_values(array_diff(komponenKelola(), HALAMAN_SUPER_ADMIN)));

it('tidak menyimpan nama aksi yang sudah tidak ada di daftar hanya membaca', function () {
    foreach (HANYA_MEMBACA as $kelas => $aksi) {
        $ada = array_map(fn (ReflectionMethod $method) => $method->getName(), aksiKomponen($kelas));

        expect(array_values(array_diff($aksi, $ada)))->toBe([]);
    }
});
