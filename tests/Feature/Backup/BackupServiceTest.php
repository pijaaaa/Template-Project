<?php

use App\Models\Backup;
use App\Models\Setting;
use App\Notifications\BackupFinished;
use App\Services\DatabaseBackup;
use App\Support\BackupSettings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

/** mysqldump tiruan: mencatat argumen dan file opsinya, lalu berperilaku sesuai $mode. */
function palsukanDump(string $mode = 'berhasil'): string
{
    $dir = storage_path('framework/testing/sensitif/dump');
    File::ensureDirectoryExists($dir);
    File::put("$dir/dump.php", <<<'PHP'
<?php
file_put_contents(__DIR__.'/argv.json', json_encode($argv));
foreach ($argv as $a) {
    if (str_starts_with($a, '--defaults-extra-file=')) {
        copy(substr($a, 22), __DIR__.'/opsi.txt');
    }
}
$mode = file_get_contents(__DIR__.'/mode.txt');
echo "-- MySQL dump\nCREATE TABLE `contoh` (id int);\n";
if ($mode === 'gagal') {
    fwrite(STDERR, "mysqldump: Got error: Access denied (sandi-\"rahasia\"\\9)\n");
    exit(2);
}
if ($mode !== 'terpotong') {
    echo "-- Dump completed on 2026-12-01\n";
}
PHP);
    File::put("$dir/mode.txt", $mode);
    config(['backup.mysqldump' => [PHP_BINARY, "$dir/dump.php"]]);

    return $dir;
}

function backupBaru(): Backup
{
    $layanan = app(DatabaseBackup::class);

    return $layanan->run($layanan->start('manual', null));
}

/** @return list<string> */
function isiFolderBackup(): array
{
    return array_map(fn ($file) => $file->getFilename(), File::allFiles(config('backup.path'), true));
}

// Memakai mysqldump sungguhan (MYSQLDUMP_PATH di .env).
it('menghasilkan sql.gz berisi struktur seluruh tabel', function () {
    $backup = backupBaru();

    expect($backup->error)->toBeNull()->and($backup->status)->toBe('success')
        ->and($backup->filename)->toEndWith('.sql.gz')
        ->and($backup->size)->toBe(filesize($backup->path()))->toBeGreaterThan(500);

    $isi = gzdecode(file_get_contents($backup->path()));
    expect($isi)->toContain('CREATE TABLE `users`', 'CREATE TABLE `activity_logs`', 'CREATE TABLE `settings`', '-- Dump completed');
    expect(isiFolderBackup())->toBe([$backup->filename]);
});

it('memberi password lewat file opsi sementara, bukan argumen', function () {
    $dir = palsukanDump();
    config(['database.connections.mysql.password' => 'sandi-"rahasia"\\9']);

    $backup = backupBaru();

    $argv = json_decode(File::get("$dir/argv.json"), true);
    expect($backup->status)->toBe('success')
        ->and($argv[1])->toStartWith('--defaults-extra-file=')
        ->and($argv)->toContain('--single-transaction', '--routines', '--triggers', '--events', '--hex-blob')
        ->and(implode(' ', $argv))->not->toContain('rahasia')
        ->and(File::get("$dir/opsi.txt"))->toContain('[client]', 'password="sandi-\\"rahasia\\"\\\\9"', 'user="root"')
        ->and(file_exists(substr($argv[1], 22)))->toBeFalse()
        ->and(isiFolderBackup())->toBe([$backup->filename]);
});

it('menandai gagal tanpa meninggalkan file apa pun', function (string $mode) {
    $mode === 'tidak ada' ? config(['backup.mysqldump' => storage_path('tidak/ada/mysqldump.exe')]) : palsukanDump($mode);
    config(['database.connections.mysql.password' => 'sandi-"rahasia"\\9']);

    $backup = backupBaru();

    expect($backup->status)->toBe('failed')
        ->and($backup->error)->not->toBeEmpty()->not->toContain('rahasia')
        ->and(isiFolderBackup())->toBe([]);
})->with(['tidak ada', 'gagal', 'terpotong']);

it('menandai backup yang terputus sebagai gagal', function () {
    palsukanDump();
    $lama = app(DatabaseBackup::class)->start('manual', null);

    $this->travel(61)->minutes();
    app(DatabaseBackup::class)->failStale();

    expect($lama->fresh()->status)->toBe('failed');
});

// Proses yang dimatikan paksa tidak menjalankan finally: sisanya dibersihkan dan tetap diberitahukan.
it('memberi tahu tentang backup yang terputus', function () {
    palsukanDump();
    $admin = superAdmin();
    app(DatabaseBackup::class)->start('schedule', null);
    $this->travel(61)->minutes();

    app(DatabaseBackup::class)->failStale();

    Notification::assertSentToTimes($admin, BackupFinished::class, 1);
});

it('membersihkan file opsi berisi password yang tertinggal', function () {
    $lama = config('backup.path').'/.opsi-lama.cnf';
    $baru = config('backup.path').'/.opsi-baru.cnf';
    File::put($lama, 'password="x"');
    File::put($baru, 'password="x"');
    touch($lama, now()->subSeconds(DatabaseBackup::TIMEOUT + 60)->getTimestamp());

    app(DatabaseBackup::class)->failStale();

    expect(file_exists($lama))->toBeFalse()->and(file_exists($baru))->toBeTrue();
});

