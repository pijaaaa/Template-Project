<?php

namespace App\Livewire;

use App\Livewire\Concerns\LimitsPasswordTries;
use App\Notifications\EmailChanged;
use App\Notifications\PasswordChanged;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Selalu tentang user yang sedang login: tidak ada parameter id. */
#[Title('Profil')]
class Profile extends Component
{
    use LimitsPasswordTries;

    public string $name = '';

    public string $new_email = '';

    public string $email_password = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $this->name = auth()->user()->name;
    }

    public function saveName(): void
    {
        auth()->user()->update($this->validate(['name' => ['required', 'string', 'max:255']]));

        // Nama juga tampil di bilah atas, di luar komponen.
        session()->flash('toast', 'Nama disimpan.');
        $this->redirectRoute('profile', navigate: true);
    }

    public function saveEmail(): void
    {
        try {
            $this->checkCurrentPassword('email_password');
        } finally {
            $this->reset('email_password'); // juga saat salah, agar tebakan tidak tertinggal di form
        }

        $user = auth()->user();

        // Setiap panggilan yang sampai ke pemeriksaan unik dihitung: mencegah menebak email milik orang lain.
        $key = 'email-change:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('new_email', 'Terlalu sering. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.');

            return;
        }

        RateLimiter::hit($key, 60);
        $data = $this->validate(['new_email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)]]);

        $this->reset('new_email');

        if (Str::lower($data['new_email']) === Str::lower($user->email)) {
            $this->dispatch('toast', message: 'Email tidak berubah.');

            return;
        }

        $lama = $user->email;
        $lamaTerverifikasi = $user->hasVerifiedEmail();

        $user->update(['email' => $data['new_email']]); // hook model mengosongkan verifikasi
        $user->sendEmailVerificationLink();

        // Pemilik sah perlu tahu bila email diganti dari sesi yang dibajak.
        if ($lamaTerverifikasi) {
            rescue(fn () => Notification::route('mail', $lama)->notify(new EmailChanged($data['new_email'])));
        }

        $this->dispatch('toast', message: 'Email diganti. Link konfirmasi dikirim ke alamat baru.');
    }

    public function sendVerification(): void
    {
        $user = auth()->user();

        if ($user->hasVerifiedEmail()) {
            return;
        }

        $key = 'email-verification:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, 3)) {
            $this->dispatch('toast', message: 'Terlalu sering. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.', type: 'error');

            return;
        }

        RateLimiter::hit($key, 60);
        $user->sendEmailVerificationLink();
        $this->dispatch('toast', message: 'Link konfirmasi dikirim.');
    }

    public function savePassword(): void
    {
        $this->checkCurrentPassword('current_password');
        $data = $this->validate(['password' => ['required', 'string', Password::default(), 'confirmed']]);

        auth()->user()->update(['password' => $data['password']]);
        auth()->user()->keepCurrentSession();
        (new PasswordChanged)->sendTo(auth()->user());

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->dispatch('toast', message: 'Password diganti.');
    }

    public function validationAttributes(): array
    {
        return ['name' => 'nama', 'new_email' => 'email baru', 'email_password' => 'password saat ini', 'current_password' => 'password saat ini', 'password' => 'password baru'];
    }
}
