# Ikon Tab dan Tata Letak Dua Kolom Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ikon tab browser bisa diunggah dari halaman Tampilan, dan halaman pengaturan yang isinya sedikit memakai dua kolom di layar lebar sehingga tidak kosong di kanan.

**Architecture:** Ikon tab disimpan seperti logo (`FileVault`, terenkripsi, publik lewat route sendiri) dengan setting `favicon_file`; bila kosong dipakai logo. Judul tab sudah memakai Nama sistem (`partials/head`), jadi tidak berubah. Tata letak: satu komponen Blade `x-ui.columns` (grid satu kolom, dua kolom mulai lebar `xl`) dipakai halaman pengaturan; halaman tabel tidak berubah.

**Tech Stack:** Laravel 13, Livewire 4, Tailwind 4, Pest 4. Tidak ada paket baru.

**Spec:** Permintaan pemilik 2 Desember 2026 (logo dan nama pada tab browser diatur dari sistem; tata letak halaman yang isinya sedikit dirapikan). Pilihan pemilik: ikon diunggah **terpisah**; tata letak **kartu dua kolom**. `PRD.md` FR-ID-1..2, FR-DS, NFR-3..5.

## Global Constraints

- PHP 8.3. **Tidak ada paket baru.**
- Ikon: hanya PNG, JPG, atau WebP (SVG ditolak), diperiksa dari isi file; maksimal 512 KB dan 512 x 512 piksel; disimpan lewat `FileVault`; file lama dihapus saat diganti atau dihapus.
- UI memakai `x-ui.*` dan token (tanpa warna mentah dan varian `dark:`); teks Indonesia; 360px; keyboard; urutan Tab mengikuti urutan baca.
- Halaman tidak boleh punya gulir mendatar di lebar 360, 1024, 1280, dan 1920 px.
- Menambah aksi Livewire berarti `allow()` di awalnya (`tests/Feature/Security` menjaga). Unggahan tetap lewat `_startUpload` yang sudah dijaga di `Appearance`.
- Commit hanya ke repo git bayangan selama task; repo proyek di-commit dan push hanya bila pemilik meminta.

## Keputusan yang diusulkan (belum ada di permintaan)

- Judul tab tidak diberi kolom terpisah: memakai Nama sistem seperti sekarang.
- Ikon kosong berarti memakai logo; logo kosong berarti ikon bawaan browser.
- Dua kolom hanya di lebar `xl` (1280 px) ke atas; di bawahnya satu kolom seperti sekarang. Batas lebar `max-w-3xl` pada halaman pengaturan dihapus.
- Halaman tabel atau daftar (User, Role, Menu, Log, Sesi, hak akses role, dashboard) tidak diubah.
- Susunan per halaman: Tampilan = [Identitas sistem | Ikon tab] lalu Warna selebar penuh; Profil = [Nama | Email] [Password | 2FA] lalu Tampilan; Notifikasi = [Email notifikasi | Email uji]; Keamanan = [Captcha | Batas login] satu form; Maintenance = [Mode maintenance | Cara kerja dan darurat]; Go-live = Target selebar penuh lalu [Pemeriksaan otomatis | Item manual]; Environment = kolom kiri [Aplikasi, Database], kolom kanan [Email], lalu Riwayat selebar penuh; Backup = tabel penuh lalu [Konfirmasi password | Jadwal].

## Review Focus

1. Ikon: file palsu (HTML bernama .png, SVG, GIF), terlalu besar, atau terlalu lebar ditolak; yang tersimpan terenkripsi; file lama terhapus; route publik hanya menyajikan ikon yang aktif dengan `nosniff` dan tidak membuka file lain (Task 1).
2. Unggah ikon tanpa hak ubah Tampilan ditolak, termasuk lewat `_startUpload` langsung (Task 1).
3. Tag ikon di `<head>` muncul di semua layout (aplikasi, tamu, pemeliharaan) dan tidak menambah query atau dekripsi per halaman (Task 1).
4. Pemindahan markup tidak mengubah `wire:model`, `wire:submit`, `wire:click`, atau pengosongan rahasia di halaman Environment; semua test halaman lama tetap lolos (Task 2).
5. Tidak ada gulir mendatar atau input tanpa label di lebar 360/1024/1280/1920 px, dan kartu tidak tumpang tindih saat satu kolom (Task 2).

