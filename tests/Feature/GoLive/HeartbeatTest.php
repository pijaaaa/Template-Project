<?php

use App\Jobs\QueueHeartbeat;
use App\Livewire\Settings\Notifications;
use App\Models\Setting;
use App\Support\Heartbeat;
use App\Support\MailProof;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

function smtpUji(array $ubah = []): void
{
    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.contoh.test',
        'mail.mailers.smtp.port' => 587,
        'mail.mailers.smtp.username' => 'pengirim',
        'mail.mailers.smtp.password' => 'rahasia-smtp-uji',
        'mail.mailers.smtp.scheme' => null,
        'mail.from.address' => 'sistem@contoh.test',
        ...$ubah,
    ]);
}

function jadwalDetak(): Event
{
    return collect(app(Schedule::class)->events())->firstOrFail(fn (Event $event) => $event->description === 'heartbeat');
}

it('menyimpan detak dan menganggapnya mati setelah lima menit', function () {
    expect(Heartbeat::lastSeen('scheduler'))->toBeNull()->and(Heartbeat::alive('scheduler'))->toBeFalse();

    $this->freezeSecond();
    Heartbeat::beat('scheduler');

    expect(Heartbeat::lastSeen('scheduler')->getTimestamp())->toBe(now()->getTimestamp())
        ->and(Heartbeat::alive('scheduler'))->toBeTrue()
        ->and(Heartbeat::alive('queue'))->toBeFalse();

    $this->travel(5)->minutes();
    expect(Heartbeat::alive('scheduler'))->toBeTrue();

    $this->travel(1)->seconds();
    expect(Heartbeat::alive('scheduler'))->toBeFalse()->and(Heartbeat::lastSeen('scheduler'))->not->toBeNull();
});

it('menganggap nilai rusak di cache belum ada', function (mixed $nilai) {
    Cache::forever('heartbeat:queue', $nilai);

    expect(Heartbeat::lastSeen('queue'))->toBeNull()->and(Heartbeat::alive('queue'))->toBeFalse();
})->with(['teks' => 'baru saja', 'array' => [['a']], 'boolean' => true]);

it('membaca detak yang dikembalikan cache sebagai teks angka, seperti Redis', function () {
    Cache::forever('heartbeat:scheduler', (string) now()->getTimestamp());

    expect(Heartbeat::alive('scheduler'))->toBeTrue();
});

it('menjadwalkan detak tiap menit, paling awal, dan mengantrekan satu pemeriksaan worker', function () {
    Queue::fake();
    $detak = jadwalDetak();

    expect($detak->expression)->toBe('* * * * *')
        // Perintah lain yang lama (backup) berjalan sesudahnya.
        ->and(app(Schedule::class)->events()[0])->toBe($detak);

    $detak->run(app());
    $this->travel(1)->minutes();
    $detak->run(app());

    expect(Heartbeat::alive('scheduler'))->toBeTrue();
    // Worker mati: yang menunggu tetap satu.
    Queue::assertPushed(QueueHeartbeat::class, 1);
});

it('tidak menambah pemeriksaan worker selama hampir satu jam worker mati', function () {
    Queue::fake();

    foreach (range(1, 6) as $ke) {
        QueueHeartbeat::dispatch();
        $this->travel(11)->minutes();
    }

    // Enam kali dalam 55 menit: yang menunggu tetap satu.
    Queue::assertPushed(QueueHeartbeat::class, 1);

    $this->travel(1)->hours();
    QueueHeartbeat::dispatch();
    Queue::assertPushed(QueueHeartbeat::class, 2);
});

it('mencatat detak worker saat job dijalankan', function () {
    (new QueueHeartbeat)->handle();

    expect(Heartbeat::alive('queue'))->toBeTrue()->and(Heartbeat::alive('scheduler'))->toBeFalse();
});

it('mencatat bukti email uji yang berhasil, tanpa memuat password', function () {
    Notification::fake();
    smtpUji();
    menu('notifications');
    $this->actingAs(superAdmin());
    $this->freezeSecond();

    Livewire::test(Notifications::class)->call('sendTest');

    expect(MailProof::at()->getTimestamp())->toBe(now()->getTimestamp())
        ->and(json_encode(Setting::get('smtp_verified')))->not->toContain('rahasia-smtp-uji');
});

it('tidak mencatat bukti bila email uji gagal', function () {
    smtpUji(['mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    menu('notifications');
    $this->actingAs(superAdmin());

    Livewire::test(Notifications::class)->call('sendTest');

    expect(MailProof::at())->toBeNull()->and(Setting::get('smtp_verified'))->toBeNull();
});

it('tidak mencatat bukti untuk mailer yang tidak benar-benar mengirim', function (string $mailer) {
    config(['mail.default' => $mailer]);

    MailProof::record();

    expect(MailProof::at())->toBeNull()->and(Setting::get('smtp_verified'))->toBeNull();
})->with(['log', 'array', 'failover', 'roundrobin']);

it('membatalkan bukti bila pengaturan email berubah', function (string $kunci, mixed $nilai) {
    smtpUji();
    MailProof::record();
    expect(MailProof::at())->not->toBeNull();

    config([$kunci => $nilai]);

    expect(MailProof::at())->toBeNull();
})->with([
    'host' => ['mail.mailers.smtp.host', 'lain.contoh.test'],
    'port' => ['mail.mailers.smtp.port', 2525],
    'user' => ['mail.mailers.smtp.username', 'lain'],
    'password' => ['mail.mailers.smtp.password', 'password-baru'],
    'skema' => ['mail.mailers.smtp.scheme', 'smtps'],
    'pengirim' => ['mail.from.address', 'lain@contoh.test'],
    'mailer' => ['mail.default', 'sendmail'],
]);

it('menganggap bukti rusak belum ada', function (mixed $nilai) {
    smtpUji();
    Setting::put('smtp_verified', $nilai);

    expect(MailProof::at())->toBeNull();
})->with(['teks' => 'ya', 'tanpa waktu' => [['fingerprint' => 'x']], 'sidik salah' => [['at' => 1, 'fingerprint' => 'x']]]);
