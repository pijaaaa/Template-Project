<?php

namespace App\Livewire\Settings;

use App\Exceptions\EnvFileException;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Livewire\Concerns\ManagesMenu;
use App\Livewire\Concerns\SuperAdminOnly;
use App\Services\EnvChecks;
use App\Services\EnvFile;
use App\Support\Activity;
use App\Support\SensitiveAccess;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Environment')]
class Environment extends Component
{
    use ConfirmsPassword { confirmPassword as private checkPassword; }
    use ManagesMenu, SuperAdminOnly;

    private const MENU = 'env';

    private const GROUPS = [
        'app' => ['APP_ENV', 'APP_DEBUG', 'APP_URL'],
        'database' => ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD'],
        'mail' => ['MAIL_MAILER', 'MAIL_SCHEME', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME'],
    ];

    /** Rahasia => key yang menentukan ke server mana ia dikirim. */
    private const DESTINATION = [
        'DB_PASSWORD' => ['DB_HOST', 'DB_PORT'],
        'MAIL_PASSWORD' => ['MAIL_HOST', 'MAIL_PORT', 'MAIL_SCHEME'],
    ];

    /** @var array<string, string> Isian per key .env; rahasia selalu mulai kosong. */
    public $form = [];

    /** @var array<string, bool> Rahasia yang diminta dikosongkan. */
    public $clear = [];

    public function mount(): void
    {
        $this->load();
    }

    public function confirmPassword(): void
    {
        $this->checkPassword();
        $this->load();
    }

    public function saveApp(EnvFile $env): void
    {
        $this->save('app', $env);
    }

    public function saveDatabase(EnvFile $env, EnvChecks $checks): void
    {
        $this->save('database', $env, fn (array $values) => $checks->database($values));
    }

    public function saveMail(EnvFile $env): void
    {
        $this->save('mail', $env);
    }

    public function testMail(EnvFile $env, EnvChecks $checks): void
    {
        $this->guardAction();

        $this->attempt(function () use ($env, $checks) {
            $this->validate($this->rulesFor('mail'));
            $user = auth()->user();

            throw_unless(RateLimiter::attempt("smtp-test:$user->id", 3, fn () => true), EnvFileException::class, 'Terlalu sering. Coba lagi sebentar.');

            $current = $env->read();
            $changes = $this->changes('mail', $current);
            $this->requireSecretForNewDestination($changes, $current);
            $checks->mail([...$current, ...$changes], $user);
            $this->dispatch('toast', message: "Email uji dikirim ke $user->email. Pengaturan belum disimpan.", type: 'success');
        });
    }

    public function rollback(string $id, EnvFile $env, EnvChecks $checks): void
    {
        $this->guardAction();

        $this->attempt(function () use ($id, $env, $checks) {
            $before = $env->read();
            $target = $env->readSnapshot($id);
            $database = fn (array $values) => Arr::only($values, self::GROUPS['database']) !== Arr::only($before, self::GROUPS['database'])
                ? $checks->database($values) : null;

            // Diperiksa sebelum ditulis, dan sekali lagi dari file sesudahnya.
            $database($target);
            $env->restore($id, auth()->user()->name, $database);

            $after = $env->read();
            $changed = array_keys(array_diff_assoc($after, $before));
            $this->applied('Pengaturan .env dikembalikan', $changed, $before, $after);
        });
    }

    // Rahasia yang diketik tidak pernah ikut ke snapshot, apa pun hasil aksinya.
    public function dehydrate(): void
    {
        foreach (EnvFile::SECRETS as $key) {
            if (isset($this->form[$key])) {
                $this->form[$key] = '';
            }
        }
    }

    public function validationAttributes(): array
    {
        return collect(EnvFile::KEYS)->mapWithKeys(fn (string $key) => ["form.$key" => $key])->all();
    }

    public function render(EnvFile $env)
    {
        $confirmed = SensitiveAccess::confirmed();
        $error = null;
        $current = [];
        $snapshots = [];

        if (! $confirmed) {
            $this->reset('form', 'clear');
        } else {
            try {
                $current = $env->read();
                $snapshots = $env->snapshots();
            } catch (EnvFileException $exception) {
                $error = $exception->getMessage();
            }
        }

        return view('livewire.settings.environment', [
            'confirmed' => $confirmed,
            'error' => $error,
            'filled' => array_map(fn (string $key) => ($current[$key] ?? '') !== '', array_combine(EnvFile::SECRETS, EnvFile::SECRETS)),
            'snapshots' => $snapshots,
        ]);
    }

    private function load(): void
    {
        $this->reset('form', 'clear');

        if (! SensitiveAccess::confirmed()) {
            return;
        }

        try {
            $this->form = $this->shown(app(EnvFile::class)->read());
        } catch (EnvFileException) {
            // Pesannya ditampilkan oleh render().
        }
    }

    /** Nilai seperti yang diperlihatkan: rahasia dikosongkan. */
    private function shown(array $values): array
    {
        foreach (EnvFile::SECRETS as $key) {
            $values[$key] = '';
        }

        // Alamat berisi "user:password@" tidak boleh sampai ke halaman.
        $values['APP_URL'] = str_replace('://@', '://', preg_replace(Activity::URL_CREDENTIALS, '', $values['APP_URL']));

        return $values;
    }

    /** @return array<string, string> Hanya yang diubah user, agar baris lain (misalnya "${APP_NAME}") tetap. */
    private function changes(string $group, array $current): array
    {
        $shown = $this->shown($current);
        $changes = [];

        foreach (self::GROUPS[$group] as $key) {
            $value = (string) ($this->form[$key] ?? '');

            if (in_array($key, EnvFile::SECRETS, true)) {
                if ($this->clear[$key] ?? false) {
                    $value = '';
                } elseif ($value === '') {
                    continue;
                }

                if ($value !== $current[$key]) {
                    $changes[$key] = $value;
                }
            } elseif ($value !== $shown[$key]) {
                $changes[$key] = $value;
            }
        }

        return $changes;
    }

    /** Rahasia tersimpan tidak boleh ikut terkirim ke server yang baru diketik. */
    private function requireSecretForNewDestination(array $changes, array $current): void
    {
        foreach (self::DESTINATION as $secret => $keys) {
            $kept = ($current[$secret] ?? '') !== ''
                && (string) ($this->form[$secret] ?? '') === ''
                && ! ($this->clear[$secret] ?? false);

            if ($kept && array_intersect_key($changes, array_flip($keys)) !== []) {
                throw ValidationException::withMessages(["form.$secret" => 'Server tujuan berubah: ketik ulang password-nya, atau pilih kosongkan.']);
            }
        }
    }

    private function save(string $group, EnvFile $env, ?Closure $check = null): void
    {
        $this->guardAction();

        $this->attempt(function () use ($group, $env, $check) {
            $this->validate($this->rulesFor($group));

            $before = $env->read();
            $changes = $this->changes($group, $before);

            if ($changes === []) {
                $this->dispatch('toast', message: 'Tidak ada perubahan.', type: 'info');

                return;
            }

            $this->requireSecretForNewDestination($changes, $before);

            // Diperiksa sebelum ditulis, dan sekali lagi dari file sesudahnya.
            if ($check) {
                $check([...$before, ...$changes]);
            }

            $env->write($changes, auth()->user()->name, $check);
            $this->applied('Pengaturan .env diubah', array_keys($changes), $before, $env->read());
        });
    }

    private function applied(string $description, array $keys, array $before, array $after): void
    {
        // Dicatat dengan koneksi yang masih berjalan, juga bila databasenya baru saja diganti.
        rescue(fn () => Activity::record('updated', "$description: ".implode(', ', $keys), before: Arr::only($before, $keys), after: Arr::only($after, $keys), module: self::MENU));
        // Cache konfigurasi lama memuat nilai lama; worker harus membaca ulang.
        rescue(fn () => Artisan::call('config:clear'));
        rescue(fn () => Artisan::call('queue:restart'));

        $this->load();
        $database = array_intersect($keys, self::GROUPS['database']) !== [];
        $this->dispatch('toast', message: $database ? 'Disimpan. Anda mungkin diminta login ulang.' : 'Disimpan.', type: 'success');
    }

    private function attempt(Closure $action): void
    {
        try {
            $action();
        } catch (EnvFileException $exception) {
            $this->dispatch('toast', message: $exception->getMessage(), type: 'error');
        }
    }

    private function guardAction(): void
    {
        $this->allow('update');
        $this->requireConfirmedPassword();
    }

    private function rulesFor(string $group): array
    {
        $host = ['regex:/^[A-Za-z0-9._:\-\[\]]+$/', 'max:255'];
        $text = ['string', 'max:255', 'not_regex:/[\x00-\x1F\x7F]/'];
        $port = ['required', 'integer', 'min:1', 'max:65535'];

        $rules = [
            'APP_ENV' => ['required', Rule::in(['local', 'staging', 'production'])],
            'APP_DEBUG' => ['required', Rule::in(['true', 'false'])],
            'APP_URL' => ['required', 'string', 'url:http,https', 'max:255', 'not_regex:'.Activity::URL_CREDENTIALS],
            'DB_HOST' => ['required', 'string', ...$host],
            'DB_PORT' => $port,
            'DB_DATABASE' => ['required', 'string', 'regex:/^[A-Za-z0-9_$][A-Za-z0-9_$\-]*$/', 'max:64'],
            'DB_USERNAME' => ['required', ...$text],
            'DB_PASSWORD' => ['nullable', ...$text],
            'MAIL_MAILER' => ['required', Rule::in(['smtp', 'log'])],
            'MAIL_SCHEME' => ['nullable', Rule::in(['smtp', 'smtps'])],
            'MAIL_HOST' => ['required', 'string', ...$host],
            'MAIL_PORT' => $port,
            'MAIL_USERNAME' => ['nullable', ...$text],
            'MAIL_PASSWORD' => ['nullable', ...$text],
            'MAIL_FROM_ADDRESS' => ['required', 'email', 'max:255'],
            'MAIL_FROM_NAME' => ['required', ...$text],
        ];

        return collect(self::GROUPS[$group])->mapWithKeys(fn (string $key) => ["form.$key" => $rules[$key]])->all();
    }
}
