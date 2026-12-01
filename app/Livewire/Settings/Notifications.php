<?php

namespace App\Livewire\Settings;

use App\Livewire\Concerns\ManagesMenu;
use App\Livewire\Concerns\SendsTestMail;
use App\Models\Setting;
use App\Support\MailSettings;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Notifikasi')]
class Notifications extends Component
{
    use ManagesMenu, SendsTestMail;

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
        $this->sendTestMail();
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
