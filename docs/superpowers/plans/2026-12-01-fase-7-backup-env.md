# Fase 7: Backup Database dan Editor `.env` Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Super Admin bisa membuat, menjadwalkan, dan mengunduh backup database, serta mengubah pengaturan `.env` tertentu dari sistem dengan jalan kembali bila salah.

**Architecture:** Satu layanan backup memanggil `mysqldump` dengan password di file opsi sementara dan menulis `.sql.gz`; UI mengantrekannya, scheduler menjalankannya lewat command yang sama. Satu layanan `.env` membaca dan menulis hanya key daftar putih secara atomik, selalu dengan snapshot; skrip PHP murni memulihkan snapshot tanpa Laravel. Kedua halaman memakai penjagaan yang sama: Super Admin dan password yang baru dikonfirmasi.

**Tech Stack:** Laravel 13 (Process, queue, scheduler, notifications), Livewire 4, MySQL 8.4 `mysqldump`, ext-zlib, `vlucas/phpdotenv` (sudah terpasang lewat Laravel), Pest 4. Tidak ada paket baru.

**Spec:** `PRD.md` FR-BKP-1..6, FR-ENV-1..8, FR-MAIL-3, FR-LOG-4..5, bagian 3 dan 8, NFR-1, NFR-6, NFR-7; `ROADMAP.md` Fase 7 beserta catatan review Fase 3 dan 4.

## Global Constraints

- PHP 8.3. **Tidak ada paket baru.**
- Test **tidak pernah** menyentuh `.env`, folder snapshot, atau folder backup yang asli: `tests/TestCase.php` mengalihkan semuanya ke folder sementara.
- Daftar putih `.env`: `APP_ENV`, `APP_DEBUG`, `APP_URL`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`. `APP_KEY` tidak pernah dibaca ke halaman atau diubah.
- Nilai rahasia (`DB_PASSWORD`, `MAIL_PASSWORD`, `user:pass@host`) tidak pernah masuk HTML, snapshot Livewire, log, pesan error, atau argumen proses.
- Snapshot dan backup berada di `storage/app/env-snapshots` dan `storage/app/backups` (di luar folder publik dan git).
- Halaman Backup, Environment, unduhan, dan setiap method Livewire-nya: hanya Super Admin; Environment dan unduhan backup juga butuh konfirmasi password.
- UI memakai `x-ui.*` dan token; teks Indonesia; 360px; keyboard.
- Commit hanya ke repo git bayangan selama task; repo proyek di-commit dan push setelah fase selesai.

## Keputusan yang diusulkan (belum ada di PRD)

- Lokasi `mysqldump` diatur lewat `MYSQLDUMP_PATH` di `.env` (bawaan `mysqldump`), **bukan dari layar**: memilih program yang dijalankan server lewat web terlalu berisiko. Baris itu juga ditambahkan ke `.env` lokal Anda.
- Konfirmasi password berlaku 15 menit dan dibatasi 5 percobaan per menit.
- Backup dari layar berjalan lewat antrean (batas 30 menit; `retry_after` antrean menjadi 3600 detik). Jadwal: mati (bawaan), harian, atau mingguan setiap Senin, pada jam pilihan. Simpan 7 backup terakhir (bisa 1–100).
- Email hasil backup (modul baru "Backup") dikirim ke semua Super Admin aktif, tanpa detail error.
- File backup tidak dienkripsi (isinya seluruh data); karena itu unduhannya meminta password.
- Sebelum menyimpan perubahan database, tujuan baru harus bisa dihubungi, punya tabel aplikasi, **dan punya Super Admin aktif**.
- Setelah `.env` berubah, cache konfigurasi **dihapus** (bukan dibangun ulang dari web) dan queue worker diminta restart; di server jalankan `php artisan config:cache` lagi.
- Waktu modifikasi `.env` dipertahankan agar `php artisan serve` tidak memutus request yang sedang menyimpan.
- Disimpan 20 snapshot terakhir.
- Cek browser akan mengubah satu nilai tidak berbahaya (`MAIL_FROM_NAME`) di `.env` lokal Anda lalu mengembalikannya. Uji restore memakai database `template_laravel_test`, yang isinya memang boleh hilang.

## Review Focus

1. Nilai berisi kutip, `$`, `#`, backslash, spasi, atau huruf non-ASCII kembali persis sama; baris lain dan komentar tidak berubah; `APP_KEY` utuh (Task 3).
2. Simpanan yang akan mengunci semua orang (password database salah, tabel atau Super Admin tidak ada, file tidak bisa ditulis, proses mati di tengah penulisan) meninggalkan `.env` lama utuh (Task 3, 4).
3. Rahasia tidak bocor lewat halaman, log, pesan error, atau argumen `mysqldump`; file opsi sementara terhapus juga saat gagal (Task 1, 4).
4. Selain Super Admin yang baru mengonfirmasi password tidak bisa apa pun, termasuk dengan ID backup atau snapshot palsu (Task 2, 4).
5. Backup yang gagal (mysqldump tidak ada, disk, proses terputus) tidak pernah tampil "berhasil", tidak meninggalkan file setengah jadi, dan memberi tahu (Task 1, 2).

