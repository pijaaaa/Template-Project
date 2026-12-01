<?php

namespace App\Livewire\Settings;

use App\Livewire\Concerns\ManagesMenu;
use App\Models\Setting;
use App\Notifications\SmtpTest;
use App\Support\MailSettings;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Title('Notifikasi')]
class Notifications extends Component
{
    use ManagesMenu;

    private const MENU = 'notifications';

    // Tanpa tipe: nilai aneh dari browser harus menjadi pesan validasi, bukan error 500.
    public $enabled = true;

    public $modules = [];

    public function mount(): void
    {
        $this->fill(MailSettings::values());
    }

    public function save(): void
    {
        $this->allow('update');

        $data = $this->validate(['enabled' => ['boolean'], 'modules' => ['array'], 'modules.*' => ['boolean']]);
        $current = MailSettings::values()['modules'];
        $modules = [];

        // Hanya modul terdaftar yang disimpan.
        foreach ($current as $key => $value) {
            $modules[$key] = (bool) ($data['modules'][$key] ?? $value);
        }

        Setting::put('mail', ['enabled' => (bool) $data['enabled'], 'modules' => $modules]);

        $this->dispatch('toast', message: 'Pengaturan notifikasi disimpan.');
    }

    public function sendTest(): void
    {
        $this->allow('update');
        $user = auth()->user();

        if (! RateLimiter::attempt("smtp-test:$user->id", 3, fn () => true)) {
            $this->dispatch('toast', message: 'Terlalu sering. Coba lagi sebentar.', type: 'error');

            return;
        }

        try {
            $user->notifyNow(new SmtpTest);
        } catch (Throwable $exception) {
            // Pesan transport bisa memuat host dan nama akun SMTP: hanya ke log.
            report($exception);
            $this->dispatch('toast', message: 'Email uji gagal dikirim. Periksa pengaturan SMTP; rinciannya ada di storage/logs.', type: 'error');

            return;
        }

        $this->dispatch('toast', message: "Email uji dikirim ke $user->email.");
    }

    public function validationAttributes(): array
    {
        $labels = ['enabled' => 'saklar email', 'modules' => 'saklar modul'];

        foreach (MailSettings::modules() as $key => $module) {
            $labels["modules.$key"] = "saklar {$module['label']}";
        }

        return $labels;
    }

    public function render()
    {
        return view('livewire.settings.notifications', ['available' => MailSettings::modules()]);
    }
}
