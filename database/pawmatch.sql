CREATE DATABASE IF NOT EXISTS pawmatch;
USE pawmatch;

-- Tabel pengguna
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL DEFAULT '',
    google_id VARCHAR(100) NULL UNIQUE,
    auth_provider ENUM('local', 'google') DEFAULT 'local',
    role ENUM('user', 'admin') DEFAULT 'user',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabel OTP reset password
CREATE TABLE password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(255) NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    used_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Tabel hewan
CREATE TABLE hewan (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    jenis VARCHAR(50) NOT NULL,
    ras VARCHAR(100),
    umur VARCHAR(50),
    jenis_kelamin VARCHAR(20),
    berat VARCHAR(50),
    ukuran ENUM('kecil', 'sedang', 'besar') DEFAULT 'sedang',
    tingkat_energi ENUM('rendah', 'sedang', 'tinggi') DEFAULT 'sedang',
    ramah_anak TINYINT(1) DEFAULT 1,
    ramah_hewan_lain TINYINT(1) DEFAULT 1,
    deskripsi TEXT,
    lokasi VARCHAR(150),
    foto VARCHAR(255),
    status ENUM('tersedia', 'proses_adopsi', 'diadopsi') DEFAULT 'tersedia',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Tabel pengajuan adopsi
CREATE TABLE adopsi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    hewan_id INT NOT NULL,
    alasan TEXT NOT NULL,
    status ENUM('menunggu', 'diterima', 'ditolak') DEFAULT 'menunggu',
    catatan_admin TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id) REFERENCES users(id),
    FOREIGN KEY (hewan_id) REFERENCES hewan(id)
);

CREATE TABLE preferensi_user (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    preferensi_jenis VARCHAR(50),
    preferensi_ukuran ENUM('kecil', 'sedang', 'besar'),
    tingkat_aktivitas ENUM('rendah', 'sedang', 'tinggi'),
    punya_anak TINYINT(1) DEFAULT 0,
    punya_hewan_lain TINYINT(1) DEFAULT 0,
    lokasi_preferensi VARCHAR(150),
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE wishlist (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    hewan_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_wishlist (user_id, hewan_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (hewan_id) REFERENCES hewan(id) ON DELETE CASCADE
);

CREATE TABLE notifikasi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    adopsi_id INT NULL,
    judul VARCHAR(150) NOT NULL,
    pesan TEXT NOT NULL,
    dibaca TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (adopsi_id) REFERENCES adopsi(id) ON DELETE CASCADE
);

CREATE TABLE admin_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    aksi VARCHAR(100) NOT NULL,
    detail TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Data awal hewan
INSERT INTO hewan (nama, jenis, ras, umur, jenis_kelamin, berat, ukuran, tingkat_energi, ramah_anak, ramah_hewan_lain, deskripsi, lokasi, foto) VALUES
('Milo','Anjing','Mix Corgi & Kintamani','1,5 Tahun','Jantan','11 kg','sedang','tinggi',1,1,'Ramah, aktif, dan suka bermain. Cocok untuk apartemen dengan rutinitas jalan pagi.','Jakarta Selatan','milo.jpg'),
('Luna','Kucing','Domestik Calico','2 Tahun','Betina','4 kg','kecil','rendah',1,1,'Tenang dan penyayang. Sudah steril dan terbiasa di dalam ruangan.','Bandung','luna.jpg'),
('Bobi','Anjing','Golden Retriever','3 Tahun','Jantan','28 kg','besar','sedang',1,1,'Sabar dengan anak-anak dan butuh ruang gerak cukup.','Surabaya','bobi.jpg'),
('Mochi','Kucing','Persia Mix','8 Bulan','Betina','2,5 kg','kecil','rendah',1,0,'Manja dan senang digendong. Perlu perawatan bulu rutin.','Yogyakarta','mochi.jpg'),
('Kopi','Anjing','Pomeranian Mix','1 Tahun','Jantan','6 kg','kecil','tinggi',0,1,'Lincah dan cerdas, mudah dilatih.','Jakarta Barat','kopi.jpg'),
('Cleo','Kucing','Anggora','2 Tahun','Betina','3 kg','kecil','rendah',1,1,'Anggun dan tenang, cocok untuk rumah kecil.','Bandung','cleo.jpg'),
('Rocky','Anjing','Siberian Husky Mix','2 Tahun','Jantan','20 kg','besar','tinggi',1,0,'Energik, butuh olahraga harian.','Bali','rocky.jpg'),
('Snowy','Kucing','Ragdoll Mix','1 Tahun','Betina','3,5 kg','sedang','sedang',1,1,'Lembut dan sangat sosial.','Malang','snowy.jpg');
