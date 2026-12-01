# Fase 5: Keamanan Login dan Sesi Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Login terlindung captcha, penguncian, dan 2FA; user bisa mereset password lewat email; admin bisa melihat sesi dan riwayat login.

**Architecture:** Route Fortify didaftarkan sendiri (hanya yang dipakai) sehingga captcha dan penjagaan bisa dipasang pada route yang tepat. Penguncian dihitung per email (terdaftar atau tidak) di tabel tersendiri; setiap percobaan masuk riwayat. 2FA memakai action Fortify dari komponen profil, dan kewajiban per role ditegakkan oleh middleware.

**Tech Stack:** Laravel 13, Fortify (2FA, reset password), `mews/captcha`, `matomo/device-detector`, Livewire 4, Pest 4. Semua sudah terpasang.

**Spec:** `PRD.md` FR-AUTH-2..8, FR-SES-1..3, FR-LOG-4..5, NFR-1; `ROADMAP.md` Fase 5 beserta catatan review Fase 0 dan 3.

## Global Constraints

- PHP 8.3. **Tidak ada paket baru.**
- Pesan dan perilaku login serta lupa password tidak boleh membedakan email terdaftar dan tidak.
- Secret TOTP, kode cadangan, token reset, dan jawaban captcha tidak pernah masuk log, riwayat, atau snapshot Livewire.
- Fitur Fortify yang aktif hanya reset password dan 2FA (dengan konfirmasi); registrasi tetap tertutup.
- UI memakai `x-ui.*` dan token; teks Indonesia (termasuk email); 360px; keyboard. Otorisasi di route dan di setiap method Livewire.
- Test tidak bergantung pada `public/build` maupun SMTP.
- Commit hanya ke repo git bayangan selama task; repo proyek di-commit dan push setelah fase selesai.

## Keputusan yang diusulkan (belum ada di PRD)

- Bawaan: captcha **menyala**, 5 percobaan gagal, kunci 15 menit. Batas yang bisa diatur: 3 sampai 20 percobaan, 1 sampai 1440 menit.
- Penguncian berlaku per email, juga untuk email yang tidak terdaftar. Satu alamat IP dibatasi 4 kali batas tersebut. Kode 2FA yang salah ikut dihitung.
- Pembatas lama 5 percobaan per menit diganti pelindung banjir 30 per menit per IP.
- Command `php artisan auth:unlock {email}` untuk membuka kunci darurat. Tidak ada tombol buka kunci.
- Link reset password berlaku 60 menit, email dikirim lewat antrean, dan user nonaktif tidak dikirimi.
- Menu baru "Pengaturan > Keamanan" (Super Admin) dan "Sesi login" (Super Admin dan Admin).
- Pengelolaan 2FA meminta password saat ini; user yang rolenya mewajibkan 2FA tidak bisa mematikannya.

## Review Focus

1. Tidak ada cara menebak email terdaftar dari penguncian, pembatas, captcha, atau lupa password (Task 2, 3).
2. Hitungan gagal tidak bisa diakali dengan huruf besar atau spasi pada email, percobaan serentak, atau pindah ke langkah 2FA (Task 2, 4).
3. 2FA tidak bisa dilewati: tantangan butuh login yang tertunda, dan kewajiban role berlaku di setiap halaman dan aksi Livewire (Task 4).
4. Rahasia tidak bocor ke log, riwayat, atau HTML selain saat memang ditampilkan (Task 3, 4).
5. Nilai pengaturan di luar batas, atau SMTP mati, tidak mengunci semua orang atau menghasilkan error 500 (Task 1, 3).

---

### Task 1: Pengaturan keamanan, route login, captcha

**Files:**
- Create: `routes/auth.php`, `app/Support/SecuritySettings.php`, `app/Livewire/Settings/Security.php` + view, `app/Http/Middleware/ValidateLoginCaptcha.php`, `config/captcha.php`, `tests/Feature/Auth/CaptchaTest.php`, `tests/Feature/Settings/SecurityTest.php`
- Modify: `app/Providers/FortifyServiceProvider.php`, `routes/web.php`, `resources/views/auth/login.blade.php`, `database/seeders/MenuSeeder.php`, test login/seeder/menu lama

