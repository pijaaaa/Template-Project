# Fase 1: Design System, Layout, Dark Mode Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Satu design system berbasis token, komponen Blade yang dipakai ulang, layout tamu dan aplikasi, serta mode terang/gelap/ikut sistem tanpa kedipan.

**Architecture:** Warna dan radius disimpan sebagai CSS variable `--ui-*` yang dipetakan ke Tailwind 4; mode gelap hanya mengganti nilai variable, jadi komponen tidak memakai kelas `dark:`. Komponen adalah anonymous Blade component di `components/ui`; interaksi memakai Alpine bawaan Livewire, `<dialog>` native, dan SweetAlert2.

**Tech Stack:** Blade, Livewire 4 (class-based), Alpine.js, Tailwind CSS 4, SweetAlert2, `mallardduck/blade-lucide-icons`, Pest 4.

**Spec:** `PRD.md` (FR-DS-1..4, FR-THEME-3, NFR-3..5) dan `ROADMAP.md` Fase 1.

## Global Constraints

- PHP 8.3. Satu paket baru saja: `mallardduck/blade-lucide-icons` (ikon; dipakai juga untuk ikon menu di Fase 2).
- Halaman dan komponen **tidak menulis warna mentah** (kelas palet Tailwind atau hex). Hanya `resources/css/tokens.css` yang berisi nilai warna.
- Komponen tidak memakai varian `dark:`; mode gelap lewat token.
- Teks antarmuka berbahasa Indonesia, sentence case. Tidak ada label huruf kapital semua, tidak ada gradasi dekoratif.
- Aksesibilitas: bisa dipakai dengan keyboard, fokus terlihat, label terhubung ke input, `prefers-reduced-motion` dihormati, kontras teks minimal 4.5:1.
- Responsif sampai lebar 360px.
- Livewire: komponen class-based di `app/Livewire` dengan view di `resources/views/livewire`.
- Font: Plus Jakarta Sans 400, 500, 600, 700.
- Pengaturan palet oleh admin (FR-THEME-1, 2) dan simpan mode per user **bukan** bagian fase ini (Fase 4 dan Fase 2).
- Commit hanya ke repo git bayangan selama task; repo proyek di-commit dan push setelah fase selesai.

## Arah desain (usulan)

Alat kerja yang tenang: bidang kerja terang, sidebar petrol gelap, satu aksen amber **hanya** untuk penanda menu aktif. Radius kontrol 8px, kartu 12px; garis tipis, bayangan hanya pada lapisan mengambang (drawer, modal). Semua rata kiri.

```
┌────────────┬─────────────────────────────────────┐
│ Template   │ ☰ (ponsel)               [◐ tema]   │
│            ├─────────────────────────────────────┤
│▌Dashboard  │ Judul halaman           [Tombol]    │
│ Komponen   │ deskripsi singkat                   │
│            │ ┌─────────────────────────────────┐ │
│            │ │ kartu / tabel                   │ │
└────────────┴─┴─────────────────────────────────┴─┘

Tamu:  ┌──────────────┬──────────────────────┐
       │ petrol       │                [◐]   │
       │ Nama sistem  │      form (slot)     │
       └──────────────┴──────────────────────┘   panel kiri hilang di ponsel
```

## Review Focus

1. Pindah halaman dengan `wire:navigate` menghapus kelas `dark` di `<html>`: tema harus tetap (Task 4).
2. `localStorage` diblokir atau berisi nilai tidak dikenal: mengikuti sistem, tanpa error JavaScript (Task 4).
3. Error validasi pada `wire:model` bertitik (`form.email`) tampil di bawah field dan terhubung lewat `aria-describedby` (Task 2).
4. Pesan toast atau konfirmasi berisi HTML ditampilkan sebagai teks (Task 5).
5. Nama menu, isi sel tabel, atau nama sistem yang panjang di layar 360px: halaman tidak bergeser horizontal (Task 5).

---

### Task 1: Token, font, Tailwind

**Files:**
- Create: `resources/css/tokens.css`, `tests/Unit/ContrastTest.php`
- Modify: `resources/css/app.css`, `vite.config.js`

