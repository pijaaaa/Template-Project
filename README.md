# Template Dasar Laravel 13

Template aplikasi yang bisa dipakai ulang, dengan tampilan berbahasa Indonesia. Requirement ada di `PRD.md`, urutan pengerjaan di `ROADMAP.md`, hasil uji di `docs/uji-brief.md`.

Proyek baru: mulai dari **Memulai proyek baru**. Fitur baru: **Menambah modul**.

## Prasyarat

| Perangkat | Keterangan |
|---|---|
| PHP 8.3 | ekstensi `gd`, `zip`, `sodium`, `pdo_mysql`, `mbstring` aktif |
| Composer 2 | |
| Node.js 22.12 atau lebih baru | beserta npm |
| MySQL 8.4 | `127.0.0.1:3306`, user `root` tanpa password (bawaan Laragon) |
| Mailpit | SMTP di port 1025, kotak masuk di http://localhost:8025 |
| `mysqldump` | untuk backup dan test; isi `MYSQLDUMP_PATH` di `.env` bila tidak ada di PATH |

MySQL harus sudah berjalan sebelum setup. Mailpit dijalankan terpisah dan baru dibutuhkan saat aplikasi mengirim email.

Semua perintah di bawah dijalankan dari folder proyek.

## Memulai proyek baru

Contoh proyek baru bernama `inventaris`.

1. Salin template tanpa riwayat gitnya:

   ```bash
   git clone https://github.com/pijaaaa/Template-Project.git inventaris
   cd inventaris
   ```

   Hapus folder `.git` (PowerShell: `Remove-Item -Recurse -Force .git`, Linux: `rm -rf .git`), lalu `git init`.

2. Ganti nama. Nama database test **wajib** berakhiran `_test`.

   | File | Yang diubah |
   |---|---|
   | `.env.example` | `APP_NAME=Inventaris` (pakai tanda kutip bila ada spasi), `DB_DATABASE=inventaris` |
   | `phpunit.xml` | nilai `DB_DATABASE` menjadi `inventaris_test` |
   | `routes/console.php` | nama database pada command `db:create-test` (dua tempat dalam command itu) menjadi `inventaris_test` |
   | `tests/Feature/FoundationTest.php` | nama database yang diharapkan menjadi `inventaris_test` |
   | `composer.json` | `name`, misalnya `perusahaan/inventaris`. Sesudah `composer setup`, hilangkan peringatan "lock file is not up to date" dengan `composer update --lock` |

3. Lanjutkan ke **Instalasi**. Proyek baru membuat kunci enkripsinya sendiri; jangan menyalin `storage/app/keys` dari proyek lain.

## Instalasi

Sebelum setup pertama, salin `.env.example` menjadi `.env` (PowerShell dan Linux: `cp .env.example .env`), lalu isi:

- `SEED_ADMIN_PASSWORD`: password Super Admin awal (kosong berarti dibuat acak dan dicetak sekali);
- `MYSQLDUMP_PATH`: bila `mysqldump` tidak ada di PATH (dibutuhkan backup dan `composer test`);
- `DB_USERNAME` dan `DB_PASSWORD`: bila berbeda dari bawaan.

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

Di Windows bisa muncul pesan `ERROR: Invalid syntax. Value expected for '-r'`; abaikan. Aman dijalankan ulang: `.env` dan `APP_KEY` yang sudah ada tidak diubah. Perhatikan bahwa migrasi dijalankan dengan `--force`, jadi periksa isi `.env` sebelum menjalankannya di server yang menyimpan data penting.

Bila halaman tampil polos tanpa style: server Vite yang pernah dijalankan sudah mati. Jalankan lagi `composer dev`, atau hapus file `public/hot` lalu `npm run build`.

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

## Menambah modul

Contoh lengkap modul **Catatan** (kunci menu `notes`, alamat `/catatan`). Ganti nama-namanya sesuai modulmu. Kunci menu bawaan dari seeder bebas; menu yang dibuat dari layar selalu berawalan `kustom-` sehingga tidak bentrok.

**1. Migrasi.** Jalankan `php artisan make:migration create_notes_table`, lalu isi method `up()`:

```php
Schema::create('notes', function (Blueprint $table) {
    $table->id();
    $table->string('title', 100);
    $table->text('body')->nullable();
    $table->timestamps();
});
```

**2. Model** `app/Models/Note.php`. Trait `LogsActivity` membuat tambah, ubah, dan hapus tercatat di log.

