<?php

use App\Models\Backup;
use App\Models\Setting;
use App\Models\User;
use App\Services\GoLive;
use App\Support\Heartbeat;
use App\Support\MailProof;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

beforeEach(function () {
    // Nilai dari .env lokal tidak boleh ikut menentukan hasil.
    config(['app.seed_admin_password' => null]);
    $this->repo = sys_get_temp_dir().DIRECTORY_SEPARATOR.'golive-'.bin2hex(random_bytes(6));
});

afterEach(function () {
    // File objek git hanya-baca di Windows.
    foreach (is_dir($this->repo) ? File::allFiles($this->repo, true) : [] as $file) {
        @chmod($file->getPathname(), 0666);
    }

    File::deleteDirectory($this->repo);
});

/** @return array{key: string, label: string, status: string, message: string, fix: string} */
function hasilPeriksa(string $key, string $target = 'production', ?string $root = null): array
{
    return collect((new GoLive($root))->run($target))->firstOrFail('key', $key);
}

function statusPeriksa(string $key, string $target = 'production', ?string $root = null): string
{
    return hasilPeriksa($key, $target, $root)['status'];
}

function gitDi(string $folder, string ...$perintah): void
{
    (new Process(['git', '-c', 'user.name=uji', '-c', 'user.email=uji@contoh.test', '-c', 'commit.gpgsign=false', '-c', 'core.hooksPath=/dev/null', ...$perintah], $folder))->mustRun();
}

/** Repo git sementara berisi kunci yang sah; hasilnya path kunci. */
function repoDenganKunci(string $folder): string
{
    File::ensureDirectoryExists("$folder/kunci");
    File::put("$folder/kunci/file.key", base64_encode(random_bytes(32)));
    File::put("$folder/lain.txt", 'isi');
    gitDi($folder, 'init', '-q');
    gitDi($folder, 'add', 'lain.txt');
    gitDi($folder, 'commit', '-qm', 'awal');
    config(['files.key_path' => "$folder/kunci/file.key"]);

    return "$folder/kunci/file.key";
}

function backupBerumur(int $jam, string $status = 'success', bool $adaFile = true): Backup
{
    $backup = Backup::create(['filename' => 'backup-'.fake()->unique()->numerify('########').'.sql.gz', 'status' => $status, 'source' => 'manual', 'size' => 3]);
    $backup->forceFill(['created_at' => now()->subHours($jam)])->save();

    if ($adaFile) {
        File::put($backup->path(), 'isi');
    }

    return $backup;
}

it('menjalankan semua pemeriksaan dalam urutan tetap', function () {
    $hasil = (new GoLive)->run('production');

    expect(array_column($hasil, 'key'))->toBe(['env', 'debug', 'https', 'database', 'smtp', 'scheduler', 'queue', 'backup', 'storage', 'key', 'password', 'twofactor', 'captcha', 'maintenance']);

    foreach ($hasil as $satu) {
        expect($satu['label'])->not->toBe('')
            ->and($satu['status'])->toBeIn(['pass', 'warn', 'fail'])
            ->and($satu['message'])->not->toBe('')
            // Setiap yang belum lolos punya cara memperbaiki.
            ->and($satu['fix'] === '')->toBe($satu['status'] === 'pass', $satu['key']);
    }
});

it('membedakan peringatan biasa dari yang tidak bisa diperiksa', function () {
    config(['app.url' => 'http://aplikasi.contoh.test']);

    expect(hasilPeriksa('https', 'staging'))->toMatchArray(['status' => 'warn', 'unchecked' => false]);
});

it('menolak target yang tidak dikenal', function () {
    (new GoLive)->run('lokal');
})->throws(InvalidArgumentException::class);

it('memeriksa APP_ENV sesuai target', function () {
    config(['app.env' => 'production']);

    expect(statusPeriksa('env', 'production'))->toBe('pass')->and(statusPeriksa('env', 'staging'))->toBe('fail');

    config(['app.env' => 'staging']);
    expect(statusPeriksa('env', 'staging'))->toBe('pass')->and(statusPeriksa('env', 'production'))->toBe('fail');
});

it('memeriksa mode debug mati', function () {
    config(['app.debug' => false]);
    expect(statusPeriksa('debug', 'staging'))->toBe('pass');

    config(['app.debug' => true]);
    expect(statusPeriksa('debug', 'staging'))->toBe('fail')->and(statusPeriksa('debug', 'production'))->toBe('fail');
});

it('memeriksa URL HTTPS, lebih longgar di staging', function () {
    config(['app.url' => 'HTTPS://aplikasi.contoh.test']);
    expect(statusPeriksa('https'))->toBe('pass');

    config(['app.url' => 'http://aplikasi.contoh.test']);
    expect(statusPeriksa('https'))->toBe('fail')->and(statusPeriksa('https', 'staging'))->toBe('warn');
});

