<?php

namespace App\Livewire\Settings;

use App\Exceptions\VaultException;
use App\Http\Controllers\LogoController;
use App\Livewire\Concerns\ManagesMenu;
use App\Models\Setting;
use App\Services\FileVault;
use App\Support\Brand;
use App\Support\Palette;
use Closure;
use finfo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Tampilan')]
class Appearance extends Component
{
    use ManagesMenu, WithFileUploads {
        WithFileUploads::_startUpload as private startFileUpload;
    }

    private const MENU = 'appearance';

    public string $name = '';

    public $logo = null;

    /** @var array<string, string> */
    public array $theme = [];

    public function mount(): void
    {
        $this->name = (string) config('app.name');
        $this->theme = Palette::saved() ?? Palette::default();
    }

    // Tanpa ini pemegang hak lihat bisa meminta URL unggah dan menaruh file polos di server.
    public function _startUpload($name, $fileInfo, $isMultiple): void
    {
        $this->allow('update');
        $this->startFileUpload($name, $fileInfo, $isMultiple);
    }

    public function saveIdentity(FileVault $vault): void
    {
        $this->allow('update');

        $this->validate([
            'name' => ['required', 'string', 'max:60'],
            'logo' => ['bail', 'nullable', 'file', 'max:1024', function (string $attribute, mixed $file, Closure $fail) {
                // Diperiksa dari isi file: ekstensi dan tipe dari browser bisa dibuat-buat.
                if (! in_array((new finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()), LogoController::TYPES, true)) {
                    $fail('Logo harus berupa gambar PNG, JPG, atau WebP.');
                }
            }, 'dimensions:max_width=2000,max_height=2000'],
        ]);

        if ($this->logo) {
            $old = Brand::logo();

            try {
                $file = $vault->store($this->logo, self::MENU, public: true);
            } catch (VaultException $exception) {
                report($exception);
                $this->logo = null;

                throw ValidationException::withMessages(['logo' => $exception->getMessage()]);
            }

            DB::transaction(function () use ($vault, $file, $old) {
                Setting::put('logo_file', $file->uuid);

                if ($old) {
                    $vault->delete($old);
                }
            });
        }

        Setting::put('app_name', $this->name);
        Brand::apply();

        $this->reload('Identitas sistem disimpan.');
    }

    public function removeLogo(FileVault $vault): void
    {
        $this->allow('update');

        if ($file = Brand::logo()) {
            DB::transaction(function () use ($vault, $file) {
                Setting::put('logo_file', null);
                $vault->delete($file);
            });
        }

        $this->reload('Logo dihapus.');
    }

    public function applyPreset(string $preset): void
    {
        $this->allow('update');
        abort_unless(isset(Palette::PRESETS[$preset]), 404);

        $this->theme = [...Palette::PRESETS[$preset], 'radius' => Palette::valid($this->theme)['radius']];
        $this->resetValidation();
    }

    public function saveTheme(): void
    {
        $this->allow('update');

        $rules = ['theme.radius' => ['required', Rule::in(array_keys(Palette::RADII))]];

        foreach (Palette::KEYS as $key) {
            $rules["theme.$key"] = ['required', 'string', 'regex:/^#[0-9a-f]{6}$/iD'];
        }

        $theme = Palette::valid($this->validate($rules)['theme']);

        // Sama dengan bawaan berarti tanpa tema: warna tokens.css (termasuk mode gelapnya) yang dipakai.
        Setting::put('theme', $theme === Palette::default() ? null : $theme);
        $this->reload('Warna disimpan.');
    }

    public function resetTheme(): void
    {
        $this->allow('update');
        Setting::put('theme', null);
        $this->reload('Warna dikembalikan ke bawaan.');
    }

    public function validationAttributes(): array
    {
        $attributes = ['name' => 'nama sistem', 'logo' => 'logo', 'theme.radius' => 'bentuk sudut'];

        foreach (Palette::LABELS as $key => $label) {
            $attributes["theme.$key"] = 'warna '.strtolower($label);
        }

        return $attributes;
    }

    public function render()
    {
        return view('livewire.settings.appearance', [
            'logoUrl' => Brand::logoUrl(),
            'adjusted' => Palette::adjusted($this->theme),
        ]);
    }

    // Judul tab, sidebar, dan logo ada di luar komponen.
    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('settings.appearance', navigate: true);
    }
}