**Interfaces:**
- Produces: kelas Tailwind `bg-canvas`, `bg-surface`, `bg-surface-2`, `text-ink`, `text-muted`, `border-line`, `border-line-strong`, `{bg,text}-{primary,secondary,button,sidebar,accent,success,warning,danger}` beserta pasangan `-fg`, `ring-focus`, `rounded-control`, `rounded-card`. Variabel sumber `--ui-<nama>` (Fase 4 menimpanya).

Nilai token (`:root` untuk terang, `.dark` untuk gelap), nama variabel `--ui-<nama>`:

| nama | terang | gelap |
|---|---|---|
| canvas | #F4F6F7 | #0B161B |
| surface | #FFFFFF | #122229 |
| surface-2 | #EBEFF1 | #1A2E37 |
| ink | #14232B | #E6EEF0 |
| muted | #536570 | #9DB1B9 |
| line | #D5DDE1 | #27404A |
| line-strong | #7A8B94 | #65808B |
| primary / primary-fg | #0F6E7A / #FFFFFF | #4FC3D1 / #06252A |
| secondary / secondary-fg | #E1ECEE / #0B4A53 | #1F3A43 / #CDEBEF |
| sidebar / sidebar-fg | #0E2A33 / #C5D8DD | #081216 / #B7CDD3 |
| accent / accent-fg | #E9A23B / #2A1A02 | #F0B35A / #2A1A02 |
| success / success-fg | #1E7A46 / #FFFFFF | #5FCB8B / #062414 |
| warning / warning-fg | #8A5A00 / #FFFFFF | #F0B35A / #2A1A02 |
| danger / danger-fg | #B3261E / #FFFFFF | #FF8A80 / #3B0603 |
| focus | #0F6E7A | #4FC3D1 |

Hanya di `:root`: `--ui-button: var(--ui-primary)`, `--ui-button-fg: var(--ui-primary-fg)`, `--ui-radius-control: .5rem`, `--ui-radius-card: .75rem`.

- [ ] **Step 1: Test kontras** — `tests/Unit/ContrastTest.php` membaca `tokens.css` (path relatif `__DIR__`), mengambil blok `:root` dan `.dark` (gelap = terang ditimpa gelap), menyelesaikan `var()`, lalu menghitung rasio WCAG. Dataset untuk kedua mode:
  - minimal 4.5: `ink` di atas `canvas`, `surface`, `surface-2`; `muted` di atas ketiganya; setiap pasangan `-fg` (primary, secondary, button, sidebar, accent, success, warning, danger); `primary` di atas `surface` dan `canvas`; `success`, `warning`, `danger` di atas `surface`.
  - minimal 3.0: `focus` di atas `canvas` dan `surface`; `line-strong` di atas `surface`; `accent` di atas `sidebar`.
- [ ] **Step 2:** `composer test` → FAIL (`tokens.css` belum ada).
- [ ] **Step 3: `tokens.css` dan `app.css`.** `app.css`: import tailwindcss lalu `tokens.css`; `@custom-variant dark (&:where(.dark, .dark *));`; di `@theme inline` set `--color-*: initial;` (palet bawaan Tailwind dimatikan) lalu petakan `--color-<nama>: var(--ui-<nama>)`, `--radius-control`, `--radius-card`, `--font-sans: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif`. Layer base: `body` memakai `bg-canvas text-ink`; `:focus-visible` outline 2px `--ui-focus` dengan offset 2px; blok `prefers-reduced-motion` mematikan transisi dan animasi. Hapus baris `@source` pagination vendor Laravel.
- [ ] **Step 4:** `vite.config.js`: font `bunny('Plus Jakarta Sans', { weights: [400, 500, 600, 700], optimizedFallbacks: false })`.
- [ ] **Step 5:** `composer test` → PASS; `npm run build` → sukses tanpa peringatan `fontaine`.

---

### Task 2: Komponen form

**Files:**
- Create: `resources/views/components/ui/{button,field,input,select,textarea,checkbox,toggle,file}.blade.php`
- Test: `tests/Feature/Ui/FormComponentsTest.php`

