<?php

namespace App\Services;

use App\Exceptions\EnvFileException;
use Closure;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * Membaca dan mengubah key tertentu di .env. Setiap perubahan diverifikasi sebelum ditulis,
 * didahului snapshot, dan diganti secara utuh (rename) sehingga file tidak pernah setengah jadi.
 */
class EnvFile
{
    public const KEYS = [
        'APP_ENV', 'APP_DEBUG', 'APP_URL',
        'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD',
        'MAIL_MAILER', 'MAIL_SCHEME', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME',
    ];

    public const SECRETS = ['DB_PASSWORD', 'MAIL_PASSWORD'];

    /** Isian kosong untuk key ini ditulis `null`: teks kosong dibaca berbeda oleh pengirim email. */
    private const NULLABLE = ['MAIL_SCHEME', 'MAIL_USERNAME', 'MAIL_PASSWORD'];

    private const ID = '/^\d{8}-\d{6}-[a-f0-9]{8}$/';

    /** @return array<string, string> Nilai daftar putih seperti yang dibaca env() Laravel; yang tidak ada menjadi ''. */
    public function read(): array
    {
        return $this->pick($this->parse($this->contents()));
    }

    /**
     * @param  array<string, string|null>  $changes  null menghapus barisnya
     * @param  Closure(array<string, string>): void|null  $check  pemeriksaan sesudah tulis; exception mengembalikan isi lama
     * @return string id snapshot isi sebelumnya
     */
    public function write(array $changes, string $actor, ?Closure $check = null): string
    {
        return $this->commit($changes, $actor, $check);
    }

    /** @param array<string, string> $lines baris asli yang dipakai ulang bila artinya masih sama */
    private function commit(array $changes, string $actor, ?Closure $check, array $lines = []): string
    {
        $this->guard($changes);

        return $this->locked(function () use ($changes, $actor, $check, $lines) {
            $old = $this->contents();
            $new = $this->rewrite($old, $changes, $lines);

            $id = $this->snapshot($old, $actor, array_keys($changes));
            $this->replace($new);

            try {
                throw_unless($this->contents() === $new, EnvFileException::class, 'File .env tidak tersimpan utuh.');

                if ($check) {
                    $check($this->read());
                }
            } catch (Throwable $exception) {
                try {
                    $this->replace($old);
                } catch (Throwable) {
                    throw new EnvFileException('Pemeriksaan sesudah menyimpan gagal dan isi lama tidak bisa dikembalikan. Di server, jalankan php scripts/env-rollback.php latest.', previous: $exception);
                }

                throw $exception instanceof EnvFileException
                    ? $exception
                    : new EnvFileException('Pemeriksaan sesudah menyimpan gagal; isi lama dikembalikan.', previous: $exception);
            }

            $this->prune();

            return $id;
        });
    }

    /** @return list<array{id: string, created_at: string, actor: string, keys: list<string>}> Terbaru dulu. */
    public function snapshots(): array
    {
        $ids = array_filter(
            array_map(fn (string $path) => basename($path, '.env'), File::glob($this->directory().'/*.env')),
            fn (string $id) => preg_match(self::ID, $id) === 1,
        );
        rsort($ids);

        return array_map(function (string $id) {
            $meta = json_decode((string) @file_get_contents($this->directory()."/$id.json"), true);

            return [
                'id' => $id,
                'created_at' => (string) ($meta['created_at'] ?? ''),
                'actor' => (string) ($meta['actor'] ?? ''),
                'keys' => array_values((array) ($meta['keys'] ?? [])),
            ];
        }, $ids);
    }

    /** @return array<string, string> */
    public function readSnapshot(string $id): array
    {
        return $this->pick($this->parse($this->snapshotContents($id)));
    }

