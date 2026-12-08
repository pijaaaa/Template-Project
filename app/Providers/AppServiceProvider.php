<?php

namespace App\Providers;

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequireAccess;
use App\Http\Middleware\RequireTwoFactor;
use App\Models\User;
use App\Services\Access;
use App\Support\Brand;
use App\Support\ViteHot;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Foundation\DevCommands;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Huruf saja (angka dan simbol dibuang), huruf kecil. "psswrd" dkk. menangkap P@ssw0rd.
     * shortcut: daftar kecil tertanam, ganti dengan daftar bocoran bila perlu cakupan lebih luas.
     */
    public const COMMON_PASSWORDS = [
        'password', 'passwrd', 'pssword', 'psswrd', 'admin', 'administrator', 'qwerty', 'rahasia',
        'bismillah', 'sayang', 'indonesia', 'welcome', 'letmein', 'iloveyou',
        'abc', 'abcd', 'abcdef', 'aa', 'qwrty', 'admn', 'asdf', 'zxcv', 'qwertyuiop', 'superadmin', 'user', 'test',
    ];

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

        Password::defaults(self::passwordRule(...));

        Gate::define('access', fn (User $user, string $menu, string $action = 'view') => $user->hasAccess($menu, $action));
        // Komponen kelas di app/Livewire: komponen satu file di folder view tidak terjangkau test penjaga hak.
        config(['livewire.make_command.type' => 'class']);
        Livewire::addPersistentMiddleware([RequireAccess::class, EnsureUserIsActive::class, AuthenticateSession::class, RequireTwoFactor::class]);

        ViteHot::clearStale(public_path('hot'));
        Brand::apply();

        DevCommands::artisan('schedule:work', 'scheduler');
    }

    /** Aturan satu-satunya untuk password baru: profil, form user, dan reset. */
    public static function passwordRule(): Password
    {
        return Password::min(8)->mixedCase()->numbers()->symbols()->rules([
            function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && in_array(mb_strtolower(preg_replace('/[^\p{L}]/u', '', $value) ?? ''), self::COMMON_PASSWORDS, true)) {
                    $fail('Kolom :attribute terlalu umum dan mudah ditebak.');
                }
            },
        ]);
    }
}
