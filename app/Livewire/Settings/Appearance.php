<?php

namespace App\Livewire\Settings;

use App\Exceptions\VaultException;
use App\Http\Controllers\LogoController;
use App\Livewire\Concerns\ManagesMenu;
use App\Models\Setting;
use App\Models\StoredFile;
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

    public $favicon = null;

    public string $layout = '';

    /** @var array<string, string> */
    public array $theme = [];

    public function mount(): void
    {
        $this->name = (string) config('app.name');
        $this->theme = Palette::saved() ?? Palette::default();
        $this->layout = Brand::layout();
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
            'logo' => $this->imageRules('Logo', 1024, 2000),
        ]);

        $this->storeImage($vault, 'logo', 'logo_file', Brand::logo());

        Setting::put('app_name', $this->name);
        Brand::apply();

        $this->reload('Identitas sistem disimpan.');
    }

    public function removeLogo(FileVault $vault): void
    {
        $this->allow('update');
        $this->removeImage($vault, 'logo_file', Brand::logo());

        $this->reload('Logo dihapus.');
    }

    public function saveFavicon(FileVault $vault): void
    {
        $this->allow('update');

        $this->validate(['favicon' => ['required', ...$this->imageRules('Ikon', 512, 512)]]);
        $this->storeImage($vault, 'favicon', 'favicon_file', Brand::favicon());

        $this->reload('Ikon tab disimpan.');
    }

    public function removeFavicon(FileVault $vault): void
    {
        $this->allow('update');
        $this->removeImage($vault, 'favicon_file', Brand::favicon());

        $this->reload('Ikon tab dihapus.');
    }

    public function saveLayout(): void
    {
        $this->allow('update');
        $this->validate(['layout' => ['required', Rule::in(array_keys(Brand::LAYOUTS))]]);

        Setting::put('layout', $this->layout);
        $this->reload('Template disimpan.');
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
        $attributes = ['name' => 'nama sistem', 'logo' => 'logo', 'favicon' => 'ikon', 'layout' => 'template', 'theme.radius' => 'bentuk sudut'];

        foreach (Palette::LABELS as $key => $label) {
            $attributes["theme.$key"] = 'warna '.strtolower($label);
        }

        return $attributes;
    }

    public function render()
    {
        return view('livewire.settings.appearance', [
            'logoUrl' => Brand::logoUrl(),
            'faviconUrl' => Brand::faviconUrl(),
            'hasFavicon' => Setting::get('favicon_file') !== null,
            'adjusted' => Palette::adjusted($this->theme),
        ]);
    }

    /** @return array<int, mixed> */
    private function imageRules(string $label, int $maxKb, int $maxPx): array
    {
        return ['bail', 'nullable', 'file', "max:$maxKb", function (string $attribute, mixed $file, Closure $fail) use ($label) {
            // Diperiksa dari isi file: ekstensi dan tipe dari browser bisa dibuat-buat.
            if (! in_array((new finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()), LogoController::TYPES, true)) {
                $fail("$label harus berupa gambar PNG, JPG, atau WebP.");
            }
        }, "dimensions:max_width=$maxPx,max_height=$maxPx"];
    }

    // Simpan unggahan di properti $prop ke setting $key; file lama dihapus bersama.
    private function storeImage(FileVault $vault, string $prop, string $key, ?StoredFile $old): void
    {
        if (! $this->$prop) {
            return;
        }

        try {
            $file = $vault->store($this->$prop, self::MENU, public: true);
        } catch (VaultException $exception) {
            report($exception);
            $this->$prop = null;

            throw ValidationException::withMessages([$prop => $exception->getMessage()]);
        }

        DB::transaction(function () use ($vault, $file, $key, $old) {
            Setting::put($key, $file->uuid);

            if ($old) {
                $vault->delete($old);
            }
        });
    }

    private function removeImage(FileVault $vault, string $key, ?StoredFile $file): void
    {
        // Setting dikosongkan juga bila barisnya sudah hilang, supaya tidak menautkan berkas yang 404.
        DB::transaction(function () use ($vault, $key, $file) {
            Setting::put($key, null);

            if ($file) {
                $vault->delete($file);
            }
        });
    }

    // Judul tab, sidebar, dan logo ada di luar komponen.
    private function reload(string $message): void
    {
        session()->flash('toast', $message);
        $this->redirectRoute('settings.appearance', navigate: true);
    }
}
