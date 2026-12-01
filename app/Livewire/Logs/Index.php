<?php

namespace App\Livewire\Logs;

use App\Livewire\Concerns\ManagesMenu;
use App\Models\ActivityLog;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** Hanya membaca: log tidak punya aksi ubah atau hapus. */
#[Title('Log aktivitas')]
class Index extends Component
{
    use ManagesMenu, WithPagination;

    private const MENU = 'logs';

    private const FILTERS = ['user', 'action', 'module', 'ip', 'from', 'until'];

    public string $user = '';

    public string $action = '';

    public string $module = '';

    public string $ip = '';

    public string $from = '';

    public string $until = '';

    #[Locked]
    public ?int $detailId = null;

    public function updated(string $property): void
    {
        if (in_array($property, self::FILTERS, true)) {
            $this->resetPage();
        }
    }

    public function show(int $id): void
    {
        abort_unless(ActivityLog::whereKey($id)->exists(), 404);

        $this->detailId = $id;
        $this->dispatch('open-modal', name: 'log-detail');
    }

    public function render()
    {
        $user = trim($this->user);

        $logs = ActivityLog::query()
            ->when($user !== '', fn ($query) => $query->where(
                fn ($query) => $query->whereLike('user_name', "%$user%")->orWhereLike('user_email', "%$user%")
            ))
            ->when($this->action !== '', fn ($query) => $query->where('action', $this->action))
            ->when($this->module !== '', fn ($query) => $query->where('module', $this->module))
            ->when(trim($this->ip) !== '', fn ($query) => $query->whereLike('ip', trim($this->ip).'%'))
            ->when($this->day($this->from), fn ($query, CarbonImmutable $day) => $query->where('created_at', '>=', $day->startOfDay()))
            ->when($this->day($this->until), fn ($query, CarbonImmutable $day) => $query->where('created_at', '<=', $day->endOfDay()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        return view('livewire.logs.index', [
            'logs' => $logs,
            'modules' => ActivityLog::whereNotNull('module')->distinct()->orderBy('module')->pluck('module', 'module')->all(),
            'detail' => $this->detailId ? ActivityLog::find($this->detailId) : null,
        ]);
    }

    /** Tanggal dari input type="date"; selain itu diabaikan. */
    private function day(string $value): ?CarbonImmutable
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $part) || ! checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
            return null;
        }

        return CarbonImmutable::createFromFormat('Y-m-d', $value);
    }
}
