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
| `mysqldump` | untuk backup dan test; isi `MYSQLDUMP_PATH` di `.env` bila tidak ada di PATH |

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

## Akun awal

Seeder membuat satu Super Admin: `superadmin@template.test`. Passwordnya diambil dari `SEED_ADMIN_PASSWORD` di `.env`; jika kosong, password acak dibuat dan **dicetak sekali** di terminal saat `composer setup`. Super Admin hanya dibuat bila belum ada, jadi mengubah `SEED_ADMIN_PASSWORD` setelahnya tidak berpengaruh. Untuk database lokal yang datanya boleh hilang: isi variabel itu lalu jalankan `php artisan migrate:fresh --seed`.

Role contoh: **Admin** (kelola user; lihat role dan menu) dan **User** (dashboard saja).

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

## Menambah halaman yang dilindungi

Contoh menu baru dengan kunci `laporan`:

1. Tambahkan barisnya di `database/seeders/MenuSeeder.php` (`MENUS`, dan `GRANTS` bila role contoh perlu haknya), lalu jalankan `php artisan db:seed`.
2. Daftarkan route di dalam grup `auth` pada `routes/web.php`:

   ```php
   Route::livewire('/laporan', Laporan\Index::class)->middleware('access:laporan,view')->name('laporan.index');
   ```

3. Di komponen Livewire pakai trait `ManagesMenu` dengan `private const MENU = 'laporan';`, dan panggil `$this->allow('create' | 'update' | 'delete')` di awal **setiap** method yang mengubah data. Tombol yang disembunyikan bukan pengaman.
4. Di Blade: `@can('access', ['laporan', 'create'])`.

Hak akses diatur di halaman Role (matriks) dan User (hak khusus). User hanya bisa mengelola orang dan role yang haknya tercakup haknya sendiri.

## Keamanan login

Pada pemasangan yang sudah ada, jalankan `php artisan migrate --seed` setelah memperbarui kode agar tabel dan menu baru terpasang.

**Pengaturan > Keamanan** (awalnya hanya Super Admin): captcha pada form login (bawaan menyala), batas gagal login (3–20, bawaan 5), dan lama kunci (1–1440 menit, bawaan 15). Perubahan langsung berlaku.

- Kegagalan dihitung per email, terdaftar atau tidak, dan per alamat IP (4 kali batas). Kode 2FA yang salah ikut dihitung.
- Orang yang berbagi satu IP (satu kantor) ikut terkunci bersama. Di belakang reverse proxy, atur `trustProxies` di `bootstrap/app.php`; tanpanya semua user dianggap satu IP.
- Balasan login dan lupa password yang gagal ditahan minimal 500 ms (`timebox_duration` di `config/auth.php`).
- Buka kunci darurat: `php artisan auth:unlock nama@contoh.test`, tambahkan `--ip=203.0.113.5` bila alamat IP-nya ikut terkunci.

**Lupa password** butuh SMTP (`MAIL_*` di `.env`) dan queue worker (`composer dev` sudah menjalankannya; di server jalankan `php artisan queue:work`). Link dibuat dari `APP_URL`, berlaku 60 menit, dan tidak dikirim ke akun nonaktif. Di lokal, email muncul di Mailpit.

**2FA** diaktifkan dari halaman Profil: pindai QR dengan Google Authenticator, masukkan kodenya, lalu simpan kode cadangan. Role dengan **Wajib 2FA** diarahkan ke Profil sampai 2FA-nya aktif. Jam server harus akurat, dan secretnya dienkripsi dengan `APP_KEY` (mengganti `APP_KEY` membuat 2FA harus direset).

Bila perangkat hilang: pakai salah satu kode cadangan, atau minta Super Admin menekan **Reset 2FA** di halaman User. Bila satu-satunya Super Admin kehilangan perangkat dan kode cadangannya, jalankan di server lewat `php artisan tinker`:

```php
App\Models\User::firstWhere('email', 'nama@contoh.test')->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
```

**Sesi login** (Super Admin dan Admin) menampilkan sesi aktif beserta browser, sistem operasi, dan IP, jumlah gagal login, serta riwayat login yang disimpan permanen. Halaman ini membutuhkan `SESSION_DRIVER=database`.

## Email notifikasi

**Pengaturan > Notifikasi** (awalnya hanya Super Admin) punya saklar untuk seluruh sistem dan saklar per modul; email terkirim hanya bila keduanya menyala. Bawaannya semua menyala. Email reset password dan email uji tetap terkirim. Tombol **Kirim email uji** mengirim ke alamat Anda sendiri; rincian kegagalan SMTP ada di `storage/logs`.

