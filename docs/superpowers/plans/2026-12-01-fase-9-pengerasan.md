# Fase 9: Pengerasan dan Dokumentasi Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Template aman dipakai ulang, 20 poin brief terbukti, dan orang lain bisa memasangnya serta menambah modul hanya dari README.

**Architecture:** Otorisasi dijaga test yang memeriksa semua route dan aksi Livewire secara otomatis, sehingga aksi baru tanpa penjaga menggagalkan test. Catatan review yang tertunda diperbaiki di tempat asalnya. Brief, tampilan, dan README diuji langsung, hasilnya ditulis sebagai dokumen.

**Tech Stack:** Laravel 13, Livewire 4, Pest 4. Tidak ada paket baru.

**Spec:** `PRD.md` (terutama NFR-1..7), `ROADMAP.md` Fase 9 dan semua "Catatan review", brief 20 poin.

## Global Constraints

- PHP 8.3. **Tidak ada paket baru.**
- UI memakai `x-ui.*` dan token; teks Indonesia; 360px; keyboard.
- Isi kunci, password, `APP_KEY`, dan isi `.env` asli tidak pernah tampil, tercatat, atau masuk git.
- Database yang boleh disentuh: `template_laravel`, `template_laravel_test`, dan dua database sementara Task 5. Database proyek lain tidak disentuh.
- Perbaikan didahului test yang gagal.
- Yang tidak bisa diuji (ponsel, captcha dijawab manusia, server sungguhan) ditulis "belum diuji", bukan "lolos".
- Commit hanya ke repo git bayangan selama task; repo proyek di-commit dan push setelah fase selesai.

## Keputusan yang diusulkan

- Menghapus backup dan mengubah jadwal atau retensi meminta password, sama seperti unduh.
- Uji pasang memakai database sementara `template_uji_pasang` dan `template_uji_pasang_test`, dibuat lalu dihapus. `composer install` dan `npm ci` dijalankan di folder sementara dari lockfile (bisa mengunduh ulang paket yang sama).
- Uji pasang dikerjakan subagent baru yang hanya diberi salinan proyek dan README.
- Modul contoh hanya ada di README; kodenya tidak masuk template.
- Tidak diperbaiki, cukup ditulis sebagai "Batasan yang diketahui" di README:
  - salinan sementara polos untuk unduhan di atas 2 MB bila proses dimatikan paksa; isi file tidak diikat ke barisnya; dua penyimpanan logo bersamaan;
  - halaman dashboard tanpa pemeriksaan hak (belum berisi data);
  - isian aneh yang dipaksa dari browser ke properti teks bisa error 500;
  - memendekkan lama kunci tidak memendekkan kunci berjalan; email "akun terkunci" tidak terkirim untuk ejaan beraksen atau penguncian kedua; cookie "ingat saya" saat maintenance tercatat berhasil;
  - hak ubah Notifikasi bisa diberikan ke role lain;
  - salinan `.env` hasil rollback darurat tidak dibersihkan otomatis;
  - pemeriksaan go-live: storage hanya user web, HTTPS hanya `APP_URL`, tiap aksi sekitar 2 detik;
  - `test --parallel` tidak didukung; log aktivitas tidak dihapus otomatis.

## Review Focus

1. Aksi atau route baru tanpa penjaga hak harus menggagalkan test, bukan lolos diam-diam (Task 1).
2. Kegagalan menulis log tidak boleh melewatkan hitungan gagal login atau pembukaan kunci (Task 2).
3. Meminta password tidak boleh bisa dilewati dengan memanggil method Livewire langsung (Task 2).
4. Halaman diperiksa dengan data terisi dan dalam keadaan kosong, di mode terang dan gelap (Task 4).
5. Uji pasang mengikuti README apa adanya; setiap langkah yang harus ditebak adalah cacat README (Task 5).

---

### Task 1: Penjaga otorisasi otomatis

**Files:** Create `tests/Feature/Security/RouteGuardTest.php`, `tests/Feature/Security/ActionGuardTest.php`.

**Interfaces — Consumes:** helper `menu()`, `userDengan()`, `superAdmin()`.

- [ ] **Step 1: Test route** — setiap route terdaftar berada di daftar publik eksplisit (login, lupa password, reset, 2FA, captcha, logo, `up`, contoh tamu, internal Livewire) atau memakai `auth`, `auth.session`, `active`, `2fa`; setiap halaman kelola juga memakai `access:`.
- [ ] **Step 2: Test aksi** — semua kelas di `app/Livewire` ditemukan otomatis; tanpa hak lihat → 403; dengan hak lihat saja, setiap method publik → 403, kecuali yang tertulis di daftar "hanya membaca" beserta alasannya; halaman Super Admin menolak role dengan semua hak.
- [ ] **Step 3:** Jalankan. Temuan = penjaga yang hilang; perbaiki di komponennya (test itu sendiri RED-nya).
- [ ] **Step 4:** Buktikan test tidak kosong: hapus satu `allow()` sementara → test gagal; kembalikan. `composer test` → PASS.

