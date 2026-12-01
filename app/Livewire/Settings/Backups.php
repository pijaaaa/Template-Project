<?php

namespace App\Livewire\Settings;

use App\Jobs\RunBackup;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Livewire\Concerns\ManagesMenu;
use App\Livewire\Concerns\SuperAdminOnly;
use App\Models\Backup;
use App\Models\Setting;
use App\Services\DatabaseBackup;
use App\Support\BackupSettings;
use App\Support\SensitiveAccess;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use RuntimeException;

#[Title('Backup')]
class Backups extends Component
{
    use ConfirmsPassword, ManagesMenu, SuperAdminOnly, WithPagination;

    private const MENU = 'backups';

    // Tanpa tipe: isian aneh harus menjadi pesan validasi, bukan error 500.
    public $schedule = 'off';

    public $time = '02:00';

    public $keep = 7;

    public function mount(DatabaseBackup $service): void
    {
        $this->fill(BackupSettings::values());
        $service->failStale();
    }

    public function create(DatabaseBackup $service): void
    {
        $this->allow('create');
        $service->failStale();

        if (Backup::where('status', 'running')->exists()) {
            $this->dispatch('toast', message: 'Masih ada backup yang berjalan.', type: 'error');

            return;
        }

        RunBackup::dispatch($service->start('manual', auth()->user()));

        $this->resetPage();
        $this->dispatch('toast', message: 'Backup dimulai.');
    }

    public function delete(int $id, DatabaseBackup $service): void
    {
        $this->allow('delete');
        $this->requireConfirmedPassword();
        $backup = Backup::findOrFail($id);

        if ($backup->status === 'running') {
            $this->dispatch('toast', message: 'Backup yang masih berjalan tidak bisa dihapus.', type: 'error');

            return;
        }

        try {
            $service->delete($backup);
        } catch (RuntimeException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), type: 'error');

            return;
        }

        $this->dispatch('toast', message: 'Backup dihapus.');
    }

    public function saveSettings(): void
    {
        $this->allow('update');
        $this->requireConfirmedPassword();
        [$min, $max] = BackupSettings::KEEP;

        $data = $this->validate([
            'schedule' => ['required', Rule::in(array_keys(BackupSettings::SCHEDULES))],
            'time' => ['required', 'string', 'regex:'.BackupSettings::TIME],
            'keep' => ['required', 'integer', "min:$min", "max:$max"],
        ]);

        Setting::put('backup', ['schedule' => $data['schedule'], 'time' => $data['time'], 'keep' => (int) $data['keep']]);

        $this->dispatch('toast', message: 'Pengaturan backup disimpan.');
    }

    public function validationAttributes(): array
    {
        return ['schedule' => 'jadwal', 'time' => 'jam', 'keep' => 'jumlah yang disimpan'];
    }

    public function render()
    {
        return view('livewire.settings.backups', [
            'backups' => Backup::orderByDesc('created_at')->orderByDesc('id')->paginate(10),
            'running' => Backup::where('status', 'running')->exists(),
            'confirmed' => SensitiveAccess::confirmed(),
        ]);
    }
}
