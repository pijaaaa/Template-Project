# Fase 0: Fondasi Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Dari database kosong, `composer setup` menghasilkan aplikasi Laravel 13 yang jalan, test lolos, dan semua library bisa dimuat.

**Architecture:** Skeleton resmi Laravel 13 di root folder proyek, MySQL untuk aplikasi dan test (database terpisah). Fase ini hanya memasang fondasi dan tabel `settings`; belum ada halaman fitur.

**Tech Stack:** PHP 8.3, Laravel 13, Livewire 4, Fortify, Tailwind 4, Vite, MySQL 8.4, Pest 4.

**Spec:** `PRD.md` (bagian 2, NFR-2, NFR-7) dan `ROADMAP.md` Fase 0.

## Global Constraints

- PHP 8.3: tidak boleh memasang paket yang butuh PHP 8.4 (Pest harus `^4.7`, plugin `^4.1`).
- Bahasa tampilan Indonesia: `APP_LOCALE=id`, fallback `en`.
- Zona waktu `Asia/Jakarta` **(usulan, belum ada di PRD)**.
- Driver sesi, queue, cache: `database`.
- Database aplikasi `template_laravel`, database test `template_laravel_test`, MySQL `127.0.0.1:3306`, user `root` tanpa password (Laragon lokal).
- **Jangan memasang `laravel-lang/*`.** Paket itu diretas pada Mei 2026 (tag git ditulis ulang berisi pencuri kredensial). Terjemahan ditulis sendiri.
- Git ditunda: **tidak ada `git init`, `add`, atau `commit`.** Setiap task ditutup dengan `composer test` lolos.
- Semua perintah dijalankan dari `C:\Magang\Template Project`.
- `PRD.md`, `ROADMAP.md`, dan `docs/` tidak boleh tertimpa.

## Review Focus

1. Test dijalankan saat config masih ter-cache: database utama tidak boleh terhapus (Task 1).
2. `composer setup` dijalankan kedua kali: `APP_KEY` tidak berubah dan tidak ada error (Task 6).
3. Path proyek mengandung spasi ("Template Project"): `composer setup` dan `composer dev` tetap jalan (Task 6).
4. Setting bernilai `false`, `0`, `''`, atau `null`: dibaca apa adanya, bukan diganti nilai default (Task 5).
5. Rute bawaan Fortify (registrasi publik): tidak boleh terbuka (Task 3).

---

### Task 1: Skeleton, MySQL, Pest

**Files:**
- Create: skeleton Laravel di root, `tests/Pest.php`, `tests/Feature/FoundationTest.php`
- Modify: `.env`, `.env.example`, `config/app.php`, `phpunit.xml`, `routes/console.php`, `tests/TestCase.php`, `database/seeders/DatabaseSeeder.php`
- Delete: `tests/Feature/ExampleTest.php`, `tests/Unit/ExampleTest.php`

**Interfaces:**
- Produces: command `php artisan db:create-test`; test di `tests/Feature` otomatis memakai `Tests\TestCase` dan `RefreshDatabase`.

- [ ] **Step 1: Buat skeleton**

Run `composer create-project laravel/laravel _skeleton "^13.0" --no-scripts`, pindahkan seluruh isinya (termasuk file titik) ke root, hapus folder `_skeleton` yang sudah kosong. Lalu `composer dump-autoload`, salin `.env.example` ke `.env`, `php artisan key:generate`.
Expected: `php artisan --version` menampilkan Laravel 13; `PRD.md`, `ROADMAP.md`, `docs/` utuh.

- [ ] **Step 2: Atur environment**

