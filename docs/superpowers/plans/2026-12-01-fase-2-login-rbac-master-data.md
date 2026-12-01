# Fase 2: Login, Hak Akses, Master Data Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Pengguna login, hanya bisa melihat dan melakukan yang diizinkan, dan admin mengelola user, role, serta menu dari sistem.

**Architecture:** Fortify menangani login/logout. Hak akses per menu (lihat/tambah/ubah/hapus) dihitung oleh satu service `Access` dari matriks role ditambah override per user; route memakai middleware `access:` dan setiap aksi Livewire memeriksa ulang. Aturan yang tidak boleh dilanggar (Super Admin terakhir, role yang dipakai) dijaga di model.

**Tech Stack:** Laravel 13, Fortify, Livewire 4 (class-based), komponen `x-ui.*` dari Fase 1, MySQL, Pest 4.

**Spec:** `PRD.md` §3, FR-RBAC-1..3, FR-MD-1..5, FR-AUTH-1, FR-THEME-3, NFR-1..7; `ROADMAP.md` Fase 2 beserta catatan review Fase 0 dan 1.

## Global Constraints

- PHP 8.3. **Tidak ada paket baru.**
- Otorisasi diperiksa di server: route **dan** setiap method Livewire yang membaca data sensitif atau mengubah data. Menyembunyikan tombol bukan kontrol keamanan.
- Aksi: `view`, `create`, `update`, `delete`. Tanpa `view`, tiga lainnya tidak berlaku.
- Satu user satu role. Role disimpan di database. Tidak ada registrasi publik.
- Super Admin: semua hak, tidak bisa dibatasi atau dihapus. Super Admin **aktif** terakhir tidak bisa dihapus, dinonaktifkan, atau diganti rolenya.
- User tidak boleh memberi role atau hak yang lebih tinggi dari miliknya, dan tidak boleh mengelola user yang haknya tidak tercakup haknya sendiri.
- User tidak boleh menghapus, menonaktifkan, mengganti role, atau mengubah hak khusus **dirinya sendiri** **(usulan)**.
- Password minimal 8 karakter, selalu di-hash; tidak pernah dikirim kembali ke browser.
- Menu maksimal 2 tingkat.
- Fitur Fortify tetap `[]` (2FA dan reset password di Fase 5).
- UI memakai komponen `x-ui.*` dan token warna; teks Indonesia; `validationAttributes()` agar pesan tidak menampilkan `form.email`; daftar memakai `paginate()`; bisa dipakai di 360px dan dengan keyboard.
- Komponen Livewire class-based di `app/Livewire`.
- Test tidak bergantung pada `public/build`.
- Commit hanya ke repo git bayangan selama task; repo proyek di-commit dan push setelah fase selesai.

## Keputusan yang diusulkan (belum ada di PRD)

- Super Admin awal: `superadmin@template.test`. Password dari `.env` `SEED_ADMIN_PASSWORD`; jika kosong dibuat acak dan **dicetak sekali** saat seeding (tidak ada password bawaan di repo publik).
- Role awal: **Admin** = dashboard lihat, user lihat/tambah/ubah/hapus, role dan menu lihat saja. **User** = dashboard lihat. Profil selalu bisa diakses.
- Hapus user bersifat permanen. Tidak ada "ingat saya".
- Hak akses di-cache per request saja, agar perubahan hak langsung berlaku.
- Migrasi `passkeys` bawaan Fortify dihapus karena tidak dipakai.

## Review Focus

1. User dinonaktifkan saat sesinya masih terbuka: halaman berikutnya **dan** aksi Livewire berikutnya ditolak (Task 3).
2. User yang hanya punya `view` memanggil method hapus/ubah Livewire secara langsung: 403 (Task 4, 5, 6).
3. Admin mencoba mengubah atau mereset password Super Admin atau user yang haknya lebih tinggi: ditolak (Task 2, 4).
4. Menu dengan route yang sudah tidak ada atau nama ikon salah: sidebar tetap tampil (Task 3).
5. Seeder dijalankan ulang: password Super Admin, nama/urutan menu, dan matriks yang sudah diubah tidak ter-reset (Task 1).

---

### Task 1: Data dan seeder

**Files:**
- Create: migrasi `create_roles_table`, `add_access_columns_to_users_table`, `create_menus_table`, `create_menu_permissions_tables`; `app/Models/{Role,Menu,RoleMenuPermission,UserMenuPermission}.php`; `database/factories/{RoleFactory,MenuFactory}.php`; `database/seeders/{RoleSeeder,MenuSeeder,SuperAdminSeeder}.php`
- Modify: `app/Models/User.php`, `database/factories/UserFactory.php`, `database/seeders/DatabaseSeeder.php`, `config/app.php`, `.env.example`
- Delete: migrasi `create_passkeys_table`
- Test: `tests/Feature/Access/SeederTest.php`

