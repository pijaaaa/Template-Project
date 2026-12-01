# Fase 6: Notifikasi Email dan Maintenance Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Email notifikasi bisa dimatikan secara global atau per modul, dan sistem bisa dimasukkan ke mode maintenance yang hanya bisa dipakai Super Admin.

**Architecture:** Semua notifikasi modul mewarisi satu kelas dasar yang memeriksa saklar saat diantrekan dan saat dikirim; daftar modul ada di config. Maintenance adalah pengaturan database yang ditegakkan satu middleware pada grup `web` (jadi juga berlaku untuk aksi Livewire), ditambah penolakan pada kedua langkah login.

**Tech Stack:** Laravel 13 notifications dan queue, Fortify, Livewire 4, Pest 4. Tidak ada paket baru.

**Spec:** `PRD.md` FR-MAIL-1..5, FR-MNT-1..4, bagian 3, NFR-1, NFR-7; `ROADMAP.md` Fase 6.

## Global Constraints

- PHP 8.3. **Tidak ada paket baru.**
- Email terkirim hanya jika saklar global dan saklar modul sama-sama aktif. Email reset password dan email uji SMTP tetap terkirim.
- Isi email dan payload antrean tidak memuat password atau token; notifikasi modul terenkripsi di antrean.
- Gagal mengirim atau mengantrekan email tidak boleh menggagalkan aksi yang memicunya.
- Saat maintenance, halaman selain alur login membalas HTTP 503 "Sistem sedang dalam pemeliharaan" untuk selain Super Admin.
- UI memakai `x-ui.*` dan token; teks Indonesia (termasuk email); 360px; keyboard. Otorisasi di route dan di setiap method Livewire.
- Test tidak bergantung pada `public/build` maupun SMTP.
- Commit hanya ke repo git bayangan selama task; repo proyek di-commit dan push setelah fase selesai.

## Keputusan yang diusulkan (belum ada di PRD)

- Bawaan: saklar global dan semua modul **menyala**. Nilai rusak di database dianggap bawaan.
- Modul bawaan: `account` "Akun" (akun baru) dan `security` "Keamanan" (akun terkunci, password diubah). Backup menyusul di Fase 7.
- Penerima hanya user aktif. Email akun baru tidak memuat password.
- "Akun terkunci" dikirim sekali per penguncian, hanya bila penyebabnya password atau kode 2FA salah pada email terdaftar (bukan blokir IP).
- Tombol "Kirim email uji" ke alamat sendiri ada di halaman Notifikasi; kesalahan SMTP dicatat di `storage/logs`, layar hanya menampilkan pesan umum.
- Menu baru "Pengaturan > Notifikasi" (awalnya Super Admin) dan "Pengaturan > Maintenance" (**selalu** hanya Super Admin, walau haknya diberikan lewat matriks).
- Selama maintenance, alur lupa password tetap terbuka untuk siapa saja (tamu tidak bisa dikenali), tetapi login selain Super Admin ditolak setelah password benar dan tidak dihitung sebagai kegagalan.
- Command `php artisan maintenance:off` untuk keadaan darurat. `php artisan down` bawaan Laravel tidak diubah.

## Review Focus

1. SMTP mati, atau antrean `sync`, saat admin membuat user, user mengganti password, atau login gagal: aksinya tetap berhasil, tanpa error 500 (Task 2).
2. Saklar dimatikan sesudah email diantrekan: email tidak terkirim (Task 1).
3. User biasa saat maintenance mencoba lewat sesi lama, snapshot Livewire lama, unduhan file, cookie "ingat saya", atau langkah 2FA: tidak ada yang berhasil (Task 3).
4. Super Admin saat maintenance dengan captcha, 2FA, atau lupa password: tetap bisa masuk (Task 3).
5. Email "akun terkunci" tidak membuka cara menebak email terdaftar: pesan dan waktu balasan tetap sama (Task 2).

---

### Task 1: Saklar email dan kelas dasar

**Files:**
- Create: `config/notifications.php`, `app/Support/MailSettings.php`, `app/Notifications/ModuleNotification.php`, `app/Notifications/SmtpTest.php`, `app/Livewire/Settings/Notifications.php` + view, `tests/Feature/Mail/NotificationSettingsTest.php`
- Modify: `routes/web.php`, `database/seeders/MenuSeeder.php`, test seeder/menu

**Interfaces — Produces:**
- `config('notifications.modules')`: `key => ['label' => string, 'description' => string]`. Modul baru cukup menambah satu baris.
- `MailSettings::values(): array{enabled: bool, modules: array<string, bool>}`, `MailSettings::allows(string $module): bool` (modul tak terdaftar → `false`). Setting `mail`.
- `abstract class ModuleNotification extends Notification implements ShouldQueue, ShouldBeEncrypted`: `abstract module(): string`, `abstract toMail(object $notifiable): MailMessage`, `via()` kosong bila tidak diizinkan, `shouldSend()` memeriksa lagi saat dikirim, `sendTo(User $user): void` (hanya user aktif, dibungkus `rescue`).
- Menu `notifications` (`settings.notifications`, `/pengaturan/notifikasi`); komponen dengan `save()` dan `sendTest()`.

