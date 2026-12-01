<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\User;
use App\Notifications\BackupFinished;
use App\Support\BackupSettings;
use Illuminate\Support\Arr;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/** Backup penuh database MySQL menjadi .sql.gz lewat mysqldump. */
class DatabaseBackup
{
    public const TIMEOUT = 1800;

    public const STALE_MINUTES = 60;

    /** Baris ini ditulis mysqldump hanya bila dump selesai utuh. */
    private const COMPLETED = '-- Dump completed';

    public function start(string $source, ?User $by): Backup
    {
        $this->failStale();

        return Backup::create([
            'filename' => 'backup-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.sql.gz',
            'status' => 'running',
            'source' => $source,
            'user_id' => $by?->getKey(),
            'user_name' => $by?->name,
        ]);
    }

    /** Tidak melempar: hasilnya ada di status. */
    public function run(Backup $backup): Backup
    {
        $lock = Cache::lock('backup:run', self::TIMEOUT);

        if (! $lock->get()) {
            return $this->finish($backup, 'failed', 'Backup lain sedang berjalan.');
        }

        try {
            $this->dump($backup);
            $this->finish($backup, 'success');
        } catch (Throwable $exception) {
            report($exception);
            File::delete([$backup->path(), $backup->path().'.partial']);
            $this->finish($backup, 'failed', $this->safe($exception->getMessage()));
        } finally {
            $lock->release();
        }

        $this->prune(BackupSettings::values()['keep']);
        $this->notify($backup);

        return $backup;
    }

    /** Tandai backup yang tidak akan selesai sebagai gagal, buang sisanya, dan beri tahu. */
    public function abort(Backup $backup, string $reason): void
    {
        File::delete([$backup->path(), $backup->path().'.partial']);
        $this->finish($backup, 'failed', $reason);
        $this->removeLeftovers();
        $this->notify($backup);
    }

    /** Baris "berjalan" yang prosesnya sudah mati ditandai gagal. */
    public function failStale(): void
    {
        Backup::where('status', 'running')->where('created_at', '<', now()->subMinutes(self::STALE_MINUTES))->get()
            ->each(fn (Backup $backup) => $this->abort($backup, 'Proses terputus sebelum selesai.'));

        $this->removeLeftovers();
    }

    /** File opsi memuat password database; yang lebih tua dari batas dump pasti milik proses yang sudah mati. */
    private function removeLeftovers(): void
    {
        $limit = now()->subSeconds(self::TIMEOUT)->getTimestamp();

        foreach (File::glob(rtrim(config('backup.path'), '/\\').'/.opsi-*.cnf') as $file) {
            if (@filemtime($file) < $limit) {
                File::delete($file);
            }
        }
    }

    /** Simpan sejumlah backup berhasil dan sejumlah catatan gagal terbaru; kegagalan tidak menggusur yang berhasil. */
    public function prune(int $keep): void
    {
        foreach (['success', 'failed'] as $status) {
            Backup::where('status', $status)->orderByDesc('created_at')->orderByDesc('id')->get()
                // Satu file yang macet (misalnya sedang diunduh) tidak menghentikan sisanya; dicoba lagi lain kali.
                ->slice($keep)->each(fn (Backup $backup) => rescue(fn () => $this->delete($backup)));
        }
    }

    public function delete(Backup $backup): void
    {
        File::delete([$backup->path(), $backup->path().'.partial']);

        // Windows menolak menghapus file yang sedang diunduh: barisnya dipertahankan.
        if (File::exists($backup->path())) {
            throw new RuntimeException('File backup sedang dipakai dan belum bisa dihapus.');
        }

        $backup->delete();
    }

