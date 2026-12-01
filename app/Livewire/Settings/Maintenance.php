<?php

namespace App\Livewire\Settings;

use App\Livewire\Concerns\ManagesMenu;
use App\Models\Setting;
use App\Support\Maintenance as MaintenanceMode;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Maintenance')]
class Maintenance extends Component
{
    use ManagesMenu;

    private const MENU = 'maintenance';

    // Selalu hanya Super Admin: orang lain yang menyalakannya akan mengunci dirinya sendiri.
    public function boot(): void
    {
        abort_unless(auth()->user()?->role->is_superadmin, 403);
    }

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
