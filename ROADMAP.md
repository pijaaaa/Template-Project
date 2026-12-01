# Roadmap: Template Dasar Laravel 13

Dikerjakan satu orang (Firja). Requirement lengkap ada di `PRD.md`.

## Cara membaca
- Kerjakan berurutan; setiap fase memakai hasil fase sebelumnya.
- Fase selesai jika semua tugas tercentang, test lolos, dan kriteria "Selesai jika" sudah dicoba di browser.
- Rencana detail (file, langkah, test) dibuat per fase sesaat sebelum dikerjakan.
- Ukuran: **S** kecil, **M** sedang, **L** besar. Belum ada estimasi tanggal karena deadline belum ditentukan.

## Ringkasan fase

| Fase | Isi | Brief | Ukuran |
|---|---|---|---|
| 0 | Fondasi | 5, 9 | S |
| 1 | Design system, layout, dark mode | 2, 3 | M |
| 2 | Login dasar, RBAC, master data, urutan menu | 1, 16, 19 | L |
| 3 | Log aktivitas | 7 | M |
| 4 | Enkripsi file, identitas sistem, tema | 3, 12, 17 | M |
| 5 | Keamanan login dan sesi | 8, 11, 15, 18, 20 | L |
| 6 | Notifikasi email dan maintenance | 4, 13 | M |
| 7 | Backup dan editor `.env` | 6, 14 | L |
| 8 | Go-live checklist | 10 | M |
| 9 | Pengerasan dan dokumentasi | semua | M |

---

## Fase 0: Fondasi
- [x] Buat proyek Laravel 13, Livewire 4, Tailwind 4, Vite
- [x] Hubungkan MySQL 8.4; driver sesi, queue, cache ke `database`
- [x] Pasang Fortify, captcha, device-detector, Chart.js, Excel, DomPDF, SweetAlert2, Tom Select, Flatpickr
- [x] Pasang Pest; locale Indonesia
- [x] Tabel dan helper `settings` (ter-cache)
- [x] `.gitignore` untuk `.env`, kunci, backup, snapshot
- [x] Script setup dan script dev (server, Vite, queue, scheduler)

**Selesai jika:** dari database kosong, satu perintah setup menghasilkan aplikasi yang jalan, test lolos, dan tiap library bisa dimuat.

## Fase 1: Design system, layout, dark mode
- [x] Token warna dan CSS variable (FR-DS-1)
- [x] Komponen Blade; halaman tanpa warna mentah (FR-DS-2, 3)
- [x] Layout tamu dan layout aplikasi (sidebar, topbar, responsif)
- [x] Mode terang/gelap/ikut sistem tanpa kedipan (FR-THEME-3, disimpan di browser dulu)
- [x] Halaman contoh komponen (FR-DS-4)

**Selesai jika:** halaman contoh tampil benar di tiga mode, di layar ponsel, dan bisa dinavigasi dengan keyboard.

Catatan review Fase 0: hilangkan peringatan build `fontaine` (`optimizedFallbacks: false`); `window.libs` baru ada setelah script modul dimuat.

## Fase 2: Login dasar, RBAC, master data
- [x] Migrasi dan seeder: users, roles, menus, hak akses; Super Admin awal
- [x] Login dan logout (Fortify), user nonaktif ditolak (FR-AUTH-1)
- [x] Layanan hak akses, Gate, middleware, override per user (FR-RBAC)
- [x] Sidebar dinamis dari tabel menu
- [x] CRUD user, role, menu; matriks hak akses (FR-MD-1..3)
- [x] Drag and drop urutan menu (FR-MD-4)
- [x] Profil: nama, password, mode tampilan tersimpan per user (FR-MD-5)

**Selesai jika:** test membuktikan akses tanpa hak ditolak (URL dan aksi Livewire), eskalasi hak ditolak, dan Super Admin terakhir tidak bisa dihapus.

Catatan review Fase 0: `POST /login` sudah aktif; buat route bernama `login` (sekarang tamu mendapat error 500 di `user/confirmed-password-status`); `home` Fortify masih `/home`; `email` berbentuk array membuat `FortifyServiceProvider` error 500; tabel `passkeys` tidak dipakai; isi `validation.attributes` untuk tiap form; seeder menulis setting lewat `Setting::put()`.

Catatan review Fase 1: pakai `validationAttributes()` agar pesan validasi tidak menampilkan `form.email`; pengalih tema belum sinkron antar instance dan antar tab (rapikan saat mode disimpan per user); menu dari database perlu `title` pada label yang terpotong; toast error hilang otomatis dan belum punya tombol tutup; konfirmasi di dalam modal: fokus, urutan modal bertumpuk, dan scroll latar belum ditangani; `simplePaginate()` belum punya tampilan.

