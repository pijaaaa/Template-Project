<?php

namespace App\Livewire\Settings;

use App\Livewire\Concerns\ManagesMenu;
use App\Models\Setting;
use App\Support\SecuritySettings;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Keamanan')]
class Security extends Component
{
    use ManagesMenu;

    private const MENU = 'security';

    public bool $captcha = true;

    // Tanpa tipe int: isian kosong atau bukan angka harus menjadi pesan validasi, bukan error 500.
    public $max_attempts = 5;

    public $lock_minutes = 15;

    public function mount(): void
    {
        $this->fill(SecuritySettings::values());
    }

    public function save(): void
    {
        $this->allow('update');

        $rules = ['captcha' => ['boolean']];

        foreach (SecuritySettings::LIMITS as $key => [$min, $max]) {
            $rules[$key] = ['required', 'integer', "min:$min", "max:$max"];
        }

        $data = $this->validate($rules);

        Setting::put('security', [
            'captcha' => (bool) $data['captcha'],
            'max_attempts' => (int) $data['max_attempts'],
            'lock_minutes' => (int) $data['lock_minutes'],
        ]);

        $this->dispatch('toast', message: 'Pengaturan keamanan disimpan.');
    }

    public function validationAttributes(): array
    {
        return ['captcha' => 'captcha', 'max_attempts' => 'batas percobaan', 'lock_minutes' => 'lama kunci'];
    }
}
