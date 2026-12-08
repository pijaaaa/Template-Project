<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Responses\ResetLinkResponse;
use App\Models\LoginHistory;
use App\Models\User;
use App\Services\LoginLock;
use App\Support\Activity;
use App\Support\Maintenance;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Route auth didaftarkan sendiri di routes/auth.php.
        Fortify::ignoreRoutes();

        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, ResetLinkResponse::class);
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, ResetLinkResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        Fortify::loginView(fn () => view('auth.login'));
        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor-challenge'));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot-password'));
        Fortify::resetPasswordView(fn (Request $request) => view('auth.reset-password', ['request' => $request]));

        Fortify::authenticateUsing($this->authenticate(...));

        // Pelindung banjir; penguncian akun sesungguhnya ada di LoginLock.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip()
            );
        });
    }

    /**
     * Fortify memanggil ini dua kali pada login tanpa 2FA, jadi percobaan hanya dihitung sekali per request.
     * Hitungan dihapus saat event Login (setelah 2FA bila aktif), bukan di sini.
     */
    private function authenticate(Request $request): ?User
    {
        // Tidak ada "ingat saya": cookie recaller memasukkan perangkat lama lagi dan mengeluarkan sesi baru.
        // Fortify membaca field ini sesudah callback, juga untuk disimpan ke tantangan 2FA.
        $request->merge(['remember' => false]);

        $email = trim($request->string(Fortify::username())->toString());

        if (! $request->attributes->get('login.counted')) {
            $minutes = app(LoginLock::class)->hit($email, (string) $request->ip());
            $request->attributes->set('login.counted', true);

            if ($minutes > 0) {
                $this->reject("Terlalu banyak percobaan gagal. Coba lagi dalam $minutes menit.", "Login ditolak, akun terkunci: $email", $email, User::findByEmail($email));
            }
        }

        $user = User::findByEmail($email);

        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            return null;
        }

        // Status aktif hanya diungkap setelah password benar.
        if (! $user->is_active) {
            $this->reject('Akun Anda nonaktif.', "Login ditolak, akun nonaktif: $user->email", $email, $user);
        }

        if (Maintenance::blocks($user)) {
            // Passwordnya benar: tidak dihitung, agar tidak terkunci sesudah pemeliharaan selesai.
            app(LoginLock::class)->refund($email, (string) $request->ip());
            $this->reject(Maintenance::LOGIN_MESSAGE, "Login ditolak, maintenance: $user->email", $email, $user);
        }

        return $user;
    }

    // Event Failed tidak terpancar bila callback melempar exception, jadi dicatat di sini.
    private function reject(string $message, string $description, string $email, ?User $user): never
    {
        // Penolakan tetap sampai ke user walau pencatatannya gagal.
        rescue(fn () => Activity::record('login_failed', $description, module: 'auth', actor: $user));
        rescue(fn () => LoginHistory::record('failed', $email, $user));

        throw ValidationException::withMessages([Fortify::username() => $message]);
    }
}
