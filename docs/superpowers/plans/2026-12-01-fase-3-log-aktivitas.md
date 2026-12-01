# Fase 3: Log Aktivitas Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Setiap login, halaman yang dibuka, dan perubahan data tercatat (siapa, apa, bagaimana, kapan, di mana, IP, sebelum dan sesudah) dan bisa ditelusuri tanpa bisa diubah.

**Architecture:** Satu perekam (`Activity`) mengisi tabel `activity_logs`; trait model mencatat perubahan data otomatis, listener mencatat login, middleware mencatat halaman. Rahasia disamarkan di perekam, sehingga tidak ada pemanggil yang bisa lupa. Halaman log hanya membaca.

**Tech Stack:** Laravel 13, Livewire 4, komponen `x-ui.*`, MySQL, Pest 4.

**Spec:** `PRD.md` FR-LOG-1..6, NFR-1, NFR-6; `ROADMAP.md` Fase 3.

## Global Constraints

- PHP 8.3. **Tidak ada paket baru.**
- Password, secret 2FA, kode cadangan, token, dan nilai rahasia tidak pernah tersimpan di log, juga tidak di deskripsi atau URL.
- Log tidak bisa diubah atau dihapus dari sistem.
- Log tetap terbaca setelah user atau objeknya dihapus (tanpa foreign key; nama disalin).
- Kegagalan data panjang tidak boleh membuat halaman error: teks dipotong sebelum disimpan.
- Otorisasi: route `access:logs,view` dan cek ulang di komponen (trait `ManagesMenu`).
- UI memakai `x-ui.*` dan token warna, teks Indonesia, `paginate()`, bisa dipakai di 360px dan dengan keyboard.
- Test tidak bergantung pada `public/build`.
- Commit hanya ke repo git bayangan selama task; repo proyek di-commit dan push setelah fase selesai.

## Keputusan yang diusulkan (belum ada di PRD)

- Yang dicatat sebagai "halaman dibuka": request GET halaman oleh user login yang berhasil (200). Aksi di dalam halaman (cari, pindah halaman tabel) dan akses yang ditolak tidak dicatat.
- Perubahan dari terminal (tinker, command) dicatat sebagai "Sistem", metode `CLI`. Data awal dari seeder tidak dicatat.
- Menu baru "Log aktivitas" terlihat oleh Super Admin dan Admin.
- Tidak ada penghapusan otomatis log lama (sesuai risiko di PRD).
- Sekalian memperbaiki dua error 500 catatan Fase 2 (`form.parent_id` berbentuk array, `form.is_active` dihapus).

## Review Focus

1. Rahasia tidak muncul di log lewat jalur mana pun: ubah password, login gagal, setting berkunci rahasia, array bersarang (Task 1, 2).
2. Perubahan yang dibatalkan (rollback) tidak meninggalkan log; perubahan berhasil tercatat tepat sekali (Task 1).
3. User agent, URL, atau email yang sangat panjang tidak membuat request gagal (Task 1, 2).
4. Perubahan lewat aksi Livewire mencatat URL halaman asal, bukan endpoint Livewire (Task 1).
5. Setelah user dihapus, entri lamanya tetap menampilkan nama dan bisa difilter (Task 3).

---

### Task 1: Perekam dan pencatatan perubahan data

**Files:**
- Create: migrasi `create_activity_logs_table`, `app/Models/ActivityLog.php`, `app/Support/Activity.php`, `app/Models/Concerns/LogsActivity.php`, `tests/Feature/Activity/ModelLogTest.php`
- Modify: `app/Models/{User,Role,Menu,RoleMenuPermission,UserMenuPermission,Setting}.php`

**Interfaces — Produces:**
- Tabel `activity_logs`: `user_id` nullable tanpa FK, `user_name`, `user_email` nullable; `action` (40), `module` nullable (60); `subject_type`, `subject_id`, `subject_label` nullable; `description`; `before`, `after` json nullable; `method` (10), `url` text, `route` nullable, `ip` (45) nullable, `user_agent` text nullable; `created_at` saja. Index: `created_at`, (`user_id`,`created_at`), (`module`,`created_at`), (`action`,`created_at`), `ip`.
- `ActivityLog`: cast `before`/`after` array; model menolak `update` dan `delete` (melempar `LogicException`).
- `Activity::record(string $action, string $description, ?Model $subject = null, ?array $before = null, ?array $after = null, ?string $module = null, ?User $actor = null): ActivityLog` — pelaku bawaan `auth()->user()`; konteks diambil dari request (`Livewire::originalUrl()` saat request Livewire); tanpa request web: `method` = `CLI`, `url` = `''`.
- `Activity::mask(array $values): array` — rekursif; nilai dengan kunci yang cocok `/password|secret|token|recovery_codes|app_key/i` menjadi `[disamarkan]`.
- Trait `LogsActivity`: aksi `created` (isi `after`), `updated` (`before` dan `after`, hanya field berubah), `deleted` (isi `before`). Model mendefinisikan `activityModule(): string` dan boleh menimpa `activityLabel(): string` (bawaan `name`, lalu `key`, lalu id).
- Modul: User dan hak khusus = `users`; Role dan hak role = `roles`; Menu = `menus`; Setting = `settings`.