**Interfaces — Produces:**
- `SecuritySettings::captcha(): bool`, `maxAttempts(): int`, `lockMinutes(): int` — dari setting `security` (array `captcha`, `max_attempts`, `lock_minutes`); nilai tidak sah memakai bawaan.
- `Fortify::ignoreRoutes()`; `routes/auth.php` berisi `login`, `logout`, dan nanti reset serta tantangan 2FA, memakai controller Fortify.
- Menu `security` "Keamanan" di bawah `settings` (`settings.security`, `/pengaturan/keamanan`).

- [ ] **Step 1: Test**
  - route registrasi, pengelolaan profil, dan 2FA bawaan Fortify tidak ada.
  - captcha menyala: form memuat gambar dan isian berlabel; login tanpa atau dengan jawaban salah ditolak pada field `captcha` tanpa memeriksa password dan tanpa menambah hitungan gagal; jawaban benar berhasil; jawaban sekali pakai.
  - captcha mati: form tanpa captcha dan login berjalan.
  - `/captcha/default` mengembalikan gambar dan dibatasi throttle; `/captcha/disable`, `/captcha/fontsDirectory`, dan `/captcha/api/default` → 404.
  - halaman keamanan: hanya `view` tidak bisa menyimpan; nilai di luar batas ditolak; nilai rusak di database memakai bawaan; perubahan tercatat di log.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Captcha divalidasi middleware pada `POST /login` (Fortify memanggil `authenticateUsing` dua kali, jadi tidak boleh di sana). Config captcha: 5 karakter.
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 2: Penguncian dan riwayat login

**Files:**
- Create: migrasi `create_login_histories_table` dan `create_login_throttles_table`, `app/Models/LoginHistory.php`, `app/Services/LoginLock.php`, `tests/Feature/Auth/LockoutTest.php`
- Modify: `app/Providers/FortifyServiceProvider.php`, `app/Listeners/RecordAuthActivity.php`, `routes/console.php`

**Interfaces — Produces:**
- `LoginLock::minutesLeft(string $email, string $ip): int` (0 = boleh mencoba), `hit(string $email, string $ip): void`, `clear(string $email): void`. Email dinormalkan (trim, huruf kecil); yang disimpan hash-nya.
- `login_histories`: `user_id` nullable, `email`, `event` (`success`, `failed`, `logout`), `ip`, `user_agent`, `created_at`.
- Command `auth:unlock {email}`.

- [ ] **Step 1: Test**
  - setelah batas, password yang benar pun ditolak dengan pesan berisi sisa menit; setelah waktunya lewat bisa login lagi dan hitungan mulai dari nol; percobaan saat terkunci tidak memperpanjang.
  - email tidak terdaftar mendapat urutan pesan yang persis sama.
  - huruf besar dan spasi tidak membuat hitungan baru; login berhasil mereset.
  - satu IP yang mencoba banyak email diblokir setelah 4 kali batas.
  - mengubah pengaturan langsung berlaku.
  - riwayat mencatat berhasil, gagal, dan logout sekali masing-masing, tanpa password; email panjang atau array tidak error.
  - `auth:unlock` membuka kunci.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Penambahan hitungan dilakukan atomik (kunci baris dalam transaksi).
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 3: Lupa password

**Files:**
- Create: `resources/views/auth/{forgot-password,reset-password}.blade.php`, `app/Notifications/ResetPasswordQueued.php`, `lang/id.json`, `tests/Feature/Auth/PasswordResetTest.php`
- Modify: `config/fortify.php`, `routes/auth.php`, `app/Providers/FortifyServiceProvider.php`, `app/Models/User.php`, `app/Actions/Fortify/ResetUserPassword.php`, `resources/views/auth/login.blade.php`

