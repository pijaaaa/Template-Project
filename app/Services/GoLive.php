<?php

namespace App\Services;

use App\Models\Backup;
use App\Models\User;
use App\Support\Heartbeat;
use App\Support\Maintenance;
use App\Support\MailProof;
use App\Support\SecuritySettings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Pemeriksaan kesiapan staging/production. Hanya membaca; pesannya tidak memuat nilai rahasia.
 * Setiap pemeriksaan mengembalikan [status, pesan, cara memperbaiki, belum bisa dipastikan?].
 */
class GoLive
{
    public const TARGETS = ['staging' => 'Staging', 'production' => 'Production'];

    private const LABELS = [
        'env' => 'APP_ENV sesuai target',
        'debug' => 'Mode debug mati',
        'https' => 'URL memakai HTTPS',
        'database' => 'Database dan migrasi',
        'smtp' => 'Email terkirim',
        'scheduler' => 'Scheduler hidup',
        'queue' => 'Queue worker hidup',
        'backup' => 'Backup terbaru',
        'storage' => 'Folder storage bisa ditulis',
        'key' => 'Kunci enkripsi file',
        'password' => 'Password bawaan sudah diganti',
        'twofactor' => '2FA Super Admin aktif',
        'captcha' => 'Captcha login aktif',
        'maintenance' => 'Mode maintenance mati',
    ];

    private const SMTP_DAYS = 7;

    private const BACKUP_HOURS = ['staging' => 168, 'production' => 24];

    private const SEEDED_EMAIL = 'superadmin@template.test';

    private string $target;

    /** @param ?string $root folder proyek yang riwayat git-nya diperiksa */
    public function __construct(private ?string $root = null) {}

    /** @return list<array{key: string, label: string, status: 'pass'|'warn'|'fail', message: string, fix: string, unchecked: bool}> */
    public function run(string $target): array
    {
        if (! isset(self::TARGETS[$target])) {
            throw new InvalidArgumentException("Target go-live tidak dikenal: $target");
        }

        $this->target = $target;
        $results = [];

        foreach (self::LABELS as $key => $label) {
            try {
                $result = $this->{$key.'Check'}();
            } catch (Throwable $exception) {
                // Hanya jenisnya: pesan error koneksi atau proses bisa memuat rahasia.
                Log::warning("Pemeriksaan go-live \"$key\" gagal: ".$exception::class);
                $result = $this->unchecked('Tidak bisa diperiksa.', 'Lihat storage/logs, perbaiki penyebabnya, lalu periksa ulang.');
            }

            [$status, $message, $fix] = $result;
            $unchecked = $result[3] ?? false;
            $results[] = compact('key', 'label', 'status', 'message', 'fix', 'unchecked');
        }

        return $results;
    }

    private function envCheck(): array
    {
        $env = (string) config('app.env');

        return $env === $this->target
            ? $this->pass("APP_ENV bernilai \"$env\".")
            : $this->fail("APP_ENV bernilai \"$env\".", "Isi APP_ENV={$this->target} di .env, lalu jalankan php artisan config:cache.");
    }

    private function debugCheck(): array
    {
        return config('app.debug')
            ? $this->fail('Mode debug menyala: rincian error terlihat pengunjung.', 'Isi APP_DEBUG=false.')
            : $this->pass('Mode debug mati.');
    }

    private function httpsCheck(): array
    {
        return str_starts_with(strtolower((string) config('app.url')), 'https://')
            ? $this->pass('APP_URL memakai https://.')
            : $this->strict('APP_URL belum memakai https://.', 'Pasang sertifikat di web server, lalu isi APP_URL=https://... dan SESSION_SECURE_COOKIE=true.');
    }