it('memeriksa database terhubung dan migrasinya lengkap', function () {
    expect(statusPeriksa('database'))->toBe('pass');

    DB::table('migrations')->where('migration', 'like', '%create_backups_table')->delete();

    expect(hasilPeriksa('database'))->toMatchArray(['status' => 'fail'])
        ->and(hasilPeriksa('database')['message'])->toContain('1 migrasi');
});

it('menandai yang bergantung pada database mati tidak pernah lolos dan tidak error', function () {
    $asli = config('database.default');
    config(['database.connections.rusak' => [...config("database.connections.$asli"), 'url' => null, 'port' => 1], 'database.default' => 'rusak']);
    config(['mail.default' => 'smtp']);
    Cache::flush();

    try {
        $hasil = collect((new GoLive)->run('production'))->keyBy('key');
    } finally {
        config(['database.default' => $asli]);
        DB::purge('rusak');
    }

    expect($hasil['database']['status'])->toBe('fail');

    foreach (['smtp', 'backup', 'password', 'twofactor', 'captcha', 'maintenance'] as $key) {
        expect($hasil[$key]['status'])->toBe('warn', $key)
            ->and($hasil[$key]['message'])->toContain('Tidak bisa diperiksa')
            ->and($hasil[$key]['fix'])->not->toBe('')
            ->and($hasil[$key]['unchecked'])->toBeTrue($key);
    }
});

it('memeriksa email uji terakhir', function () {
    config(['mail.default' => 'smtp']);
    expect(statusPeriksa('smtp'))->toBe('fail');

    $this->freezeSecond();
    MailProof::record();
    expect(statusPeriksa('smtp'))->toBe('pass');

    $this->travel(7)->days();
    expect(statusPeriksa('smtp'))->toBe('pass');

    $this->travel(1)->minutes();
    expect(statusPeriksa('smtp'))->toBe('fail')->and(statusPeriksa('smtp', 'staging'))->toBe('fail');
});

it('menggagalkan mailer yang tidak mengirim apa pun', function () {
    config(['mail.default' => 'log']);

    expect(hasilPeriksa('smtp', 'staging')['status'])->toBe('fail')
        ->and(hasilPeriksa('smtp', 'staging')['message'])->toContain('log');
});

it('memeriksa scheduler hidup', function () {
    expect(statusPeriksa('scheduler'))->toBe('fail');

    Heartbeat::beat('scheduler');
    expect(statusPeriksa('scheduler'))->toBe('pass');

    $this->travel(6)->minutes();
    expect(statusPeriksa('scheduler', 'staging'))->toBe('fail');
});

it('menyebut CACHE_STORE bila cache tidak menyimpan detak', function (string $key) {
    config(['queue.default' => 'database', 'cache.default' => 'array']);
    expect(hasilPeriksa($key)['fix'])->toContain('CACHE_STORE');

    config(['cache.default' => 'database']);
    expect(hasilPeriksa($key)['fix'])->not->toContain('CACHE_STORE');
})->with(['scheduler', 'queue']);

it('memeriksa queue worker hidup', function () {
    config(['queue.default' => 'database']);
    expect(statusPeriksa('queue'))->toBe('fail');

    Heartbeat::beat('queue');
    expect(statusPeriksa('queue'))->toBe('pass');

    $this->travel(6)->minutes();
    expect(statusPeriksa('queue', 'staging'))->toBe('fail');
});

it('tidak menyatakan worker mati selagi backup yang lama berjalan', function () {
    config(['queue.default' => 'database']);
    backupBerumur(0, 'running', false);

    expect(hasilPeriksa('queue')['status'])->toBe('warn')->and(hasilPeriksa('queue')['message'])->toContain('backup')
        // Worker belum terbukti hidup.
        ->and(hasilPeriksa('queue')['unchecked'])->toBeTrue();
});

it('tetap menggagalkan worker bila backup yang tercatat berjalan sudah basi', function () {
    config(['queue.default' => 'database']);
    backupBerumur(2, 'running', false);

    expect(statusPeriksa('queue'))->toBe('fail');
});

it('menggagalkan antrean tanpa worker walau ada detak', function (string $antrean) {
    config(['queue.default' => $antrean]);
    Heartbeat::beat('queue');

    expect(hasilPeriksa('queue')['status'])->toBe('fail')->and(hasilPeriksa('queue')['message'])->toContain($antrean);
})->with(['sync', 'deferred', 'background']);