**Interfaces — Produces:**
- `roles`: `name` unik, `is_superadmin` bool default false, `require_2fa` bool default false.
- `users` tambahan: `role_id` wajib (FK restrict), `is_active` bool default true, `theme` string default `system`.
- `menus`: `parent_id` nullable (FK restrict), `key` unik, `name`, `icon`, `route` nullable, `sort_order` int, `is_visible` bool, `is_system` bool.
- `role_menu_permissions` dan `user_menu_permissions`: kolom `can_view`, `can_create`, `can_update`, `can_delete` (role: bool default false; user: bool **nullable** = ikuti role); unik per (role/user, menu); cascade saat induk dihapus.
- Relasi: `User::role()`, `User::permissionOverrides()`, `Role::users()`, `Role::permissions()`, `Menu::parent()`, `Menu::children()`.
- `UserFactory`: role bawaan baru non-superadmin; state `superAdmin()`, `inactive()`.
- Menu bawaan (`is_system`), urut: `dashboard` (route `dashboard`, ikon `layout-dashboard`); `master` "Master data" (tanpa route, ikon `database`) dengan anak `users` (`users.index`, `users`), `roles` (`roles.index`, `shield`), `menus` (`menus.index`, `list-tree`).
- `config('app.seed_admin_password')` dari `SEED_ADMIN_PASSWORD`.

- [ ] **Step 1: Test** — seeding menghasilkan 3 role, 5 menu, matriks sesuai "Keputusan yang diusulkan", dan satu Super Admin aktif; password mengikuti config; tanpa config password tidak sama dengan string tetap apa pun dan tercetak di output command; menjalankan `db:seed` dua kali tidak menambah baris dan tidak mereset password, `name`/`sort_order` menu, atau matriks yang diubah di antara dua seeding.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Seeder memakai `firstOrCreate` berdasarkan `key`/nama; Super Admin dibuat hanya jika belum ada user ber-role superadmin.
- [ ] **Step 4:** `composer test` → PASS; `php artisan migrate --seed` pada database lokal sukses.

---

### Task 2: Aturan hak akses

**Files:**
- Create: `app/Services/Access.php`, `app/Http/Middleware/RequireAccess.php`, `tests/Feature/Access/AccessTest.php`, `tests/Feature/Access/GuardTest.php`
- Modify: `app/Models/User.php`, `app/Models/Role.php`, `app/Providers/AppServiceProvider.php`, `bootstrap/app.php`

**Interfaces — Consumes:** model Task 1. **Produces:**
- `Access::ACTIONS = ['view','create','update','delete']`
- `permissions(User $user): array<string, array{view: bool, create: bool, update: bool, delete: bool}>` per `menus.key`
- `can(User $user, string $menu, string $action = 'view'): bool` — kunci atau aksi tak dikenal = false
- `canManage(User $actor, User $target): bool`
- `canAssignRole(User $actor, Role $role): bool`
- `isLastActiveSuperAdmin(User $user): bool`
- `flush(): void`
- `User::hasAccess(string $menu, string $action = 'view'): bool`; gate `access` (`@can('access', ['users', 'update'])`)
- Middleware `access:{menu},{action}` (403), didaftarkan juga sebagai persistent middleware Livewire.
- `Access` didaftarkan `scoped`; hak di-memo per request.

- [ ] **Step 1: Test**
  - Super Admin: semua true, termasuk menu baru.
  - Hak mengikuti role; override `true` menambah, `false` mencabut, `null` mengikuti role.
  - Override `view=false` membuat create/update/delete false walau role mengizinkan; `create=true` tanpa view = false.
  - `canManage`: false untuk target Super Admin oleh non-superadmin; false jika target punya satu hak yang tidak dimiliki actor (termasuk lewat override); true jika subset.
  - `canAssignRole`: false untuk role superadmin atau role dengan hak lebih; true untuk subset.
  - Super Admin aktif terakhir: `delete()`, `is_active=false`, dan ganti role melempar `ValidationException`; berhasil jika ada Super Admin aktif lain.
  - Role superadmin tidak bisa dihapus atau kehilangan `is_superadmin`; role yang dipakai user tidak bisa dihapus.
  - Middleware: route uji dengan `access:users,delete` → 403 tanpa hak, 200 dengan hak, redirect login untuk tamu.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Penjagaan model di event `deleting`/`updating`; pengecekan Super Admin terakhir memakai `lockForUpdate` di dalam transaksi.
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 3: Login, logout, sidebar dinamis