---

### Task 1: Layanan backup, command, jadwal, retensi

**Files:**
- Create: migrasi `create_backups_table`, `config/backup.php`, `app/Models/Backup.php`, `app/Services/DatabaseBackup.php`, `app/Support/BackupSettings.php`, `app/Notifications/BackupFinished.php`, `tests/Feature/Backup/BackupServiceTest.php`
- Modify: `config/notifications.php`, `routes/console.php`, `tests/TestCase.php`, `.env.example`

**Interfaces — Produces:**
- `config('backup.mysqldump')` (env `MYSQLDUMP_PATH`), `config('backup.path')` (`storage/app/backups`).
- `Backup`: `filename`, `size`, `status` (`running`, `success`, `failed`), `source` (`manual`, `schedule`), `user_name`, `error`, waktu; `path(): string`.
- `DatabaseBackup::start(string $source, ?User $by): Backup`, `run(Backup $backup): Backup` (tidak melempar; hasil ada di status), `prune(int $keep): void`, `delete(Backup $backup): void`.
- `BackupSettings::values(): array{schedule: 'off'|'daily'|'weekly', time: string, keep: int}`, `due(CarbonInterface $now): bool`. Setting `backup`.
- Command `backup:run {--scheduled}`; scheduler memeriksanya tiap menit.

- [ ] **Step 1: Test**
  - hasil `.sql.gz` memuat `CREATE TABLE` tabel aplikasi dan penanda selesai; opsi memuat routine, trigger, event; argumen proses tidak memuat password; file opsi sementara hilang sesudahnya.
  - program tidak ada, keluar dengan error, atau dump terpotong → status `failed`, tanpa file, pesan tanpa password.
  - baris `running` lebih dari satu jam ditandai gagal; dua backup tidak berjalan bersamaan.
  - retensi menyisakan N backup berhasil terbaru beserta filenya.
  - `due()`: mati, harian pada menitnya, mingguan hanya Senin; nilai rusak memakai bawaan.
  - notifikasi berhasil dan gagal ke Super Admin aktif saja, mengikuti saklar modul `backup`.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. `mysqldump --defaults-extra-file` (argumen pertama) `--single-transaction --routines --triggers --events --hex-blob --no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4 <database>`; stdout dialirkan ke gzip, ditulis ke `.partial`, diganti nama hanya bila exit 0 dan penanda selesai ada.
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 2: Penjagaan sensitif dan halaman Backup

**Files:**
- Create: `app/Livewire/Concerns/{SuperAdminOnly,ConfirmsPassword}.php`, `app/Support/SensitiveAccess.php`, `app/Jobs/RunBackup.php`, `app/Livewire/Settings/Backups.php` + view, `resources/views/components/confirm-password.blade.php`, `app/Http/Controllers/BackupDownloadController.php`, `tests/Feature/Backup/BackupPageTest.php`
- Modify: `app/Livewire/Settings/Maintenance.php`, `routes/web.php`, `config/queue.php`, `database/seeders/MenuSeeder.php`, test seeder/menu

**Interfaces — Consumes:** Task 1. **Produces:**
- `SensitiveAccess::confirmed(): bool`, `confirm(): void` (sesi, 15 menit, terikat user).
- Trait `SuperAdminOnly` (403 di setiap request komponen); trait `ConfirmsPassword`: `confirmPassword()`, `requireConfirmedPassword()` (403).
- Menu `backups` (`settings.backups`, `/pengaturan/backup`); route unduh `backups.download`; method `create()`, `delete(int $id)`, `saveSettings()`.

- [ ] **Step 1: Test**
  - bukan Super Admin (walau diberi hak menu) → 403 pada halaman, semua method, dan unduhan.
  - konfirmasi password: salah ditolak dan dibatasi; benar berlaku 15 menit; tidak berlaku untuk user lain; password tidak tersimpan di snapshot.
  - unduhan tanpa konfirmasi dialihkan ke halaman; dengan konfirmasi mengirim file dan tercatat di log; ID tidak ada, backup gagal, atau file hilang → 404.
  - "Buat backup" mengantrekan satu job; ditolak bila masih ada yang berjalan; job yang gagal menandai barisnya.
  - hapus menghapus baris dan file; pengaturan di luar batas ditolak; semua perubahan tercatat.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Daftar berpaginasi; selagi ada yang berjalan, halaman memperbarui diri (`wire:poll`).
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 3: Layanan `.env`, snapshot, dan skrip darurat