Catatan review Fase 2: dashboard `/` belum memakai `access:dashboard` (halamannya masih tanpa data; lindungi sebelum diisi data); key menu yang dibuat dari sistem bisa bentrok dengan key yang kelak ditambahkan seeder.

## Fase 3: Log aktivitas
- [x] Tabel `activity_logs` dan trait model sebelum/sesudah (FR-LOG-1, 2)
- [x] Middleware pencatat halaman yang dibuka (FR-LOG-3)
- [x] Pencatatan login, logout, dan perubahan hak akses (FR-LOG-4)
- [x] Penyamaran field rahasia (FR-LOG-5)
- [x] Halaman log dengan filter dan perbandingan (FR-LOG-6)

**Selesai jika:** ubah satu user, log menampilkan pelaku, IP, nilai lama dan baru; password tidak muncul di mana pun. Modul pada fase berikutnya wajib memakai pencatatan ini.

Catatan review Fase 3: gagal menulis log masih membuat request error (bungkus entri halaman dan login dengan `rescue`, simpan perubahan banyak langkah dalam transaksi); deskripsi halaman memakai path apa adanya dan aksi Livewire menyamarkan parameter route update, bukan route halaman (tangani sebelum ada URL bertoken di Fase 5); halaman log menghitung seluruh baris dan daftar modul tiap dibuka; editor `.env` (Fase 7) harus menyamarkan nilai berbentuk `user:pass@host`.

## Fase 4: Enkripsi file, identitas sistem, tema
- [x] Command pembuat kunci (FR-ENC-5)
- [x] `FileVault`: simpan, baca, hapus; metadata terenkripsi (FR-ENC-1..4)
- [x] Komponen upload dan pembersihan file sementara (FR-ENC-6)
- [x] Pengaturan nama sistem dan logo (FR-ID)
- [x] Pengaturan palet dan warna kustom (FR-THEME-1, 2)

**Selesai jika:** file di disk dan kolom di database tidak terbaca langsung, hasil dekripsi sama persis dengan aslinya, dan ganti warna langsung mengubah seluruh tampilan.

Catatan review Fase 4: unduhan di atas 2 MB sempat menulis salinan polos ke folder sementara (bisa tertinggal bila proses dimatikan paksa); isi file belum diikat ke barisnya (hanya berisiko bagi yang bisa menulis disk atau database); kunci yang ada tetapi tidak bisa dibaca menghasilkan error 500; kunci dibaca ulang tiap dekripsi; dua penyimpanan logo bersamaan bisa meninggalkan file yatim; `queue:work` perlu di-restart agar nama pengirim email baru terpakai (Fase 6); backup (Fase 7) harus menjelaskan bahwa kunci tidak ikut.

## Fase 5: Keamanan login dan sesi
- [x] Halaman pengaturan keamanan
- [x] Captcha dengan saklar (FR-AUTH-2)
- [x] Batas gagal login dan lama kunci dinamis (FR-AUTH-3, 4)
- [x] Lupa password, diuji lewat Mailpit (FR-AUTH-5)
- [x] 2FA, kode cadangan, wajib per role, reset oleh Super Admin (FR-AUTH-6..8)
- [x] Riwayat login dan halaman sesi (FR-SES)

**Selesai jika:** akun terkunci setelah batas dan terbuka setelah waktunya; login dengan Google Authenticator di ponsel berhasil; halaman sesi menampilkan browser, OS, IP, sesi aktif, dan gagal login.

Catatan review Fase 9: sebagian catatan fase sebelumnya sudah diperbaiki; yang tersisa dan diterima ditulis di README bagian "Batasan yang diketahui".

Catatan review Fase 8: selama worker mati, satu job pemeriksaan bertambah tiap 10 menit di antrean (kunci unik kedaluwarsa; naikkan `uniqueFor` bila mengganggu); dengan `CACHE_STORE=array` atau `null` detak selalu gagal dengan petunjuk yang tidak menyebut cache; pemeriksaan storage hanya mewakili user web, bukan user worker atau cron; pemeriksaan HTTPS hanya membaca `APP_URL`; setiap aksi di halaman Go-live menjalankan ulang semua pemeriksaan (sekitar 2 detik di lokal).