**Files:**
- Create: `resources/views/auth/login.blade.php`, `app/Http/Middleware/EnsureUserIsActive.php`, `app/Support/Navigation.php`, `resources/views/components/ui/nav-group.blade.php`, `tests/Feature/Auth/LoginTest.php`, `tests/Feature/NavigationTest.php`
- Modify: `config/fortify.php`, `app/Providers/FortifyServiceProvider.php`, `bootstrap/app.php`, `routes/web.php`, `resources/views/layouts/app.blade.php`, `resources/views/partials/sidebar.blade.php`, `resources/views/components/ui/nav-item.blade.php`, test layout/showcase Fase 1

**Interfaces — Consumes:** `Access`. **Produces:**
- Route `login`, `logout`; Fortify `views => true`, `home => '/'`.
- Grup route aplikasi memakai middleware `['auth', 'auth.session', 'active']`; `active` dan `AuthenticateSession` juga persistent di Livewire. `/komponen` masuk grup ini, `/komponen/tamu` tidak.
- `Navigation::for(User $user): array` — item `['label','icon','url','active','children']`.

- [ ] **Step 1: Test**
  - `/` tamu → redirect login; `/login` 200 dengan form email dan password berlabel.
  - login benar → redirect `/`; password salah → pesan `auth.failed`; email tak terdaftar pesan yang sama.
  - user nonaktif dengan password benar → ditolak "Akun Anda nonaktif."; dengan password salah → `auth.failed`.
  - `email` berupa array → error validasi, bukan 500.
  - percobaan ke-6 dalam semenit → 429.
  - user dinonaktifkan setelah login: `get('/')` → redirect login dan tidak terautentikasi.
  - `/register` tetap 404; logout mengakhiri sesi.
  - Navigation: hanya menu yang boleh dilihat dan `is_visible`; grup tampil hanya jika punya anak yang tampil; urut `sort_order`; menu dengan route tidak ada dilewati; ikon tak dikenal diganti `circle` dan halaman tetap 200; menu yang route-nya dilindungi `access:` yang tidak dimiliki user tidak tampil.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Login memakai `Fortify::authenticateUsing` dan layout tamu. Topbar menampilkan nama user, tautan Profil (jika route ada), dan tombol Keluar (POST). `nav-item` diberi `title` berisi label penuh. Grup menu bisa dibuka-tutup dengan keyboard dan terbuka jika berisi halaman aktif. Sesuaikan test Fase 1 agar login sebagai Super Admin.
- [ ] **Step 4:** `composer test` → PASS; `npm run build` sukses.

---

### Task 4: Master data user dan hak khusus

**Files:**
- Create: `app/Livewire/Users/Index.php`, `resources/views/livewire/users/index.blade.php`, `tests/Feature/Master/UserTest.php`
- Modify: `routes/web.php`, `resources/js/ui.js`

**Interfaces — Produces:** route `users.index` (`/users`, `access:users,view`). Method: `create()`, `edit(int $id)`, `save()`, `toggleActive(int $id)`, `delete(int $id)`, `editPermissions(int $id)`, `savePermissions()`.

- [ ] **Step 1: Test** (Livewire)
  - daftar berpaginasi 10, pencarian nama atau email; hasil pencarian kembali ke halaman 1.
  - tambah user: wajib nama, email unik, password min 8, role; password tersimpan ter-hash; pesan validasi memakai nama Indonesia.
  - ubah user: password kosong tidak mengubah password.
  - hanya `view`: `save`, `toggleActive`, `delete`, `savePermissions` → 403; punya `create` tanpa `update` tidak bisa mengubah.
  - non-superadmin: tidak bisa `edit`/`save`/`delete`/`toggleActive`/`savePermissions` terhadap Super Admin atau user berhak lebih; tidak bisa memberi role yang lebih tinggi (termasuk dengan mengisi `form.role_id` manual); tidak bisa memberi override hak yang tidak dimiliki.
  - id yang sedang diedit tidak bisa diganti dari browser (`#[Locked]`).
  - diri sendiri: tidak bisa hapus, nonaktifkan, ganti role, atau ubah hak khusus.
  - Super Admin terakhir: pesan error, data tidak berubah.
  - hak khusus: nilai "Ikuti role" tersimpan `null`; baris yang semuanya `null` dihapus.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi dengan modal form, `ui.confirm` untuk hapus, toast sukses/gagal. Hak khusus: tiap menu berhalaman × 4 aksi dengan pilihan "Ikuti role / Izinkan / Tolak". Di `ui.js`, toast `error` tidak hilang otomatis dan punya tombol tutup.
- [ ] **Step 4:** `composer test` → PASS; `npm run build` sukses.

---

### Task 5: Master data role dan matriks hak akses

**Files:**
- Create: `app/Livewire/Roles/{Index,Permissions}.php`, view-nya, `tests/Feature/Master/RoleTest.php`
- Modify: `routes/web.php`

**Interfaces — Produces:** `roles.index` (`/roles`, `access:roles,view`) dengan `create`, `edit`, `save`, `delete`; `roles.permissions` (`/roles/{role}/permissions`, `access:roles,view`) dengan `save()` (butuh `roles,update`).

