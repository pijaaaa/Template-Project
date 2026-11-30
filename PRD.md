# PRD: Template Dasar Laravel 13

Versi 1.0 (draft, menunggu persetujuan) | 30 November 2026 | Pemilik: Firja
Sumber: "Brief Template Final Project Firja & Fikri" (20 poin) dan jawaban klarifikasi.

Dokumen ini ditulis agar bisa dibaca dan dikerjakan AI agent. Setiap requirement punya ID (FR-xx, NFR-xx) yang dirujuk di `ROADMAP.md`. Tanda **(usulan)** berarti keputusan itu tidak ada di brief maupun jawaban klarifikasi, jadi boleh dikoreksi.

---

## 1. Ringkasan

Template aplikasi web dasar yang dipakai ulang untuk proyek-proyek berikutnya. Isinya fungsi yang hampir selalu dibutuhkan: login yang aman, hak akses, master data, tema, log aktivitas, backup, dan pengaturan sistem. Fitur bisnis ditambahkan oleh proyek turunan.

### Tujuan
1. Proyek baru bisa mulai dari template ini lalu menambah modul tanpa mengubah fondasinya.
2. Semua pengaturan operasional (tema, email, maintenance, captcha, lockout, `.env`) bisa diubah dari sistem tanpa membuka kode.
3. Tampilan dibangun dari satu design system dengan komponen yang dipakai ulang.
4. Aksi pengguna terlacak dan file yang diunggah tersimpan terenkripsi.

### Bukan tujuan (v1)
Registrasi publik, paksa logout sesi, restore database dari sistem, otomasi deploy, multi-bahasa, multi-tenant, penyimpanan cloud (S3), REST API.

---

## 2. Keputusan teknis

| Area | Keputusan |
|---|---|
| Framework | Laravel 13, PHP 8.3 |
| UI | Blade + Livewire 4 + Alpine.js + Tailwind CSS 4 (Vite) |
| Auth | Laravel Fortify (login, 2FA TOTP, reset password) |
| Database | MySQL 8.4 (InnoDB) |
| Session / queue / cache | Driver `database` (tanpa Redis) **(usulan)** |
| Captcha | `mews/captcha` (gambar lokal, butuh ext-gd) |
| Browser/OS dari user agent | `matomo/device-detector` **(usulan)** |
| Backup | Command sendiri yang memanggil `mysqldump` |
| Log aktivitas | Dibuat sendiri (trait model + middleware) |
| Library proyek mendatang | Chart.js, `maatwebsite/excel`, `barryvdh/laravel-dompdf`, SweetAlert2, Tom Select, Flatpickr |
| Testing | Pest **(usulan)** |
| Email lokal | Mailpit (bawaan Laragon) |
| Bahasa tampilan | Indonesia |
| Lingkungan | Lokal (Laragon) dulu. Server staging/production belum ditentukan |

Catatan pemilihan paket (dicek 30 November 2026):
- `spatie/laravel-backup` dan `spatie/laravel-activitylog` versi terbaru butuh PHP 8.4, jadi tidak dipakai.
- ApexCharts diganti Chart.js (MIT). Lisensi ApexCharts tidak lagi gratis untuk organisasi berpendapatan 2 juta USD ke atas, padahal template ini dipakai untuk proyek apa saja.

### Pendekatan yang dipertimbangkan

| Keputusan | Pilihan | Dipilih | Alasan |
|---|---|---|---|
| UI | Blade+Livewire / Inertia+React / Blade biasa | Blade+Livewire | Satu proyek Laravel, komponen mudah dipakai ulang |
| RBAC | Matriks per menu (model TLHP) / enum `modul.aksi` / paket pihak ketiga | Matriks per menu, role di database | Sama dengan template sebelumnya dan role bisa dibuat dari sistem |

---

## 3. Peran dan hak akses

Role disimpan di database. Satu user punya satu role. Hak akses per menu: **lihat, tambah, ubah, hapus**, dengan pengaturan khusus per user yang menimpa hak role.

Seed awal **(usulan)**:

| Role | Akses |
|---|---|
| Super Admin | Semua, tidak bisa dibatasi atau dihapus |
| Admin | Master data dan log; diatur lewat matriks |
| User | Dashboard dan profil sendiri |

Aturan:
- Otorisasi diperiksa di server (Gate/Policy), termasuk di setiap aksi Livewire. Menyembunyikan tombol bukan kontrol keamanan.
- User tidak boleh memberi role atau hak yang lebih tinggi dari miliknya sendiri.
- Super Admin aktif terakhir tidak bisa dihapus, dinonaktifkan, atau diganti rolenya.
- Editor `.env`, mode maintenance, dan backup khusus Super Admin **(usulan)**.

