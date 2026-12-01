# Fase 4: Enkripsi File, Identitas Sistem, Tema Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Semua unggahan tersimpan terenkripsi lewat satu layanan, dan admin bisa mengganti nama sistem, logo, serta warna dari antarmuka.

**Architecture:** `FileVault` mengenkripsi isi (libsodium secretstream) dan metadata (AES-256-GCM) dengan kunci terpisah dari `APP_KEY`; file hanya keluar lewat route yang memeriksa hak. Identitas dan warna disimpan di `settings`; warna menjadi CSS variable `--ui-*` yang dihitung agar tetap terbaca.

**Tech Stack:** Laravel 13, Livewire 4 (`WithFileUploads`), ext-sodium, komponen `x-ui.*`, Pest 4.

**Spec:** `PRD.md` FR-ENC-1..6, FR-ID-1..2, FR-THEME-1..2, FR-LOG-4..5, NFR-1; `ROADMAP.md` Fase 4.

## Global Constraints

- PHP 8.3 dengan `ext-sodium`. **Tidak ada paket baru.**
- Kunci file: `storage/app/keys/file.key`, tidak pernah masuk git, tidak pernah ditimpa, tidak pernah tampil di log, layar, atau pesan error.
- Modul tidak menyimpan unggahan langsung; hanya lewat `FileVault`.
- Nama asli, path, dan tipe file terenkripsi di database. Tipe ditentukan server dari isi file, bukan dari klien.
- File keluar hanya lewat route yang memeriksa hak (kecuali logo), dengan `X-Content-Type-Options: nosniff`.
- Logo: PNG, JPG, atau WebP berdasarkan isi (SVG ditolak), maksimal 1 MB dan 2000×2000 px.
- Nilai warna dari pengguna hanya diterima dalam bentuk `#RRGGBB`.
- Test tidak menyentuh kunci asli maupun disk asli (kunci di folder sementara, `Storage::fake`).
- UI memakai `x-ui.*` dan token; teks Indonesia; 360px; keyboard. Otorisasi di route dan di setiap method Livewire.
- Commit hanya ke repo git bayangan selama task; repo proyek di-commit dan push setelah fase selesai.

## Keputusan yang diusulkan (belum ada di PRD)

- Hak membuka file mengikuti hak **lihat** menu pemilik file. Modul yang butuh aturan per data membuat route sendiri yang memanggil `FileVault`.
- Unduhan selalu sebagai lampiran, kecuali gambar PNG/JPG/WebP yang boleh tampil di browser.
- `composer setup` membuat kunci bila belum ada.
- Menu baru "Pengaturan > Tampilan" hanya untuk Super Admin sampai diberikan lewat matriks role.
- Warna yang bisa diatur: utama, sekunder, tombol, sidebar, penanda menu aktif, dan bentuk sudut (tajam, sedang, bulat). Warna netral (latar, teks, garis) dan warna status tetap.
- Satu pilihan warna untuk dua mode: mode gelap diturunkan otomatis. Bila warna pilihan kurang terbaca, sistem menggeser terang-gelapnya dan memberi tahu admin.

## Review Focus

1. File di disk diubah atau terpotong: error jelas, tidak pernah ada isi sebagian yang dikirim sebagai file utuh (Task 1).
2. Penyimpanan gagal di tengah jalan: tidak ada file polos sementara atau file terenkripsi yatim yang tertinggal (Task 1).
3. File HTML atau SVG yang dinamai `.png` ditolak sebagai logo, dan unduhan berjenis lain tidak pernah dijalankan browser (Task 1, 2).
4. Kunci hilang atau salah: halaman login dan aplikasi tetap tampil (tanpa logo), pesan error tidak membocorkan path atau kunci (Task 1, 2).
5. Nilai warna buatan tidak bisa menyisipkan CSS/HTML, dan warna ekstrem (putih, hitam, kuning) tetap terbaca di dua mode (Task 3).

---

### Task 1: Kunci dan FileVault

**Files:**
- Create: `app/Services/FileVault.php`, `app/Models/StoredFile.php`, `app/Casts/VaultEncrypted.php`, `app/Http/Controllers/FileController.php`, migrasi `create_files_table`, `config/files.php`, `tests/Feature/Files/{KeyTest,FileVaultTest,FileRouteTest}.php`
- Modify: `routes/{console,web}.php`, `composer.json`, `tests/TestCase.php`

