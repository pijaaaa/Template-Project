# Uji 20 poin brief

Diuji 1 Desember 2026 di lingkungan lokal (Laragon, PHP 8.3, MySQL 8.4, Mailpit), di browser bawaan aplikasi desktop dengan akun uji sementara yang dihapus sesudahnya. Test otomatis ada di `tests/` dan dijalankan dengan `composer test`.

Arti hasil: **lolos** = dicoba dan sesuai; **sebagian** = ada bagian yang belum diuji manusia atau di server sungguhan.

## Hasil per poin

| # | Brief | Dicoba di browser | Hasil | Test |
|---|---|---|---|---|
| 1 | RBAC | Role User hanya membuka dashboard dan profil (12 halaman lain 403); Admin membuka master data, log, sesi, tetapi semua halaman pengaturan 403; sidebar mengikuti hak | lolos | `Access/`, `Security/` |
| 2 | Design system dan komponen | `/komponen` menampilkan komponen; semua halaman memakai komponen dan token yang sama | lolos | `Ui/`, `Unit/ContrastTest` |
| 3 | Tema dan dark mode | Preset warna disimpan dan langsung mengubah seluruh tampilan; Terang, Gelap, Ikuti sistem bekerja dan tersimpan per user | lolos | `Settings/ThemeTest`, `ProfileTest` |
| 4 | Email on/off | Saklar global mati: tidak ada email; saklar modul mati: tidak ada email modul itu; nyala: sampai di Mailpit | lolos | `Mail/` |
| 5 | Template untuk proyek berikutnya | Uji pasang oleh pihak yang hanya diberi salinan proyek dan README (lihat bawah) | lolos | `Security/` |
| 6 | Backup database penuh | Dibuat dari layar, dikerjakan queue worker, diunduh sesudah password, dihapus; restore ke database kosong dicoba di Fase 7 | lolos | `Backup/` |
| 7 | Log aktivitas | Perubahan user mencatat pelaku, waktu, metode, URL, IP, perangkat, nilai sebelum dan sesudah; password tidak muncul | lolos | `Activity/` |
| 8 | 2FA Google Authenticator | Diaktifkan dengan password, QR tampil, kode dikonfirmasi, 8 kode cadangan, login meminta kode. Kode dibuat oleh pustaka TOTP. Pemilik mencobanya 2 Desember 2026 dengan Google Authenticator di ponsel | lolos | `Auth/TwoFactorTest` |
| 9 | Library untuk proyek mendatang | Chart.js, SweetAlert2, Tom Select, Flatpickr termuat di browser; Excel dan PDF diuji lewat test | lolos | `LibrariesTest` |
| 10 | Go-live checklist | Staging dan production menampilkan status dan cara memperbaiki; item manual tercatat. Belum dijalankan di server sungguhan: staging dan production ditunda oleh pemilik | sebagian | `GoLive/` |
| 11 | Captcha dengan saklar | Jawaban salah ditolak; saklar mati menghilangkan captcha. Pemilik mengetik kode yang benar pada 2 Desember 2026 | lolos | `Auth/CaptchaTest` |
| 12 | Unggahan terenkripsi | Logo yang diunggah: isi di disk bukan PNG, nama, tipe, dan path di database tidak terbaca, dekripsi menghasilkan PNG; kunci tidak terlacak git | lolos | `Files/` |
| 13 | Mode maintenance | Tamu dan user lain mendapat halaman 503; login non-Super Admin ditolak; Super Admin bisa masuk dan mematikan | lolos | `Maintenance/` |
| 14 | Editor `.env` dengan rollback | Rahasia tidak ditampilkan; password database salah ditolak dan file tidak berubah. Simpan dan rollback dicoba di Fase 7 | lolos | `Env/` |
| 15 | Batas gagal login | Batas 3, lama 1 menit: akun terkunci walau password benar; dibuka lewat `auth:unlock` | lolos | `Auth/LockoutTest`, `Settings/SecurityTest` |
| 16 | Urutan menu | Tombol naik/turun mengubah urutan sidebar dan bisa dikembalikan | lolos | `Master/MenuTest` |
| 17 | Logo dan nama sistem | Nama dan logo tampil di judul tab dan sidebar; logo bisa dihapus | lolos | `Settings/IdentityTest` |
| 18 | Lupa password | Link diterima di Mailpit, password diganti, login berhasil | lolos | `Auth/PasswordResetTest` |
| 19 | Master data user | Tambah, cari, ubah, hapus user | lolos | `Master/` |
| 20 | Halaman sesi | Sesi aktif, browser, OS, IP, terakhir login, jumlah gagal, riwayat | lolos | `Auth/SessionPageTest` |

