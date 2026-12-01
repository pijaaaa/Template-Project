<?php

use App\Jobs\RunBackup;
use App\Livewire\Settings\Backups;
use App\Models\ActivityLog;
use App\Models\Backup;
use App\Models\Menu;
use App\Models\RoleMenuPermission;
use App\Models\Setting;
use App\Models\User;
use App\Services\DatabaseBackup;
use App\Support\SensitiveAccess;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    Notification::fake();
    menu('backups');
});

function pemilik(): User
{
    test()->actingAs($admin = superAdmin());

    return $admin;
}

function backupTersimpan(string $status = 'success', ?string $isi = 'isi-backup'): Backup
{
    $backup = Backup::create(['filename' => 'backup-'.fake()->unique()->numerify('########').'.sql.gz', 'status' => $status, 'source' => 'manual', 'size' => strlen((string) $isi)]);

    if ($isi !== null) {
        File::put($backup->path(), $isi);
    }

    return $backup;
}

it('hanya untuk Super Admin, walau hak menunya diberikan', function () {
    $backup = backupTersimpan();
    $this->actingAs(userDengan(['backups' => ['view', 'create', 'update', 'delete']]));
    SensitiveAccess::confirm();

    $this->get('/pengaturan/backup')->assertForbidden();
    $this->get(route('backups.download', $backup->id))->assertForbidden();
    Livewire::test(Backups::class)->assertForbidden();
});

it('menolak password salah dan membatasi percobaan', function () {
    pemilik();
    $halaman = Livewire::test(Backups::class);

    foreach (range(1, 5) as $ke) {
        $halaman->set('currentPassword', 'salah-sekali')->call('confirmPassword')->assertHasErrors('currentPassword')->assertSet('currentPassword', '');
        expect(SensitiveAccess::confirmed())->toBeFalse();
    }

    $halaman->set('currentPassword', 'password')->call('confirmPassword')->assertHasErrors('currentPassword')->assertSee('Terlalu banyak percobaan');
    expect(SensitiveAccess::confirmed())->toBeFalse();

    $this->travel(61)->seconds();
    $halaman->set('currentPassword', 'password')->call('confirmPassword')->assertHasNoErrors()->assertSet('currentPassword', '');
    expect(SensitiveAccess::confirmed())->toBeTrue()->and(json_encode($halaman->snapshot))->not->toContain('password"');
});

it('membuat konfirmasi kedaluwarsa setelah 15 menit dan hanya untuk user itu', function () {
    pemilik();
    SensitiveAccess::confirm();

    $this->travel(14)->minutes();
    expect(SensitiveAccess::confirmed())->toBeTrue();

    $this->actingAs(superAdmin());
    expect(SensitiveAccess::confirmed())->toBeFalse();

    pemilik();
    SensitiveAccess::confirm();
    $this->travel(16)->minutes();
    expect(SensitiveAccess::confirmed())->toBeFalse();
});

it('meminta konfirmasi sebelum mengunduh, lalu mencatat unduhannya', function () {
    $backup = backupTersimpan();
    $admin = pemilik();

    $this->get(route('backups.download', $backup->id))->assertRedirect(route('settings.backups'));
    expect(ActivityLog::where('action', 'download')->count())->toBe(0);
    Livewire::test(Backups::class)->assertDontSeeHtml(route('backups.download', $backup->id));

    SensitiveAccess::confirm();
    Livewire::test(Backups::class)->assertSeeHtml(route('backups.download', $backup->id));
    $respons = $this->get(route('backups.download', $backup->id))->assertOk()->assertDownload($backup->filename);

    expect($respons->getFile()->getContent())->toBe('isi-backup')
        ->and(ActivityLog::where('action', 'download')->sole()->only('module', 'user_id'))->toBe(['module' => 'backups', 'user_id' => $admin->id]);
});

it('menjawab 404 untuk backup yang tidak bisa diunduh', function (Closure $id) {
    pemilik();
    SensitiveAccess::confirm();

    $this->get('/pengaturan/backup/'.$id().'/unduh')->assertNotFound();
    expect(ActivityLog::where('action', 'download')->count())->toBe(0);
})->with([
    'tidak ada' => [fn () => 999999],
    'gagal' => [fn () => backupTersimpan('failed')->id],
    'masih berjalan' => [fn () => backupTersimpan('running')->id],
    'file hilang' => [fn () => backupTersimpan(isi: null)->id],
    'bukan angka' => [fn () => '..%2F..%2F.env'],
]);