it('memeriksa backup terputus tiap jam', function () {
    $acara = collect(app(Schedule::class)->events())->first(fn ($event) => $event->description === 'backup:bersihkan');

    expect($acara)->not->toBeNull()->and($acara->expression)->toBe('0 * * * *');
});

it('tidak menjalankan dua backup bersamaan', function () {
    palsukanDump();
    $kunci = Cache::lock('backup:run', 60);
    $kunci->get();

    $backup = backupBaru();

    expect($backup->status)->toBe('failed')->and($backup->error)->toContain('sedang berjalan')->and(isiFolderBackup())->toBe([]);
    $kunci->release();
    expect(backupBaru()->status)->toBe('success');
});

it('menyisakan sejumlah backup berhasil terbaru beserta filenya', function () {
    palsukanDump();
    Setting::put('backup', ['keep' => 2]);
    $semua = [];

    foreach (range(1, 4) as $ke) {
        $this->travel(1)->minutes();
        $semua[] = backupBaru();
    }

    expect(Backup::orderBy('id')->pluck('id')->all())->toBe([$semua[2]->id, $semua[3]->id])
        ->and(isiFolderBackup())->toEqualCanonicalizing([$semua[2]->filename, $semua[3]->filename]);
});

it('tidak menghapus backup berhasil gara-gara backup yang gagal', function () {
    palsukanDump();
    Setting::put('backup', ['keep' => 1]);
    $berhasil = backupBaru();

    palsukanDump('gagal');
    foreach (range(1, 3) as $ke) {
        $this->travel(1)->minutes();
        backupBaru();
    }

    expect($berhasil->fresh())->not->toBeNull()->and(file_exists($berhasil->path()))->toBeTrue()
        ->and(Backup::where('status', 'failed')->count())->toBe(1);
});

it('menentukan waktunya menurut jadwal', function (array $nilai, string $waktu, bool $jatuhTempo) {
    Setting::put('backup', $nilai);

    expect(BackupSettings::due(Carbon::parse($waktu)))->toBe($jatuhTempo);
})->with([
    'mati' => [['schedule' => 'off', 'time' => '02:00'], '2026-12-07 02:00', false],
    'harian pada menitnya' => [['schedule' => 'daily', 'time' => '02:00'], '2026-12-08 02:00', true],
    'harian menit lain' => [['schedule' => 'daily', 'time' => '02:00'], '2026-12-08 02:01', false],
    'mingguan Senin' => [['schedule' => 'weekly', 'time' => '23:30'], '2026-12-07 23:30', true],
    'mingguan Selasa' => [['schedule' => 'weekly', 'time' => '23:30'], '2026-12-08 23:30', false],
]);

it('memakai bawaan untuk pengaturan rusak', function (mixed $nilai) {
    Setting::put('backup', $nilai);

    expect(BackupSettings::values())->toBe(['schedule' => 'off', 'time' => '02:00', 'keep' => 7]);
})->with([
    'bukan array' => ['x'],
    'tipe dan batas salah' => [['schedule' => 'tiap detik', 'time' => '25:99', 'keep' => 0]],
    'angka berupa teks' => [['time' => 200, 'keep' => '9']],
]);

it('memberi tahu Super Admin aktif tentang hasilnya', function (string $mode, bool $berhasil) {
    palsukanDump($mode);
    $admin = superAdmin();
    $nonaktif = superAdmin();
    superAdmin();
    $nonaktif->update(['is_active' => false]);
    $biasa = userDengan();

    backupBaru();

    Notification::assertSentTo($admin, BackupFinished::class, fn (BackupFinished $n) => str_contains((string) $n->toMail($admin)->subject, $berhasil ? 'berhasil' : 'gagal'));
    Notification::assertNotSentTo([$nonaktif, $biasa], BackupFinished::class);
})->with([['berhasil', true], ['gagal', false]]);

it('mengikuti saklar modul backup', function () {
    palsukanDump();
    superAdmin();
    saklarEmail(true, ['backup' => false]);

    backupBaru();

    Notification::assertNothingSent();
});

it('berjalan lewat command dengan kode keluar yang benar', function () {
    palsukanDump();
    $this->artisan('backup:run')->assertSuccessful();
    expect(Backup::latest('id')->first()->source)->toBe('manual');

    $this->travel(1)->minutes();
    $this->artisan('backup:run', ['--scheduled' => true])->assertSuccessful();
    expect(Backup::latest('id')->first()->source)->toBe('schedule');

    palsukanDump('gagal');
    $this->artisan('backup:run')->assertFailed();
});

it('dijadwalkan tiap menit dan hanya jalan saat jatuh tempo', function () {
    $acara = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'backup:run --scheduled'));

    expect($acara)->not->toBeNull()->and($acara->expression)->toBe('* * * * *');

    Setting::put('backup', ['schedule' => 'daily', 'time' => '02:00']);
    $this->travelTo(Carbon::parse('2026-12-08 02:00:10'));
    expect($acara->filtersPass(app()))->toBeTrue();
    $this->travelTo(Carbon::parse('2026-12-08 03:00:00'));
    expect($acara->filtersPass(app()))->toBeFalse();
});