**Interfaces:**
- Consumes: kelas token dari Task 1.
- Produces:
  - `<x-ui.button variant="primary|secondary|danger|ghost" size="sm|md" type="button" href="">` — `primary` memakai token `button`; dengan `href` menjadi `<a>`; jika punya `wire:click` atau `type="submit"` diberi `wire:loading.attr="disabled"`.
  - `<x-ui.field name label hint required id>` — pembungkus: `<label for>`, slot kontrol, hint (`id="{id}-hint"`), pesan error pertama (`id="{id}-error"`).
  - `<x-ui.input name label hint type="text">`, `<x-ui.select name label hint :options="[nilai => label]" placeholder>` (slot dipakai jika `options` kosong), `<x-ui.textarea name label hint rows="4">`, `<x-ui.file name label hint accept>`.
  - `<x-ui.checkbox name label>` dan `<x-ui.toggle name label hint>` (toggle: checkbox dengan `role="switch"`).
  - Semua atribut lain (termasuk `wire:model`) diteruskan ke elemen kontrol. Jika `name` kosong, diambil dari `wire:model`; `id` bawaan = name dengan `.`, `[`, `]` diganti `-`. Saat error: `aria-invalid="true"` dan `aria-describedby` menunjuk id error (dan hint jika ada).

- [ ] **Step 1: Test** (satu `it` per baris, memakai `$this->blade()`)

| Test | Assertion |
|---|---|
| tombol bawaan | `<x-ui.button>Simpan</x-ui.button>` berisi `type="button"`, `bg-button`, `Simpan` |
| tombol tautan | dengan `href="/x"` berisi `<a` dan `href="/x"`, tanpa `type=` |
| tombol submit mati saat loading | `type="submit"` berisi `wire:loading.attr="disabled"` |
| label terhubung | `<x-ui.input name="email" label="Email" />` berisi `for="email"` dan `id="email"` |
| error wire:model bertitik | `withViewErrors(['form.email' => 'Kolom email wajib diisi.'])` + `<x-ui.input label="Email" wire:model="form.email" />` → berisi `id="form-email"`, `aria-invalid="true"`, `aria-describedby="form-email-error"`, pesan error |
| tanpa error | tidak berisi `aria-invalid` |
| hint | `hint="Contoh"` → `aria-describedby` memuat `-hint` |
| select | `:options="['a' => 'Pilihan A']"` merender `<option value="a"` ; dengan `placeholder` ada opsi bernilai kosong |
| nilai di-escape | `value='"><script>'` tidak muncul mentah (`assertDontSee('<script>', false)`) |
| toggle | berisi `type="checkbox"` dan `role="switch"` |
| file | berisi `type="file"` dan `accept` yang diberikan |

- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3:** Tulis komponen. Kontrol berbingkai `border-line-strong`, `rounded-control`, tinggi minimal 40px (target sentuh). Kelas tambahan dari pemakai digabung lewat `$attributes->class()`.
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 3: Komponen tampilan dan pagination

**Files:**
- Create: `resources/views/components/ui/{card,table,badge,alert,page-header,empty-state}.blade.php`, `resources/views/vendor/livewire/tailwind.blade.php`
- Modify: `composer.json`
- Test: `tests/Feature/Ui/DisplayComponentsTest.php`

**Interfaces:**
- Produces:
  - `<x-ui.card title="">` slot utama, slot `actions`.
  - `<x-ui.table>` slot `head` (sel `<th>`) dan slot utama (baris `<tr>`); dibungkus `overflow-x-auto`.
  - `<x-ui.badge variant="neutral|primary|success|warning|danger">`.
  - `<x-ui.alert variant="info|success|warning|danger" title="">` — `role="alert"` untuk `danger`, selain itu `role="status"`; ikon Lucide sesuai variant.
  - `<x-ui.page-header title="" description="">` (`<h1>`), slot `actions`.
  - `<x-ui.empty-state title="" description="" icon="inbox">`, slot `action`.
  - Pagination Livewire (`{{ $items->links() }}`) bergaya token dan berlabel Indonesia.

- [ ] **Step 1:** `composer require mallardduck/blade-lucide-icons` (pemakaian: `<x-lucide-menu />`, dinamis `<x-dynamic-component :component="'lucide-'.$icon" />`).
- [ ] **Step 2: Test**
  - kartu merender title dan slot actions; tanpa title tidak ada elemen heading.
  - tabel berisi `overflow-x-auto`, `<thead`, `<tbody`.
  - alert danger berisi `role="alert"`; info berisi `role="status"`.
  - page-header berisi `<h1`.
  - empty-state merender judul dan `<svg`.
  - pagination: render `LengthAwarePaginator` 30 item, 10 per halaman, lewat view `livewire::tailwind` → berisi teks `Berikutnya` dan `wire:click`.
  - `tidak ada warna mentah di view` — pindai semua `resources/views/**/*.blade.php`; gagal jika cocok dengan regex di bawah, tampilkan nama file.

