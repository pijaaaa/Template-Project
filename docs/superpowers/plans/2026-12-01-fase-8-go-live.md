# Fase 8: Go-live Checklist Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Super Admin bisa memeriksa kesiapan sistem untuk staging atau production dan mencatat pekerjaan manual yang sudah dilakukan.

**Architecture:** Scheduler menulis detak tiap menit dan mengantrekan satu job yang menulis detak worker. Satu layanan menjalankan semua pemeriksaan, masing-masing mengembalikan status dan petunjuk perbaikan, tanpa pernah menggagalkan halaman. Halaman menampilkan hasilnya beserta daftar manual yang disimpan di database.

**Tech Stack:** Laravel 13, Livewire 4, Symfony Process (untuk `git`), Pest 4. Tidak ada paket baru.

**Spec:** `PRD.md` FR-LIVE-1..4, bagian 3, NFR-1, NFR-6, NFR-7; `ROADMAP.md` Fase 8.

## Global Constraints

- PHP 8.3. **Tidak ada paket baru.**
- Pemeriksaan yang tidak bisa dijalankan tampil sebagai peringatan "tidak bisa diperiksa", tidak pernah "lolos" dan tidak pernah error 500.
- Isi kunci, password, `APP_KEY`, dan nilai rahasia tidak pernah tampil, tercatat, atau masuk snapshot.
- Halaman dan setiap method Livewire-nya hanya untuk Super Admin.
- Pemeriksaan hanya membaca; satu-satunya aksi yang mengirim sesuatu adalah tombol email uji dan "periksa worker".
- UI memakai `x-ui.*` dan token; teks Indonesia; 360px; keyboard.
- Test tidak menyentuh `.env`, kunci, atau backup asli.
- Commit hanya ke repo git bayangan selama task; repo proyek di-commit dan push setelah fase selesai.

## Keputusan yang diusulkan (belum ada di PRD)

- Menu "Pengaturan > Go-live", selalu hanya Super Admin, tanpa konfirmasi password (tidak menampilkan rahasia).
- Detak scheduler dan worker dianggap hidup bila lebih baru dari **5 menit**.
- "SMTP terkirim" lolos bila ada email uji berhasil dalam **7 hari** terakhir dengan pengaturan email yang sama. Artinya server SMTP menerima pesannya, bukan jaminan sampai di kotak masuk. Halaman tidak mengirim email sendiri.
- "Backup terbaru" lolos bila berumur paling lama **24 jam** untuk production dan **7 hari** untuk staging, dan filenya ada.
- Kunci enkripsi gagal bila file hilang, terlacak git, atau pernah masuk riwayat git.
- "Password bawaan" gagal bila ada Super Admin aktif memakai `SEED_ADMIN_PASSWORD` atau `password`; peringatan bila email bawaan `superadmin@template.test` masih dipakai atau `SEED_ADMIN_PASSWORD` masih terisi.
- Tingkat di staging dilonggarkan menjadi peringatan untuk: HTTPS, 2FA Super Admin, captcha, backup, dan email bawaan. Selebihnya sama.
- Item manual: DNS, sertifikat HTTPS, kunci enkripsi dicadangkan terpisah, salinan backup di luar server, restore sudah dicoba, scheduler dan queue worker otomatis hidup setelah server restart, `trustProxies` bila di belakang reverse proxy. Dicentang per target, catatan boleh kosong.

## Review Focus

1. Pemeriksaan yang melempar exception (database mati, `git` tidak ada, folder hilang) tidak membuat halaman error dan tidak tampil "lolos" (Task 2).
2. Worker mati: job detak tidak menumpuk, statusnya gagal; backup panjang yang menahan worker tampil peringatan, bukan gagal (Task 1, 2).
3. Email uji lama atau dikirim dengan pengaturan lain tidak meloloskan pemeriksaan SMTP (Task 1, 2).
4. Selain Super Admin tidak bisa apa pun; target atau kunci item palsu ditolak (Task 3).
5. Rahasia tidak muncul di hasil pemeriksaan maupun pesan error (Task 2, 3).

---

### Task 1: Detak dan bukti SMTP

**Files:**
- Create: `app/Support/Heartbeat.php`, `app/Support/MailProof.php`, `app/Jobs/QueueHeartbeat.php`, `tests/Feature/GoLive/HeartbeatTest.php`
- Modify: `routes/console.php`, `app/Livewire/Settings/Notifications.php`