**Interfaces — Produces:**
- `config('files.key_path')` (bawaan `storage_path('app/keys/file.key')`); command `files:key {--if-missing}`.
- Tabel `files`: `uuid` unik; `name`, `path`, `mime` text (terenkripsi); `size` bigint; `module` (60); `is_public` bool; `uploaded_by` nullable; timestamps. Model `StoredFile` (`LogsActivity`, `activityModule()` = kolom `module`; label = uuid, bukan nama asli).
- `FileVault::store(\Illuminate\Http\UploadedFile $file, string $module, bool $public = false): StoredFile` — menghapus file sumber setelah berhasil **atau** gagal.
- `FileVault::contents(StoredFile $file): string`, `FileVault::stream(StoredFile $file, $output): void`, `FileVault::delete(StoredFile $file): void` — gagal dekripsi melempar `App\Exceptions\VaultException`.
- Route `files.show` `GET /files/{file:uuid}` (login dan aktif, di luar pencatat halaman): 403 tanpa hak lihat `module`; dicatat sebagai `download`.

- [ ] **Step 1: Test**
  - command membuat kunci 32 byte, menolak menimpa, `--if-missing` diam bila sudah ada; keluaran tidak memuat isi kunci.
  - simpan lalu baca: isi identik untuk file kosong, 1 byte, tepat 64 KB, dan 200 KB; isi di disk tidak memuat teks asli; kolom database tidak memuat nama, path, atau mime asli; mime mengikuti isi walau ekstensi lain.
  - ciphertext diubah satu byte, dipotong pada batas potongan, atau diberi kunci lain → `VaultException`, tanpa keluaran sebagian dari route.
  - sumber dihapus setelah berhasil; bila penyimpanan database gagal, tidak ada file sumber maupun file vault yang tersisa.
  - `delete` menghapus baris dan file.
  - route: tamu → login; tanpa hak → 403; dengan hak → isi benar, `Content-Disposition` attachment (inline hanya gambar), `nosniff`, nama file asli; tercatat satu `download` tanpa nama asli di log selain di deskripsi unduhan; tidak tercatat `viewed`.
  - tanpa kunci → `VaultException` yang pesannya tidak memuat path.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Subkunci isi dan metadata diturunkan dari kunci utama (`hash_hkdf`). Isi: secretstream xchacha20poly1305 per potongan 64 KB, potongan terakhir bertanda `FINAL`; dekripsi memverifikasi seluruh file ke file sementara sebelum mengirim. Disk `local`, folder `vault/`, nama acak. `composer setup` menjalankan `files:key --if-missing`.
- [ ] **Step 4:** `composer test` → PASS; `php artisan files:key --if-missing` di lokal.

---

### Task 2: Identitas sistem, logo, unggahan sementara

**Files:**
- Create: `app/Livewire/Settings/Appearance.php`, view-nya, `app/Support/Brand.php`, `tests/Feature/Settings/IdentityTest.php`
- Modify: `routes/{web,console}.php`, `app/Providers/AppServiceProvider.php`, `database/seeders/MenuSeeder.php`, `resources/views/layouts/{app,guest}.blade.php`, `resources/views/partials/{head,sidebar}.blade.php`, test seeder/menu

**Interfaces — Consumes:** `FileVault`. **Produces:**
- Menu sistem `settings` "Pengaturan" (grup, ikon `settings`) dan `appearance` "Tampilan" (`settings.appearance`, `/pengaturan/tampilan`, ikon `palette`).
- Setting `app_name` dan `logo_file` (uuid). `Brand::logoUrl(): ?string`.
- `app.name` dan nama pengirim email ditimpa `app_name` saat boot, aman bila database belum ada.
- Route publik `brand.logo` `GET /logo`: hanya file logo aktif; 404 bila tidak ada atau tidak bisa didekripsi.
- Command `files:clean-temp` menghapus unggahan sementara Livewire berumur lebih dari 1 jam; dijadwalkan tiap jam.