- [ ] **Step 1: Test**
  - bawaan semua menyala; nilai rusak memakai bawaan; modul tak terdaftar ditolak.
  - notifikasi contoh: terkirim hanya jika global **dan** modul aktif (empat kombinasi); `shouldSend()` `false` bila dimatikan sesudah diantrekan.
  - reset password dan email uji tetap terkirim saat global mati.
  - modul baru yang didaftarkan lewat config muncul di halaman.
  - halaman: tanpa hak → 403; hanya `view` tidak bisa menyimpan atau mengirim uji; kunci modul asing diabaikan; perubahan tercatat di log.
  - email uji ke alamat pelaku; transport yang gagal memberi toast error tanpa detail SMTP; dibatasi 3 per menit.
  - menu terpasang tanpa hak bawaan untuk Admin.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 2: Notifikasi bawaan Akun dan Keamanan

**Files:**
- Create: `app/Notifications/{AccountCreated,PasswordChanged,AccountLocked}.php`, `tests/Feature/Mail/BuiltInNotificationTest.php`
- Modify: `app/Livewire/Users/Index.php`, `app/Livewire/Profile.php`, `app/Actions/Fortify/ResetUserPassword.php`, `app/Listeners/RecordAuthActivity.php`, `app/Services/LoginLock.php`, `app/Models/User.php`, `app/Providers/FortifyServiceProvider.php`

**Interfaces — Consumes:** `ModuleNotification::sendTo()`. **Produces:**
- `AccountCreated` (modul `account`), `PasswordChanged` (modul `security`, memuat waktu), `AccountLocked(int $minutes)` (modul `security`).
- `LoginLock::emailLockedMinutes(string $email): int`.
- `User::findByEmail(string $email): ?User` — cocok persis tanpa beda besar-kecil; menggantikan `findUser()` dan pencarian di listener (menutup catatan Fase 5 soal aksen).

- [ ] **Step 1: Test**
  - user baru aktif menerima `AccountCreated` sekali; nonaktif dan hasil seeder tidak; isinya memuat link login dan tidak memuat password.
  - `PasswordChanged` terkirim dari profil, reset lewat email, dan admin yang mengisi password; edit tanpa password tidak mengirim.
  - `AccountLocked` terkirim sekali saat batas tercapai (password salah, dan kode 2FA salah); tidak untuk email asing, user nonaktif, blokir IP, percobaan saat sudah terkunci, atau password benar pada percobaan terakhir user ber-2FA.
  - modul dimatikan → tidak ada yang terkirim.
  - pengiriman yang melempar exception tidak menggagalkan simpan user, ganti password, atau login.
  - email beraksen tidak dicatat atas nama user asli.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. `AccountLocked` dipicu dari event `Failed` dan `TwoFactorAuthenticationFailed` (keduanya di dalam atau sesudah hitungan), bukan dari `hit()`, agar password benar tidak memberi alarm palsu.
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 3: Mode maintenance

**Files:**
- Create: `app/Support/Maintenance.php`, `app/Http/Middleware/BlockDuringMaintenance.php`, `app/Livewire/Settings/Maintenance.php` + view, `resources/views/maintenance.blade.php`, `tests/Feature/Maintenance/MaintenanceTest.php`
- Modify: `bootstrap/app.php`, `app/Providers/FortifyServiceProvider.php`, `app/Http/Middleware/CountTwoFactorAttempt.php`, `resources/views/layouts/app.blade.php`, `resources/views/auth/login.blade.php`, `routes/{web,console}.php`, `database/seeders/MenuSeeder.php`, test seeder/menu

**Interfaces — Produces:**
- `Maintenance::active(): bool` (setting `maintenance` bernilai persis `true`), `Maintenance::blocks(?User $user): bool` (aktif dan bukan Super Admin).
- Middleware di akhir grup `web`; route yang tetap terbuka: `login`, `login.store`, `logout`, `captcha`, `two-factor.login`, `two-factor.login.store`, `password.request`, `password.email`, `password.reset`, `password.update`.
- Menu `maintenance` (`settings.maintenance`, `/pengaturan/maintenance`); `activate()`, `deactivate()`. Command `maintenance:off`.

- [ ] **Step 1: Test**
  - mati: semuanya seperti biasa; nilai rusak dianggap mati.
  - aktif: tamu dan user biasa mendapat 503 di dashboard, halaman lain, `/tema`, unduhan file, dan aksi Livewire dari snapshot lama (data tidak berubah); sesi cookie "ingat saya" juga 503.
  - halaman 503: pesan, logo, tombol Keluar untuk yang sudah login, link Masuk untuk tamu.
  - login user biasa dengan password benar ditolak dengan pesan maintenance, tidak menambah hitungan; password salah memberi pesan biasa; maintenance yang dinyalakan di antara langkah password dan kode 2FA menolak user biasa.
  - Super Admin: login (termasuk 2FA), reset password, semua halaman, dan penanda maintenance tampil.
  - halaman pengaturan: bukan Super Admin 403 walau diberi hak menu; menyalakan dan mematikan tercatat di log; `maintenance:off` mematikan.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi; menyalakan lewat konfirmasi, lalu halaman dimuat ulang agar penanda tampil.
- [ ] **Step 4:** `composer test` → PASS; `npm run build` sukses.

---

### Task 4: Dokumentasi dan verifikasi

**Files:** Modify `README.md`, `ROADMAP.md`

- [ ] **Step 1:** README: saklar email, cara menambah modul notifikasi, queue worker, mode maintenance dan `maintenance:off`. Centang tugas Fase 6.
- [ ] **Step 2: Cek browser:** email uji dan tiga notifikasi bawaan di Mailpit; saklar mati; maintenance dari sisi Super Admin, user biasa, dan tamu; 360px; tanpa error console.
