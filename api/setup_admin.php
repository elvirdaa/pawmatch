<?php
// Jalankan SEKALI lewat browser: http://localhost/pawmatch/api/setup_admin.php
// Setelah berhasil, HAPUS file ini.
require 'config.php';
$email = 'admin@pawmatch.test';
$cek = $pdo->prepare('SELECT id FROM users WHERE email = ?');
$cek->execute([$email]);
if ($cek->fetch()) respond(['message' => 'Admin sudah ada. Hapus file ini.']);
$pdo->prepare("INSERT INTO users (nama, email, password, role) VALUES ('Admin PawMatch', ?, ?, 'admin')")
    ->execute([$email, password_hash('admin123', PASSWORD_DEFAULT)]);
respond(['message' => 'Admin dibuat: admin@pawmatch.test / admin123. SEGERA hapus file setup_admin.php!']);