Di `.env` dan `.env.example`: `APP_NAME=Template`, `APP_LOCALE=id`, `APP_FALLBACK_LOCALE=en`, `APP_FAKER_LOCALE=id_ID`, `APP_TIMEZONE=Asia/Jakarta`, `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=template_laravel`, `DB_USERNAME=root`, `DB_PASSWORD=`, `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, `MAIL_PORT=1025`.
Di `config/app.php`: `'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta')`.
Di `phpunit.xml`: `DB_CONNECTION=mysql`, `DB_DATABASE=template_laravel_test`.
Kosongkan isi `DatabaseSeeder::run()` (Super Admin dibuat di Fase 2).

- [ ] **Step 3: Command database test**

`routes/console.php`: command `db:create-test` yang menjalankan `CREATE DATABASE IF NOT EXISTS template_laravel_test`.
Run: `php artisan migrate --force` lalu `php artisan db:create-test`
Expected: kedua database ada.

- [ ] **Step 4: Pasang Pest**

Run `composer remove --dev phpunit/phpunit`, lalu `composer require --dev pestphp/pest:^4.7 pestphp/pest-plugin-laravel:^4.1 --with-all-dependencies`. Tulis `tests/Pest.php` yang memakai `Tests\TestCase` + `RefreshDatabase` untuk folder `Feature`. Hapus kedua `ExampleTest.php`.

- [ ] **Step 5: Pengaman dan test fondasi**

Di `tests/TestCase.php`, cek sebelum `RefreshDatabase` menghapus apa pun:

```php
protected function setUpTraits()
{
    $database = config('database.connections.'.config('database.default').'.database');

    if (! str_ends_with((string) $database, '_test')) {
        throw new \RuntimeException('Test hanya boleh memakai database *_test. Jalankan: php artisan config:clear');
    }

    return parent::setUpTraits();
}
```

`tests/Feature/FoundationTest.php`:

```php
it('memakai MySQL test, bahasa Indonesia, dan zona Asia/Jakarta', function () {
    expect(DB::connection()->getDriverName())->toBe('mysql')
        ->and(DB::connection()->getDatabaseName())->toBe('template_laravel_test')
        ->and(app()->getLocale())->toBe('id')
        ->and(config('app.timezone'))->toBe('Asia/Jakarta');
});
```

- [ ] **Step 6: Verifikasi, termasuk pengaman**

Run: `composer test` → PASS.
Run: `php artisan config:cache` lalu `php artisan test` → GAGAL dengan pesan "Test hanya boleh memakai database *_test", dan tabel di `template_laravel` tetap ada.
Run: `php artisan config:clear` lalu `composer test` → PASS.

---

### Task 2: Bahasa Indonesia

**Files:**
- Create: `lang/en/*` (lewat `php artisan lang:publish`), `lang/id/{auth,pagination,passwords,validation}.php`
- Test: `tests/Feature/LocaleTest.php`

- [ ] **Step 1: Publish bahasa Inggris dan tulis test**

```php
it('menerjemahkan semua kunci', function (string $file) {
    $keys = fn (string $locale) => array_keys(Arr::dot(
        Arr::except(require lang_path("$locale/$file.php"), ['custom', 'attributes'])
    ));

    expect(array_values(array_diff($keys('en'), $keys('id'))))->toBe([]);
})->with(['auth', 'pagination', 'passwords', 'validation']);

it('menampilkan pesan validasi berbahasa Indonesia', function () {
    expect(validator([], ['email' => 'required'])->errors()->first('email'))
        ->toBe('Kolom email wajib diisi.');
});
```

Tambahkan `use Illuminate\Support\Arr;`.

- [ ] **Step 2:** Run `composer test` → FAIL (file `lang/id` belum ada).
- [ ] **Step 3:** Terjemahkan keempat file. Pertahankan semua placeholder (`:attribute`, `:min`, `:seconds`, dan lainnya). Pesan `required`: `Kolom :attribute wajib diisi.`
- [ ] **Step 4:** Run `composer test` → PASS.

---

### Task 3: Paket PHP

**Files:**
- Modify: `composer.json`, `config/fortify.php`
- Create: file hasil `php artisan fortify:install`
- Test: `tests/Feature/LibrariesTest.php`

- [ ] **Step 1: Pasang**

Run `composer require livewire/livewire:^4 laravel/fortify mews/captcha maatwebsite/excel barryvdh/laravel-dompdf matomo/device-detector`, lalu `php artisan fortify:install`.
Di `config/fortify.php`: `'features' => []` dan `'views' => false` (diaktifkan di Fase 2 dan 5). Jalankan `php artisan migrate --force`.

- [ ] **Step 2: Tulis smoke test** (satu `it` per baris)

| Nama test | Assertion |
|---|---|
| `registrasi publik tertutup` | `get('/register')` dan `post('/register')` → `assertNotFound()` |
| `livewire merender komponen` | `Livewire::test` pada komponen anonim yang merender `<div>ok</div>` → `assertSee('ok')` |
| `captcha menghasilkan gambar` | `get('/captcha/default')` → `assertOk()`, header `content-type` diawali `image/` |
| `dompdf membuat PDF` | `Pdf::loadHTML('<p>Halo</p>')->output()` diawali `%PDF` |
| `excel membuat xlsx` | `Excel::raw()` dengan export `FromArray` berisi `[['a','b']]`, format XLSX, hasil diawali `PK` |
| `device detector mengenali browser dan OS` | UA `Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36` → client `Chrome`, OS `Windows` |

Jika API `maatwebsite/excel` 4.x berbeda dari tabel, ikuti dokumentasi versi terpasang; assertion tetap sama.

- [ ] **Step 3:** Run `composer test` → PASS. Perbaiki pemasangan jika ada yang gagal.

---

### Task 4: Library frontend

**Files:**
- Create: `resources/js/libs.js`
- Modify: `resources/js/app.js`, `package.json`

**Interfaces:**
- Produces: `window.libs.chart()`, `.swal()`, `.select()`, `.datepicker()`; masing-masing mengembalikan Promise berisi library-nya. Dimuat hanya saat dipanggil.

- [ ] **Step 1:** Run `npm install` lalu `npm install chart.js sweetalert2 tom-select flatpickr`.
- [ ] **Step 2:** Tulis `libs.js` dan import dari `app.js`.

```js
window.libs = {
    chart: async () => (await import('chart.js/auto')).default,
    swal: async () => (await import('sweetalert2')).default,
    select: async () => {
        await import('tom-select/dist/css/tom-select.css');
        return (await import('tom-select')).default;
    },
    datepicker: async () => {
        await import('flatpickr/dist/flatpickr.css');
        return (await import('flatpickr')).default;
    },
};
```

- [ ] **Step 3:** Run `npm run build` → sukses, dan `public/build/assets` berisi chunk terpisah untuk keempat library. Pemuatan di browser diuji di Task 6.

---

### Task 5: Tabel dan helper settings

**Files:**
- Create: `database/migrations/<timestamp>_create_settings_table.php`, `app/Models/Setting.php`
- Test: `tests/Feature/SettingTest.php`

**Interfaces:**
- Produces: `Setting::get(string $key, mixed $default = null): mixed` dan `Setting::put(string $key, mixed $value): void`.
- Tabel `settings`: `key` string primary, `value` json nullable, timestamps.

- [ ] **Step 1: Tulis test**

```php
use App\Models\Setting;

it('mengembalikan default jika kunci belum ada', function () {
    expect(Setting::get('x', 'bawaan'))->toBe('bawaan');
});

it('menyimpan nilai apa adanya', function (mixed $value) {
    Setting::put('x', $value);

    expect(Setting::get('x', 'bawaan'))->toBe($value);
})->with([false, true, 0, '', null, 'teks', [['a' => 1, 'b' => [2, 3]]]]);

it('memperbarui cache saat nilai diubah atau dihapus', function () {
    Setting::put('x', 'lama');
    expect(Setting::get('x'))->toBe('lama');

    Setting::put('x', 'baru');
    expect(Setting::get('x'))->toBe('baru');

    Setting::findOrFail('x')->delete();
    expect(Setting::get('x', 'bawaan'))->toBe('bawaan');
});

it('tidak query ulang setelah ter-cache', function () {
    Setting::put('x', 1);
    Setting::get('x');
    DB::enableQueryLog();

    Setting::get('x');

    expect(DB::getQueryLog())->toBe([]);
});
```

- [ ] **Step 2:** Run `composer test` → FAIL ("Class App\Models\Setting not found").
- [ ] **Step 3:** Tulis migrasi dan model. Seluruh settings di-cache sebagai satu array (`Cache::rememberForever('settings', ...)`), dihapus lewat event model `saved` dan `deleted`. `get` memakai `array_key_exists` agar `null` tidak jatuh ke default. Cast `value` sebagai `json`.
- [ ] **Step 4:** Run `composer test` → PASS. Run `php artisan migrate --force`.

---

### Task 6: Gitignore, script, README, verifikasi akhir

**Files:**
- Modify: `.gitignore`, `composer.json`, `app/Providers/AppServiceProvider.php`, `README.md`, `ROADMAP.md`

- [ ] **Step 1:** Tambahkan ke `.gitignore`: `/storage/app/keys`, `/storage/app/backups`, `/storage/app/env-snapshots`.
Run: `git check-ignore .env storage/app/keys/file.key storage/app/backups/a.sql.gz storage/app/env-snapshots/a.env`
Expected: keempat path tercetak.

- [ ] **Step 2:** Script `setup` di `composer.json`, berurutan: `composer install`; salin `.env` jika belum ada; buat `APP_KEY` **hanya jika kosong**; `@php artisan migrate --seed --force` (otomatis membuat database jika belum ada); `@php artisan db:create-test`; `npm install --ignore-scripts`; `npm run build`.

Baris pembuat key:

```json
"@php -r \"preg_match('/^APP_KEY=.+/m', file_get_contents('.env')) || passthru(escapeshellarg(PHP_BINARY).' artisan key:generate');\""
```

- [ ] **Step 3:** Di `AppServiceProvider::boot()`: `DevCommands::artisan('schedule:work', 'scheduler');` (`Illuminate\Foundation\DevCommands`). Server, queue, dan Vite sudah terdaftar bawaan.

- [ ] **Step 4:** Ganti `README.md`: prasyarat (PHP 8.3 dengan ext gd dan zip, Composer, Node, MySQL, Mailpit), `composer setup`, `composer dev`, `composer test`, dan cara mengganti nama database (`.env`, `phpunit.xml`, command `db:create-test`).

- [ ] **Step 5: Uji dari database kosong**

Hapus **hanya** database `template_laravel` dan `template_laravel_test`, hapus `.env`, lalu `composer setup` → selesai tanpa error. Catat `APP_KEY`, jalankan `composer setup` lagi → tanpa error dan `APP_KEY` sama. Run `composer test` → PASS.

- [ ] **Step 6: Uji di browser**

Jalankan `composer dev` → proses server, queue, scheduler, dan vite hidup. Buka `http://localhost:8000` → HTTP 200. Di console, `await Promise.all(Object.values(window.libs).map(load => load()))` → empat nilai, tanpa error.

- [ ] **Step 7:** Centang tugas Fase 0 di `ROADMAP.md`.
