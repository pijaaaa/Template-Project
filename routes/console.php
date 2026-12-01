<?php

use App\Jobs\QueueHeartbeat;
use App\Models\Setting;
use App\Services\DatabaseBackup;
use App\Services\LoginLock;
use App\Support\BackupSettings;
use App\Support\Heartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('db:create-test', function () {
    DB::statement('CREATE DATABASE IF NOT EXISTS template_laravel_test');
    $this->info('Database template_laravel_test siap.');
})->purpose('Buat database MySQL untuk test');

Artisan::command('files:key {--if-missing : Diam bila kunci sudah ada}', function () {
    $path = config('files.key_path');

    if (file_exists($path)) {
        if ($this->option('if-missing')) {
            return 0;
        }

        $this->error('Kunci enkripsi file sudah ada dan tidak ditimpa: file lama tidak akan bisa dibuka dengan kunci baru.');

        return 1;
    }

    File::ensureDirectoryExists(dirname($path), 0700);
    // Mode x: gagal bila file muncul di antara pemeriksaan dan penulisan.
    $handle = fopen($path, 'x');
    fwrite($handle, base64_encode(random_bytes(32)));
    fclose($handle);
    chmod($path, 0600);

    $this->info('Kunci enkripsi file dibuat di storage/app/keys. Cadangkan di tempat terpisah: jika hilang, file unggahan tidak bisa dibuka lagi.');

    return 0;
})->purpose('Membuat kunci enkripsi file unggahan');

// Paling awal: perintah terjadwal yang lama (backup) tidak boleh menunda detak.
Schedule::call(function () {
    Heartbeat::beat('scheduler');
    QueueHeartbeat::dispatch();
})->name('heartbeat')->everyMinute();

// Unggahan sementara Livewire belum terenkripsi: yang tidak jadi disimpan dibuang tiap jam.
Artisan::command('files:clean-temp', function () {
    $disk = FileUploadConfiguration::storage();
    $old = collect($disk->allFiles(FileUploadConfiguration::directory()))
        ->filter(fn (string $path) => $disk->lastModified($path) < now()->subHour()->getTimestamp());
    $disk->delete($old->all());

    $this->info($old->count().' file sementara dihapus.');
})->purpose('Hapus unggahan sementara yang lebih dari satu jam');

Schedule::command('files:clean-temp')->hourly();

Artisan::command('backup:run {--scheduled : Dicatat sebagai backup terjadwal}', function (DatabaseBackup $service) {
    $backup = $service->run($service->start($this->option('scheduled') ? 'schedule' : 'manual', null));

    if ($backup->status !== 'success') {
        $this->error("Backup gagal: $backup->error");

        return 1;
    }

    $this->info("Backup selesai: $backup->filename");

    return 0;
})->purpose('Backup database menjadi .sql.gz');

// Backup yang prosesnya mati tidak menunggu jadwal berikutnya untuk diberitahukan dan dibersihkan.
Schedule::call(fn () => app(DatabaseBackup::class)->failStale())->name('backup:bersihkan')->hourly();

// Diperiksa tiap menit agar jadwal yang diubah dari layar langsung berlaku.
Schedule::command('backup:run --scheduled')->everyMinute()
    ->when(fn () => BackupSettings::due(now()))->withoutOverlapping(60);

Artisan::command('maintenance:off', function () {
    Setting::put('maintenance', false);
    $this->info('Mode maintenance dimatikan.');
})->purpose('Matikan mode maintenance secara darurat');

Artisan::command('auth:unlock {email} {--ip= : Buka juga blokir alamat IP ini}', function (LoginLock $lock) {
    $lock->clear($this->argument('email'), $this->option('ip'));
    $this->info('Kunci login dibuka.');
})->purpose('Buka kunci login secara darurat');