it('mengantrekan satu backup dan menolak yang kedua', function () {
    Queue::fake();
    $admin = pemilik();
    $halaman = Livewire::test(Backups::class);

    $halaman->call('create')->assertDispatched('toast');
    $halaman->call('create')->assertDispatched('toast', type: 'error');

    Queue::assertPushed(RunBackup::class, 1);
    expect(Backup::sole()->only('status', 'source', 'user_id'))->toBe(['status' => 'running', 'source' => 'manual', 'user_id' => $admin->id])
        ->and(ActivityLog::where('module', 'backups')->where('action', 'created')->count())->toBe(1);
});

it('menjalankan backup lewat job dan menandai job yang berhenti sebagai gagal', function () {
    config(['backup.mysqldump' => storage_path('tidak/ada/mysqldump.exe')]);
    $berjalan = backupTersimpan('running', null);

    (new RunBackup($berjalan))->handle(app(DatabaseBackup::class));
    expect($berjalan->fresh()->status)->toBe('failed');

    $lain = backupTersimpan('running', null);
    (new RunBackup($lain))->failed(new RuntimeException('mati'));
    expect($lain->fresh()->status)->toBe('failed');

    $jadi = backupTersimpan('success');
    (new RunBackup($jadi))->handle(app(DatabaseBackup::class));
    (new RunBackup($jadi))->failed(null);
    expect($jadi->fresh()->status)->toBe('success')->and(file_exists($jadi->path()))->toBeTrue();
});

it('memberi antrean waktu lebih lama daripada batas backup', function () {
    expect(config('queue.connections.database.retry_after'))->toBeGreaterThan((new RunBackup(new Backup))->timeout)
        ->and((new RunBackup(new Backup))->tries)->toBe(1);
});

// Batas proses mysqldump harus lebih dulu habis daripada batas job, agar file opsinya sempat dihapus.
it('memberi job waktu lebih lama daripada proses dump', function () {
    expect((new RunBackup(new Backup))->timeout)->toBeGreaterThan(DatabaseBackup::TIMEOUT + 60);
});

it('menandai backup terputus saat halaman dibuka agar bisa membuat yang baru', function () {
    Queue::fake();
    pemilik();
    $lama = backupTersimpan('running', null);
    $this->travel(61)->minutes();

    Livewire::test(Backups::class)->call('create');

    expect($lama->fresh()->status)->toBe('failed');
    Queue::assertPushed(RunBackup::class, 1);
});

it('menghapus baris beserta filenya, kecuali yang masih berjalan', function () {
    pemilik();
    SensitiveAccess::confirm();
    $selesai = backupTersimpan();
    $berjalan = backupTersimpan('running', null);

    Livewire::test(Backups::class)->call('delete', $selesai->id)->assertDispatched('toast')
        ->call('delete', $berjalan->id)->assertDispatched('toast', type: 'error');

    expect(Backup::pluck('id')->all())->toBe([$berjalan->id])->and(file_exists($selesai->path()))->toBeFalse()
        ->and(ActivityLog::where('module', 'backups')->where('action', 'deleted')->count())->toBe(1);

    Livewire::test(Backups::class)->call('delete', 999999)->assertNotFound();
});

it('menyimpan jadwal dan retensi serta mencatatnya', function () {
    pemilik();
    SensitiveAccess::confirm();

    Livewire::test(Backups::class)->set('schedule', 'daily')->set('time', '23:45')->set('keep', 3)
        ->call('saveSettings')->assertHasNoErrors()->assertDispatched('toast');

    expect(Setting::get('backup'))->toEqual(['schedule' => 'daily', 'time' => '23:45', 'keep' => 3])
        ->and(ActivityLog::where('module', 'settings')->latest('id')->first()->subject_label)->toBe('backup');
});

it('menolak pengaturan di luar batas', function (string $field, mixed $nilai) {
    pemilik();
    SensitiveAccess::confirm();

    Livewire::test(Backups::class)->set($field, $nilai)->call('saveSettings')->assertHasErrors($field);
    expect(Setting::get('backup'))->toBeNull();
})->with([
    ['schedule', 'tiap menit'], ['schedule', ''], ['time', '24:00'], ['time', '2:00'], ['time', ''],
    ['keep', 0], ['keep', 101], ['keep', 'tujuh'], ['keep', 1.5],
]);

it('menambah menu backup tanpa hak bawaan untuk Admin', function () {
    Menu::query()->delete();
    $this->seed(DatabaseSeeder::class);

    expect(Menu::firstWhere('key', 'backups')->parent->key)->toBe('settings')
        ->and(RoleMenuPermission::whereRelation('menu', 'key', 'backups')->count())->toBe(0);
});