    private function databaseCheck(): array
    {
        try {
            $migrator = app('migrator');

            if (! $migrator->repositoryExists()) {
                return $this->fail('Database belum dimigrasi.', 'Jalankan php artisan migrate --force.');
            }

            $files = $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]);
            $missing = count(array_diff(array_keys($files), $migrator->getRepository()->getRan()));
        } catch (Throwable) {
            return $this->fail('Database tidak bisa dihubungi.', 'Periksa DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, dan DB_PASSWORD.');
        }

        return $missing === 0
            ? $this->pass('Database terhubung dan migrasinya lengkap.')
            : $this->fail("Ada $missing migrasi yang belum dijalankan.", 'Jalankan php artisan migrate --force.');
    }

    private function smtpCheck(): array
    {
        if (! MailProof::sends()) {
            return $this->fail('Mailer "'.config('mail.default').'" tidak dipastikan mengirim email.', 'Isi MAIL_MAILER=smtp beserta akun SMTP-nya.');
        }

        $at = MailProof::at();

        return $at?->greaterThanOrEqualTo(now()->subDays(self::SMTP_DAYS)->startOfSecond())
            ? $this->pass('Server email menerima email uji pada '.$at->format('d-m-Y H:i').'.')
            : $this->fail('Belum ada email uji yang berhasil dalam '.self::SMTP_DAYS.' hari terakhir dengan pengaturan ini.', 'Tekan "Kirim email uji" di halaman ini, lalu pastikan emailnya sampai.');
    }

    private function schedulerCheck(): array
    {
        return Heartbeat::alive('scheduler')
            ? $this->pass('Detak terakhir '.$this->lastSeen('scheduler').'.')
            : $this->fail('Tidak ada detak dalam '.Heartbeat::MINUTES.' menit terakhir (terakhir: '.$this->lastSeen('scheduler').').', $this->heartbeatFix('Pasang cron "php artisan schedule:run" tiap menit (lokal: php artisan schedule:work).'));
    }

    private function queueCheck(): array
    {
        $driver = config('queue.connections.'.config('queue.default').'.driver');

        // deferred dan background mengerjakan job tanpa worker, jadi detaknya tidak membuktikan apa pun.
        if (in_array($driver, ['sync', 'null', 'deferred', 'background'], true)) {
            return $this->fail("Antrean \"$driver\" tidak memakai worker.", 'Isi QUEUE_CONNECTION=database dan jalankan php artisan queue:work.');
        }

        if (Heartbeat::alive('queue')) {
            return $this->pass('Detak terakhir '.$this->lastSeen('queue').'.');
        }

        // Satu worker yang sedang membuat backup belum sempat mengerjakan pemeriksaan.
        if (Backup::where('status', 'running')->where('created_at', '>=', now()->subMinutes(DatabaseBackup::STALE_MINUTES))->exists()) {
            return $this->unchecked('Belum ada detak baru, sementara backup sedang berjalan.', 'Periksa ulang setelah backup selesai.');
        }

        return $this->fail('Tidak ada detak dalam '.Heartbeat::MINUTES.' menit terakhir (terakhir: '.$this->lastSeen('queue').').', $this->heartbeatFix('Jalankan php artisan queue:work (di server lewat Supervisor atau layanan sejenis); detaknya dikirim oleh scheduler.'));
    }

    private function backupCheck(): array
    {
        $latest = Backup::where('status', 'success')->orderByDesc('created_at')->orderByDesc('id')->first();
        $fix = 'Buat backup di Pengaturan > Backup dan atur jadwalnya.';

        if (! $latest) {
            return $this->strict('Belum ada backup yang berhasil.', $fix);
        }

        $time = $latest->created_at->format('d-m-Y H:i');

        if (! is_file($latest->path())) {
            return $this->strict("File backup terbaru ($time) tidak ada di server.", $fix);
        }

        $hours = self::BACKUP_HOURS[$this->target];

        return $latest->created_at->greaterThanOrEqualTo(now()->subHours($hours))
            ? $this->pass("Backup terbaru $time.")
            : $this->strict("Backup terbaru $time, lebih lama dari $hours jam.", $fix);
    }

    private function storageCheck(): array
    {
        $folders = ['storage/app' => storage_path('app'), 'storage/logs' => storage_path('logs')];

        foreach (['cache', 'sessions', 'views'] as $name) {
            $folders["storage/framework/$name"] = storage_path("framework/$name");
        }

        $folders['bootstrap/cache'] = app()->bootstrapPath('cache');
        $blocked = array_keys(array_filter($folders, fn (string $path) => ! is_dir($path) || ! is_writable($path)));

        return $blocked === []
            ? $this->pass('Semua folder yang dibutuhkan bisa ditulis.')
            : $this->fail('Tidak ada atau tidak bisa ditulis: '.implode(', ', $blocked).'.', 'Buat foldernya dan beri hak tulis kepada user web server dan queue worker.');
    }

    private function keyCheck(): array
    {
        if (! app(FileVault::class)->keyAvailable()) {
            return $this->fail('Kunci enkripsi file tidak ada atau rusak.', 'Pulihkan dari cadangan; untuk instalasi baru jalankan php artisan files:key.');
        }

        $paths = $this->keyPaths();

        if ($paths === []) {
            return $this->pass('Kunci ada dan berada di luar repo git.');
        }

        $leaked = 'Anggap kunci sudah bocor: keluarkan dari git beserta riwayatnya, dan jangan pakai kunci itu untuk data sungguhan.';

        try {
            if ($this->git('ls-files', '--', ...$paths) !== '') {
                return $this->fail('Kunci enkripsi terlacak git.', $leaked);
            }

            return $this->git('log', '--all', '--format=%h', '-n', '1', '--', ...$paths) === ''
                ? $this->pass('Kunci ada, tidak terlacak, dan tidak ada di riwayat git.')
                : $this->fail('Kunci enkripsi pernah masuk riwayat git.', $leaked);
        } catch (ProcessFailedException $exception) {
            // Pesan git tidak memuat isi file, dan tanpanya penyebabnya tidak bisa ditemukan.
            Log::warning('Pemeriksaan kunci, git gagal: '.trim($exception->getProcess()->getErrorOutput()));

            return $this->unchecked('Tidak bisa diperiksa: git tidak bisa membaca repo proyek.', 'Rinciannya di storage/logs. Bila tertulis "dubious ownership", jalankan git config --global --add safe.directory <folder proyek> sebagai user web server.');
        }
    }

    /**
     * Pathspec kunci terhadap repo proyek; kosong bila tidak ada repo atau kuncinya di luar proyek.
     * Dua bentuk diperiksa: path seperti yang diatur, dan tujuan aslinya bila ada symlink atau junction.
     *
     * @return list<string>
     */
    private function keyPaths(): array
    {
        $root = $this->root ?? base_path();

        if (! file_exists("$root/.git")) {
            return [];
        }

        $key = (string) config('files.key_path');
        $paths = [];

        foreach ([[$root, $key], [(string) realpath($root), (string) realpath($key)]] as [$folder, $file]) {
            $folder = rtrim(str_replace('\\', '/', $folder), '/').'/';
            $file = str_replace('\\', '/', $file);

            if (strncasecmp($file, $folder, strlen($folder)) === 0) {
                $paths[] = ':(icase,literal)'.substr($file, strlen($folder));
            }
        }

        return array_values(array_unique($paths));
    }

    private function git(string ...$arguments): string
    {
        // GIT_DIR warisan proses induk akan mengalihkan pemeriksaan ke repo lain.
        $process = new Process(['git', ...$arguments], $this->root ?? base_path(), ['GIT_DIR' => false, 'GIT_WORK_TREE' => false, 'GIT_OPTIONAL_LOCKS' => '0'], timeout: 15);

        return trim($process->mustRun()->getOutput());
    }

    private function passwordCheck(): array
    {
        $admins = $this->superAdmins();
        $defaults = array_filter(['password', config('app.seed_admin_password')]);
        $weak = $admins->filter(fn (User $user) => collect($defaults)->contains(fn (string $password) => Hash::check($password, $user->password)));

        if ($weak->isNotEmpty()) {
            return $this->fail('Super Admin masih memakai password bawaan: '.$weak->pluck('email')->implode(', ').'.', 'Ganti lewat halaman Profil akun tersebut.');
        }

        $notes = [];

        if ($admins->contains('email', self::SEEDED_EMAIL)) {
            $notes[] = 'Akun bawaan '.self::SEEDED_EMAIL.' masih dipakai.';
        }

        if (filled(config('app.seed_admin_password'))) {
            $notes[] = 'SEED_ADMIN_PASSWORD masih terisi di .env.';
        }

        return $notes === []
            ? $this->pass('Tidak ada Super Admin dengan password bawaan.')
            : $this->warn(implode(' ', $notes), 'Ganti email akun bawaan dan kosongkan SEED_ADMIN_PASSWORD.');
    }

    private function twofactorCheck(): array
    {
        $without = $this->superAdmins()->whereNull('two_factor_confirmed_at');

        return $without->isEmpty()
            ? $this->pass('Semua Super Admin aktif memakai 2FA.')
            : $this->strict('Belum memakai 2FA: '.$without->pluck('email')->implode(', ').'.', 'Aktifkan 2FA di halaman Profil akun tersebut.');
    }

    private function captchaCheck(): array
    {
        return SecuritySettings::captcha()
            ? $this->pass('Captcha login aktif.')
            : $this->strict('Captcha login mati.', 'Nyalakan di Pengaturan > Keamanan.');
    }

    private function maintenanceCheck(): array
    {
        if (Maintenance::active()) {
            return $this->fail('Mode maintenance menyala.', 'Matikan di Pengaturan > Maintenance.');
        }

        return app()->isDownForMaintenance()
            ? $this->fail('Aplikasi sedang "artisan down".', 'Jalankan php artisan up.')
            : $this->pass('Mode maintenance mati.');
    }

    /** @return Collection<int, User> */
    private function superAdmins(): Collection
    {
        return User::where('is_active', true)->whereRelation('role', 'is_superadmin', true)->orderBy('email')->get();
    }

    private function lastSeen(string $name): string
    {
        return Heartbeat::lastSeen($name)?->format('d-m-Y H:i') ?? 'belum pernah';
    }

    private function heartbeatFix(string $default): string
    {
        $store = config('cache.default');

        return in_array(config("cache.stores.$store.driver"), ['array', 'null'], true)
            ? "CACHE_STORE=$store tidak menyimpan detak antar proses: isi CACHE_STORE=database."
            : $default;
    }

    private function pass(string $message): array
    {
        return ['pass', $message, ''];
    }

    private function warn(string $message, string $fix): array
    {
        return ['warn', $message, $fix];
    }

    private function fail(string $message, string $fix): array
    {
        return ['fail', $message, $fix];
    }

    /** Peringatan yang juga menahan status "siap": hasilnya belum diketahui. */
    private function unchecked(string $message, string $fix): array
    {
        return ['warn', $message, $fix, true];
    }

    /** Wajib di production, cukup peringatan di staging. */
    private function strict(string $message, string $fix): array
    {
        return $this->target === 'production' ? $this->fail($message, $fix) : $this->warn($message, $fix);
    }
}