Catatan review Fase 7: backup lama yang gagal dihapus saat retensi (misalnya sedang diunduh) membuat `backup:run` error dan email hasilnya tidak terkirim (bungkus tiap hapus dengan `rescue`); `DB_DATABASE` berawalan `-` diteruskan ke `mysqldump` sebagai opsi (tambahkan `--` atau tolak di validasi); snapshot `.env` belum ditulis lewat file sementara dan salinan `sebelum-rollback-*.env` tidak pernah dibersihkan; sebagian test halaman Environment menjalankan `config:clear` sungguhan; bila pengembalian `.env` sesudah pemeriksaan gagal juga gagal, pesannya tidak menyebut skrip darurat; menghapus backup dan mengubah retensi tidak meminta password.

Catatan review Fase 6: penguncian lewat email beraksen tidak mengirim email "akun terkunci" ke pemilik asli; email yang sudah diantrekan tetap terkirim walau usernya dinonaktifkan sebelum worker memprosesnya; saat maintenance, cookie "ingat saya" user biasa tetap tercatat sebagai login berhasil walau halamannya 503; penguncian kedua dalam masa kunci yang sama tidak mengirim email lagi; dengan `QUEUE_CONNECTION=sync` waktu balasan login yang mengunci akun bisa berbeda; link menu Maintenance terlihat oleh non-Super Admin yang diberi haknya (halamannya 403); hak ubah Notifikasi bisa diberikan ke role lain, termasuk untuk mematikan email keamanan.

Catatan review Fase 5: token reset ikut ter-flash ke session saat validasi gagal (tambahkan `token` ke `dontFlash`); riwayat login gagal dari event `Failed` mencocokkan user tanpa memeriksa aksen (pakai pencocokan persis yang sama dengan `authenticate()`); memendekkan lama kunci tidak memendekkan kunci yang sedang berjalan; halaman sesi hanya menampilkan sesi yang belum kedaluwarsa; array yang dikirim paksa ke properti teks Livewire masih bisa menjadi error 500; kode dari Google Authenticator di ponsel dan login dengan jawaban captcha yang benar di browser belum diuji manual.

Catatan review Fase 0: route captcha bawaan belum dibatasi (throttle) dan `/captcha/disable` kemungkinan error 500; validasi pakai rule captcha berbasis sesi; saklar dari pengaturan aplikasi, bukan `captcha.disable`; model `User` perlu `TwoFactorAuthenticatable`.

## Fase 6: Notifikasi email dan maintenance
- [x] Saklar email global dan per modul, kelas dasar notifikasi (FR-MAIL)
- [x] Notifikasi bawaan Akun dan Keamanan
- [x] Mode maintenance dan halamannya (FR-MNT)

**Selesai jika:** email tidak terkirim saat salah satu saklar mati (reset password tetap terkirim); saat maintenance, hanya Super Admin yang bisa masuk.

## Fase 7: Backup dan editor `.env`
- [x] Command backup, jadwal, retensi, halaman backup (FR-BKP)
- [x] Notifikasi Backup
- [x] Panduan restore di README, dicoba ke database kosong
- [x] Editor `.env`: daftar putih, penyamaran, uji koneksi (FR-ENV-1..4)
- [x] Snapshot, rollback otomatis dan manual, script darurat (FR-ENV-5..8)

**Selesai jika:** hasil backup berhasil dipulihkan; password database yang salah ditolak; `.env` yang sengaja dirusak bisa dipulihkan lewat script darurat.

## Fase 8: Go-live checklist
- [x] Heartbeat scheduler dan queue worker
- [x] Pemeriksaan otomatis staging/production (FR-LIVE-1..3)
- [x] Item manual dengan pencatatan (FR-LIVE-4)

**Selesai jika:** di lingkungan lokal, item yang memang belum siap tampil gagal dengan petunjuk perbaikan.

## Fase 9: Pengerasan dan dokumentasi
- [x] Tinjauan keamanan: otorisasi tiap aksi, unggahan, editor `.env`, log
- [x] Uji semua 20 poin brief satu per satu (hasil di `docs/uji-brief.md`; captcha dijawab benar dan scan QR dari ponsel masih tugas manual)
- [x] Cek responsif, aksesibilitas, dan mode gelap di semua halaman
- [x] README: instalasi, memulai proyek baru, menambah modul, restore, kunci enkripsi

**Selesai jika:** orang lain bisa memasang template dari README dan menambah satu modul contoh tanpa bertanya.

Catatan review Fase 0:
- Test: `--parallel` ditolak pengaman database; test bahasa belum membandingkan placeholder.
- Teks: rapikan terjemahan validasi; komentar zona waktu di `config/app.php` masih menyebut UTC.
- Settings: satu query cache per `get`; ada celah kecil cache basi saat tulis bersamaan; key harus huruf kecil.
- README: pesan `WHERE /?` di Windows tidak berbahaya; `composer dev` menjalankan 5 proses di Linux.
- `composer.json` masih memakai nama dan lisensi bawaan skeleton.