- [ ] **Step 1: Test** (notifikasi dipalsukan)
  - email terdaftar, tidak terdaftar, nonaktif, dan permintaan beruntun mendapat balasan yang sama; hanya user aktif terdaftar yang dikirimi, lewat antrean.
  - email berbahasa Indonesia, memuat nama sistem dan link.
  - token sah mengganti password (min 8, terkonfirmasi), sekali pakai, kedaluwarsa setelah 60 menit; token atau email salah memberi pesan yang sama.
  - sesudah reset: sesi lama user diakhiri, kunci login dibuka, tercatat di log tanpa token atau password.
  - permintaan dibatasi per IP.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 4: 2FA

**Files:**
- Create: `app/Livewire/TwoFactor.php` + view, `resources/views/auth/two-factor-challenge.blade.php`, `app/Http/Middleware/RequireTwoFactor.php`, `tests/Feature/Auth/TwoFactorTest.php`
- Modify: `config/fortify.php`, `routes/{auth,web}.php`, `app/Models/User.php`, `resources/views/livewire/profile.blade.php`, `app/Livewire/Users/Index.php` + view, `app/Providers/{App,Fortify}ServiceProvider.php`

**Interfaces — Produces:** komponen `two-factor` di halaman profil dengan `enable()`, `confirm()`, `regenerate()`, `disable()`; method `resetTwoFactor(int $id)` pada daftar user (hanya Super Admin, bukan diri sendiri).

- [ ] **Step 1: Test**
  - aktifkan butuh password saat ini; QR dan kode manual tampil; belum aktif sebelum kode benar; sesudahnya kode cadangan tampil sekali.
  - login user ber-2FA berhenti di tantangan; kode TOTP benar atau kode cadangan (sekali pakai) berhasil; kode salah dihitung ke penguncian; tantangan tanpa login tertunda diarahkan ke login.
  - role wajib 2FA: halaman lain dan aksi Livewire di halaman lain dialihkan ke profil sampai aktif; tidak bisa mematikannya.
  - reset oleh Super Admin mematikan 2FA user; selain Super Admin dan terhadap diri sendiri 403.
  - secret dan kode cadangan tidak ada di log, riwayat, dan snapshot Livewire.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi dengan action Fortify; kode TOTP di test dihitung dari secret.
- [ ] **Step 4:** `composer test` → PASS; `npm run build` sukses.

---

### Task 5: Halaman sesi

**Files:**
- Create: `app/Livewire/Sessions/Index.php` + view, `app/Support/UserAgent.php`, `tests/Feature/Auth/SessionPageTest.php`
- Modify: `routes/web.php`, `database/seeders/MenuSeeder.php`, test seeder/menu

**Interfaces — Produces:** menu `sessions` "Sesi login" (`sessions.index`, `/sesi`, `access:sessions,view`); `UserAgent::describe(?string $agent): array{browser: string, os: string}`.

- [ ] **Step 1: Test**
  - tanpa hak → 403.
  - ringkasan: jumlah sesi aktif (tidak kedaluwarsa, punya user) dan gagal login, total dan per user, beserta terakhir login.
  - daftar sesi menampilkan user, browser, OS, IP, aktivitas terakhir; ID sesi tidak pernah muncul di HTML.
  - riwayat berpaginasi dan bisa disaring user serta jenis; user agent kosong atau aneh tampil "Tidak dikenal" tanpa error.
  - tidak ada tombol paksa logout.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi; browser dan OS dari `matomo/device-detector`.
- [ ] **Step 4:** `composer test` → PASS; `npm run build` sukses.

---

### Task 6: Dokumentasi dan verifikasi

**Files:** Modify `README.md`, `ROADMAP.md`

- [ ] **Step 1:** README: pengaturan keamanan, buka kunci darurat, kebutuhan SMTP dan queue worker untuk lupa password, 2FA dan cara memulihkan akun yang kehilangan perangkat.
- [ ] **Step 2: Cek browser:** login dengan captcha; kunci setelah batas; lupa password dan buka emailnya di Mailpit; aktifkan 2FA (kode dihitung dari secret) lalu login lagi; halaman sesi; 360px; tanpa error console. Centang tugas Fase 5 di `ROADMAP.md`. Pemindaian QR dengan Google Authenticator di ponsel dicatat sebagai uji manual untuk pemilik proyek.
