# Email Terverifikasi dan Pengiriman Lewat Gmail Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Email notifikasi dan link lupa password hanya dikirim ke alamat yang sudah dibuktikan milik penggunanya lewat link konfirmasi, dan pengiriman memakai SMTP Gmail.

**Architecture:** Kolom `users.email_verified_at` (sudah ada) menandai alamat terverifikasi. Mengubah alamat mengosongkannya. Pengiriman ke alamat belum terverifikasi dihentikan di satu tempat per jalur (`ModuleNotification` dan `User::sendPasswordResetNotification`), kecuali email "akun dibuat" yang justru memuat link konfirmasi. Gmail hanya konfigurasi `MAIL_*` lewat halaman Environment; tidak ada kode baru untuk itu.

**Tech Stack:** Laravel 13, Livewire 4, Pest 4. Tidak ada paket baru.

**Spec:** Permintaan pemilik 2 Desember 2026 (email asli per user yang diverifikasi, dipakai untuk notifikasi dan lupa password; pengirim Google lewat SMTP + App Password). `PRD.md` FR-MAIL-1..5, FR-AUTH-5.

## Global Constraints

- PHP 8.3. **Tidak ada paket baru.**
- UI memakai `x-ui.*` dan token; teks Indonesia; 360px; keyboard.
- Balasan "lupa password" tetap sama untuk email terdaftar, belum terverifikasi, nonaktif, atau tidak dikenal.
- App Password Google tidak pernah diketik ke chat, kode, atau log; diisi pemilik lewat halaman Environment.
- Menambah aksi Livewire berarti `allow()` atau pemeriksaan password di awalnya (`ActionGuardTest` menjaga).
- Commit hanya ke repo git bayangan selama task; repo proyek di-commit dan push hanya bila pemilik meminta.

## Keputusan yang diusulkan (belum ada di permintaan)

- Akun yang sudah ada, termasuk Super Admin bawaan, **belum terverifikasi** sampai pemiliknya mengonfirmasi; sebelum itu mereka tidak menerima notifikasi dan link lupa password.
- Mengganti email (di Profil atau di halaman User) otomatis membatalkan verifikasi dan mengirim link baru ke alamat baru.
- Mengganti email sendiri di Profil meminta password saat ini dan dibatasi 5 tebakan per menit (pembatas yang sama dengan password lain).
- Link berlaku 60 menit, hanya bisa dipakai oleh akun yang sedang login, dan gagal bila alamat sudah berubah sejak link dikirim.
- Kirim ulang link dibatasi 3 per menit per user.
- Email "akun dibuat" tetap dikirim ke alamat belum terverifikasi dan memuat tombol konfirmasi; hanya itu pengecualiannya.
- Email uji SMTP tetap ke akun yang sedang login tanpa syarat verifikasi.
- Perintah darurat untuk menandai terverifikasi dari server: baris `tinker` di README, bukan perintah artisan baru.

## Review Focus

1. Alamat belum terverifikasi atau baru diganti tidak pernah menerima link lupa password maupun notifikasi modul, termasuk email yang sudah di antrean saat alamat berubah (Task 1).
2. Link konfirmasi ditolak untuk: user lain, hash salah, tanda tangan rusak, kedaluwarsa, dan alamat yang sudah diganti sesudah link dikirim (Task 1).
3. Mengganti email tanpa password saat ini atau memakai email milik orang lain ditolak (Task 2).
4. Balasan lupa password dan waktu balasannya tidak membedakan alamat terverifikasi dari yang bukan (Task 1).
5. Pemegang hak ubah User yang mengganti email orang lain tidak membuat alamat itu terverifikasi (Task 1, 2).

---

### Task 1: Aturan verifikasi, penjaga pengiriman, dan link

**Files:**
- Create: `app/Notifications/VerifyEmailAddress.php`, `app/Http/Controllers/VerifyEmailController.php`, `tests/Feature/Auth/EmailVerificationTest.php`
- Modify: `app/Models/User.php`, `app/Notifications/ModuleNotification.php`, `app/Notifications/AccountCreated.php`, `routes/web.php`