| Modul | Email |
|---|---|
| Akun | akun baru dibuat (tanpa password) |
| Keamanan | akun terkunci, password diubah |

Notifikasi lewat antrean, jadi queue worker harus hidup. Setelah mengubah nama sistem, jalankan `php artisan queue:restart` agar worker memakai nama baru. Jangan memakai `QUEUE_CONNECTION=sync` di server: email akan dikirim di dalam request yang memicunya.

**Menambah notifikasi modul baru:**

1. Daftarkan modulnya di `config/notifications.php`:

   ```php
   'laporan' => ['label' => 'Laporan', 'description' => 'Saat laporan siap.'],
   ```

2. Buat kelas yang mewarisi `App\Notifications\ModuleNotification` dengan `module()` (mengembalikan `'laporan'`) dan `toMail()`.
3. Kirim dengan `(new LaporanSiap)->sendTo($user);`. Saklar, antrean terenkripsi, user nonaktif, dan kegagalan pengiriman sudah ditangani. Jangan memuat password atau token di isinya.

## Mode maintenance

**Pengaturan > Maintenance** (selalu hanya Super Admin). Saat aktif, semua halaman selain alur login membalas "Sistem sedang dalam pemeliharaan" (HTTP 503) untuk selain Super Admin, termasuk yang sudah login. Login user lain ditolak. Bila Super Admin tidak bisa masuk, matikan dari server:

```bash
php artisan maintenance:off
```

Ini berbeda dari `php artisan down` milik Laravel, yang menutup seluruh aplikasi termasuk login dan dipakai saat deploy. Route baru di grup `web` otomatis ikut tertutup.

## Backup database

**Pengaturan > Backup** (selalu hanya Super Admin): buat, unduh, dan hapus backup, atur jadwal (mati, harian, atau mingguan tiap Senin) dan jumlah yang disimpan. Mengunduh meminta password lagi.

- Isinya dump penuh database (struktur, data, routine, trigger, event) berbentuk `.sql.gz` di `storage/app/backups`. **Tidak dienkripsi**: perlakukan seperti database itu sendiri.
- Program `mysqldump` diatur lewat `MYSQLDUMP_PATH` di `.env`. Contoh Laragon: `MYSQLDUMP_PATH="C:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysqldump.exe"`. Harus `mysqldump` dari MySQL; versi MariaDB tidak didukung.
- Backup dari layar butuh queue worker. Jadwal butuh scheduler: `composer dev` menjalankan keduanya; di server pasang cron `* * * * * php /path/artisan schedule:run` dan jalankan `php artisan queue:work`.
- Manual dari terminal: `php artisan backup:run`. Satu backup dibatasi 30 menit.
- **File unggahan (`storage/app/private`) dan kunci enkripsi (`storage/app/keys`) tidak termasuk.** Salin keduanya terpisah; tanpa kunci, file unggahan tidak bisa dibuka.
- Salin juga backup ke luar server: file yang hanya ada di server ikut hilang bersama server.

### Memulihkan (restore)

Pemulihan sengaja dilakukan dari terminal, ke database **kosong**.

1. Matikan queue worker dan scheduler, atau nyalakan `php artisan down`.
2. Buat database kosong, misalnya `CREATE DATABASE template_pulih;`.
3. Muat backupnya.

   Windows (PowerShell):

   ```powershell
   php -r "copy('compress.zlib://storage/app/backups/NAMA.sql.gz', 'pulih.sql');"
   ```

   ```powershell
   cmd /c "mysql -h 127.0.0.1 -u root -p template_pulih < pulih.sql"
   ```

   ```powershell
   Remove-Item pulih.sql
   ```

   Linux:

   ```bash
   gunzip -c storage/app/backups/NAMA.sql.gz | mysql -h 127.0.0.1 -u root -p template_pulih
   ```

4. Arahkan `DB_DATABASE` di `.env` ke database itu (edit file secara manual), lalu `php artisan migrate --force` bila kodenya lebih baru dari backup.
5. Jalankan `php artisan cache:clear --locks` (backup membawa kunci "sedang berjalan"; tanpa langkah ini backup baru ditolak sampai 30 menit) dan `php artisan queue:restart`.

Backup memuat catatan tentang dirinya sendiri saat masih berjalan; sesudah restore baris itu tampil gagal setelah satu jam. Itu tidak berarti data yang dipulihkan rusak.

