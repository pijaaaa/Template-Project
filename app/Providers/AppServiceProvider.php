<?php

namespace App\Providers;

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequireAccess;
use App\Http\Middleware\RequireTwoFactor;
use App\Models\User;
use App\Services\Access;
use App\Support\Brand;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\DevCommands;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(Access::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Hak yang dihitung di dalam transaksi yang dibatalkan tidak boleh tertinggal di cache.
        Event::listen(TransactionRolledBack::class, fn () => $this->app->make(Access::class)->flush());

        Gate::define('access', fn (User $user, string $menu, string $action = 'view') => $user->hasAccess($menu, $action));
        Livewire::addPersistentMiddleware([RequireAccess::class, EnsureUserIsActive::class, AuthenticateSession::class, RequireTwoFactor::class]);

        Brand::apply();

        DevCommands::artisan('schedule:work', 'scheduler');
    }
}