    /** Kembalikan key daftar putih ke isi snapshot; baris lain (termasuk APP_KEY) tidak disentuh. */
    public function restore(string $id, string $actor, ?Closure $check = null): string
    {
        $snapshot = $this->snapshotContents($id);
        $target = $this->parse($snapshot);
        $current = $this->parse($this->contents());
        $value = fn (array $values, string $key) => array_key_exists($key, $values) ? self::effective($values[$key]) : null;
        $changes = $lines = [];

        foreach (self::KEYS as $key) {
            if ($value($target, $key) !== $value($current, $key)) {
                $changes[$key] = $value($target, $key);

                // Baris terakhir yang berlaku; dipakai ulang agar rujukan seperti "${APP_NAME}" kembali.
                if (preg_match_all($this->pattern($key), $snapshot, $found)) {
                    $lines[$key] = end($found[0]);
                }
            }
        }

        throw_if($changes === [], EnvFileException::class, 'Snapshot ini sama dengan pengaturan sekarang.');

        return $this->commit($changes, $actor, $check, $lines);
    }

    /** Nilai mentah Dotenv diterjemahkan seperti helper env(). */
    public static function effective(?string $raw): string
    {
        return match (true) {
            $raw === null, in_array(strtolower($raw), ['null', '(null)', 'empty', '(empty)'], true) => '',
            in_array(strtolower($raw), ['true', '(true)'], true) => 'true',
            in_array(strtolower($raw), ['false', '(false)'], true) => 'false',
            preg_match('/\A([\'"])(.*)\1\z/s', $raw, $found) === 1 => $found[2],
            default => $raw,
        };
    }

    private function guard(array $changes): void
    {
        throw_if($changes === [], EnvFileException::class, 'Tidak ada perubahan.');

        foreach ($changes as $key => $value) {
            throw_unless(in_array($key, self::KEYS, true), EnvFileException::class, "Key $key tidak boleh diubah dari sistem.");
            throw_unless($value === null || is_string($value), EnvFileException::class, "Nilai $key harus berupa teks.");
            throw_if($value !== null && preg_match('/[\x00-\x1F\x7F]/', $value), EnvFileException::class, "Nilai $key tidak boleh berisi baris baru atau karakter kontrol.");
        }
    }

    /** Susun isi baru dan pastikan artinya benar. */
    private function rewrite(string $old, array $changes, array $lines): string
    {
        try {
            $new = $this->apply($old, $changes, $lines);
            $this->verify($old, $new, $changes);
        } catch (EnvFileException $exception) {
            throw_if($lines === [], $exception);

            // Baris lama kini berarti lain (misalnya yang dirujuknya berubah): tulis nilainya saja.
            $new = $this->apply($old, $changes, []);
            $this->verify($old, $new, $changes);
        }

        return $new;
    }

    /** Baris definisi sebuah key; $tail menambah bagian yang ikut dicocokkan. */
    private function pattern(string $key, string $tail = ''): string
    {
        return '/^[ \t]*(?:export[ \t]+)?'.$key.'[ \t]*=[^\r\n]*'.$tail.'/m';
    }

    private function apply(string $content, array $changes, array $lines): string
    {
        $eol = str_contains($content, "\r\n") ? "\r\n" : "\n";

        foreach ($changes as $key => $value) {
            if ($value === null) {
                $content = preg_replace($this->pattern($key, '(?:\r?\n)?'), '', $content);

                continue;
            }

            $line = $lines[$key] ?? "$key=".$this->encode($key, $value);
            $content = preg_replace_callback($this->pattern($key), fn () => $line, $content, -1, $count);

            if ($count === 0) {
                $content .= (str_ends_with($content, "\n") ? '' : $eol).$line.$eol;
            }
        }

        return $content;
    }

    private function encode(string $key, string $value): string
    {
        if ($value === '') {
            return in_array($key, self::NULLABLE, true) ? 'null' : '';
        }

        // env() menerjemahkan kata seperti "null" dan membuang sepasang kutip terluar: dibungkus agar terbaca persis.
        $translated = in_array(strtolower($value), ['true', '(true)', 'false', '(false)', 'null', '(null)', 'empty', '(empty)'], true)
            || preg_match('/\A([\'"])(.*)\1\z/s', $value) === 1;

        if ($key !== 'APP_DEBUG' && $translated) {
            $value = "\"$value\"";
        }

        if (preg_match('#^[A-Za-z0-9_.:/@+-]+$#', $value)) {
            return $value;
        }

        return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
    }