---

### Task 1: Ikon tab

**Files:**
- Create: `tests/Feature/Settings/FaviconTest.php`
- Modify: `app/Support/Brand.php`, `app/Http/Controllers/LogoController.php`, `routes/web.php`, `resources/views/partials/head.blade.php`, `app/Livewire/Settings/Appearance.php`, `resources/views/livewire/settings/appearance.blade.php`, `README.md`

**Interfaces — Produces:**
- Setting `favicon_file` (uuid `StoredFile`, modul `appearance`, publik).
- `Brand::favicon(): ?StoredFile` dan `Brand::faviconUrl(): ?string` (tanpa query atau dekripsi; URL ikon bila ada, kalau tidak URL logo, kalau tidak null).
- Route publik `GET /favicon` bernama `brand.favicon` (tanpa grup web, seperti `/logo`); `LogoController::favicon()` memakai satu pelayan bersama dengan logo.
- `Appearance`: properti `$favicon`, aksi `saveFavicon()` dan `removeFavicon()`; penyimpanan dan penghapusan file logo dan ikon memakai satu helper pribadi (bukan salinan kode).

- [ ] **Step 1: Test** — meniru `IdentityTest` untuk ikon: tersimpan terenkripsi dan tanpa unggahan sementara tersisa; ditolak (SVG, HTML bernama png, gif, >512 KB, >512 px); mengganti menghapus file lama; hapus mengembalikan ke logo lalu ke tanpa ikon; `/favicon` 404 tanpa ikon dan 200 dengan `nosniff` bila ada; `<head>` memuat `rel="icon"` ke `/favicon?v=` bila ada ikon, ke `/logo?v=` bila hanya logo, dan tidak memuat apa pun bila keduanya kosong, di halaman login dan halaman aplikasi; tanpa hak ubah semua aksi 403; logo yang sudah ada tetap berfungsi.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi dan kartu "Ikon tab" (gambar saat ini, unggah, hapus) di Tampilan.
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 2: Tata letak dua kolom

**Files:**
- Create: `resources/views/components/ui/columns.blade.php`
- Modify: view halaman Tampilan, Profil (dan `two-factor` bila perlu), Notifikasi, Keamanan, Maintenance, Go-live, Environment, Backup di `resources/views/livewire/`; `README.md` (tabel komponen)

**Interfaces — Consumes:** Task 1 (kartu Ikon tab di Tampilan). **Produces:** `<x-ui.columns>` (`grid items-start gap-6 xl:grid-cols-2`, menerima atribut tambahan; anak yang perlu selebar penuh memakai `xl:col-span-2`).

- [ ] **Step 1:** Komponen `x-ui.columns`; test tampilan memastikan halaman-halaman di atas tetap 200 dan memuat komponennya, dan tidak lagi memakai `max-w-3xl`/`max-w-2xl` pada akar halaman.
- [ ] **Step 2:** Susun ulang tiap halaman sesuai "Keputusan yang diusulkan". Tidak mengubah teks, aksi, atau nama properti.
- [ ] **Step 3:** `composer test` → PASS; `npm run build` sukses.
- [ ] **Step 4: Cek browser** (oleh pengendali): tiap halaman di 1920, 1280, 1024, dan 360 px; tanpa gulir mendatar, tanpa input tanpa label, tanpa error console; tangkapan layar halaman utama.

---

## Review akhir

Satu reviewer (model terkuat) memeriksa kedua task dengan Review Focus di atas, lalu perbaikan Critical dan Important sebelum selesai.
