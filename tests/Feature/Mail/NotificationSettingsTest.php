<?php

use App\Livewire\Settings\Notifications;
use App\Models\ActivityLog;
use App\Models\Menu;
use App\Models\RoleMenuPermission;
use App\Models\Setting;
use App\Notifications\ModuleNotification;
use App\Notifications\SmtpTest;
use App\Support\MailSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->withoutVite();
    // Super Admin pun butuh baris menunya.
    menu('notifications');
});

class ContohNotifikasi extends ModuleNotification
{
    public function module(): string
    {
        return 'security';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Contoh')->line('Isi contoh.');
    }
}

it('menyalakan semua email tanpa pengaturan', function () {
    expect(MailSettings::values())->toBe(['enabled' => true, 'modules' => ['account' => true, 'security' => true, 'backup' => true]]);
});

it('memakai bawaan untuk nilai rusak', function (mixed $nilai) {
    Setting::put('mail', $nilai);

    expect(MailSettings::values())->toBe(['enabled' => true, 'modules' => ['account' => true, 'security' => true, 'backup' => true]]);
})->with([
    'bukan array' => ['x'],
    'modul bukan array' => [['enabled' => 'tidak', 'modules' => 'x']],
    'tipe salah' => [['enabled' => 0, 'modules' => ['account' => 'off']]],
]);

it('menolak modul yang tidak terdaftar', function () {
    expect(MailSettings::allows('hantu'))->toBeFalse();
});

it('mengirim hanya jika saklar global dan modul menyala', function (bool $global, bool $modul, int $jumlah) {
    saklarEmail($global, ['security' => $modul]);

    (new ContohNotifikasi)->sendTo(userDengan());

    expect(emailTerkirim())->toBe($jumlah);
})->with([[true, true, 1], [true, false, 0], [false, true, 0], [false, false, 0]]);

it('tidak mengirim email yang saklarnya dimatikan setelah diantrekan', function () {
    config(['queue.default' => 'database']);
    (new ContohNotifikasi)->sendTo(userDengan());
    expect(DB::table('jobs')->count())->toBe(1)
        // Payload terenkripsi: isi notifikasi tidak terbaca di tabel antrean.
        ->and(DB::table('jobs')->value('payload'))->not->toContain('Isi contoh', 'O:16:\\"ContohNotifikasi');

    saklarEmail(false);
    $this->artisan('queue:work', ['--once' => true]);

    expect(DB::table('jobs')->count())->toBe(0)->and(emailTerkirim())->toBe(0);
});

it('tidak mengirim ke user nonaktif', function () {
    (new ContohNotifikasi)->sendTo(userDengan(attributes: ['is_active' => false]));

    expect(emailTerkirim())->toBe(0);
});

it('tetap mengirim reset password dan email uji saat notifikasi dimatikan', function () {
    saklarEmail(false, ['account' => false, 'security' => false]);
    $user = userDengan(['notifications' => ['view', 'update']]);

    $this->post('/forgot-password', ['email' => $user->email]);
    expect(emailTerkirim())->toBe(1);

    $this->actingAs($user);
    Livewire::test(Notifications::class)->call('sendTest')->assertDispatched('toast');
    expect(emailTerkirim())->toBe(2);
});

it('melindungi halaman, penyimpanan, dan email uji', function () {
    $this->actingAs(userDengan());
    $this->get('/pengaturan/notifikasi')->assertForbidden();
    Livewire::test(Notifications::class)->assertForbidden();

    $this->actingAs(userDengan(['notifications' => ['view']]));
    $this->get('/pengaturan/notifikasi')->assertOk();
    Livewire::test(Notifications::class)->call('save')->assertForbidden();
    Livewire::test(Notifications::class)->call('sendTest')->assertForbidden();
    expect(Setting::get('mail'))->toBeNull()->and(emailTerkirim())->toBe(0);
});

it('menyimpan saklar, mengabaikan modul asing, dan mencatatnya', function () {
    $this->actingAs(superAdmin());

    Livewire::test(Notifications::class)
        ->set('enabled', false)->set('modules.account', false)->set('modules.hantu', true)
        ->call('save')->assertHasNoErrors()->assertDispatched('toast');

    expect(Setting::get('mail'))->toEqual(['enabled' => false, 'modules' => ['account' => false, 'security' => true, 'backup' => true]])
        ->and(ActivityLog::where('module', 'settings')->latest('id')->first()->subject_label)->toBe('mail');
});

it('menolak nilai saklar yang bukan ya atau tidak', function (string $field) {
    $this->actingAs(superAdmin());

    Livewire::test(Notifications::class)->set($field, 'mungkin')->call('save')->assertHasErrors($field);
    expect(Setting::get('mail'))->toBeNull();
})->with(['enabled', 'modules.account']);

it('menampilkan modul yang baru didaftarkan', function () {
    config(['notifications.modules.laporan' => ['label' => 'Laporan bulanan', 'description' => 'Saat laporan siap.']]);
    $this->actingAs(superAdmin());

    Livewire::test(Notifications::class)->assertSee('Laporan bulanan')->assertSet('modules.laporan', true);
});

it('mengirim email uji ke alamat pelaku, paling banyak tiga kali semenit', function () {
    Notification::fake();
    $admin = superAdmin();
    $this->actingAs($admin);
    $halaman = Livewire::test(Notifications::class);

    foreach (range(1, 4) as $ke) {
        $halaman->call('sendTest');
    }

    $halaman->assertDispatched('toast', type: 'error');
    Notification::assertSentToTimes($admin, SmtpTest::class, 3);
});

it('menampilkan pesan umum saat SMTP gagal', function () {
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    Mail::purge('smtp');
    $this->actingAs(superAdmin());

    Livewire::test(Notifications::class)->call('sendTest')
        ->assertDispatched('toast', message: 'Email uji gagal dikirim. Periksa pengaturan SMTP; rinciannya ada di storage/logs.', type: 'error')
        ->assertDontSee('127.0.0.1');
});

it('menambah menu notifikasi tanpa hak bawaan untuk Admin', function () {
    Menu::query()->delete();
    $this->seed(DatabaseSeeder::class);

    expect(Menu::firstWhere('key', 'notifications')->parent->key)->toBe('settings')
        ->and(RoleMenuPermission::whereRelation('menu', 'key', 'notifications')->count())->toBe(0);
});