    /** Hasil dibaca ulang: key sasaran bernilai persis, key lain tidak ikut berubah. */
    private function verify(string $old, string $new, array $changes): void
    {
        $before = $this->parse($old);
        $after = $this->parse($new);
        $changed = implode('|', array_keys($changes));

        foreach (array_keys($before + $after + $changes) as $key) {
            if (array_key_exists($key, $changes)) {
                $ok = $changes[$key] === null
                    ? ! array_key_exists($key, $after)
                    : array_key_exists($key, $after) && self::effective($after[$key]) === $changes[$key];
            } else {
                // Baris yang merujuk ${KEY_YANG_DIUBAH} memang ikut berubah.
                $ok = ($before[$key] ?? null) === ($after[$key] ?? null)
                    || preg_match('/^[ \t]*(?:export[ \t]+)?'.preg_quote($key, '/').'[ \t]*=.*\$\{(?:'.$changed.')\}/m', $old) === 1;
            }

            throw_unless($ok, EnvFileException::class, "Baris $key tidak bisa diubah dengan aman. Periksa .env secara manual; file tidak diubah.");
        }
    }

    private function parse(string $content): array
    {
        try {
            return Dotenv::parse($content);
        } catch (Throwable) {
            // Pesan asli bisa memuat isi baris.
            throw new EnvFileException('File .env tidak bisa dibaca. Periksa penulisannya secara manual.');
        }
    }

    private function pick(array $parsed): array
    {
        $values = [];

        foreach (self::KEYS as $key) {
            $values[$key] = self::effective($parsed[$key] ?? null);
        }

        return $values;
    }

    private function contents(): string
    {
        $path = config('envfile.path');
        clearstatcache(true, $path);
        throw_unless(is_file($path) && is_writable($path), EnvFileException::class, 'File .env tidak ada atau tidak bisa ditulis.');

        return (string) file_get_contents($path);
    }

    // Waktu modifikasi dipertahankan: `php artisan serve` memutus request yang sedang berjalan bila waktunya berubah.
    private function replace(string $content): void
    {
        $path = config('envfile.path');
        $temp = $path.'.tmp-'.Str::random(8);

        try {
            throw_unless(@file_put_contents($temp, $content) === strlen($content), EnvFileException::class, 'Folder .env tidak bisa ditulis.');
            @chmod($temp, fileperms($path) & 0777);
            touch($temp, filemtime($path));
            throw_unless(@rename($temp, $path), EnvFileException::class, 'File .env sedang dipakai proses lain. Coba lagi.');
        } finally {
            File::delete($temp);
        }
    }

    private function snapshot(string $content, string $actor, array $keys): string
    {
        // Mikrodetik di depan akhiran menjaga urutan snapshot yang dibuat dalam detik yang sama.
        $id = now()->format('Ymd-His').'-'.sprintf('%05x', now()->micro).substr(bin2hex(random_bytes(2)), 0, 3);
        $base = $this->directory()."/$id";

        $meta = json_encode(['created_at' => now()->format('d-m-Y H:i:s'), 'actor' => $actor, 'keys' => $keys]);
        throw_if(file_put_contents("$base.env", $content) !== strlen($content), EnvFileException::class, 'Snapshot tidak bisa dibuat, jadi .env tidak diubah.');
        @chmod("$base.env", 0600);
        file_put_contents("$base.json", $meta);

        return $id;
    }

    private function snapshotContents(string $id): string
    {
        $path = $this->directory()."/$id.env";
        throw_unless(preg_match(self::ID, $id) && is_file($path), EnvFileException::class, 'Snapshot tidak ditemukan.');

        return (string) file_get_contents($path);
    }

    private function prune(): void
    {
        foreach (array_slice($this->snapshots(), config('envfile.keep')) as $old) {
            File::delete([$this->directory()."/{$old['id']}.env", $this->directory()."/{$old['id']}.json"]);
        }
    }

    private function locked(Closure $work): string
    {
        $handle = fopen($this->directory().'/.kunci', 'c');
        throw_if($handle === false || ! flock($handle, LOCK_EX), EnvFileException::class, 'Folder snapshot tidak bisa ditulis.');

        try {
            return $work();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function directory(): string
    {
        $directory = rtrim(config('envfile.snapshots'), '/\\');
        File::ensureDirectoryExists($directory, 0700);

        return $directory;
    }
}