it('memeriksa backup berhasil yang masih baru', function () {
    expect(statusPeriksa('backup'))->toBe('fail')->and(statusPeriksa('backup', 'staging'))->toBe('warn');

    backupBerumur(23);
    // Yang gagal sesudahnya tidak menghapus bukti backup yang berhasil.
    backupBerumur(1, 'failed', false);

    expect(statusPeriksa('backup'))->toBe('pass');

    $this->travel(2)->hours();
    expect(statusPeriksa('backup'))->toBe('fail')->and(statusPeriksa('backup', 'staging'))->toBe('pass');

    $this->travel(7)->days();
    expect(statusPeriksa('backup', 'staging'))->toBe('warn');
});

it('tidak meloloskan backup yang filenya hilang', function () {
    backupBerumur(1, 'success', false);

    expect(hasilPeriksa('backup')['status'])->toBe('fail')->and(hasilPeriksa('backup')['message'])->toContain('tidak ada');
});

it('memeriksa folder storage bisa ditulis', function () {
    expect(statusPeriksa('storage'))->toBe('pass');

    File::ensureDirectoryExists("$this->repo/logs");
    app()->useStoragePath($this->repo);

    expect(hasilPeriksa('storage')['status'])->toBe('fail')
        ->and(hasilPeriksa('storage')['message'])->toContain('framework')->not->toContain('logs,');
});

it('memeriksa kunci enkripsi ada dan sah', function () {
    $kunci = repoDenganKunci($this->repo);
    expect(statusPeriksa('key', root: $this->repo))->toBe('pass');

    File::put($kunci, 'bukan-kunci');
    expect(statusPeriksa('key', 'staging', $this->repo))->toBe('fail');

    File::delete($kunci);
    expect(statusPeriksa('key', root: $this->repo))->toBe('fail');
});

it('menggagalkan kunci yang terlacak git atau pernah masuk riwayat', function () {
    repoDenganKunci($this->repo);

    gitDi($this->repo, 'add', 'kunci/file.key');
    expect(hasilPeriksa('key', root: $this->repo)['status'])->toBe('fail')
        ->and(hasilPeriksa('key', root: $this->repo)['message'])->toContain('terlacak');

    gitDi($this->repo, 'commit', '-qm', 'kunci');
    gitDi($this->repo, 'rm', '-q', '--cached', 'kunci/file.key');
    gitDi($this->repo, 'commit', '-qm', 'buang');

    expect(hasilPeriksa('key', 'staging', $this->repo)['status'])->toBe('fail')
        ->and(hasilPeriksa('key', 'staging', $this->repo)['message'])->toContain('riwayat');
});

it('menemukan kunci di riwayat cabang lain', function () {
    repoDenganKunci($this->repo);
    gitDi($this->repo, 'checkout', '-qb', 'lain');
    gitDi($this->repo, 'add', 'kunci/file.key');
    gitDi($this->repo, 'commit', '-qm', 'kunci');
    gitDi($this->repo, 'rm', '-q', '--cached', 'kunci/file.key');
    gitDi($this->repo, 'commit', '-qm', 'buang');
    gitDi($this->repo, 'checkout', '-qf', '-');

    expect(statusPeriksa('key', root: $this->repo))->toBe('fail');
});

it('meloloskan kunci bila proyek tanpa repo git atau kunci di luar proyek', function () {
    File::ensureDirectoryExists($this->repo);
    // Folder test: kunci berada di luar $this->repo.
    expect(statusPeriksa('key', root: $this->repo))->toBe('pass');

    gitDi($this->repo, 'init', '-q');
    expect(statusPeriksa('key', root: $this->repo))->toBe('pass');
});

it('memberi peringatan bila git tidak bisa menjawab', function () {
    repoDenganKunci($this->repo);
    foreach (File::allFiles("$this->repo/.git", true) as $file) {
        @chmod($file->getPathname(), 0666);
    }
    File::deleteDirectory("$this->repo/.git");
    File::put("$this->repo/.git", 'gitdir: '.$this->repo.'/tidak-ada');
    Log::spy();

    expect(hasilPeriksa('key', root: $this->repo))->toMatchArray(['status' => 'warn', 'unchecked' => true])
        ->and(hasilPeriksa('key', root: $this->repo)['message'])->toContain('Tidak bisa diperiksa')
        ->and(hasilPeriksa('key', root: $this->repo)['fix'])->toContain('safe.directory');
    // Alasan dari git harus bisa dibaca administrator.
    Log::shouldHaveReceived('warning')->withArgs(fn (string $pesan) => str_contains($pesan, 'fatal'));
});

