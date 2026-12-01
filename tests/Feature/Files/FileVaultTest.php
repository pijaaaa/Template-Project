<?php

use App\Exceptions\VaultException;
use App\Models\ActivityLog;
use App\Models\StoredFile;
use App\Services\FileVault;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

function berkas(string $isi, string $nama = 'laporan-rahasia.txt'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nama, $isi);
}

function vault(): FileVault
{
    return app(FileVault::class);
}

it('mengembalikan isi yang identik', function (int $panjang) {
    $isi = $panjang === 0 ? '' : random_bytes($panjang);

    $file = vault()->store(berkas($isi), 'laporan');

    expect(vault()->contents($file->fresh()))->toBe($isi)->and($file->size)->toBe($panjang);
})->with([0, 1, 65535, 65536, 65537, 200_000]);

it('tidak menyimpan isi, nama, path, atau tipe secara polos', function () {
    $isi = str_repeat('ISI-SANGAT-RAHASIA ', 100);

    $file = vault()->store(berkas($isi, 'gaji-direktur.png'), 'laporan');

    $baris = (array) DB::table('files')->sole();
    expect($file->name)->toBe('gaji-direktur.png')
        ->and($file->mime)->toBe('text/plain')
        ->and($file->path)->toStartWith('vault/')
        ->and(Storage::disk('local')->get($file->path))->not->toContain('ISI-SANGAT-RAHASIA')
        ->and(json_encode($baris))->not->toContain('gaji-direktur', 'text/plain', basename($file->path))
        ->and(ActivityLog::get()->toJson())->not->toContain('gaji-direktur', basename($file->path));
});

it('memakai kunci terpisah dari APP_KEY dan nama acak di disk', function () {
    $file = vault()->store(berkas('abc'), 'laporan');
    $mentah = DB::table('files')->value('name');

    expect(fn () => decrypt($mentah, false))->toThrow(Exception::class)
        ->and($file->path)->not->toContain('laporan-rahasia');
});

it('menolak file di disk yang diubah, dipotong, atau ditambahi', function (Closure $rusak) {
    $file = vault()->store(berkas(random_bytes(150_000)), 'laporan');
    $disk = Storage::disk('local');
    $disk->put($file->path, $rusak($disk->get($file->path)));
    $keluaran = fopen('php://memory', 'w+b');

    expect(fn () => vault()->stream($file, $keluaran))->toThrow(VaultException::class)
        ->and(ftell($keluaran))->toBe(0);
})->with([
    'satu byte diubah di potongan terakhir' => [fn (string $c) => substr($c, 0, -1).(substr($c, -1) === 'a' ? 'b' : 'a')],
    'dipotong tepat di batas potongan' => [fn (string $c) => substr($c, 0, 24 + 65536 + 17)],
    'hanya header' => [fn (string $c) => substr($c, 0, 24)],
    'kosong' => [fn (string $c) => ''],
    'ditambahi' => [fn (string $c) => $c.str_repeat('x', 40)],
]);

it('menolak kunci yang salah dan file yang hilang', function () {
    $file = vault()->store(berkas('abc'), 'laporan');

    Storage::disk('local')->delete($file->path);
    expect(fn () => vault()->contents($file))->toThrow(VaultException::class);

    file_put_contents(config('files.key_path'), base64_encode(random_bytes(32)));
    expect(fn () => $file->fresh()->name)->toThrow(VaultException::class);
});

it('menghapus file sumber setelah berhasil', function () {
    $sumber = berkas('abc');
    $path = $sumber->getRealPath();

    vault()->store($sumber, 'laporan');

    expect(file_exists($path))->toBeFalse();
});

it('menghapus unggahan sementara Livewire beserta metadatanya', function () {
    $disk = Storage::fake(FileUploadConfiguration::disk());
    $disk->put(FileUploadConfiguration::path('abc.bin'), 'isi unggahan');
    $disk->put(FileUploadConfiguration::path('abc.bin.json'), json_encode(['name' => 'rahasia.txt', 'type' => 'text/plain', 'size' => 12, 'hash' => 'abc.bin']));

    $file = vault()->store(new TemporaryUploadedFile('abc.bin', FileUploadConfiguration::disk()), 'laporan');

    expect($file->name)->toBe('rahasia.txt')
        ->and($disk->allFiles(FileUploadConfiguration::directory()))->toBe([]);
});

it('tidak meninggalkan apa pun bila penyimpanan gagal', function () {
    $sumber = berkas('abc');
    $path = $sumber->getRealPath();
    StoredFile::creating(fn () => throw new RuntimeException('database mati'));

    expect(fn () => vault()->store($sumber, 'laporan'))->toThrow(RuntimeException::class)
        ->and(file_exists($path))->toBeFalse()
        ->and(Storage::disk('local')->allFiles('vault'))->toBe([])
        ->and(StoredFile::count())->toBe(0);
});

it('menghapus sumber walau kunci tidak ada', function () {
    unlink(config('files.key_path'));
    $sumber = berkas('abc');
    $path = $sumber->getRealPath();

    expect(fn () => vault()->store($sumber, 'laporan'))->toThrow(VaultException::class)
        ->and(file_exists($path))->toBeFalse();
});

it('menghapus baris dan file, juga bila kunci hilang', function (bool $kunciHilang) {
    $file = vault()->store(berkas('abc'), 'laporan')->fresh();
    $path = $file->path;
    if ($kunciHilang) {
        unlink(config('files.key_path'));
    }

    vault()->delete($file);

    expect(StoredFile::count())->toBe(0);
    if (! $kunciHilang) {
        expect(Storage::disk('local')->exists($path))->toBeFalse();
    }
})->with([false, true]);

// Log aktivitas ditulis saat baris dibuat atau dihapus: gagal di sana tidak boleh meninggalkan pasangan yang pincang.
it('tidak meninggalkan baris tanpa file bila pencatatan log gagal saat menyimpan', function () {
    ActivityLog::creating(fn () => throw new RuntimeException('log gagal'));

    expect(fn () => vault()->store(berkas('abc'), 'laporan'))->toThrow(RuntimeException::class)
        ->and(StoredFile::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('vault'))->toBe([]);
});

it('tidak menghapus apa pun bila pencatatan log gagal saat menghapus', function () {
    $file = vault()->store(berkas('abc'), 'laporan');
    ActivityLog::creating(fn () => throw new RuntimeException('log gagal'));

    expect(fn () => vault()->delete($file))->toThrow(RuntimeException::class)
        ->and(StoredFile::count())->toBe(1)
        // Instance lama menganggap dirinya terhapus; baca ulang dari database.
        ->and(vault()->contents(StoredFile::sole()))->toBe('abc');
});