```php
$rawColor = '/\b(?:bg|text|border|ring|from|to|via|fill|stroke|outline|divide|placeholder|accent|shadow|decoration|caret)-(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose|white|black)(?:-\d{2,3})?\b|#[0-9a-fA-F]{6}\b|\bdark:/';
```

  `welcome.blade.php` dikecualikan sementara; Task 4 menghapus file itu beserta pengecualiannya.
- [ ] **Step 3:** `composer test` → FAIL. Tulis komponen dan view pagination (salin struktur view `livewire::tailwind` bawaan, pertahankan `wire:key` dan aksinya, ganti kelas dan teks).
- [ ] **Step 4:** `composer test` → PASS.

---

### Task 4: Tema dan layout

**Files:**
- Create: `resources/views/layouts/{app,guest}.blade.php`, `resources/views/partials/{head,theme-script,sidebar}.blade.php`, `resources/views/components/ui/{nav-item,theme-switcher}.blade.php`, `resources/views/pages/dashboard.blade.php`
- Modify: `routes/web.php`, `tests/Feature/Ui/DisplayComponentsTest.php` (hapus pengecualian welcome)
- Delete: `resources/views/welcome.blade.php`
- Test: `tests/Feature/Ui/LayoutTest.php`

**Interfaces:**
- Consumes: komponen Task 2 dan 3.
- Produces:
  - `<x-layouts::app title="">` dan `<x-layouts::guest title="">`; layout bawaan Livewire full-page adalah `layouts::app`. Judul tab: `{title} - {config('app.name')}`.
  - JavaScript `window.theme.get(): 'light'|'dark'|'system'` dan `window.theme.set(mode)`; kunci `localStorage` = `theme`.
  - `<x-ui.theme-switcher />`: tiga pilihan radio berlabel "Terang", "Gelap", "Ikuti sistem".
  - `<x-ui.nav-item href icon :active>`: `aria-current="page"` saat aktif, penanda `accent`, teks panjang dipotong (`truncate`).
  - Route `dashboard` = `/`.

- [ ] **Step 1: Test**
  - `/` → `assertOk`, berisi `lang="id"`, `Dashboard`, `<main`.
  - script tema berada sebelum stylesheet: posisi string `window.theme` di HTML lebih kecil daripada posisi `/build/assets/` atau URL Vite.
  - layout memuat `livewire` script walau halaman tanpa komponen Livewire.
  - menu aktif berisi `aria-current="page"`.
  - layout tamu merender slot dan nama aplikasi.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3: `theme-script`** — `<script data-navigate-once>` inline di `<head>` sebelum `@fonts` dan `@vite`. Perilaku: baca `localStorage.theme` dalam `try/catch`; nilai selain `light`/`dark`/`system` dianggap `system`; pasang kelas `dark` dan `style.colorScheme` pada `<html>`; ikuti perubahan `prefers-color-scheme` saat mode `system`; terapkan ulang pada event `livewire:navigated`; `set()` menyimpan (abaikan kegagalan simpan) lalu menerapkan.
- [ ] **Step 4: Layout.** `head` memuat meta, judul, theme-script, `@fonts`, `@vite`, `@livewireStyles`; body diakhiri `@livewireScripts`. App: sidebar tetap mulai breakpoint `lg`; di bawahnya drawer Alpine dengan overlay, `x-trap.noscroll`, tutup dengan Escape, klik overlay, atau saat layar melebar ke `lg`; tombol berlabel `aria-label="Buka menu"`; tautan "Lewati ke konten" ke `<main id="konten">`. Menu: array statis di `partials/sidebar` (Fase 2 menggantinya dengan tabel menu); tautan "Komponen" hanya jika route `komponen` ada **dan** environment `local`/`testing`. Tautan memakai `wire:navigate`.
- [ ] **Step 5:** `composer test` → PASS; `npm run build` sukses.
- [ ] **Step 6: Cek browser** (`composer dev` atau `php artisan serve` dengan hasil build): pilih Gelap, muat ulang → tetap gelap tanpa kedipan; klik tautan menu (`wire:navigate`) → tetap gelap; jalankan `localStorage.setItem('theme','xyz')` lalu muat ulang → mengikuti sistem, console tanpa error; di lebar 360px buka drawer, tekan Escape → tertutup dan fokus kembali; buka drawer lalu lebarkan layar → halaman bisa digulir.

