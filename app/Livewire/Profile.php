<?php

namespace App\Livewire;

use App\Livewire\Concerns\LimitsPasswordTries;
use App\Notifications\PasswordChanged;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Selalu tentang user yang sedang login: tidak ada parameter id. */
#[Title('Profil')]
class Profile extends Component
{
    use LimitsPasswordTries;

    public string $name = '';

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

    public function savePassword(): void
    {
        $this->checkCurrentPassword('current_password');
        $data = $this->validate(['password' => ['required', 'string', 'min:8', 'confirmed']]);

        auth()->user()->update(['password' => $data['password']]);
        auth()->user()->keepCurrentSession();
        (new PasswordChanged)->sendTo(auth()->user());

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->dispatch('toast', message: 'Password diganti.');
    }

    public function validationAttributes(): array
    {
        return ['name' => 'nama', 'current_password' => 'password saat ini', 'password' => 'password baru'];
    }
}