---

## 4. Requirement fungsional

### 4.1 RBAC dan master data (FR-RBAC, FR-MD)
- FR-RBAC-1: Matriks hak akses role × menu (lihat/tambah/ubah/hapus).
- FR-RBAC-2: Override per user. Nilai kosong berarti mengikuti role. Tanpa hak lihat, hak lain tidak berlaku.
- FR-RBAC-3: Sidebar hanya menampilkan menu yang boleh dilihat; akses URL langsung ditolak (403).
- FR-MD-1: **User**: tambah, ubah, nonaktifkan, hapus, cari, paginasi. Akun dibuat admin beserta password awal; tidak ada registrasi publik.
- FR-MD-2: **Role**: tambah, ubah, hapus (ditolak jika masih dipakai), opsi "wajib 2FA".
- FR-MD-3: **Menu**: nama, ikon, induk, route, urutan, tampil/sembunyi. Maksimal 2 tingkat. Route dipilih dari route yang sudah ada di kode. Menu bawaan sistem tidak bisa dihapus.
- FR-MD-4: Urutan menu diatur dengan drag and drop (`wire:sort`).
- FR-MD-5: Halaman profil: ubah nama, password, 2FA, dan mode tampilan **(usulan)**.

### 4.2 Design system dan tema (FR-DS, FR-THEME)
- FR-DS-1: Token desain (warna, radius, font, jarak) sebagai CSS variable yang dipakai Tailwind.
- FR-DS-2: Komponen Blade: button, input, select, textarea, checkbox/toggle, form field, card, table, pagination, modal, konfirmasi, alert/toast, badge, page header, empty state, upload file.
- FR-DS-3: Halaman tidak menulis warna mentah; semua lewat komponen dan token.
- FR-DS-4: Satu halaman contoh komponen untuk referensi proyek turunan **(usulan)**.
- FR-THEME-1: Admin memilih palet siap pakai atau mengatur warna sendiri: primary, secondary, tombol, sidebar, dan token lain dari design system. Ada pratinjau dan tombol reset ke bawaan.
- FR-THEME-2: Warna teks di atas warna pilihan dihitung otomatis agar tetap terbaca.
- FR-THEME-3: Setiap user memilih **terang, gelap, atau ikut sistem**. Tersimpan per user; halaman login mengikuti pilihan di browser. Tidak ada kedipan tema saat halaman dimuat.

### 4.3 Identitas sistem (FR-ID)
- FR-ID-1: Ubah nama sistem dan logo; tampil di login, sidebar, judul tab, dan email.
- FR-ID-2: Logo hanya PNG/JPG/WebP (SVG ditolak), ukuran dibatasi, disimpan terenkripsi.

### 4.4 Autentikasi dan keamanan login (FR-AUTH)
- FR-AUTH-1: Login email + password; user nonaktif ditolak.
- FR-AUTH-2: Captcha di halaman login, bisa dimatikan dari pengaturan.
- FR-AUTH-3: Jumlah maksimal gagal login dan lama kunci (menit) bisa diatur. Setelah batas terlampaui, akun tidak bisa login selama waktu tersebut. Login berhasil mereset hitungan.
- FR-AUTH-4: Pembatasan per IP untuk percobaan ke email yang tidak terdaftar; pesan error tidak membocorkan apakah email terdaftar.
- FR-AUTH-5: Lupa password lewat link email (butuh SMTP), dengan masa berlaku.
- FR-AUTH-6: 2FA TOTP (Google Authenticator) dengan QR, konfirmasi kode, dan kode cadangan sekali pakai.
- FR-AUTH-7: 2FA opsional per user dan bisa diwajibkan per role; user yang wajib diarahkan ke setup sebelum bisa memakai sistem.
- FR-AUTH-8: Super Admin bisa mereset 2FA user lain yang kehilangan perangkat.

### 4.5 Sesi (FR-SES)
- FR-SES-1: Daftar semua sesi: user, terakhir login, aktivitas terakhir, browser, OS, alamat IP.
- FR-SES-2: Ringkasan jumlah sesi aktif dan jumlah gagal login, total dan per user.
- FR-SES-3: Riwayat login berhasil, gagal, dan logout disimpan permanen (tabel sesi sendiri tidak menyimpan riwayat).
- Tidak ada tombol paksa logout.

