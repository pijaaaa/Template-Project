<?php

namespace App\Casts;

use App\Exceptions\VaultException;
use App\Services\FileVault;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;

/** Dienkripsi dengan kunci file. Kata "Encrypted" pada nama kelas membuat log aktivitas menyamarkannya. */
class VaultEncrypted implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        try {
            return app(FileVault::class)->metadataEncrypter()->decryptString($value);
        } catch (DecryptException) {
            throw new VaultException('Data file tidak bisa dibuka: kunci tidak cocok.');
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : app(FileVault::class)->metadataEncrypter()->encryptString((string) $value);
    }
}
