# Template Dasar Laravel 13

Template aplikasi yang bisa dipakai ulang, dengan tampilan berbahasa Indonesia. Requirement ada di `PRD.md`, urutan pengerjaan di `ROADMAP.md`.

## Prasyarat

| Perangkat | Keterangan |
|---|---|
| PHP 8.3 | ekstensi `gd` dan `zip` aktif |
| Composer 2 | |
| Node.js 22.12 atau lebih baru | beserta npm |
| MySQL 8.4 | `127.0.0.1:3306`, user `root` tanpa password (bawaan Laragon) |
| Mailpit | SMTP di port 1025, kotak masuk di http://localhost:8025 |

MySQL harus sudah berjalan sebelum setup. Mailpit dijalankan terpisah dan baru dibutuhkan saat aplikasi mengirim email. Jika akun MySQL berbeda, salin `.env.example` menjadi `.env`, ubah `DB_USERNAME` dan `DB_PASSWORD`, lalu jalankan setup.

Semua perintah di bawah dijalankan dari folder proyek.

## Instalasi

```bash
composer setup
```

Perintah ini berurutan:

1. memasang paket PHP (`composer install`);
2. menyalin `.env.example` menjadi `.env` jika `.env` belum ada;
3. membuat `APP_KEY` hanya jika masih kosong;
4. membuat database (jika belum ada), menjalankan migrasi dan seeder;
5. membuat database test;
6. memasang paket JavaScript dan membangun aset.

Aman dijalankan ulang: `.env` dan `APP_KEY` yang sudah ada tidak diubah. Perhatikan bahwa migrasi dijalankan dengan `--force`, jadi periksa isi `.env` sebelum menjalankannya di server yang menyimpan data penting.

## Menjalankan aplikasi

```bash
composer dev
```

Menjalankan empat proses sekaligus, lalu buka http://localhost:8000.

| Proses | Perintah |
|---|---|
| server | `php artisan serve` |
| queue | `php artisan queue:listen` |
| scheduler | `php artisan schedule:work` |
| vite | `npm run dev` |

Tekan `Ctrl+C` untuk menghentikan semuanya.

## Test

```bash
composer test
```

Test memakai database `template_laravel_test` (diatur di `phpunit.xml`) dan **menghapus isinya**. Sebagai pengaman, test menolak berjalan jika nama database tidak berakhiran `_test`. Jika database test belum ada, buat dengan `php artisan db:create-test`.

## Mengganti nama database

Contoh untuk proyek baru bernama `inventaris`. Nama database test wajib berakhiran `_test`.

| File | Yang diubah |
|---|---|
| `.env.example`, dan `.env` jika sudah ada | `DB_DATABASE=inventaris` |
| `phpunit.xml` | nilai `DB_DATABASE` menjadi `inventaris_test` |
| `routes/console.php` | nama database pada command `db:create-test` menjadi `inventaris_test` |
| `tests/Feature/FoundationTest.php` | nama database yang diharapkan menjadi `inventaris_test` |

Setelah itu jalankan:

```bash
composer setup
composer test
```

Jika konfigurasi pernah di-cache (`php artisan config:cache`), jalankan `php artisan config:clear` sebelum `composer setup` agar nama database lama tidak terpakai. Pada clone baru langkah ini tidak diperlukan.
