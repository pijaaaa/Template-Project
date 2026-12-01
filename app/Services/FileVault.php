<?php

namespace App\Services;

use App\Exceptions\VaultException;
use App\Models\StoredFile;
use finfo;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use SodiumException;
use Throwable;

/**
 * Satu-satunya jalan menyimpan unggahan. Isi: libsodium secretstream per potongan;
 * metadata: AES-256-GCM. Keduanya dari subkunci kunci file.
 */
class FileVault
{
    private const CHUNK = 65536;

    private const HEADER = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES;

    private const OVERHEAD = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;

    private const FINAL = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;

    /** File sumber selalu dihapus, berhasil maupun gagal: tidak boleh ada salinan polos yang tertinggal. */
    public function store(UploadedFile $file, string $module, bool $public = false): StoredFile
    {
        $source = $file->getRealPath();
        $path = 'vault/'.Str::random(40);
        $encrypted = tmpfile();

        try {
            $this->encrypt($source, $encrypted);
            rewind($encrypted);

            if (! $this->disk()->writeStream($path, $encrypted)) {
                throw new VaultException('File terenkripsi tidak bisa ditulis.');
            }

            // Transaksi: baris dan catatan lognya tersimpan bersama atau tidak sama sekali.
            return DB::transaction(fn () => StoredFile::create([
                'name' => Str::substr(mb_scrub($file->getClientOriginalName()), 0, 255),
                'path' => $path,
                // Dari isi file, bukan dari klien.
                'mime' => (new finfo(FILEINFO_MIME_TYPE))->file($source) ?: 'application/octet-stream',
                'size' => filesize($source),
                'module' => $module,
                'is_public' => $public,
                'uploaded_by' => auth()->id(),
            ]));
        } catch (Throwable $exception) {
            $this->disk()->delete($path);

            throw $exception;
        } finally {
            if (is_resource($encrypted)) {
                fclose($encrypted);
            }

            $this->discard($file);
        }
    }

    /** Seluruh file diverifikasi dulu: keluaran tidak pernah menerima isi sebagian. */
    public function stream(StoredFile $file, $output): void
    {
        $plain = $this->open($file);
        stream_copy_to_stream($plain, $output);
        fclose($plain);
    }

    public function contents(StoredFile $file): string
    {
        $plain = $this->open($file);
        $contents = stream_get_contents($plain);
        fclose($plain);

        return $contents;
    }

    /**
     * Isi asli yang sudah lolos verifikasi, sebagai stream sementara yang hilang saat ditutup.
     *
     * @return resource
     */
    public function open(StoredFile $file)
    {
        $key = $this->key('content');
        $path = $file->path;
        $input = $this->disk()->exists($path) ? $this->disk()->readStream($path) : null;

        if (! $input) {
            throw new VaultException('File tidak ditemukan di penyimpanan.');
        }

        $plain = fopen('php://temp', 'w+b');

        try {
            $header = (string) stream_get_contents($input, self::HEADER);

            if (strlen($header) !== self::HEADER) {
                throw new VaultException('File rusak.');
            }

            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
            $final = false;

            while (($chunk = (string) stream_get_contents($input, self::CHUNK + self::OVERHEAD)) !== '') {
                $result = ! $final && strlen($chunk) >= self::OVERHEAD
                    ? sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk)
                    : false;

                if ($result === false) {
                    throw new VaultException('File rusak atau kunci tidak cocok.');
                }

                $this->write($plain, $result[0]);
                $final = $result[1] === self::FINAL;
            }

            // Tanpa penanda akhir berarti file terpotong.
            if (! $final) {
                throw new VaultException('File rusak atau terpotong.');
            }
        } catch (SodiumException) {
            fclose($plain);

            throw new VaultException('File rusak atau kunci tidak cocok.');
        } catch (Throwable $exception) {
            fclose($plain);

            throw $exception;
        } finally {
            fclose($input);
        }

        rewind($plain);

        return $plain;
    }

    /** Tetap bisa menghapus walau kunci hilang: path yang tak terbaca ditinggalkan di disk. */
    public function delete(StoredFile $file): void
    {
        try {
            $path = $file->path;
        } catch (VaultException $exception) {
            report($exception);
            $path = null;
        }

        DB::transaction(function () use ($file, $path) {
            $file->delete();

            // Berkas di disk baru dibuang setelah penghapusan barisnya benar-benar tersimpan.
            if ($path !== null) {
                DB::afterCommit(fn () => $this->disk()->delete($path));
            }
        });
    }

    public function metadataEncrypter(): Encrypter
    {
        return new Encrypter($this->key('metadata'), 'aes-256-gcm');
    }

    private function encrypt(string $source, $output): void
    {
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($this->key('content'));
        $input = fopen($source, 'rb');
        $this->write($output, $header);
        $chunk = (string) stream_get_contents($input, self::CHUNK);

        do {
            // Baca satu potongan ke depan untuk tahu mana yang terakhir.
            $next = (string) stream_get_contents($input, self::CHUNK);
            $tag = $next === '' ? self::FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
            $this->write($output, sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag));
            $chunk = $next;
        } while ($tag !== self::FINAL);

        fclose($input);
    }

    private function write($output, string $data): void
    {
        if (fwrite($output, $data) !== strlen($data)) {
            throw new VaultException('Penulisan file gagal (disk penuh?).');
        }
    }

    private function discard(UploadedFile $file): void
    {
        if ($file instanceof TemporaryUploadedFile) {
            // Livewire menyimpan nama asli secara polos di berkas .json pendamping.
            $meta = $file->getRealPath().'.json';
            $file->delete();
            @unlink($meta);

            return;
        }

        @unlink($file->getRealPath());
    }

    public function keyAvailable(): bool
    {
        try {
            $this->key('periksa');

            return true;
        } catch (VaultException) {
            return false;
        }
    }

    private function key(string $purpose): string
    {
        $path = config('files.key_path');
        // @: file yang ada tetapi tidak boleh dibaca menjadi VaultException, bukan error PHP.
        $content = is_file($path) ? @file_get_contents($path) : false;
        $key = $content === false ? false : base64_decode(trim($content), true);

        if ($key === false || strlen($key) !== 32) {
            throw new VaultException('Kunci enkripsi file tidak tersedia atau rusak. Jalankan php artisan files:key, atau pulihkan dari cadangan.');
        }

        return hash_hkdf('sha256', $key, 32, $purpose);
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
