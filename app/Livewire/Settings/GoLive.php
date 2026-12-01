<?php

namespace App\Livewire\Settings;

use App\Jobs\QueueHeartbeat;
use App\Livewire\Concerns\ManagesMenu;
use App\Livewire\Concerns\SendsTestMail;
use App\Livewire\Concerns\SuperAdminOnly;
use App\Models\GoLiveCheck;
use App\Services\GoLive as GoLiveService;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Go-live')]
class GoLive extends Component
{
    use ManagesMenu, SendsTestMail, SuperAdminOnly;

    private const MENU = 'golive';

    #[Locked]
    public string $target = 'staging';

    // Tanpa tipe: isian aneh harus menjadi pesan validasi, bukan error 500.
    public $notes = [];

    public function mount(): void
    {
        $env = (string) config('app.env');
        $this->target = isset(GoLiveService::TARGETS[$env]) ? $env : 'staging';
    }

    public function choose($target): void
    {
        abort_unless(is_string($target) && isset(GoLiveService::TARGETS[$target]), 404);

        $this->target = $target;
        // Catatan yang belum disimpan milik target sebelumnya.
        $this->notes = [];
        $this->resetValidation();
    }

    public function check($item): void
    {
        $this->allow('update');
        $this->knownItem($item);

        $this->validate(['notes' => ['array'], "notes.$item" => ['nullable', 'string', 'max:500']]);

        GoLiveCheck::updateOrCreate(['target' => $this->target, 'item' => $item], [
            'note' => ($this->notes[$item] ?? '') ?: null,
            'user_id' => auth()->id(),
            'user_name' => auth()->user()->name,
        ]);

        unset($this->notes[$item]);
        $this->dispatch('toast', message: 'Item ditandai selesai.');
    }

    public function uncheck($item): void
    {
        $this->allow('update');
        $this->knownItem($item);

        // Lewat model agar penghapusannya tercatat di log.
        GoLiveCheck::where('target', $this->target)->where('item', $item)->first()?->delete();

        $this->dispatch('toast', message: 'Centang dibatalkan.');
    }

    public function testMail(): void
    {
        $this->allow('update');
        $this->sendTestMail();
    }

    public function pingQueue(): void
    {
        $this->allow('update');
        QueueHeartbeat::dispatch();

        $this->dispatch('toast', message: 'Pemeriksaan dikirim ke antrean. Tekan "Periksa ulang" beberapa saat lagi.');
    }

    public function validationAttributes(): array
    {
        $labels = ['notes' => 'catatan'];

        foreach (array_keys(GoLiveCheck::ITEMS) as $item) {
            $labels["notes.$item"] = 'catatan';
        }

        return $labels;
    }

    public function render(GoLiveService $service)
    {
        $results = $service->run($this->target);
        $checks = GoLiveCheck::where('target', $this->target)->get()->keyBy('item');
        $counts = array_count_values(array_column($results, 'status')) + ['pass' => 0, 'warn' => 0, 'fail' => 0];
        $pending = count(array_diff_key(GoLiveCheck::ITEMS, $checks->all()));

        return view('livewire.settings.go-live', [
            'results' => $results,
            'checks' => $checks,
            'counts' => $counts,
            'pending' => $pending,
            'ready' => $counts['fail'] === 0 && $pending === 0 && ! in_array(true, array_column($results, 'unchecked'), true),
            'targets' => GoLiveService::TARGETS,
        ]);
    }

    private function knownItem(mixed $item): void
    {
        abort_unless(is_string($item) && isset(GoLiveCheck::ITEMS[$item]), 404);
    }
}