Catatan poin 12: brief meminta kunci "hanya di repo lokal". Keputusan pemilik: kunci disimpan di `storage/app/keys/` dan **tidak masuk git sama sekali**; setiap lingkungan membuat kuncinya sendiri.

## Uji pasang dari README

Agen baru hanya diberi salinan bersih dan README, memakai database sementara: membuat proyek bernama lain, `composer setup`, menambah modul "Catatan" dengan menyalin kode README apa adanya, menjalankan seluruh test, membuka `/catatan`, menyimpan dan menghapus catatan, serta `php artisan optimize`.

Modul contoh bekerja tanpa perubahan. Dua hal menghambat dan sudah diperbaiki: `composer setup` pertama melewati batas 300 detik, dan mengganti `APP_NAME` mematahkan satu test. Tujuh kalimat README yang membuat harus menebak juga diperbaiki. Perbaikan ini tidak diuji pasang ulang dari nol.

## Tampilan dan aksesibilitas

Skrip audit di browser memeriksa 22 halaman pada lebar 360px dan 1280px, mode terang dan gelap: gulir mendatar, input tanpa label, tombol atau tautan tanpa nama, jumlah `h1`, `id` ganda, gambar tanpa `alt`, dan kontras teks. Skrip dicoba dulu pada elemen yang sengaja salah untuk memastikan ia mendeteksinya.

- Halaman: masuk, lupa password, password baru, kode 2FA, pemeliharaan, contoh tamu, dashboard, profil, user, role, hak akses role, menu, log, sesi, delapan halaman pengaturan, dan contoh komponen.
- Hasil: tidak ada temuan. Console tidak memuat error JavaScript (hanya balasan 403 dan 503 dari uji hak dan maintenance).
- Keyboard: tautan "Lewati ke konten", sidebar ponsel (buka, fokus masuk, Escape, fokus kembali), modal (fokus masuk dan terkurung, Escape), konfirmasi hapus (fokus di Batal, fokus kembali), urutan menu lewat tombol.

Temuan yang diperbaiki:

1. Setelah modal yang dibuka dari server ditutup, fokus keyboard hilang ke awal halaman. Sekarang kembali ke tombol pemicunya (`resources/js/ui.js`). Diperiksa di browser; tidak ada test otomatis untuk JavaScript.
2. Unduhan backup mengizinkan proxy menyimpan salinannya (`Cache-Control: public`). Sekarang `no-store, private`.

Belum diuji: pembaca layar, browser selain Chromium, dan ponsel fisik.

## Tugas manual pemilik

- [x] Login dengan captcha menyala, ketik kode yang benar (2 Desember 2026).
- [x] Aktifkan 2FA, pindai QR dengan Google Authenticator di ponsel, lalu login memakai kodenya (2 Desember 2026).
- [ ] Jalankan Go-live checklist di server staging dan production (ditunda oleh pemilik).
- [ ] Kirim email uji lewat Gmail sungguhan dan konfirmasi satu alamat (butuh App Password pemilik).

## Email terverifikasi (2 Desember 2026)

Email notifikasi dan link reset password hanya ke alamat yang sudah dikonfirmasi lewat link bertanda tangan (lihat README, **Email notifikasi**).

- Ditutup test: `tests/Feature/Auth/EmailVerificationTest.php` (verifikasi, link bertanda tangan, email modul dan reset password ke alamat belum terverifikasi) dan `tests/Feature/ProfileTest.php` (ganti email di Profil, kirim ulang link), ditambah `Master/UserTest` dan `Security/RouteGuardTest`.
- **Tidak diuji:** pengiriman lewat Gmail sungguhan, karena butuh App Password milik pemilik. Hanya Mailpit lokal dan test otomatis.
