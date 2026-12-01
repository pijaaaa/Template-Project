<?php

namespace App\Services;

use App\Exceptions\EnvFileException;
use App\Models\User;
use App\Notifications\SmtpTest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use PDO;
use Throwable;

/** Mencoba nilai .env sebelum dipakai. Pesannya aman ditampilkan: tidak memuat nilai rahasia. */
class EnvChecks
{
    private const TABLES = ['users', 'roles', 'settings', 'sessions', 'migrations'];

    private const NAME = 'uji_env';

    /** @param array<string, string> $values */
    public function database(array $values): void
    {
        $base = config('database.connections.'.config('database.default'));

        config(['database.connections.'.self::NAME => [
            ...$base,
            'url' => null,
            'host' => $values['DB_HOST'],
            'port' => $values['DB_PORT'],
            'database' => $values['DB_DATABASE'],
            'username' => $values['DB_USERNAME'],
            'password' => $values['DB_PASSWORD'],
            'options' => ($base['options'] ?? []) + [PDO::ATTR_TIMEOUT => 5],
        ]]);

        try {
            DB::purge(self::NAME);
            $connection = DB::connection(self::NAME);
            $schema = $connection->getSchemaBuilder();

            foreach (self::TABLES as $table) {
                throw_unless($schema->hasTable($table), EnvFileException::class, "Database terhubung, tetapi tabel aplikasi \"$table\" tidak ada. Jalankan migrasi di sana dulu.");
            }

            // Database yang baru separuh dimigrasi membuat setiap halaman error sesudah dipakai.
            $migrator = app('migrator');
            $files = $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]);
            $missing = count(array_diff(array_keys($files), $connection->table('migrations')->pluck('migration')->all()));

            throw_if($missing > 0, EnvFileException::class, "Database tujuan belum dimigrasi lengkap ($missing migrasi belum dijalankan). Jalankan migrasi di sana dulu.");

            $admin = $connection->table('users')->join('roles', 'roles.id', '=', 'users.role_id')
                ->where('users.is_active', true)->where('roles.is_superadmin', true)->exists();

            throw_unless($admin, EnvFileException::class, 'Database tujuan tidak punya Super Admin aktif; semua orang akan terkunci.');
        } catch (EnvFileException $exception) {
            throw $exception;
        } catch (Throwable) {
            // Tidak dilaporkan: jejak error koneksi bisa memuat password.
            throw new EnvFileException('Database tidak bisa dihubungi. Periksa host, port, nama database, user, dan password.');
        } finally {
            DB::purge(self::NAME);
        }
    }

    /** @param array<string, string> $values */
    public function mail(array $values, User $to): void
    {
        config(['mail.mailers.'.self::NAME => [
            'transport' => $values['MAIL_MAILER'],
            'scheme' => $values['MAIL_SCHEME'] ?: null,
            'host' => $values['MAIL_HOST'],
            'port' => (int) $values['MAIL_PORT'],
            'username' => $values['MAIL_USERNAME'] ?: null,
            'password' => $values['MAIL_PASSWORD'] ?: null,
            'timeout' => 10,
        ]]);

        try {
            Mail::purge(self::NAME);
            $to->notifyNow(new SmtpTest(self::NAME, [$values['MAIL_FROM_ADDRESS'], $values['MAIL_FROM_NAME']]));
        } catch (Throwable $exception) {
            // Hanya jenis kesalahannya: pesan transport bisa memuat akun SMTP.
            Log::warning('Uji SMTP gagal: '.$exception::class);

            throw new EnvFileException('Email uji gagal dikirim. Periksa host, port, skema, user, dan password SMTP.');
        } finally {
            Mail::purge(self::NAME);
        }
    }
}