**Interfaces — Produces:**
- `Heartbeat::beat(string $name): void`, `lastSeen(string $name): ?CarbonImmutable`, `alive(string $name): bool` (≤ 5 menit); nama `scheduler`, `queue`. Disimpan di cache.
- `QueueHeartbeat implements ShouldQueue, ShouldBeUnique` (unik 10 menit).
- Jadwal tiap menit bernama `heartbeat`: detak scheduler lalu mengantrekan `QueueHeartbeat`.
- `MailProof::record(): void` (hanya untuk mailer yang benar-benar mengirim), `at(): ?CarbonImmutable` (null bila pengaturan email sudah berubah). Setting `smtp_verified`.

- [ ] **Step 1: Test**
  - detak tersimpan dan kedaluwarsa setelah 5 menit; nilai rusak di cache dianggap belum ada.
  - jadwal ada tiap menit, menulis detak scheduler dan mengantrekan satu job; selagi worker mati tidak menumpuk.
  - job menulis detak worker.
  - email uji berhasil mencatat bukti; gagal tidak; mailer `log`/`array` tidak; mengubah host, port, user, skema, atau pengirim membatalkan bukti; bukti tidak memuat password.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 2: Layanan pemeriksaan

**Files:**
- Create: `app/Services/GoLive.php`, `tests/Feature/GoLive/ChecksTest.php`

**Interfaces — Consumes:** Task 1, `Backup`, `BackupSettings`, `Maintenance`, `SecuritySettings`. **Produces:**
- `GoLive::TARGETS = ['staging' => 'Staging', 'production' => 'Production']`.
- `GoLive::run(string $target): list<array{key: string, label: string, status: 'pass'|'warn'|'fail', message: string, fix: string}>`.
- Key: `env`, `debug`, `https`, `database`, `smtp`, `scheduler`, `queue`, `backup`, `storage`, `key`, `password`, `twofactor`, `captcha`, `maintenance`.

- [ ] **Step 1: Test** — tiap key diuji lolos dan gagal dengan keadaan yang dibuat di test; perbedaan staging dan production; setiap hasil gagal atau peringatan punya petunjuk perbaikan; pemeriksaan yang melempar exception menjadi `warn`; kunci terlacak git diuji pada repo git sementara; hasil tidak memuat password, `APP_KEY`, atau isi kunci.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Git diperiksa dengan `git ls-files` dan `git log --all` pada folder proyek; tanpa folder `.git` dianggap lolos, `git` yang gagal dijalankan menjadi peringatan.
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 3: Halaman Go-live dan item manual

**Files:**
- Create: migrasi `create_golive_checks_table`, `app/Models/GoLiveCheck.php`, `app/Livewire/Settings/GoLive.php` + view, `tests/Feature/GoLive/GoLivePageTest.php`
- Modify: `routes/web.php`, `database/seeders/MenuSeeder.php`, test seeder/menu

**Interfaces — Consumes:** Task 2, `SuperAdminOnly`, `SmtpTest`, `MailProof`. **Produces:**
- `golive_checks`: `target`, `item`, `note`, `user_id`, `user_name`, waktu; unik per target dan item.
- `GoLiveCheck::ITEMS` (key => label dan petunjuk).
- Menu `golive` (`settings.golive`, `/pengaturan/go-live`); method `choose(string $target)`, `check(string $item)`, `uncheck(string $item)`, `testMail()`, `pingQueue()`.

- [ ] **Step 1: Test**
  - bukan Super Admin 403 pada halaman dan semua method; target atau item palsu ditolak.
  - memilih target menampilkan hasil dan ringkasan (jumlah lolos, peringatan, gagal; "siap" hanya bila tanpa gagal dan semua item manual dicentang).
  - mencentang mencatat siapa, kapan, dan catatan (maksimal 500 karakter); membatalkan menghapusnya; terpisah per target; keduanya masuk log.
  - email uji mencatat bukti dan dibatasi 3 per menit; "periksa worker" mengantrekan job.
  - menu terpasang tanpa hak bawaan untuk Admin.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi.
- [ ] **Step 4:** `composer test` → PASS; `npm run build` sukses.

---

### Task 4: Dokumentasi dan verifikasi

**Files:** Modify `README.md`, `ROADMAP.md`

- [ ] **Step 1:** README: cara memakai checklist, cron dan queue worker di server. Centang tugas Fase 8.
- [ ] **Step 2: Cek browser** di lokal: hasil untuk staging dan production (item yang belum siap tampil gagal dengan petunjuk), detak hidup setelah `schedule:run` dan worker berjalan, email uji, centang item manual; 360px; tanpa error console.