---

### Task 5: Modal, konfirmasi, toast, halaman komponen

**Files:**
- Create: `resources/views/components/ui/modal.blade.php`, `resources/js/ui.js`, `app/Livewire/Showcase.php`, `resources/views/livewire/showcase.blade.php`, `resources/views/pages/{komponen,komponen-tamu}.blade.php`
- Modify: `resources/js/app.js`, `resources/css/app.css`, `routes/web.php`, `README.md`, `ROADMAP.md`
- Test: `tests/Feature/Ui/ShowcaseTest.php`

**Interfaces:**
- Consumes: semua komponen sebelumnya, `window.libs.swal()`.
- Produces:
  - `<x-ui.modal name="" title="">` slot utama dan `footer`; memakai `<dialog>` native. Buka/tutup lewat event window `open-modal` / `close-modal` dengan detail `{ name }` (dari PHP: `$this->dispatch('close-modal', name: 'x')`).
  - `window.ui.confirm({ title, text, confirmText = 'Ya, lanjutkan', cancelText = 'Batal', danger = false }): Promise<boolean>`
  - `window.ui.toast(message, type = 'success')`, juga lewat event `toast` detail `{ message, type }` (dari PHP: `$this->dispatch('toast', message: 'Tersimpan')`).
  - Route `komponen` (`/komponen`) dan `komponen.tamu` (`/komponen/tamu`): 404 di luar environment `local`/`testing`.

- [ ] **Step 1: Test**
  - `/komponen` dan `/komponen/tamu` → `assertOk` pada environment testing.
  - keduanya → 404 setelah `app()->detectEnvironment(fn () => 'production')`, dan `/` tidak lagi menampilkan tautan `Komponen`.
  - `Livewire::test(Showcase::class)->call('save')->assertHasErrors(['form.name' => 'required'])`.
  - setelah `set('form.name', 'Budi')->call('save')` → `assertHasNoErrors()->assertDispatched('toast')`.
  - `Livewire::test(Showcase::class)` pindah halaman 2 (`call('setPage', 2)`) menampilkan baris data ke-11.
- [ ] **Step 2:** `composer test` → FAIL.
- [ ] **Step 3: `ui.js`** memakai SweetAlert2 dengan properti `titleText` dan `text` (jangan `title`/`html`, agar HTML tidak dirender); import dari `app.js` setelah `libs`. Fokus awal konfirmasi berbahaya ada di tombol batal. Di `app.css`, petakan variabel `--swal2-*` (latar, teks, radius, tombol) ke token supaya ikut mode gelap.
- [ ] **Step 4: Modal** — Escape dan tombol tutup menutup; klik latar menutup; judul menjadi `aria-labelledby`.
- [ ] **Step 5: Halaman komponen** menampilkan setiap komponen `x-ui.*` dengan variannya: tombol, semua kontrol form dengan validasi `form.name` wajib, tabel 25 baris data contoh (tanpa database) berpaginasi 10, badge, alert, empty state, modal, konfirmasi, toast, serta satu nama sangat panjang.
- [ ] **Step 6:** README: bagian "Design system" berisi daftar komponen dengan satu contoh pemakaian, cara memanggil konfirmasi/toast, dan aturan warna (hanya token).
- [ ] **Step 7:** `composer test` → PASS; `npm run build` sukses.
- [ ] **Step 8: Cek browser** `/komponen` di mode terang, gelap, ikut sistem, dan lebar 360px (tidak ada scroll horizontal pada halaman); seluruh kontrol dicapai dengan Tab; modal menahan fokus dan tertutup dengan Escape; `ui.toast('<b>x</b>')` menampilkan teks apa adanya; console tanpa error. Centang tugas Fase 1 di `ROADMAP.md`.