**Files:**
- Create: `config/envfile.php`, `app/Services/EnvFile.php`, `scripts/env-rollback.php`, `tests/Feature/Env/EnvFileTest.php`, `tests/Feature/Env/EnvRollbackScriptTest.php`
- Modify: `tests/TestCase.php`

**Interfaces — Produces:**
- `config('envfile.path')`, `config('envfile.snapshots')`, `config('envfile.keep')`.
- `EnvFile::KEYS`, `SECRETS`; `read(): array<string, string>` (hanya daftar putih); `write(array $changes, string $actor): string` (id snapshot; melempar `EnvFileException` bila ditolak atau gagal, file lama utuh); `snapshots(): array<array{id, created_at, actor, keys}>`; `readSnapshot(string $id): array`; `restore(string $id, string $actor): string`.
- Skrip: `php scripts/env-rollback.php` (daftar), `php scripts/env-rollback.php <id|latest>`; opsi `--env=` dan `--snapshots=`.

- [ ] **Step 1: Test**
  - nilai sulit (`"`, `'`, `$`, `${X}`, `#`, `\`, spasi, non-ASCII, kosong) terbaca persis lewat Dotenv; baris lain, komentar, urutan, dan akhir baris tetap; key yang belum ada ditambahkan.
  - ditolak: key di luar daftar (termasuk `APP_KEY`), nilai berisi baris baru atau NUL, file tidak ada atau tidak bisa ditulis.
  - setiap tulis membuat snapshot isi lama; hanya N terbaru disimpan; id palsu atau berisi path ditolak.
  - pemeriksaan sesudah tulis gagal → isi lama kembali; waktu modifikasi file tidak berubah.
  - skrip memulihkan `.env` yang sengaja dirusak tanpa autoload Laravel, menghapus `bootstrap/cache/config.php`, dan tidak mencetak nilai.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Tulis ke file sementara di folder yang sama lalu `rename`; verifikasi dengan mem-parse ulang hasilnya.
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 4: Halaman Environment

**Files:**
- Create: `app/Livewire/Settings/Environment.php` + view, `app/Services/EnvChecks.php`, `tests/Feature/Env/EnvironmentPageTest.php`
- Modify: `routes/web.php`, `app/Support/Activity.php`, `database/seeders/MenuSeeder.php`, test seeder/menu

**Interfaces — Consumes:** Task 2 (`SuperAdminOnly`, `ConfirmsPassword`), Task 3. **Produces:**
- `EnvChecks::database(array $values): void` (koneksi dalam 5 detik, tabel `users`, `roles`, `settings`, `sessions`, `migrations`, dan Super Admin aktif), `mail(array $values, User $to): void`; keduanya melempar pesan yang aman ditampilkan.
- Menu `env` "Environment" (`settings.env`, `/pengaturan/env`); method `saveApp()`, `saveDatabase()`, `saveMail()`, `testMail()`, `rollback(string $id)`.

- [ ] **Step 1: Test**
  - penjagaan seperti Task 2 pada setiap method; nilai tidak dikirim sebelum password dikonfirmasi.
  - rahasia tidak ada di HTML atau snapshot; isian kosong berarti tidak diubah; ada pilihan mengosongkan.
  - validasi per key (`APP_ENV` hanya `local`, `staging`, `production`; `APP_URL` http/https tanpa user:pass; port 1–65535; dan seterusnya).
  - database: password salah, database tanpa tabel, atau tanpa Super Admin aktif → ditolak, file tidak berubah; yang sah tersimpan.
  - sesudah simpan: snapshot ada, cache konfigurasi dihapus, sinyal restart antrean terkirim, log memuat key yang berubah dengan rahasia disamarkan.
  - uji SMTP memakai nilai isian tanpa menyimpannya; gagal memberi pesan umum.
  - rollback memeriksa database snapshot dulu, membuat snapshot baru, dan tercatat.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** `composer test` → PASS; `npm run build` sukses.

---

### Task 5: Dokumentasi dan verifikasi

**Files:** Modify `README.md`, `ROADMAP.md`

- [ ] **Step 1:** README: `MYSQLDUMP_PATH`, jadwal (cron/`schedule:work`) dan queue worker, langkah restore ke database kosong untuk Windows dan Linux (file unggahan dan kunci tidak ikut), editor `.env`, skrip darurat. Centang tugas Fase 7.
- [ ] **Step 2: Uji restore:** backup database pengembangan, pulihkan ke `template_laravel_test` yang dikosongkan, bandingkan daftar tabel dan jumlah baris.
- [ ] **Step 3: Uji skrip darurat** pada salinan `.env` di folder sementara yang sengaja dirusak.
- [ ] **Step 4: Cek browser:** buat, unduh, hapus backup; ubah `MAIL_FROM_NAME` lalu rollback; password database salah ditolak; 360px; tanpa error console.