## Pengaturan `.env`

**Pengaturan > Environment** (selalu hanya Super Admin, dengan password) mengubah `APP_ENV`, `APP_DEBUG`, `APP_URL`, `DB_*`, dan `MAIL_*`. `APP_KEY` tidak bisa dilihat atau diubah.

- Database baru disimpan hanya bila bisa dihubungi, sudah dimigrasi lengkap, dan punya Super Admin aktif. Untuk database yang masih perlu `migrate` (misalnya backup lama), ubah `.env` secara manual.
- Setiap perubahan menyimpan salinan lama di `storage/app/env-snapshots` (20 terakhir, berisi rahasia). Tombol **Kembalikan** memulihkan key di atas saja.
- Sesudah disimpan, cache konfigurasi dihapus dan queue worker diminta restart. Di server jalankan lagi `php artisan config:cache`.
- Variabel lingkungan yang dipasang di server (bukan di `.env`) tetap menang atas isi file.

**Bila sistem tidak bisa dibuka:** dari folder proyek di server,

```bash
php scripts/env-rollback.php           # daftar salinan
php scripts/env-rollback.php latest    # pulihkan yang terakhir
```

Skrip ini tidak memuat Laravel, memulihkan seluruh file, menghapus cache konfigurasi, dan menyimpan isi yang rusak sebagai `sebelum-rollback-*.env`.

## Go-live

**Pengaturan > Go-live** (selalu hanya Super Admin): pilih **Staging** atau **Production**, baca hasil pemeriksaan otomatis beserta cara memperbaikinya, lalu centang pekerjaan manual (DNS, sertifikat, cadangan kunci, restore, dan lainnya) per target. Sistem dinyatakan siap bila tidak ada yang gagal, semua pemeriksaan bisa dijalankan, dan semua item manual dicentang. Halaman memeriksa server yang sedang membukanya, jadi jalankan di staging dan di production masing-masing.

Dua proses latar harus hidup di server:

```bash
# cron (crontab -e) milik user yang sama dengan web server
* * * * * php /path/artisan schedule:run >> /dev/null 2>&1

# dijaga Supervisor atau systemd agar hidup lagi setelah mati atau restart
php /path/artisan queue:work
```

- Scheduler menulis detak tiap menit dan mengantrekan satu pemeriksaan untuk worker; keduanya dianggap mati bila diam lebih dari 5 menit. Detak disimpan di cache, jadi `php artisan cache:clear` mengosongkannya sampai menit berikutnya.
- Setelah deploy, jalankan `php artisan queue:restart` agar worker memakai kode baru.
- Pemeriksaan email lulus bila **Kirim email uji** berhasil dalam 7 hari terakhir dengan pengaturan email yang sama. Artinya server email menerima pesannya; pastikan sendiri emailnya sampai.
- Backup harus berumur paling lama 24 jam (production) atau 7 hari (staging).
- Pemeriksaan kunci enkripsi menjalankan `git` di folder proyek. Bila git menolak (misalnya pemilik folder berbeda), hasilnya peringatan; daftarkan foldernya dengan `git config --global --add safe.directory /path` untuk user web server.
- Menambah item manual: tambahkan barisnya di `App\Models\GoLiveCheck::ITEMS`.

## Log aktivitas

Login, gagal login, logout, halaman yang dibuka, dan perubahan data tercatat di menu **Log aktivitas**. Log hanya bisa dibaca dan tidak dihapus otomatis.

Model baru ikut tercatat dengan memakai trait `LogsActivity`:

```php
use App\Models\Concerns\LogsActivity;

class Laporan extends Model
{
    use LogsActivity;

    public function activityModule(): string
    {
        return 'laporan'; // kunci menu
    }
}
```

Aksi yang bukan perubahan model (misalnya unduhan) dicatat sendiri:

```php
Activity::record('download', 'Mengunduh rekap bulanan', $laporan, module: 'laporan');
```

- Nilai berkunci `password`, `pass`, `secret`, `token`, `credential`, `dsn`, `api_key` dan kunci sejenis, serta `database_url` disamarkan, sedalam apa pun. Beri nama kolom dan pengaturan rahasia dengan kata-kata itu, dan jangan menulis nilai rahasia di deskripsi.
- Perubahan lewat query (`Model::query()->update()` atau `->delete()`) dan cascade database **tidak** tercatat. Pakai method model.
- Seeder dengan `WithoutModelEvents` tidak tercatat. Perubahan dari terminal tercatat sebagai "Sistem".
- Atribut yang ada di `$hidden` atau memakai cast `encrypted` juga disamarkan.
- Email yang diketik saat login gagal dicatat apa adanya, termasuk bila yang terketik ternyata password.
- Di belakang reverse proxy, atur `trustProxies` di `bootstrap/app.php`; tanpanya alamat IP yang tercatat adalah IP proxy.

