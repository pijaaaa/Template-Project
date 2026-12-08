# Revisi Minor (6 butir) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menu induk yang jelas, satu sesi per akun, detail user di Sesi login, tiga template layout tambahan, pilih semua hak akses, dan penolakan password lemah.

**Architecture:** Memakai yang sudah ada: tabel `menus` dua tingkat, tabel `sessions` (driver database), `Setting`, `x-ui.*`, dan aturan `Password::defaults` Laravel. Tidak ada paket, tabel, atau migrasi baru.

**Tech Stack:** Laravel 13, Livewire 4, Tailwind 4, Pest 4.

**Spec:** Permintaan pemilik 8 Desember 2026 dan jawabannya (bagian Rancangan di bawah).

## Rancangan yang disepakati

1. **Menu induk:** tombol "Tambah menu induk" (nama, ikon, tampil). Menu bawaan sistem boleh dipindah antar induk; halaman (`route`) dan `key`-nya tetap terkunci.
2. **Sesi:** satu akun satu sesi. Login baru mengakhiri sesi lain milik akun itu.
3. **Detail user:** tombol "Detail" di Sesi aktif dan Ringkasan per user membuka modal: nama, email dan status verifikasi, role, status akun, 2FA aktif/tidak, terakhir login, jumlah gagal login, sesi aktif (browser, OS, IP, aktivitas terakhir), 5 riwayat login terakhir. Hanya baca, tanpa ID sesi.
4. **Template layout** (dipilih admin di Tampilan, berlaku untuk semua): `sidebar` (bawaan, seperti sekarang), `navbar` (menu di atas), `ringkas` (sidebar sempit ikon saja), `mengambang` (sidebar berupa kartu terpisah). Di bawah lebar `lg` semua template memakai menu geser yang sama seperti sekarang.
5. **Pilih semua:** satu kotak "Beri semua hak" di halaman Hak akses role; hanya mencentang hak yang boleh diberikan oleh user yang sedang login; tetap perlu Simpan.
6. **Password kuat:** minimal 8, huruf besar, huruf kecil, angka, simbol, dan bukan password umum. Berlaku di Profil, form User, dan reset password. Indikator kekuatan saat mengetik. Password lama yang sudah tersimpan tidak terpengaruh.

Pendekatan yang tidak dipakai: gabungkan hitungan sesi per user (pemilik memilih satu sesi); template per user (pemilik memilih per sistem); pustaka pengukur kekuatan password seperti zxcvbn (menambah paket) dan cek `uncompromised()` (memanggil layanan luar).

## Global Constraints

- PHP 8.3. Tidak ada paket baru, tidak ada migrasi.
- UI memakai `x-ui.*` dan token (tanpa warna mentah dan `dark:`); teks Indonesia; 360px; keyboard.
- Setiap aksi Livewire baru diawali `allow()`.
- Aturan hak akses tetap ditegakkan di server; centang di UI bukan pengaman.
- Test hanya di `template_laravel_test`; jangan menjalankan dua test run sekaligus.
- Commit dan push proyek hanya bila pemilik meminta.

## Review Focus

1. Login baru mengakhiri sesi lama, tetapi tidak mengakhiri sesi yang baru dibuat, juga lewat jalur 2FA; login gagal tidak mengakhiri sesi siapa pun.
2. "Beri semua hak" oleh non Super Admin tidak mencentang atau menyimpan hak yang tidak ia miliki.
3. Memindah menu bawaan tidak mengubah hak akses, tidak membuat tingkat ketiga, dan seeder tidak mengembalikannya.
4. Template navbar dan ringkas tetap menampilkan anak menu, menandai menu aktif, dan bisa dipakai dengan keyboard saja.
5. Password lemah ditolak di semua jalur, termasuk saat admin membuat user; form edit user dengan password kosong tetap lolos.

---

### Task 1: Password kuat
**Files:** `app/Providers/AppServiceProvider.php`, `app/Livewire/Profile.php`, `app/Livewire/Users/Index.php`, view profil, user, dan reset password, `resources/views/components/ui/input.blade.php`, `resources/js/ui.js`, `lang/id`.
**Produces:** `Password::defaults` (min 8, mixedCase, numbers, symbols, bukan daftar umum yang dicocokkan tanpa angka dan simbol, misalnya "Password1!" ditolak); `<x-ui.input meter>` menampilkan Lemah / Kurang / Kuat beserta syarat yang belum terpenuhi.
- [ ] Test: password lemah ditolak di tiga jalur, kuat diterima, edit user tanpa password tetap lolos; pesan berbahasa Indonesia.
- [ ] Implementasi, perbaiki test lama yang memakai password lemah.

### Task 2: Satu sesi per akun
**Files:** `app/Listeners/RecordAuthActivity.php` (atau listener `Login` di sebelahnya).
- [ ] Test: dua baris sesi milik user A, login → hilang; sesi user B tetap; login gagal tidak menghapus; jalur 2FA.
- [ ] Hapus baris `sessions` milik user pada event `Login`.

### Task 3: Detail user di Sesi login
**Files:** `app/Livewire/Sessions/Index.php`, view-nya.
**Produces:** aksi `detail(int $userId)` (`allow('view')`), modal `user-detail`.
- [ ] Test: isi modal, tanpa hak lihat 403, id tidak ada 404, ID sesi tidak muncul di HTML.
- [ ] Implementasi.

### Task 4: Menu induk
**Files:** `app/Models/Menu.php`, `app/Livewire/Menus/Index.php`, view menu, `tests/Feature/Master/MenuTest.php`.
- [ ] Test: tambah induk; menu bawaan dipindah ke induk baru; `route`/`key` bawaan tetap terkunci; menu tanpa halaman tidak bisa jadi anak; seeder ulang tidak memindahkan kembali.
- [ ] Implementasi tombol, buka kunci `parent_id`.

### Task 5: Beri semua hak
**Files:** `app/Livewire/Roles/Permissions.php`, view-nya.
- [ ] Test: Super Admin mendapat semua; admin terbatas hanya hak miliknya; hapus centang mengosongkan yang boleh ia ubah; tanpa hak ubah 403.
- [ ] Aksi `toggleAll(bool)` yang mengisi matriks di server.

### Task 6: Template layout
**Files:** `app/Support/Brand.php` (atau `Layout`), `app/Livewire/Settings/Appearance.php` dan view, `resources/views/layouts/app.blade.php`, `resources/views/partials/sidebar.blade.php`, partial navbar baru, `README.md`.
**Produces:** setting `layout` (`sidebar|navbar|ringkas|mengambang`), aksi `saveLayout()`.
- [ ] Test: tiap pilihan tersimpan dan halaman 200 memuat menu menurut hak; nilai tak dikenal ditolak dan jatuh ke `sidebar`.
- [ ] Implementasi dan kartu "Template" di Tampilan.
- [ ] Cek browser tiap template di 1280 dan 360 px, termasuk keyboard.

## Verifikasi akhir
`composer test` penuh, `npm run build`, README diperbarui, satu review menyeluruh atas Review Focus.