### 4.6 Log aktivitas (FR-LOG)
- FR-LOG-1: Setiap entri menyimpan: **siapa** (user), **apa** (aksi dan objek), **bagaimana** (metode HTTP, user agent), **kapan**, **di mana** (modul, URL), dan **alamat IP**.
- FR-LOG-2: Perubahan data menyimpan nilai **sebelum** dan **sesudah** (hanya field yang berubah). Tambah menyimpan sesudah; hapus menyimpan sebelum.
- FR-LOG-3: Setiap halaman yang dibuka user dicatat.
- FR-LOG-4: Login, gagal login, logout, perubahan hak akses, pengaturan, `.env`, unduh backup, dan unduh file dicatat.
- FR-LOG-5: Password, secret 2FA, kode cadangan, token, dan nilai rahasia `.env` selalu disamarkan.
- FR-LOG-6: Log hanya bisa dibaca; ada filter user, aksi, modul, IP, rentang tanggal, dan tampilan perbandingan sebelum/sesudah.

### 4.7 Enkripsi file (FR-ENC)
- FR-ENC-1: Semua unggahan lewat satu layanan `FileVault`. Modul tidak boleh menyimpan file langsung.
- FR-ENC-2: Isi file dienkripsi (libsodium secretstream, per potongan, agar file besar tidak membebani memori).
- FR-ENC-3: Nama asli, path, dan tipe file di database dienkripsi (AES-256-GCM). Akibatnya kolom ini tidak bisa dicari lewat query.
- FR-ENC-4: File tersimpan di disk privat dan hanya didekripsi lewat route yang memeriksa hak akses (logo boleh publik).
- FR-ENC-5: Kunci enkripsi terpisah dari `APP_KEY`, disimpan di `storage/app/keys/`, masuk `.gitignore`. **Tidak pernah masuk git.** Setiap lingkungan membuat kuncinya sendiri lewat command artisan, yang menolak menimpa kunci yang sudah ada.
- FR-ENC-6: File sementara (termasuk unggahan sementara Livewire) yang belum terenkripsi dihapus segera setelah diproses, dan sisanya dibersihkan terjadwal.

### 4.8 Notifikasi email (FR-MAIL)
- FR-MAIL-1: Saklar global untuk seluruh sistem.
- FR-MAIL-2: Saklar per modul. Email terkirim hanya jika global dan modulnya sama-sama aktif.
- FR-MAIL-3: Notifikasi bawaan **(usulan)**: Akun (akun baru), Keamanan (akun terkunci, password diubah), Backup (berhasil/gagal).
- FR-MAIL-4: Email reset password dan email uji SMTP tetap terkirim walau notifikasi dimatikan.
- FR-MAIL-5: Modul baru cukup mendaftarkan dirinya agar muncul di pengaturan.

### 4.9 Mode maintenance (FR-MNT)
- FR-MNT-1: Bisa dinyalakan/dimatikan dari sistem.
- FR-MNT-2: Saat aktif, semua halaman selain login menampilkan "Sistem sedang dalam pemeliharaan" (HTTP 503) untuk selain Super Admin, termasuk sesi yang sudah login.
- FR-MNT-3: Percobaan login selain Super Admin ditolak. 2FA dan reset password Super Admin tetap berjalan.
- FR-MNT-4: Super Admin melihat penanda bahwa mode maintenance sedang aktif.

### 4.10 Backup database (FR-BKP)
- FR-BKP-1: Backup penuh (struktur, data, routine, trigger, event) menjadi `.sql.gz`.
- FR-BKP-2: Manual dari sistem dan terjadwal (mati/harian/mingguan, jam bisa diatur).
- FR-BKP-3: Daftar backup: waktu, ukuran, status, pembuat; unduh dan hapus.
- FR-BKP-4: Simpan N backup terakhir, N bisa diatur **(usulan)**.
- FR-BKP-5: Lokasi `mysqldump` bisa diatur. Password database tidak lewat argumen command.
- FR-BKP-6: Restore dilakukan manual; langkahnya ditulis di README. File upload dan kunci enkripsi tidak termasuk backup.

### 4.11 Pengaturan `.env` (FR-ENV)
- FR-ENV-1: Khusus Super Admin, wajib konfirmasi password ulang.
- FR-ENV-2: Hanya key dalam daftar putih: aplikasi (`APP_ENV`, `APP_DEBUG`, `APP_URL`), database (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), SMTP (`MAIL_*`). `APP_KEY` tidak bisa dilihat atau diubah.
- FR-ENV-3: Nilai rahasia disamarkan; nilai yang mengandung baris baru ditolak.
- FR-ENV-4: Sebelum disimpan, koneksi database baru diuji (termasuk memastikan tabel aplikasi ada) dan SMTP bisa diuji dengan kirim email.
- FR-ENV-5: Setiap perubahan membuat snapshot `.env` (di luar folder publik, di luar git). Jika pemeriksaan setelah simpan gagal, snapshot otomatis dikembalikan.
- FR-ENV-6: Riwayat snapshot dengan tombol rollback dari sistem.
- FR-ENV-7: Script darurat PHP murni (`scripts/env-rollback.php`) untuk rollback dari terminal saat aplikasi tidak bisa boot.
- FR-ENV-8: Setelah perubahan, cache konfigurasi diperbarui dan queue worker di-restart. Mengganti database membuat semua user harus login ulang.

