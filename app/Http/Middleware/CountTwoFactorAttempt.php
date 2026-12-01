<?php

namespace App\Http\Middleware;

use App\Models\LoginHistory;
use App\Models\User;
use App\Services\LoginLock;
use App\Support\Activity;
use App\Support\Maintenance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setiap kiriman kode 2FA dihitung sebelum diperiksa, sama seperti password.
 * Hitungan baru dihapus saat event Login, yaitu setelah kodenya benar.
 */
class CountTwoFactorAttempt
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = User::find($request->session()->get('login.id'));

        // Tanpa login tertunda, controller yang mengarahkan kembali.
        if (! $user) {
            return $next($request);
        }

        // 2FA direset di antara dua langkah: tidak ada kode yang bisa diperiksa, ulangi dari password.
        if (! $user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->forget(['login.id', 'login.remember']);

            return redirect()->route('login');
        }

        if (! $user->is_active) {
            return $this->reject($request, $user, 'Akun Anda nonaktif.', 'akun nonaktif');
        }

        // Maintenance dinyalakan di antara dua langkah.
        if (Maintenance::blocks($user)) {
            return $this->reject($request, $user, Maintenance::LOGIN_MESSAGE, 'maintenance');
        }

        $minutes = app(LoginLock::class)->hit($user->email, (string) $request->ip());

        if ($minutes > 0) {
            return $this->reject($request, $user, "Terlalu banyak percobaan gagal. Coba lagi dalam $minutes menit.", 'akun terkunci');
        }

        return $next($request);
    }

    private function reject(Request $request, User $user, string $message, string $reason): Response
    {
        $request->session()->forget(['login.id', 'login.remember']);
        // Penolakan tetap sampai ke user walau pencatatannya gagal.
        rescue(fn () => Activity::record('login_failed', "Login ditolak, $reason: $user->email", module: 'auth', actor: $user));
        rescue(fn () => LoginHistory::record('failed', $user->email, $user));

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