---

### Task 2: Perbaikan dari catatan review

**Files:** Modify sesuai butir; test di folder fitur masing-masing.

Setiap butir: test gagal → perbaikan → lolos.

- [ ] 1. Token reset password tidak ter-flash ke sesi saat validasi gagal (`bootstrap/app.php`).
- [ ] 2. Gagal menulis log aktivitas atau riwayat login tidak membuat halaman atau login error; hitungan kunci tetap berjalan (`LogPageView`, `RecordAuthActivity`, `FortifyServiceProvider::reject`).
- [ ] 3. Kunci yang ada tetapi tidak bisa dibaca menghasilkan `VaultException`, bukan error PHP (`FileVault::key`).
- [ ] 4. Email antrean tidak dikirim ke user yang dinonaktifkan sesudah diantrekan (`ModuleNotification::shouldSend`).
- [ ] 5. File backup lama yang tidak bisa dihapus tidak membuat backup baru dianggap error; email hasil tetap terkirim (`DatabaseBackup::prune`).
- [ ] 6. `DB_DATABASE` berawalan `-` ditolak editor `.env` dan `mysqldump`.
- [ ] 7. Bila pengembalian `.env` ikut gagal, pesannya menyebut `scripts/env-rollback.php` (`EnvFile`).
- [ ] 8. Key menu buatan user diberi awalan `kustom-` agar tidak bentrok dengan menu bawaan kelak; menu lama tidak diubah (`Menus\Index::uniqueKey`).
- [ ] 9. Hapus backup dan simpan jadwal/retensi meminta password (`Settings\Backups`, `ConfirmsPassword`).
- [ ] 10. Menu halaman khusus Super Admin tidak tampil di sidebar role lain (`Navigation`).
- [ ] 11. `QueueHeartbeat::$uniqueFor` menjadi 86400; cache `array`/`null` menghasilkan pesan go-live yang menyebut `CACHE_STORE`.
- [ ] 12. Nama paket di `composer.json` bukan bawaan skeleton; komentar zona waktu benar (tanpa test).
- [ ] `composer test` → PASS.

---

### Task 3: Uji 20 poin brief

**Files:** Create `docs/uji-brief.md`.

- [ ] **Step 1:** Satu baris per poin: cara uji, hasil (`lolos`, `gagal`, `belum diuji`), bukti (nama test atau yang dilihat di browser).
- [ ] **Step 2:** Setiap poin dicoba di browser lokal, bukan hanya dari test. Captcha: jawaban salah ditolak dan saklarnya; jawaban benar dan scan QR 2FA ditandai tugas manual pemilik.
- [ ] **Step 3:** Poin gagal diperbaiki dengan test; yang perbaikannya besar atau mengubah keputusan ditanyakan dulu.

---

### Task 4: Responsif, aksesibilitas, mode gelap

**Files:** Modify view dan komponen yang bermasalah.

- [ ] **Step 1:** Skrip audit di browser untuk semua halaman (tamu, aplikasi, maintenance), 360px dan desktop, terang dan gelap: tanpa gulir mendatar, setiap input berlabel, setiap tombol dan tautan bernama, satu `h1`, tanpa `id` ganda, tanpa error console.
- [ ] **Step 2:** Keyboard: sidebar, modal (fokus masuk, terkurung, kembali), konfirmasi, matriks hak, urutan menu tanpa mouse.
- [ ] **Step 3:** Temuan dicatat di `docs/uji-brief.md`, diperbaiki (dengan test bila bisa diuji di server), diperiksa ulang.

---

### Task 5: README dan uji pasang

**Files:** Modify `README.md`.

- [ ] **Step 1:** README: memulai proyek baru (nama, database, git, kunci, akun awal), menambah modul lengkap dari migrasi sampai test (contoh "Catatan"), memasang di server, perintah darurat, batasan yang diketahui.
- [ ] **Step 2:** Uji pasang: salinan bersih di folder sementara, database sementara, ikuti README, tambah modul contoh, test modul lolos, halamannya terbuka. Catat setiap langkah yang harus ditebak.
- [ ] **Step 3:** Perbaiki README; hapus database dan folder sementara. Centang Fase 9 di `ROADMAP.md`.

---

## Review akhir

Satu reviewer (model terkuat) memeriksa **seluruh aplikasi** dari sisi keamanan (otorisasi tiap aksi, unggahan, editor `.env`, log), bukan hanya perubahan fase ini.
