<?php

namespace App\Livewire\Sessions;

use App\Livewire\Concerns\ManagesMenu;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/** Hanya membaca. ID dan isi sesi tidak pernah diambil: ID sesi setara dengan password. */
#[Title('Sesi login')]
class Index extends Component
{
    use ManagesMenu, WithPagination;

    private const MENU = 'sessions';

    public string $user = '';

    public $event = '';

    // Hanya ID yang disimpan; datanya diambil ulang saat render.
    #[Locked]
    public ?int $detailId = null;

    public function detail(int $userId): void
    {
        $this->allow('view');
        $this->detailId = User::findOrFail($userId)->id;
        $this->dispatch('open-modal', name: 'user-detail');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['user', 'event'], true)) {
            $this->resetPage('riwayat');
        }
    }

    public function render()
    {
        $user = trim($this->user);
        $event = is_string($this->event) && isset(LoginHistory::EVENTS[$this->event]) ? $this->event : null;

        return view('livewire.sessions.index', [
            'detail' => $this->detailData(),
            'activeTotal' => $this->activeSessions()->count(),
            'failedTotal' => LoginHistory::where('event', 'failed')->count(),
            'users' => User::query()
                ->select('id', 'name', 'email')
                ->selectSub($this->activeSessions()->selectRaw('count(*)')->whereColumn('sessions.user_id', 'users.id'), 'active_sessions')
                ->selectSub(LoginHistory::selectRaw('count(*)')->whereColumn('user_id', 'users.id')->where('event', 'failed'), 'failed_logins')
                ->selectSub($this->lastLogin('users.id'), 'last_login')
                ->orderBy('name')->orderBy('id')
                ->paginate(10, pageName: 'user'),
            'sessions' => $this->activeSessions()
                ->join('users', 'users.id', '=', 'sessions.user_id')
                ->select('sessions.user_id', 'users.name', 'users.email', 'sessions.ip_address', 'sessions.user_agent', 'sessions.last_activity')
                ->selectSub($this->lastLogin('sessions.user_id'), 'last_login')
                ->orderByDesc('sessions.last_activity')->orderBy('sessions.id')
                ->paginate(10, pageName: 'sesi'),
            'history' => LoginHistory::query()
                ->when($user !== '', fn ($query) => $query->where(
                    fn ($query) => $query->whereLike('email', "%$user%")->orWhereIn('user_id', User::whereLike('name', "%$user%")->select('id'))
                ))
                ->when($event, fn ($query) => $query->where('event', $event))
                ->orderByDesc('created_at')->orderByDesc('id')
                ->paginate(20, pageName: 'riwayat'),
        ]);
    }

    private function detailData(): ?array
    {
        $this->allow('view');
        // User bisa terhapus sesudah modal dibuka: halaman tetap tampil.
        $user = $this->detailId ? User::with('role')->find($this->detailId) : null;

        return $user ? [
            'user' => $user,
            'lastLogin' => LoginHistory::where('user_id', $user->id)->where('event', 'success')->max('created_at'),
            'failed' => LoginHistory::where('user_id', $user->id)->where('event', 'failed')->count(),
            'sessions' => $this->activeSessions()->where('sessions.user_id', $user->id)
                ->orderByDesc('last_activity')->get(['ip_address', 'user_agent', 'last_activity']),
            'history' => LoginHistory::where('user_id', $user->id)->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get(),
        ] : null;
    }

    /** Sesi milik user yang belum kedaluwarsa. */
    private function activeSessions(): Builder
    {
        return DB::table(config('session.table'))
            ->whereNotNull('sessions.user_id')
            ->where('sessions.last_activity', '>=', now()->subMinutes(config('session.lifetime'))->timestamp);
    }

    private function lastLogin(string $userColumn)
    {
        return LoginHistory::selectRaw('max(created_at)')->whereColumn('user_id', $userColumn)->where('event', 'success');
    }
}