```php
<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'body'])]
class Note extends Model
{
    use LogsActivity;

    public function activityModule(): string
    {
        return 'notes'; // kunci menu
    }

    public function activityLabel(): string
    {
        return $this->title;
    }
}
```

**3. Menu.** Di `database/seeders/MenuSeeder.php` tambahkan satu baris pada `MENUS` (induk, nama, ikon [Lucide](https://lucide.dev/icons), nama route, urutan):

```php
'notes' => [null, 'Catatan', 'notebook-pen', 'notes.index', 2],
```

dan, bila role contoh perlu haknya, di `GRANTS` pada `'Admin'` (hanya diterapkan saat menu pertama kali dibuat; sesudahnya atur di halaman Role):

```php
'notes' => ['view', 'create', 'update', 'delete'],
```

**4. Route.** Di `routes/web.php` tambahkan `use App\Livewire\Notes;` di atas, lalu di dalam grup yang memuat `LogPageView`:

```php
Route::livewire('/catatan', Notes\Index::class)->middleware('access:notes,view')->name('notes.index');
```

**5. Komponen** `app/Livewire/Notes/Index.php`. Panggil `$this->allow(...)` di awal **setiap** method yang mengubah data: tombol yang disembunyikan bukan pengaman, dan test `ActionGuardTest` gagal bila ada yang terlewat.

```php
<?php

namespace App\Livewire\Notes;

use App\Livewire\Concerns\ManagesMenu;
use App\Models\Note;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Catatan')]
class Index extends Component
{
    use ManagesMenu, WithPagination;

    private const MENU = 'notes';

    public string $title = '';

    public string $body = '';

    public function save(): void
    {
        $this->allow('create');

        Note::create($this->validate([
            'title' => ['required', 'string', 'max:100'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]));

        $this->reset('title', 'body');
        $this->resetPage();
        $this->dispatch('toast', message: 'Catatan disimpan.');
    }

    public function delete(int $id): void
    {
        $this->allow('delete');
        Note::findOrFail($id)->delete();
        $this->dispatch('toast', message: 'Catatan dihapus.');
    }

    public function validationAttributes(): array
    {
        return ['title' => 'judul', 'body' => 'isi'];
    }

    public function render()
    {
        return view('livewire.notes.index', ['notes' => Note::latest('id')->paginate(10)]);
    }
}
```

**6. Tampilan** `resources/views/livewire/notes/index.blade.php`:

```blade
<div class="max-w-3xl space-y-6">
    <x-ui.page-header title="Catatan" description="Contoh modul." />

    @can('access', ['notes', 'create'])
        <x-ui.card title="Catatan baru">
            <form wire:submit="save" class="space-y-4">
                <x-ui.input wire:model="title" label="Judul" required />
                <x-ui.textarea wire:model="body" label="Isi" />
                <x-ui.button type="submit">Simpan</x-ui.button>
            </form>
        </x-ui.card>
    @endcan

    @if ($notes->isEmpty())
        <x-ui.empty-state title="Belum ada catatan" icon="notebook-pen" />
    @else
        <x-ui.table label="Daftar catatan">
            <x-slot:head>
                <th scope="col">Judul</th>
                <th scope="col"><span class="sr-only">Aksi</span></th>
            </x-slot:head>

            @foreach ($notes as $note)
                <tr wire:key="note-{{ $note->id }}">
                    <td class="wrap-anywhere">{{ $note->title }}</td>
                    <td class="text-right">
                        @can('access', ['notes', 'delete'])
                            <x-ui.button variant="ghost" size="sm" data-name="{{ $note->title }}" aria-label="Hapus {{ $note->title }}"
                                x-on:click="if (await ui.confirm({ title: 'Hapus catatan?', text: $el.dataset.name, confirmText: 'Hapus', danger: true })) $wire.delete({{ $note->id }})">Hapus</x-ui.button>
                        @endcan
                    </td>
                </tr>
            @endforeach
        </x-ui.table>

        {{ $notes->links() }}
    @endif
</div>
```

**7. Test** `tests/Feature/NotesTest.php`:

```php
<?php

use App\Livewire\Notes\Index;
use App\Models\Note;
use Livewire\Livewire;

beforeEach(fn () => $this->withoutVite());

it('menyimpan dan menghapus catatan', function () {
    $this->actingAs(userDengan(['notes' => ['view', 'create', 'delete']]));

    Livewire::test(Index::class)->set('title', 'Rapat')->call('save')->assertHasNoErrors();
    Livewire::test(Index::class)->assertSee('Rapat')->call('delete', Note::sole()->id);

    expect(Note::count())->toBe(0);
});
```

**8. Pasang dan periksa:**

```bash
php artisan migrate
php artisan db:seed --class=MenuSeeder
npm run build
composer test
```

Menu muncul untuk Super Admin dan role yang diberi hak. Hak diatur di halaman Role (matriks) dan User (hak khusus); user hanya bisa mengelola orang dan role yang haknya tercakup haknya sendiri.

Menu bertingkat dua: buat grupnya lewat **Tambah menu induk** di halaman Menu, lalu ubah menu lain dan pilih induk itu. Menu bawaan boleh dipindah antar induk; halamannya tetap terkunci.

- Halaman yang harus selalu hanya Super Admin: tambahkan trait `SuperAdminOnly`, lalu daftarkan di `HALAMAN_SUPER_ADMIN` pada `tests/Feature/Security/ActionGuardTest.php`.
- Method yang hanya membaca (membuka rincian) didaftarkan di `HANYA_MEMBACA` pada test yang sama.
- Route tanpa login atau tanpa `access:` harus ditulis di `tests/Feature/Security/RouteGuardTest.php` beserta alasannya.

## Keamanan login

Pada pemasangan yang sudah ada, jalankan `php artisan migrate --seed` setelah memperbarui kode agar tabel dan menu baru terpasang.

**Pengaturan > Keamanan** (awalnya hanya Super Admin): captcha pada form login (bawaan menyala), batas gagal login (3–20, bawaan 5), dan lama kunci (1–1440 menit, bawaan 15). Perubahan langsung berlaku.

- Kegagalan dihitung per email, terdaftar atau tidak, dan per alamat IP (4 kali batas). Kode 2FA yang salah ikut dihitung.
- Orang yang berbagi satu IP (satu kantor) ikut terkunci bersama. Di belakang reverse proxy, atur `trustProxies` di `bootstrap/app.php`; tanpanya semua user dianggap satu IP.
- Balasan login dan lupa password yang gagal ditahan minimal 500 ms (`timebox_duration` di `config/auth.php`).
- Buka kunci darurat: `php artisan auth:unlock nama@contoh.test`, tambahkan `--ip=203.0.113.5` bila alamat IP-nya ikut terkunci.

**Lupa password** butuh SMTP (`MAIL_*` di `.env`) dan queue worker (`composer dev` sudah menjalankannya; di server jalankan `php artisan queue:work`). Link dibuat dari `APP_URL`, berlaku 60 menit, dan tidak dikirim ke akun nonaktif atau alamat yang belum terverifikasi (lihat **Email notifikasi**). Balasan halamannya sama untuk semua alamat, jadi tidak membocorkan alamat mana yang terdaftar. Di lokal, email muncul di Mailpit.

**2FA** diaktifkan dari halaman Profil: pindai QR dengan Google Authenticator, masukkan kodenya, lalu simpan kode cadangan. Role dengan **Wajib 2FA** diarahkan ke Profil sampai 2FA-nya aktif. Jam server harus akurat, dan secretnya dienkripsi dengan `APP_KEY` (mengganti `APP_KEY` membuat 2FA harus direset).

Bila perangkat hilang: pakai salah satu kode cadangan, atau minta Super Admin menekan **Reset 2FA** di halaman User. Bila satu-satunya Super Admin kehilangan perangkat dan kode cadangannya, jalankan di server lewat `php artisan tinker`:

```php
App\Models\User::firstWhere('email', 'nama@contoh.test')->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
```

**Sesi login** (Super Admin dan Admin) menampilkan sesi aktif beserta browser, sistem operasi, dan IP, jumlah gagal login, serta riwayat login yang disimpan permanen. Tombol **Detail** menampilkan ringkasan akun, sesi aktif, dan 5 riwayat login terakhir seorang user (hanya baca). Halaman ini membutuhkan `SESSION_DRIVER=database`.

**Satu akun satu sesi:** login baru mengakhiri sesi lain milik akun itu (juga membutuhkan `SESSION_DRIVER=database`). Tidak ada pilihan "ingat saya".

**Password baru** (Profil, form User, reset) minimal 8 karakter, memuat huruf besar, huruf kecil, angka, dan simbol, serta bukan password umum. Password yang sudah tersimpan tidak terpengaruh.

## Email notifikasi

**Pengaturan > Notifikasi** (awalnya hanya Super Admin) punya saklar untuk seluruh sistem dan saklar per modul; email terkirim hanya bila keduanya menyala. Bawaannya semua menyala. Email reset password dan email uji tidak mengikuti saklar.

**Email hanya dikirim ke alamat yang terverifikasi**, yaitu pemiliknya sudah mengklik link bertanda tangan (berlaku 60 menit, hanya berfungsi saat pemilik alamat itu sedang login, dan mati sendiri bila alamatnya diganti). Ini berlaku untuk email modul (Akun, Keamanan, Backup) dan link reset password. Satu-satunya pengecualian: email "Akun Anda sudah dibuat", yang tetap dikirim ke alamat belum terverifikasi karena memuat tombol konfirmasi. Email uji tidak pernah dibatasi.

- Mengganti email di **Profil** (meminta password saat ini) mengosongkan verifikasi dan langsung mengirim link ke alamat baru. Bila diganti oleh admin di halaman User, tidak ada yang dikirim: pemilik akun masuk lalu menekan **Kirim ulang link** di Profil (maksimal 3 kali per menit).
- Akun yang sudah ada sebelum fitur ini, termasuk Super Admin awal (`superadmin@template.test`), belum terverifikasi sampai pemiliknya mengonfirmasi. Alamat `.test` hanya bisa dikonfirmasi di lokal lewat Mailpit; untuk pemakaian sungguhan, ganti dulu ke alamat nyata di Profil.
- Halaman User menandai alamat yang belum terverifikasi. Bila email belum bisa dikirim, tandai dari server (lihat **Perintah darurat**).

Tombol **Kirim email uji** mengirim ke alamat Anda sendiri; rincian kegagalan SMTP ada di `storage/logs`.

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

## Email lewat Gmail

Tanpa perubahan kode; cukup isian `MAIL_*`. Gmail tidak menerima password Google biasa lewat SMTP, harus **App Password**. Nama menu Google bisa berbeda dari uraian ini; ikuti halaman resmi Google yang terbaru: https://support.google.com/accounts/answer/185833.

1. Aktifkan **verifikasi 2 langkah** di akun Google. App Password baru tersedia sesudahnya, dan admin Google Workspace bisa menonaktifkannya.
2. Buat **App Password** (16 karakter, tampil dengan spasi; ketik tanpa spasi). Jangan menempelkannya di chat, kode, atau commit.
3. Login sebagai Super Admin, buka **Pengaturan > Environment** (meminta password), lalu isi:

   | Key | Nilai |
   |---|---|
   | `MAIL_MAILER` | `smtp` |
   | `MAIL_HOST` | `smtp.gmail.com` |
   | `MAIL_PORT` | `587` |
   | `MAIL_SCHEME` | kosong (STARTTLS); atau `smtps` dengan `MAIL_PORT=465` |
   | `MAIL_USERNAME` | alamat Gmail |
   | `MAIL_FROM_ADDRESS` | alamat Gmail yang sama |
   | `MAIL_PASSWORD` | App Password |

   Bila password lama tersimpan, ketik ulang `MAIL_PASSWORD` saat host, port, atau skema berubah (misalnya pindah dari Mailpit).
4. Verifikasi akun pertama: masuk, buka **Profil**, ganti email ke alamat nyata (atau tekan **Kirim ulang link** bila sudah nyata), lalu klik link di emailnya. Link ini lewat antrean, jadi queue worker harus hidup.
5. Tekan **Kirim email uji** di **Pengaturan > Notifikasi** (atau Go-live); email uji dikirim langsung ke email akun yang sedang login, dan berhasilnya juga memenuhi pemeriksaan email di Go-live.

Gmail membatasi pengiriman (sekitar 500 penerima per hari untuk akun pribadi) dan menulis ulang pengirim menjadi akun yang dipakai login.

## Mode maintenance

**Pengaturan > Maintenance** (selalu hanya Super Admin). Saat aktif, semua halaman selain alur login membalas "Sistem sedang dalam pemeliharaan" (HTTP 503) untuk selain Super Admin, termasuk yang sudah login. Login user lain ditolak. Bila Super Admin tidak bisa masuk, matikan dari server:

```bash
php artisan maintenance:off
```

Ini berbeda dari `php artisan down` milik Laravel, yang menutup seluruh aplikasi termasuk login dan dipakai saat deploy. Route baru di grup `web` otomatis ikut tertutup.

## Backup database

**Pengaturan > Backup** (selalu hanya Super Admin): buat, unduh, dan hapus backup, atur jadwal (mati, harian, atau mingguan tiap Senin) dan jumlah yang disimpan. Mengunduh, menghapus, dan mengubah jadwal atau jumlah yang disimpan meminta password lagi.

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

- Mengubah host, port, atau skema server meminta password-nya diketik ulang, agar password tersimpan tidak terkirim ke server lain.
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

## Nama, logo, template, dan warna

Diatur di **Pengaturan > Tampilan** (awalnya hanya Super Admin). Ikon tab browser diunggah terpisah (PNG, JPG, atau WebP, maksimal 512 KB dan 512 x 512 piksel); tanpa ikon dipakai logo, tanpa logo dipakai ikon bawaan browser. Warna pilihan menjadi variabel `--ui-*`; yang kurang terbaca digeser terang-gelapnya, dan mode gelap diturunkan otomatis. Untuk menambah warna yang bisa diatur: token di `tokens.css`, lalu `KEYS`, `LABELS`, `PRESETS`, dan `tokens()` di `App\Support\Palette`.

Template tata letak dipilih di halaman yang sama dan berlaku untuk semua pengguna: sidebar (bawaan), navbar (menu di atas), ringkas (sidebar ikon saja), atau mengambang (sidebar berupa kartu). Di bawah lebar 1024 px semuanya memakai menu geser yang sama. Isi menu ada di `partials/menu.blade.php`; daftar template di `Brand::LAYOUTS`.

## Design system

Contoh semua komponen ada di `/komponen` (contoh halaman tamu di `/komponen/tamu`). Keduanya hanya tersedia saat `APP_ENV` bernilai `local` atau `testing`.

Halaman biasa memakai `<x-layouts::app title="...">` (halaman tanpa login: `<x-layouts::guest>`); komponen Livewire full-page otomatis memakai layout aplikasi. Kontrol form mengambil `name`, `id`, dan pesan error dari `wire:model` atau `name`. Saat memakai `wire:model`, jangan isi `name`: `name` yang berbeda membuat pesan error tidak tampil.

Daftar berhalaman memakai `paginate()` di komponen Livewire (trait `WithPagination`); `simplePaginate()` dan `links()` di luar Livewire belum mengikuti tema.

| Komponen | Contoh |
|---|---|
| `x-ui.button` | `<x-ui.button variant="secondary" size="sm">Batal</x-ui.button>` (variant: `primary`, `secondary`, `danger`, `ghost`; `href` menjadikannya tautan) |
| `x-ui.field` | `<x-ui.field id="warna" label="Warna"><input type="color" id="warna"></x-ui.field>` |
| `x-ui.input` | `<x-ui.input wire:model="form.name" label="Nama" hint="Sesuai KTP" required />` (`type="password" reveal` menambah tombol mata) |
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
| `x-ui.columns` | `<x-ui.columns><x-ui.card title="A">...</x-ui.card><x-ui.card title="B">...</x-ui.card></x-ui.columns>` (satu kolom, dua kolom mulai lebar `xl`; hanya untuk halaman berisi panjang seperti Environment dan Go-live. Halaman form memakai satu kolom di tengah: `class="mx-auto max-w-3xl space-y-6"`) |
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

Test memakai database yang tertulis di `phpunit.xml` (bawaan template: `template_laravel_test`) dan **menghapus isinya**. Sebagai pengaman, test menolak berjalan jika nama database tidak berakhiran `_test`. Jika database test belum ada, buat dengan `php artisan db:create-test`.

## Memasang di server

Belum pernah dicoba di server sungguhan; periksa hasilnya dengan **Pengaturan > Go-live**.

- PHP 8.3 dengan ekstensi `gd`, `zip`, `sodium`, `pdo_mysql`, `mbstring`; Composer; Node.js untuk membangun aset; MySQL 8.4 beserta `mysqldump`.
- Document root web server diarahkan ke folder `public/`. User web server, worker, dan cron harus bisa menulis `storage/` dan `bootstrap/cache/`.

```bash
composer install --no-dev --optimize-autoloader
npm ci --ignore-scripts && npm run build
cp .env.example .env
# isi .env: APP_ENV=production, APP_DEBUG=false, APP_URL=https://..., SESSION_SECURE_COOKIE=true,
# DB_*, MAIL_*, MYSQLDUMP_PATH, SEED_ADMIN_PASSWORD (kosongkan lagi sesudah langkah migrate)
php artisan key:generate
php artisan files:key
php artisan migrate --seed --force
php artisan optimize
```

Pasang cron dan queue worker seperti di bagian **Go-live**, aktifkan HTTPS, dan atur `trustProxies` bila di belakang reverse proxy.

Memperbarui: `git pull`, ulangi `composer install` dan build aset, lalu `php artisan migrate --seed --force`, `php artisan optimize`, dan `php artisan queue:restart`.

## Perintah darurat

Dijalankan dari folder proyek di server.

| Masalah | Perintah |
|---|---|
| Akun terkunci karena salah password | `php artisan auth:unlock nama@contoh.test --ip=203.0.113.5` |
| Super Admin tidak bisa masuk saat maintenance | `php artisan maintenance:off` |
| Sistem rusak setelah `.env` diubah | `php scripts/env-rollback.php latest` |
| Perangkat 2FA satu-satunya Super Admin hilang | lihat bagian **Keamanan login** |
| Backup manual | `php artisan backup:run` |
| Backup ditolak "sedang berjalan" padahal tidak | `php artisan cache:clear --locks` |
| Worker masih memakai kode atau pengaturan lama | `php artisan queue:restart` |
| Alamat email user perlu ditandai terverifikasi | `php artisan tinker`, lalu `App\Models\User::firstWhere('email', 'nama@contoh.test')->markEmailAsVerified();` |
| Super Admin terkunci dan tidak bisa menerima email | `php artisan tinker`, lalu `App\Models\User::firstWhere('email', 'nama@contoh.test')->forceFill(['password' => 'Ganti-Dengan-Password-Anda-1'])->save();` (ganti contohnya; password di-hash otomatis oleh model; tidak mengeluarkan sesi mana pun, jadi ganti lagi di Profil sesudahnya) |

## Batasan yang diketahui

- Unduhan file terenkripsi di atas 2 MB memakai file sementara yang tidak terenkripsi; bisa tertinggal bila proses PHP dimatikan paksa. Isi file tidak diikat ke baris databasenya, dan dua penyimpanan logo bersamaan bisa meninggalkan file yatim.
- Test penjaga hak mencoba setiap aksi hanya dengan hak lihat: aksi yang dijaga dengan tingkat hak yang salah (misalnya hapus memakai `update`) atau yang mengubah data sebelum `allow()` tidak terdeteksi. Komponen harus berupa kelas di `app/Livewire`.
- Hak ubah halaman Keamanan bisa diberikan ke role lain, termasuk untuk mematikan captcha atau melonggarkan batas login.
- Dashboard belum memeriksa hak; pasang `access:dashboard` sebelum mengisinya dengan data.
- Isian yang sengaja dipaksa dari browser ke properti teks bisa menghasilkan error 500.
- Memendekkan lama kunci tidak memendekkan kunci yang sedang berjalan. Email "akun terkunci" tidak terkirim untuk ejaan beraksen atau penguncian kedua.
- Hak ubah halaman Notifikasi bisa diberikan ke role lain, termasuk untuk mematikan email keamanan.
- Salinan `sebelum-rollback-*.env` dari skrip darurat tidak dibersihkan otomatis (berisi rahasia).
- Go-live: pemeriksaan storage hanya mewakili user web, HTTPS hanya membaca `APP_URL`, dan tiap aksi di halaman itu memakan sekitar 2 detik.
- `php artisan test --parallel` tidak didukung. Log aktivitas tidak dihapus otomatis.
- Email yang diganti admin tidak mengirim link konfirmasi; pemilik menekannya sendiri di Profil. Akun lama harus dikonfirmasi ulang. Pengiriman lewat Gmail sungguhan belum diuji.
- Setelah mengurutkan menu dengan tombol, halaman dimuat ulang dan fokus keyboard kembali ke awal.

## Aplikasi di HP (PWA)

Sistem bisa dipasang di layar utama HP: manifest (`/manifest.webmanifest`), ikon 192/512 px dari Ikon tab (atau logo, atau kotak warna utama), dan `public/sw.js` tanpa cache. Di Android buka lewat Chrome lalu pilih "Pasang aplikasi"; di iPhone lewat Safari "Tambah ke Layar Utama". Syarat browser: alamat harus HTTPS (localhost dikecualikan). Tidak ada mode offline, jadi data login tidak tersimpan di perangkat.