it('tetap menemukan kunci di riwayat bila foldernya kini tautan ke luar proyek', function () {
    repoDenganKunci($this->repo);
    gitDi($this->repo, 'add', 'kunci/file.key');
    gitDi($this->repo, 'commit', '-qm', 'kunci');
    $luar = $this->repo.'-luar';
    File::moveDirectory("$this->repo/kunci", $luar);

    PHP_OS_FAMILY === 'Windows'
        ? (new Process(['cmd', '/c', 'mklink', '/J', str_replace('/', '\\', "$this->repo/kunci"), str_replace('/', '\\', $luar)]))->mustRun()
        : symlink($luar, "$this->repo/kunci");

    try {
        expect(statusPeriksa('key', root: $this->repo))->toBe('fail');
    } finally {
        // Tautannya dilepas dulu agar pembersihan tidak menyusurinya.
        PHP_OS_FAMILY === 'Windows' ? rmdir("$this->repo/kunci") : unlink("$this->repo/kunci");
        File::deleteDirectory($luar);
    }
});

it('menggagalkan Super Admin yang memakai password bawaan', function () {
    superAdmin();
    expect(statusPeriksa('password', 'staging'))->toBe('fail');
});

it('menggagalkan Super Admin yang memakai SEED_ADMIN_PASSWORD', function () {
    config(['app.seed_admin_password' => 'sandi-awal-panjang-9']);
    User::factory()->superAdmin()->create(['password' => 'sandi-awal-panjang-9']);

    expect(statusPeriksa('password'))->toBe('fail');
});

it('memberi peringatan untuk sisa pengaturan awal', function () {
    $admin = User::factory()->superAdmin()->create(['password' => 'sandi-lain-yang-kuat-9']);
    // Yang nonaktif dan yang bukan Super Admin tidak dihitung.
    User::factory()->superAdmin()->inactive()->create();
    userDengan();
    expect(statusPeriksa('password'))->toBe('pass');

    config(['app.seed_admin_password' => 'sandi-awal-panjang-9']);
    expect(hasilPeriksa('password')['status'])->toBe('warn')
        ->and(hasilPeriksa('password')['message'])->toContain('SEED_ADMIN_PASSWORD');

    config(['app.seed_admin_password' => null]);
    $admin->update(['email' => 'superadmin@template.test']);
    expect(hasilPeriksa('password', 'staging')['status'])->toBe('warn')
        ->and(hasilPeriksa('password', 'staging')['message'])->toContain('superadmin@template.test');
});

it('memeriksa 2FA semua Super Admin aktif', function () {
    $satu = superAdmin();
    $dua = superAdmin();
    User::factory()->superAdmin()->inactive()->create();
    aktifkan2fa($satu);

    expect(statusPeriksa('twofactor'))->toBe('fail')
        ->and(statusPeriksa('twofactor', 'staging'))->toBe('warn')
        ->and(hasilPeriksa('twofactor')['message'])->toContain($dua->email)->not->toContain($satu->email);

    aktifkan2fa($dua);
    expect(statusPeriksa('twofactor'))->toBe('pass');
});

it('memeriksa captcha aktif', function () {
    expect(statusPeriksa('captcha'))->toBe('pass');

    keamanan(['captcha' => false]);
    expect(statusPeriksa('captcha'))->toBe('fail')->and(statusPeriksa('captcha', 'staging'))->toBe('warn');
});

it('memeriksa mode maintenance mati, dari layar maupun artisan down', function () {
    expect(statusPeriksa('maintenance'))->toBe('pass');

    Setting::put('maintenance', true);
    expect(statusPeriksa('maintenance', 'staging'))->toBe('fail');

    Setting::put('maintenance', false);
    $this->mock(MaintenanceMode::class)->shouldReceive('active')->andReturnTrue();
    expect(statusPeriksa('maintenance'))->toBe('fail');
});

it('tidak pernah memuat nilai rahasia di hasil', function () {
    $kunci = repoDenganKunci($this->repo);
    gitDi($this->repo, 'add', 'kunci/file.key');
    config([
        'app.seed_admin_password' => 'sandi-awal-panjang-9',
        'mail.default' => 'smtp',
        'mail.mailers.smtp.password' => 'rahasia-smtp-uji',
        'app.url' => 'http://pengguna:rahasia-url@aplikasi.contoh.test',
    ]);
    User::factory()->superAdmin()->create(['password' => 'sandi-awal-panjang-9']);
    MailProof::record();

    $teks = json_encode([(new GoLive($this->repo))->run('production'), (new GoLive($this->repo))->run('staging')], JSON_UNESCAPED_SLASHES);

    foreach (['sandi-awal-panjang-9', 'rahasia-smtp-uji', 'rahasia-url', trim(File::get($kunci)), config('app.key'), '$2y$'] as $rahasia) {
        expect($teks)->not->toContain($rahasia);
    }
});