- [ ] **Step 1: Test**
  - hanya `view`: `saveIdentity` dan `removeLogo` → 403; tanpa hak halaman → 403.
  - nama wajib, maksimal 60; tersimpan lalu tampil di judul tab, sidebar, halaman login, dan nama pengirim email.
  - logo: PNG/JPG/WebP diterima dan tersimpan terenkripsi; SVG, HTML bernama `.png`, lebih dari 1 MB, dan lebih dari 2000 px ditolak; unggahan sementara tidak tersisa setelah simpan.
  - ganti logo menghapus file lama; hapus logo kembali ke tampilan nama.
  - `/logo` tanpa login mengembalikan byte asli dengan tipe benar dan `nosniff`; kunci hilang → 404 dan halaman login tetap 200.
  - aplikasi bisa boot saat tabel `settings` belum ada.
  - command pembersih menghapus yang lama, menyisakan yang baru.
  - seeder menambah menu pada instalasi lama, tanpa hak bawaan untuk Admin.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Unggahan memakai `x-ui.file` dengan penanda sedang mengunggah dan pratinjau setelah tersimpan. URL logo memuat uuid agar cache browser diganti saat logo berubah.
- [ ] **Step 4:** `composer test` → PASS; `npm run build` sukses.

---

### Task 3: Palet dan warna kustom

**Files:**
- Create: `app/Support/Palette.php`, `resources/views/partials/theme-vars.blade.php`, `tests/Feature/Settings/ThemeTest.php`, `tests/Unit/PaletteTest.php`
- Modify: `app/Livewire/Settings/Appearance.php` dan view-nya, `resources/css/tokens.css`, `resources/views/partials/head.blade.php`, `tests/Unit/ContrastTest.php`

**Interfaces — Produces:**
- `Palette::PRESETS` (nama → `primary`, `secondary`, `button`, `sidebar`, `accent`), preset pertama sama dengan `tokens.css`; `Palette::RADII` (`tajam`, `sedang`, `bulat`).
- `Palette::tokens(array $theme, string $mode): array<string,string>` (hanya variabel yang diganti, termasuk `-fg` dan `focus`); `Palette::contrast(string $a, string $b): float` (dipakai juga oleh `ContrastTest`).
- Setting `theme` (array tervalidasi); method `applyPreset(string $name)`, `saveTheme()`, `resetTheme()`.

- [ ] **Step 1: Test**
  - untuk warna ekstrem (`#FFFFFF`, `#000000`, `#FFFF00`, `#FF0000`, `#00FF00`, `#808080`, `#0000FF`) di semua isian dan kedua mode: setiap `-fg` ≥ 4.5; `primary` di atas `surface` dan `canvas` ≥ 4.5; `focus` ≥ 3 di atas keduanya; `button` ≥ 3 di atas `surface`; `accent` ≥ 3 di atas `sidebar`.
  - warna yang sudah terbaca tidak diubah.
  - nilai selain `#RRGGBB` (termasuk `red`, `#fff`, `#000000;}</style><script>`) ditolak validasi dan diabaikan bila ada di database; halaman tidak memuatnya.
  - tanpa tema tersimpan tidak ada blok `<style>` tambahan; setelah simpan, halaman (termasuk login) memuat variabel terang dan gelap sesudah stylesheet; reset menghapusnya.
  - preset tidak dikenal dan aksi tanpa hak `update` ditolak.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Implementasi. Blok variabel memakai selector `html:root` dan `html.dark` agar menang atas `tokens.css` juga saat `vite dev`. `tokens.css` menambah selector `.light` pada blok `:root` agar pratinjau terang dan gelap bisa tampil berdampingan. Halaman memuat pilihan preset, input warna berlabel dengan kode hex, pratinjau langsung dua mode, catatan bila warna disesuaikan, tombol simpan dan kembalikan ke bawaan.
- [ ] **Step 4:** `composer test` → PASS; `npm run build` sukses.

---

### Task 4: Dokumentasi dan verifikasi

**Files:**
- Modify: `README.md`, `ROADMAP.md`

- [ ] **Step 1:** README: membuat dan **mencadangkan** kunci (hilang = file tidak bisa dibuka selamanya; backup database tanpa kunci tidak cukup), kunci berbeda per lingkungan, cara modul menyimpan dan membagikan file lewat `FileVault`, cara menambah token warna.
- [ ] **Step 2: Cek browser:** unggah logo, lihat di login dan sidebar; periksa file di `storage/app/private/vault` tidak terbaca; ganti preset dan warna kustom, cek terang, gelap, halaman login, dan 360px; ganti nama sistem; tanpa error console. Centang tugas Fase 4 di `ROADMAP.md`.
