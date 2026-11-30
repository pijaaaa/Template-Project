<?php

namespace App\Livewire;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/** Contoh pemakaian komponen `x-ui.*`; tidak menyentuh database. */
class Showcase extends Component
{
    use WithPagination;

    private const LONG_NAME = 'Muhammad_Abdurrahman_Wicaksono_Hadiningrat_Kusumawardhana_Prawirodirjo_Sastroamidjojo_Notonegoro';

    /** @var array<string, mixed> */
    public array $form = [
        'name' => '',
        'email' => '',
        'role' => '',
        'note' => '',
        'channels' => [],
        'active' => true,
    ];

    public function save(): void
    {
        $this->validate(['form.name' => ['required', 'string', 'max:100']], attributes: ['form.name' => 'nama']);

        $this->dispatch('toast', message: 'Formulir valid. Contoh ini tidak menyimpan data.');
    }

    public function saveModal(): void
    {
        $this->dispatch('close-modal', name: 'contoh');
        $this->dispatch('toast', message: 'Modal ditutup dari server.');
    }

    public function render(): View
    {
        $rows = collect(range(1, 25))->map(fn (int $number) => [
            'number' => $number,
            'name' => $number === 3 ? self::LONG_NAME : sprintf('Data contoh %02d', $number),
            'active' => $number % 4 !== 0,
        ]);

        return view('livewire.showcase', [
            'rows' => new LengthAwarePaginator($rows->forPage($this->getPage(), 10), $rows->count(), 10, $this->getPage()),
            'longName' => self::LONG_NAME,
        ]);
    }
}