### 4.12 Go-live checklist (FR-LIVE)
- FR-LIVE-1: Halaman wizard dengan pilihan target **staging** atau **production**.
- FR-LIVE-2: Pemeriksaan otomatis: `APP_ENV` sesuai target, debug mati, URL HTTPS, database terhubung dan migrasi lengkap, SMTP terkirim, scheduler dan queue worker hidup, backup terbaru ada, folder storage bisa ditulis, kunci enkripsi ada dan tidak terlacak git, password bawaan sudah diganti, 2FA Super Admin aktif, captcha aktif, mode maintenance mati.
- FR-LIVE-3: Setiap item berstatus lolos, peringatan, atau gagal, disertai cara memperbaiki. Tingkat keparahan staging boleh lebih longgar.
- FR-LIVE-4: Item manual (misalnya DNS, sertifikat, cadangan kunci enkripsi) dicentang dengan catatan siapa dan kapan.

---

## 5. Requirement non-fungsional

- NFR-1 **Keamanan**: CSRF, hashing password bawaan Laravel, validasi di server, cookie sesi aman di HTTPS, tidak ada rahasia di git atau di log.
- NFR-2 **Reusable**: menambah modul cukup route, komponen Livewire, dan entri menu. Panduannya ditulis di README.
- NFR-3 **Sedikit kode**: pola yang muncul dua kali dijadikan komponen atau trait.
- NFR-4 **Aksesibilitas**: bisa dipakai dengan keyboard, label form benar, kontras terbaca di mode terang dan gelap.
- NFR-5 **Responsif**: bisa dipakai di layar ponsel.
- NFR-6 **Kinerja**: daftar selalu berpaginasi; tabel log diberi index; hak akses dan pengaturan di-cache.
- NFR-7 **Pengujian**: setiap aturan keamanan (RBAC, lockout, maintenance, enkripsi, rollback `.env`, backup) punya test otomatis.

---

## 6. Data utama

`users`, `roles`, `menus`, `role_menu_permissions`, `user_menu_permissions`, `settings`, `files`, `activity_logs`, `login_histories`, `sessions`, `backups`, `golive_checks`.

---

## 7. Pemetaan brief

| Brief | Requirement | Brief | Requirement |
|---|---|---|---|
| 1 RBAC | FR-RBAC | 11 Captcha | FR-AUTH-2 |
| 2 Design system | FR-DS | 12 Enkripsi file | FR-ENC |
| 3 Tema, dark mode | FR-THEME | 13 Maintenance | FR-MNT |
| 4 Email on/off | FR-MAIL | 14 Editor `.env` | FR-ENV |
| 5 Template dasar | NFR-2 | 15 Gagal login | FR-AUTH-3 |
| 6 Backup | FR-BKP | 16 Urutan menu | FR-MD-4 |
| 7 Log aktivitas | FR-LOG | 17 Logo, nama sistem | FR-ID |
| 8 2FA | FR-AUTH-6..8 | 18 Lupa password | FR-AUTH-5 |
| 9 Library | Bagian 2 | 19 Master data | FR-MD |
| 10 Go-live | FR-LIVE | 20 Sesi | FR-SES |

---

## 8. Risiko

| Risiko | Penanganan |
|---|---|
| Kunci enkripsi hilang: semua file tidak bisa dibuka lagi | Cadangkan kunci terpisah; masuk checklist go-live |
| Backup database dipulihkan tanpa kunci yang sama: data file tidak terbaca | Ditulis di README restore |
| Log aktivitas membesar cepat karena setiap halaman dicatat | Index dan paginasi; penghapusan otomatis belum masuk v1 |
| Editor `.env` adalah titik paling sensitif | Super Admin saja, konfirmasi password, daftar putih, rollback |
| OS dari user agent tidak selalu tepat (Windows 10 dan 11 terlihat sama) | Diterima |

## 9. Belum diputuskan

1. Server staging dan production (ditunda). Perlu dipastikan nanti: cron, queue worker, `mysqldump`, HTTPS.
2. Deadline.
3. Pengaturan git (ditunda). Folder ini masih berada di dalam repo `C:\Magang`; pastikan `.env`, kunci, backup, dan snapshot terabaikan sebelum commit pertama.
