<?php

namespace App\Livewire\Settings;

use App\Livewire\Concerns\ManagesMenu;
use App\Livewire\Concerns\SuperAdminOnly;
use App\Models\Setting;
use App\Support\Maintenance as MaintenanceMode;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Maintenance')]
class Maintenance extends Component
{
    // SuperAdminOnly: orang lain yang menyalakannya akan mengunci dirinya sendiri.
    use ManagesMenu, SuperAdminOnly;

    private const MENU = 'maintenance';

    public function activate(): void
    {
        $this->set(true, 'Mode maintenance aktif.');
    }

    public function deactivate(): void
    {
        $this->set(false, 'Mode maintenance dimatikan.');
    }

    public function render()
    {
        return view('livewire.settings.maintenance', ['active' => MaintenanceMode::active()]);
    }

    private function set(bool $active, string $message): void
    {
        $this->allow('update');
        Setting::put('maintenance', $active);

        // Penanda ada di layout, di luar komponen: halaman dimuat ulang.
        session()->flash('toast', $message);
        $this->redirectRoute('settings.maintenance', navigate: true);
    }
}