- [ ] **Step 1: Test**
  - tambah, ubah, hapus Role menghasilkan tepat satu entri masing-masing dengan `before`/`after` yang benar; ubah tanpa perubahan tidak mencatat.
  - `updated_at` dan `remember_token` tidak pernah dicatat; perubahan hanya `remember_token` tidak membuat entri.
  - ubah password: entri ada, `before.password` dan `after.password` = `[disamarkan]`, hash dan teks asli tidak ada di seluruh baris tabel.
  - `Setting::put('smtp_password', 'x')` dan nilai array berisi kunci `token` tersamar; setting biasa tercatat apa adanya.
  - hak role/hak khusus: deskripsi menyebut nama role atau user dan menu; baris hak baru yang semuanya `false` tidak dicatat.
  - perubahan di dalam transaksi yang dibatalkan tidak meninggalkan entri.
  - pelaku, nama, email, IP, user agent, metode, dan URL tersimpan; lewat `kirimLivewire` URL berakhir `/profil`, bukan endpoint Livewire.
  - tanpa request web: `CLI`, pelaku kosong.
  - user agent 5.000 karakter dan nama 255 karakter tidak membuat error.
  - `ActivityLog` tidak bisa diubah atau dihapus; menghapus user tidak mengubah entrinya.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Seeder memakai `WithoutModelEvents`, jadi tidak tercatat. Penghapusan role/menu yang menghapus hak lewat cascade database dicatat pada entri induknya (`before` memuat daftar haknya).
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 2: Login dan halaman yang dibuka

**Files:**
- Create: `app/Listeners/RecordAuthActivity.php`, `app/Http/Middleware/LogPageView.php`, `tests/Feature/Activity/AuthAndViewLogTest.php`
- Modify: `app/Providers/{AppServiceProvider,FortifyServiceProvider}.php`, `routes/web.php`

**Interfaces — Consumes:** `Activity::record`. **Produces:** aksi `login`, `login_failed`, `logout`, `viewed`; modul `auth` untuk tiga yang pertama, modul halaman = bagian pertama nama route (`users.index` → `users`).

- [ ] **Step 1: Test**
  - login berhasil, gagal, dan logout masing-masing satu entri; gagal mencatat email yang dicoba (dipotong 255) dan tidak pernah password; email berbentuk array tidak error.
  - login user nonaktif dengan password benar tercatat `login_failed`.
  - sesi yang diakhiri paksa (dinonaktifkan, password diganti) tercatat `logout`.
  - GET halaman oleh user login → satu `viewed` berisi URL dan route; GET 403, tamu, `PUT /tema`, dan request update Livewire tidak membuat `viewed`.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Listener untuk `Login`, `Failed`, `Logout`, `CurrentDeviceLogout`. Penolakan akun nonaktif dicatat di `authenticateUsing` (di sana event `Failed` tidak terpancar). `LogPageView` dipasang di grup route aplikasi dan mencatat setelah respons: GET, status 200, bukan request Livewire. Komentar `shortcut:` untuk prefetch `wire:navigate` (tekan tanpa klik ikut tercatat) dan tombol Back dari cache (tidak tercatat).
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 3: Halaman log

**Files:**
- Create: `app/Livewire/Logs/Index.php`, `resources/views/livewire/logs/index.blade.php`, `tests/Feature/Activity/LogPageTest.php`
- Modify: `routes/web.php`, `database/seeders/MenuSeeder.php`, `tests/Feature/Access/SeederTest.php`

**Interfaces — Produces:** route `logs.index` (`/logs`, `access:logs,view`); menu sistem `logs` "Log aktivitas", ikon `history`, tingkat atas setelah "Master data", hak lihat untuk Admin; method `show(int $id)`; filter `user`, `action`, `module`, `ip`, `from`, `until`.

- [ ] **Step 1: Test**
  - tanpa hak → 403, juga untuk `show` yang dipanggil langsung.
  - urut terbaru, 20 per halaman; tiap filter bekerja (user = nama atau email, `from`/`until` mencakup seluruh hari); mengubah filter kembali ke halaman 1; tanggal tidak valid diabaikan tanpa error.
  - entri user yang sudah dihapus tetap tampil dan bisa difilter.
  - detail menampilkan field, nilai sebelum dan sesudah, metode, URL, user agent; nilai berisi HTML ditampilkan sebagai teks.
  - tidak ada method atau tombol ubah/hapus.
  - seeder: menu `logs` muncul sekali; instalasi lama mendapatkannya saat seeder dijalankan lagi.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Nama aksi ditampilkan dalam bahasa Indonesia; detail di `x-ui.modal` berupa tabel Field / Sebelum / Sesudah; filter tanggal memakai `type="date"`.
- [ ] **Step 4:** `composer test` → PASS; `npm run build` sukses.

---

### Task 4: Perbaikan bawaan, dokumentasi, verifikasi

**Files:**
- Modify: `app/Livewire/{Menus,Users}/Index.php`, test master menu dan user, `README.md`, `ROADMAP.md`

- [ ] **Step 1: Test** — `form.parent_id` berbentuk array → error validasi; simpan diri sendiri tanpa `form.is_active` → error validasi. Keduanya bukan 500.
- [ ] **Step 2:** `composer test` → FAIL, lalu tambahkan aturan `integer` dan `required` → PASS.
- [ ] **Step 3:** README: cara mencatat aktivitas dari modul baru (trait `LogsActivity`; `Activity::record` untuk unduhan dan aksi non-model), kunci yang disamarkan, dan peringatan bahwa perubahan lewat query builder (`Model::query()->update()`) tidak tercatat.
- [ ] **Step 4: Cek browser** (database `template_laravel` boleh di-`migrate --seed`, tidak perlu di-reset): login, ubah satu user, buka halaman log — pelaku, IP, nilai lama dan baru tampil, password tidak ada; filter; detail di 360px; tanpa error console. Centang tugas Fase 3 di `ROADMAP.md`.
