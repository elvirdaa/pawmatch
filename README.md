# PawMatch

## 1. Deskripsi singkat proyek

PawMatch adalah website adopsi hewan yang membantu calon adopter mencari hewan, melihat informasi dan foto, lalu mengajukan adopsi. Admin mengelola data hewan dan pengajuan melalui dashboard.

Website dibuat menggunakan HTML, CSS, Bootstrap, dan JavaScript. Backend menggunakan PHP dengan PDO, sedangkan database menggunakan MySQL atau MariaDB.

## 2. Fitur-fitur utama

- Registrasi dan login pengguna; admin masuk melalui halaman login yang sama.
- Login Google untuk akun pengguna.
- Reset kata sandi menggunakan kode OTP email sekali pakai tanpa tautan, berlaku 10 menit.
- Katalog hewan dengan pencarian, filter, detail, dan pencocokan preferensi.
- Unggah dan pengelolaan foto hewan.
- Favorit, pengajuan adopsi, notifikasi status, dan riwayat pengajuan.
- Hewan yang sudah diadopsi disembunyikan dari katalog publik dan tersedia di riwayat adopsi admin.
- Dashboard admin untuk mengelola hewan, akun admin, pengajuan, dan log aktivitas.
- Pagination pada tabel dashboard.

## 3. Cara menjalankan website (setup)

### Persyaratan

- XAMPP dengan Apache, PHP 8.0 atau lebih baru, dan MySQL/MariaDB.
- Browser web.

### Instalasi

1. Letakkan folder proyek di `C:\xampp\htdocs\pawmatch`.
2. Jalankan **Apache** dan **MySQL** melalui XAMPP.
3. Buka `http://localhost/phpmyadmin`, pilih **Import**, lalu impor file `database/pawmatch.sql`.
4. Jika pengaturan database berbeda dari bawaan XAMPP, sesuaikan koneksi database di `api/config.php`.
5. Siapkan konfigurasi lokal. Dari PowerShell di folder proyek, salin templat hanya jika file konfigurasi belum tersedia:

   ```powershell
   if (-not (Test-Path api\config.local.php)) {
       Copy-Item api\config.local.example.php api\config.local.php
   }
   ```

   Isi nilai yang diperlukan di `api/config.local.php`. File ini diabaikan Git; jangan unggah atau bagikan kredensialnya.
6. Buat admin pertama dari Command Prompt:

   ```powershell
   C:\xampp\php\php.exe C:\xampp\htdocs\pawmatch\api\setup_admin.php
   ```

   Akun awal: `admin@pawmatch.test` dengan kata sandi `admin123`. Segera ganti kata sandi setelah login.
7. Buka website di `http://localhost/pawmatch/index.html`.

### Pengaturan email reset kata sandi

Isi `password_reset_from_email` di `api/config.local.php`. Konfigurasikan SMTP melalui Sendmail XAMPP: atur `sendmail_path` pada `C:\xampp\php\php.ini`, lalu isi server, port, TLS, dan autentikasi pada `C:\xampp\sendmail\sendmail.ini`. Restart Apache setelah mengubah konfigurasi. Gunakan app password jika diwajibkan penyedia email.

Saat meminta reset di halaman login, pengguna menerima kode OTP enam digit melalui email dan memasukkannya bersama kata sandi baru. Jika formulir tidak berpindah otomatis setelah OTP terkirim, klik **Saya sudah menerima OTP** untuk membuka kolom kode dan kata sandi. Kode berlaku 10 menit, hanya dapat digunakan sekali, dan dibatasi hingga lima percobaan. OTP disimpan dalam bentuk hash di database. Jika SMTP belum aktif atau belum dikonfigurasi, aplikasi menampilkan kegagalan pengiriman.

### Pengaturan login Google (opsional)

1. Buat OAuth Client ID bertipe **Web application** di [Google Cloud Console](https://console.cloud.google.com/).
2. Daftarkan redirect URI berikut pada OAuth client:

   ```text
   http://localhost/pawmatch/api/auth.php?aksi=google_callback
   ```
3. Isi `google_client_id`, `google_client_secret`, dan `google_redirect_uri` di `api/config.local.php`. URI tersebut harus sama persis dengan yang didaftarkan di Google Cloud Console.
4. Atur consent screen dan test user jika diperlukan, lalu restart Apache.