## File unggahan terenkripsi

Semua unggahan disimpan lewat `App\Services\FileVault`; jangan memakai `store()` milik Laravel atau Livewire untuk menyimpan file.

**Kunci.** `composer setup` membuat `storage/app/keys/file.key` bila belum ada (atau `php artisan files:key`; kunci yang ada tidak pernah ditimpa).

- **Cadangkan kunci ini di tempat terpisah.** Jika hilang, file unggahan tidak bisa dibuka lagi, dan backup database saja tidak cukup.
- Kunci tidak masuk git. Setiap lingkungan (lokal, staging, production) membuat kuncinya sendiri; saat memindahkan data antar lingkungan, kuncinya ikut dipindahkan secara manual.

**Memakai dari modul.**

```php
// Livewire dengan trait WithFileUploads; validasi dulu jenis dan ukurannya.
$file = app(FileVault::class)->store($this->lampiran, 'laporan'); // 'laporan' = kunci menu
$laporan->update(['file_uuid' => $file->uuid]);

route('files.show', $file);                  // unduhan; butuh hak lihat menu 'laporan'
app(FileVault::class)->delete($file);
```

- Komponen dengan `WithFileUploads` harus menimpa `_startUpload()` dan memeriksa hak ubah/tambah di sana (contoh: `App\Livewire\Settings\Appearance`); tanpa itu pemegang hak lihat bisa mengunggah.
- Kunci harus bisa dibaca user yang menjalankan PHP di server; buat kuncinya dengan user yang sama.
- Route `files.show` memakai hak lihat menu pemilik file. Jika aksesnya tergantung data (misalnya hanya file sendiri), buat route sendiri yang memeriksa hak itu lalu memakai `FileVault::open()`, dan catat dengan `Activity::record('download', ...)`. Jangan menaruh nama asli file di log.
- Nama asli, path, dan tipe file terenkripsi di database, jadi tidak bisa dicari lewat query. Simpan judul yang boleh dicari di tabel modulmu.
- Unggahan sementara Livewire belum terenkripsi; yang tidak jadi disimpan dihapus oleh `files:clean-temp` tiap jam, jadi scheduler harus hidup.

## Nama, logo, dan warna

Diatur di **Pengaturan > Tampilan** (awalnya hanya Super Admin). Warna pilihan menjadi variabel `--ui-*`; yang kurang terbaca digeser terang-gelapnya, dan mode gelap diturunkan otomatis. Untuk menambah warna yang bisa diatur: token di `tokens.css`, lalu `KEYS`, `LABELS`, `PRESETS`, dan `tokens()` di `App\Support\Palette`.

## Design system

Contoh semua komponen ada di `/komponen` (contoh halaman tamu di `/komponen/tamu`). Keduanya hanya tersedia saat `APP_ENV` bernilai `local` atau `testing`.

Halaman biasa memakai `<x-layouts::app title="...">` (halaman tanpa login: `<x-layouts::guest>`); komponen Livewire full-page otomatis memakai layout aplikasi. Kontrol form mengambil `name`, `id`, dan pesan error dari `wire:model` atau `name`. Saat memakai `wire:model`, jangan isi `name`: `name` yang berbeda membuat pesan error tidak tampil.

Daftar berhalaman memakai `paginate()` di komponen Livewire (trait `WithPagination`); `simplePaginate()` dan `links()` di luar Livewire belum mengikuti tema.

