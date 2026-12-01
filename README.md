# PawMatch

Platform adopsi hewan berbasis web. **Frontend:** HTML, CSS, Bootstrap 5, JavaScript. **Backend:** PHP (PDO). **Database:** MySQL/MariaDB.

## Fitur utama
- Register & login (password di-hash `password_hash`, sesi PHP)
- Cari & filter hewan, detail hewan, skor kecocokan (match) berdasarkan preferensi
- Wishlist/favorit per user
- Pengajuan adopsi + riwayat status
- Notifikasi otomatis saat status pengajuan berubah
- Dashboard admin (statistik, terima/tolak pengajuan, CRUD hewan via API)

## Cara menjalankan (XAMPP)
1. Salin folder project ke `C:\xampp\htdocs\pawmatch`.
2. Start **Apache** dan **MySQL** di XAMPP.
3. Buka `http://localhost/phpmyadmin` → tab **Import** → pilih `database/pawmatch.sql`.
4. (Jika perlu) sesuaikan kredensial DB di `api/config.php`.
5. Buka `http://localhost/pawmatch/api/setup_admin.php` sekali untuk membuat akun admin
   (`admin@pawmatch.test` / `admin123`), lalu **hapus file `setup_admin.php`**.
6. Buka `http://localhost/pawmatch/index.html`.

## Struktur
```
api/        endpoint PHP (auth, hewan, wishlist, adopsi, notifikasi, preferensi, admin)
database/   pawmatch.sql (skema + data awal)
css/ js/ img/  aset frontend
*.html      halaman
```

## Screenshot
(tambahkan screenshot tampilan website di sini)