- [ ] **Step 1: Test**
  - tambah/ubah role: nama unik, opsi "Wajib 2FA" tersimpan (penegakan di Fase 5).
  - hapus role yang dipakai → pesan error; role superadmin tidak bisa diubah matriksnya atau dihapus.
  - hanya `view`: aksi ubah → 403.
  - non-superadmin tidak bisa mengubah matriks role miliknya sendiri, role superadmin, atau role dengan hak lebih; tidak bisa menambah **atau mencabut** hak yang tidak ia miliki (kiriman manual diabaikan atau ditolak).
  - menyimpan `view=false` mengosongkan tiga aksi lain; perubahan langsung berlaku pada request berikutnya.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Matriks: baris = menu berhalaman, kolom = 4 aksi, checkbox berlabel (nama menu dan aksi), bisa digulir horizontal di ponsel.
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 6: Master data menu dan urutan

**Files:**
- Create: `app/Livewire/Menus/Index.php`, view-nya, `tests/Feature/Master/MenuTest.php`
- Modify: `app/Models/Menu.php`, `app/Support/Navigation.php`, `routes/web.php`

**Interfaces — Produces:** `menus.index` (`/menus`, `access:menus,view`) dengan `create`, `edit`, `save`, `delete`, `move(int $id, int $position)` (urutan dalam induk yang sama, posisi mulai 0). `Navigation::routeOptions(): array<string,string>` — route GET bernama, tanpa parameter wajib, di dalam middleware `auth`.

- [ ] **Step 1: Test**
  - tambah menu: nama wajib, ikon harus ada di Lucide, route harus salah satu `routeOptions()`, induk harus menu tingkat atas; `key` dibuat dari nama, unik, tidak berubah saat diedit.
  - tidak bisa tingkat 3: menu yang punya anak tidak bisa diberi induk; menu tidak bisa menjadi induk dirinya.
  - menu sistem: nama, ikon, urutan, tampil bisa diubah; `key` dan route tidak; tidak bisa dihapus.
  - menu yang punya anak tidak bisa dihapus.
  - `move` menata ulang `sort_order` berurutan hanya di antara saudara; posisi di luar rentang dibatasi; id tidak dikenal → 404.
  - hanya `view`: `save`, `delete`, `move` → 403.
  - urutan baru terlihat di sidebar.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Drag and drop memakai `wire:sort` dengan `wire:sort:item` (cek signature di Livewire terpasang), pegangan seret yang jelas, **ditambah tombol naik/turun** untuk keyboard. Sidebar diperbarui setelah perubahan.
- [ ] **Step 4:** `composer test` → PASS; `npm run build` sukses; cek browser drag and drop.

---

### Task 7: Profil, tema per user, dokumentasi, verifikasi

**Files:**
- Create: `app/Livewire/Profile.php`, view-nya, `tests/Feature/ProfileTest.php`
- Modify: `routes/web.php`, `resources/views/partials/{head,theme-script}.blade.php`, `resources/views/components/ui/theme-switcher.blade.php`, `README.md`, `ROADMAP.md`

**Interfaces — Produces:** route `profile` (`/profil`), `saveName()`, `savePassword()`, `saveTheme()`; route `PUT /tema` (name `theme`) menerima `theme` ∈ `light|dark|system`.

- [ ] **Step 1: Test**
  - ubah nama; ganti password wajib password lama benar, baru min 8 dan terkonfirmasi; field password dikosongkan setelah simpan; sesi saat ini tetap login.
  - profil hanya mengubah diri sendiri (tidak ada parameter id).
  - `PUT /tema` menyimpan untuk user login, menolak nilai lain, tamu diarahkan ke login.
  - halaman user login memuat `<meta name="theme-preference">` sesuai database; halaman tamu tidak.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Pilihan dari server mengalahkan `localStorage` saat login; `theme.set()` menyimpan lokal, mengirim ke server jika login (kegagalan jaringan diabaikan), dan memancarkan event `theme-changed` agar semua pengalih sinkron. Perilaku tanpa kedipan Fase 1 harus tetap.
- [ ] **Step 4:** README: akun awal, `SEED_ADMIN_PASSWORD`, cara melindungi halaman baru (menu di seeder, middleware `access:`, cek di method Livewire).
- [ ] **Step 5:** `composer test` → PASS; `npm run build` sukses.
- [ ] **Step 6: Cek browser** dari `migrate:fresh --seed` **pada database `template_laravel` saja**: login Super Admin; buat role dan user; login sebagai user itu — menu dan tombol sesuai hak, URL terlarang 403; ubah urutan menu; nonaktifkan user yang sedang login; ganti tema lalu login dari jendela lain; lebar 360px; tanpa error console. Centang tugas Fase 2 di `ROADMAP.md`.