**Interfaces — Produces:**
- `User::hasVerifiedEmail(): bool`, `User::markEmailAsVerified(): void`, `User::sendEmailVerificationLink(): void` (antrean, `rescue`).
- Hook `updating`: `email` berubah dan `email_verified_at` tidak diubah eksplisit → `email_verified_at = null`.
- `ModuleNotification::requiresVerifiedEmail(): bool` (bawaan true; `AccountCreated` false). `sendTo()` dan `shouldSend()` menolak user belum terverifikasi bila true.
- `User::sendPasswordResetNotification()` hanya untuk user aktif **dan** terverifikasi.
- Route `verification.verify`: `GET /verifikasi-email/{id}/{hash}` di grup `auth, auth.session, active, 2fa` + `signed` + `throttle:6,1`, tanpa pencatat halaman; hasilnya mengalihkan ke `profile` dengan toast.

- [ ] **Step 1: Test**
  - ganti email mengosongkan verifikasi; mengubah kolom lain tidak; mengisi `email_verified_at` bersamaan tetap terisi.
  - notifikasi modul tidak dikirim ke user belum terverifikasi (saat `sendTo`, dan saat worker menjalankan job yang sudah di antrean sesudah email berubah); `AccountCreated` dikirim dan memuat link konfirmasi.
  - lupa password: user belum terverifikasi tidak menerima email, balasan identik dengan yang terverifikasi; yang terverifikasi menerima.
  - link: sukses mengisi `email_verified_at` dan tercatat di log; ditolak untuk user lain, hash salah, tanda tangan rusak, kedaluwarsa, dan alamat yang sudah berubah; tamu diarahkan login lalu kembali.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Hash link = `sha1(email)` seperti bawaan Laravel; URL dari `URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id', 'hash'])`.
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 2: Profil dan halaman User

**Files:**
- Modify: `app/Livewire/Profile.php`, `resources/views/livewire/profile.blade.php`, `resources/views/livewire/users/index.blade.php`
- Test: `tests/Feature/ProfileTest.php`, `tests/Feature/Master/UserTest.php`

**Interfaces — Consumes:** Task 1, `LimitsPasswordTries::checkCurrentPassword()`.
**Produces:** `Profile::saveEmail()`, `Profile::sendVerification()`.

- [ ] **Step 1: Test**
  - `saveEmail`: password saat ini salah ditolak dan dihitung; email dipakai user lain ditolak; berhasil mengubah email, mengosongkan verifikasi, mengantrekan link ke alamat baru; email yang sama tidak mengosongkan.
  - `sendVerification`: mengantrekan link; dibatasi 3 per menit; tidak mengirim bila sudah terverifikasi.
  - halaman Profil menampilkan alamat, status, dan tombol sesuai keadaan; halaman User menampilkan "Belum terverifikasi" pada user terkait dan mengosongkan verifikasi saat admin mengganti email orang lain.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi dengan `x-ui.*`; kartu "Email" di Profil.
- [ ] **Step 4:** `composer test` → PASS; `npm run build` sukses.

---

### Task 3: Dokumentasi dan cek browser

**Files:** Modify `README.md`, `docs/uji-brief.md`, `.env.example` (komentar saja)

- [ ] **Step 1:** README bagian baru "Email lewat Gmail": prasyarat verifikasi 2 langkah, membuat App Password, isian `MAIL_*` di halaman Environment (`MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587`, `MAIL_USERNAME` dan `MAIL_FROM_ADDRESS` alamat Gmail, `MAIL_PASSWORD` App Password), kirim email uji, batas harian Gmail, dan baris `tinker` untuk menandai terverifikasi dari server. Perbarui "Lupa password" dan "Email notifikasi". `docs/uji-brief.md`: catat hasil cek manual pemilik (captcha dan 2FA lolos, staging ditunda).
- [ ] **Step 2: Cek browser** dengan Mailpit lokal: ganti email di Profil → link tiba → klik → status Terverifikasi; lupa password ke alamat belum terverifikasi tidak mengirim apa pun; setelah verifikasi mengirim; 360px; tanpa error console. Pengiriman lewat Gmail sungguhan **tidak bisa saya uji**; pemilik mengujinya dengan tombol "Kirim email uji".

---

## Review akhir

Satu reviewer (model terkuat) memeriksa perubahan ini dengan Review Focus di atas, lalu perbaikan Critical dan Important sebelum commit.