| Komponen | Contoh |
|---|---|
| `x-ui.button` | `<x-ui.button variant="secondary" size="sm">Batal</x-ui.button>` (variant: `primary`, `secondary`, `danger`, `ghost`; `href` menjadikannya tautan) |
| `x-ui.field` | `<x-ui.field id="warna" label="Warna"><input type="color" id="warna"></x-ui.field>` |
| `x-ui.input` | `<x-ui.input wire:model="form.name" label="Nama" hint="Sesuai KTP" required />` |
| `x-ui.select` | `<x-ui.select wire:model="form.role" label="Peran" placeholder="Pilih peran" :options="['admin' => 'Admin']" />` |
| `x-ui.textarea` | `<x-ui.textarea wire:model="form.note" label="Catatan" />` |
| `x-ui.checkbox` | `<x-ui.checkbox wire:model="form.channels" value="email" label="Email" />` (dalam grup, `value` wajib) |
| `x-ui.toggle` | `<x-ui.toggle wire:model="form.active" label="Aktif" />` |
| `x-ui.file` | `<x-ui.file wire:model="lampiran" label="Lampiran" />` (komponen Livewire perlu `WithFileUploads`) |
| `x-ui.card` | `<x-ui.card title="Ringkasan">...</x-ui.card>` (slot opsional `actions`) |
| `x-ui.table` | `<x-ui.table label="Pengguna"><x-slot:head><th scope="col">Nama</th></x-slot:head> <tr><td>Budi</td></tr> </x-ui.table>` (`label` adalah nama area gulir untuk pembaca layar; bawaan "Tabel data") |
| `x-ui.badge` | `<x-ui.badge variant="success">Aktif</x-ui.badge>` (variant: `neutral`, `primary`, `success`, `warning`, `danger`) |
| `x-ui.alert` | `<x-ui.alert variant="warning" title="Perhatian">Periksa isian.</x-ui.alert>` (variant: `info`, `success`, `warning`, `danger`) |
| `x-ui.page-header` | `<x-ui.page-header title="Pengguna" description="Daftar akun" />` (slot opsional `actions`) |
| `x-ui.empty-state` | `<x-ui.empty-state title="Belum ada data" icon="inbox" />` (slot opsional `action`) |
| `x-ui.nav-item` | `<x-ui.nav-item :href="route('dashboard')" icon="layout-dashboard" :active="true">Dashboard</x-ui.nav-item>` |
| `x-ui.theme-switcher` | `<x-ui.theme-switcher />` (sudah ada di kedua layout; pilihan user yang login tersimpan di akunnya) |
| `x-ui.modal` | `<x-ui.modal name="ubah" title="Ubah data">... <x-slot:footer><x-ui.button wire:click="save">Simpan</x-ui.button> </x-slot:footer> </x-ui.modal>` |

Beri spasi atau baris baru sebelum tag penutup slot; teks yang menempel (`Isi</x-slot:actions>`) membuat Blade gagal menutup slot. Ikon memakai nama dari [Lucide](https://lucide.dev/icons).

Jangan taruh `<table>` mentah di dalam `x-ui.card` karena kolomnya terjepit oleh pembungkusan teks kartu; pakai `x-ui.table`.

### Modal, konfirmasi, dan toast

Dari Blade (di dalam komponen Livewire atau elemen ber-`x-data`):

```blade
<x-ui.button x-on:click="$dispatch('open-modal', { name: 'ubah' })">Ubah</x-ui.button>

<x-ui.button variant="danger" x-on:click="window.ui.confirm({ title: 'Hapus data?', text: 'Tindakan ini tidak bisa dibatalkan.', confirmText: 'Ya, hapus', danger: true }).then((ok) => ok && $wire.delete())">Hapus</x-ui.button>

<x-ui.button x-on:click="window.ui.toast('Tersalin')">Salin</x-ui.button>
```

Dari PHP:

```php
$this->dispatch('close-modal', name: 'ubah');   // juga 'open-modal'
$this->dispatch('toast', message: 'Tersimpan'); // type: success (bawaan), error, warning, info
session()->flash('toast', 'Tersimpan');          // untuk halaman tujuan setelah redirect
```

Pesan selalu ditampilkan sebagai teks, bukan HTML. Hanya satu popup tampil sekaligus: toast baru menutup konfirmasi yang masih terbuka (hasilnya `false`). Pindah halaman dengan `wire:navigate` juga menutup popup, jadi toast sebelum `redirect(..., navigate: true)` tidak ikut ke halaman tujuan. `window.ui` baru tersedia setelah script modul dimuat, jadi jangan memanggilnya dari script inline saat halaman diurai. Konfirmasi di browser bukan pengaman: aksi di server tetap harus memeriksa hak akses.

### Aturan warna

- Nilai warna hanya ditulis di `resources/css/tokens.css` (terang di `:root`, gelap di `.dark`).
- View memakai kelas token seperti `bg-surface`, `text-ink`, `text-muted`, `border-line`, `bg-button`. Palet bawaan Tailwind dimatikan.
- Jangan memakai kode hex atau varian `dark:`; mode gelap mengikuti token.
- Kontras token diuji di `tests/Unit/ContrastTest.php`; test juga menolak warna mentah di view.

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
