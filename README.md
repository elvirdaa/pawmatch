# PawMatch

Platform adopsi hewan berbasis web. **Frontend:** HTML, CSS, Bootstrap 5, JavaScript. **Backend:** PHP (PDO). **Database:** MySQL/MariaDB.

## Fitur utama
- Register & login (password di-hash `password_hash`, sesi PHP) + **Google OAuth 2.0**
- **Reset password** untuk pengguna dan admin (via "Lupa kata sandi?" di halaman login maupun menu Reset Password setelah login)
- Pendaftaran mandiri hanya untuk akun pengguna; admin lama dapat mendaftarkan admin baru melalui Dashboard Admin
- Cari & filter hewan, detail hewan, skor kecocokan (match) berdasarkan preferensi
- Wishlist/favorit per user
- Pengajuan adopsi + riwayat status
- Notifikasi otomatis saat status pengajuan berubah
- Dashboard admin (statistik, terima/tolak pengajuan, CRUD hewan, reset password akun, log aktivitas)

## Konfigurasi Google OAuth (Opsional)
1. Buka [Google Cloud Console](https://console.cloud.google.com/) → **APIs & Services** → **Credentials**.
2. Buat **OAuth 2.0 Client ID** (Application type: **Web application**).
3. Tambahkan **Authorized redirect URI**:
   `http://localhost/pawmatch/api/auth.php?aksi=google_callback`
4. Salin **Client ID** dan **Client Secret** ke konstanta `GOOGLE_CLIENT_ID` dan `GOOGLE_CLIENT_SECRET` di `api/config.php`.

## Cara menjalankan (XAMPP)
1. Salin folder project ke `C:\xampp\htdocs\pawmatch`.
2. Start **Apache** dan **MySQL** di XAMPP.
3. Buka `http://localhost/phpmyadmin` → tab **Import** → pilih `database/pawmatch.sql`.
4. (Jika perlu) sesuaikan kredensial DB di `api/config.php`.
5. Buat admin pertama dari Command Prompt:
   `C:\xampp\php\php.exe C:\xampp\htdocs\pawmatch\api\setup_admin.php`
   Akun awal: `admin@pawmatch.test` / `admin123`. Segera ganti kata sandi setelah login.
6. Setelah login, admin dapat membuka menu **Daftarkan Admin** di Dashboard Admin untuk membuat akun admin tambahan.
7. Buka `http://localhost/pawmatch/index.html`.

## Struktur
```
api/        endpoint PHP (auth, hewan, wishlist, adopsi, notifikasi, preferensi, admin)
database/   pawmatch.sql (skema + data awal)
css/ js/ img/  aset frontend
*.html      halaman
```

## Screenshot
(tambahkan screenshot tampilan website di sini)
