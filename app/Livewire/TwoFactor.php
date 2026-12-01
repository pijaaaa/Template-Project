<?php

namespace App\Livewire;

use App\Livewire\Concerns\LimitsPasswordTries;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Fortify;
use Livewire\Component;

/**
 * 2FA milik user yang sedang login, di halaman profil.
 * Secret dan kode cadangan hanya ada di HTML saat ditampilkan, tidak pernah di properti publik.
 */
class TwoFactor extends Component
{
    use LimitsPasswordTries;

    private const SETUP = 'two_factor_setup';

    /** Lama QR tetap tampil setelah password dimasukkan. */
    private const SETUP_SECONDS = 600;

    public string $password = '';

    public string $code = '';

    // Protected: hanya berlaku untuk request ini, jadi kode cadangan tampil sekali.
    protected bool $showCodes = false;

    public function enable(EnableTwoFactorAuthentication $enable): void
    {
        // Secret aktif hanya boleh diganti lewat mematikan dulu.
        abort_if($this->user()->hasEnabledTwoFactorAuthentication(), 403);
        $this->checkPassword();

        $enable($this->user(), true);
        session()->put(self::SETUP, now()->timestamp);
        $this->reset('code');
    }

    public function confirm(ConfirmTwoFactorAuthentication $confirm): void
    {
        abort_if($this->user()->hasEnabledTwoFactorAuthentication(), 403);

        if (! $this->settingUp()) {
            throw ValidationException::withMessages(['password' => 'Masukkan password lagi untuk melanjutkan.']);
        }

        $this->validate(['code' => ['required', 'string']]);
        $confirm($this->user(), str_replace(' ', '', $this->code));

        session()->forget(self::SETUP);
        $this->reset('code');
        $this->showCodes = true;
        $this->dispatch('toast', message: '2FA aktif.');
    }

    public function regenerate(GenerateNewRecoveryCodes $generate): void
    {
        abort_unless($this->user()->hasEnabledTwoFactorAuthentication(), 403);
        $this->checkPassword();

        $generate($this->user());
        $this->showCodes = true;
        $this->dispatch('toast', message: 'Kode cadangan diganti.');
    }

    public function disable(DisableTwoFactorAuthentication $disable): void
    {
        // Pengaturan yang belum dikonfirmasi tetap boleh dibatalkan.
        abort_if($this->user()->role->require_2fa && $this->user()->hasEnabledTwoFactorAuthentication(), 403);
        $this->checkPassword();

        $disable($this->user());
        session()->forget(self::SETUP);
        $this->dispatch('toast', message: '2FA dimatikan.');
    }

    public function validationAttributes(): array
    {
        return ['password' => 'password saat ini', 'code' => 'kode'];
    }

    public function render()
    {
        $user = $this->user();
        $enabled = $user->hasEnabledTwoFactorAuthentication();
        $setup = ! $enabled && $user->two_factor_secret !== null && $this->settingUp();

        return view('livewire.two-factor', [
            'enabled' => $enabled,
            'required' => $user->role->require_2fa,
            'qr' => $setup ? $user->twoFactorQrCodeSvg() : null,
            'secret' => $setup ? Fortify::currentEncrypter()->decrypt($user->two_factor_secret) : null,
            'codes' => $enabled && $this->showCodes ? $user->recoveryCodes() : [],
        ]);
    }

    private function user(): User
    {
        return auth()->user();
    }

    private function settingUp(): bool
    {
        return now()->timestamp - (int) session(self::SETUP, 0) < self::SETUP_SECONDS;
    }

    // Password dikosongkan juga saat salah: tidak boleh ikut tersimpan di snapshot.
    private function checkPassword(): void
    {
        try {
            $this->checkCurrentPassword('password');
        } finally {
            $this->reset('password');
        }
    }
}