    private function dump(Backup $backup): void
    {
        $program = Arr::wrap(config('backup.mysqldump'));
        $database = $this->connection();
        // mysqldump membaca nama berawalan "-" sebagai opsi.
        throw_if(str_starts_with((string) $database['database'], '-'), RuntimeException::class, 'Nama database tidak boleh diawali tanda hubung.');

        if (str_contains($program[0], '/') || str_contains($program[0], '\\')) {
            throw_unless(is_file($program[0]), RuntimeException::class, 'Program mysqldump tidak ditemukan. Atur MYSQLDUMP_PATH di .env.');
        }

        File::ensureDirectoryExists(dirname($backup->path()), 0700);
        $options = $this->writeOptionsFile($database);
        $partial = $backup->path().'.partial';
        $gzip = null;

        try {
            $gzip = gzopen($partial, 'wb6');
            throw_if($gzip === false, RuntimeException::class, 'Folder backup tidak bisa ditulis.');
            $tail = $errors = '';

            $process = new Process([
                ...$program,
                "--defaults-extra-file=$options",
                '--single-transaction', '--routines', '--triggers', '--events', '--hex-blob',
                '--no-tablespaces', '--set-gtid-purged=OFF', '--default-character-set=utf8mb4',
                $database['database'],
            ]);
            $process->setTimeout(self::TIMEOUT)->disableOutput();

            $process->run(function (string $type, string $chunk) use ($gzip, &$tail, &$errors) {
                if ($type === Process::ERR) {
                    $errors = substr($errors.$chunk, -400);

                    return;
                }

                throw_if(gzwrite($gzip, $chunk) !== strlen($chunk), RuntimeException::class, 'Gagal menulis file backup. Periksa ruang disk.');
                $tail = substr($tail.$chunk, -200);
            });

            throw_unless(gzclose($gzip), RuntimeException::class, 'Gagal menutup file backup. Periksa ruang disk.');
            $gzip = null;

            throw_unless($process->isSuccessful(), RuntimeException::class, 'mysqldump gagal (kode '.$process->getExitCode().'). '.trim($errors));
            throw_unless(str_contains($tail, self::COMPLETED), RuntimeException::class, 'Hasil dump tidak lengkap.');
            throw_unless(rename($partial, $backup->path()), RuntimeException::class, 'File backup tidak bisa disimpan.');
        } finally {
            if (is_resource($gzip)) {
                gzclose($gzip);
            }

            File::delete([$options, $partial]);
        }
    }

    /** Password diberikan lewat file yang hanya hidup selama proses: argumen terlihat oleh user lain di server. */
    private function writeOptionsFile(array $database): string
    {
        $quote = fn (string $value) => '"'.str_replace(['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], $value).'"';
        $lines = ['[client]', 'user='.$quote((string) $database['username']), 'password='.$quote((string) ($database['password'] ?? ''))];

        if (filled($database['unix_socket'] ?? null)) {
            $lines[] = 'socket='.$quote($database['unix_socket']);
        } else {
            $lines[] = 'host='.$quote((string) $database['host']);
            $lines[] = 'port='.(int) $database['port'];
        }

        $path = rtrim(config('backup.path'), '/\\').DIRECTORY_SEPARATOR.'.opsi-'.Str::random(20).'.cnf';
        touch($path);
        chmod($path, 0600);
        throw_if(file_put_contents($path, implode("\n", $lines)."\n") === false, RuntimeException::class, 'Folder backup tidak bisa ditulis.');

        return $path;
    }

    private function connection(): array
    {
        $name = config('database.default');

        return (new ConfigurationUrlParser)->parseConfiguration(config("database.connections.$name"));
    }

    private function safe(string $message): string
    {
        $password = (string) ($this->connection()['password'] ?? '');

        if ($password !== '') {
            $message = str_replace($password, '[disamarkan]', $message);
        }

        return Str::limit(mb_scrub($message), 450);
    }

    private function finish(Backup $backup, string $status, ?string $error = null): Backup
    {
        $backup->update([
            'status' => $status,
            'error' => $error,
            'size' => $status === 'success' ? (int) filesize($backup->path()) : 0,
        ]);

        return $backup;
    }

    private function notify(Backup $backup): void
    {
        User::whereRelation('role', 'is_superadmin', true)->where('is_active', true)->get()
            ->each(fn (User $user) => (new BackupFinished($backup->status === 'success', $backup->filename))->sendTo($user));
    }
}
