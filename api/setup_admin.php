<?php
// Bootstrap admin pertama hanya dapat dijalankan lokal melalui PHP CLI.
require 'config.php';
if (PHP_SAPI !== 'cli') {
    respond(['message' => 'Bootstrap admin hanya dapat dijalankan melalui PHP CLI'], 403);
}

$jumlahAdmin = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
if ($jumlahAdmin > 0) {
    respond(['message' => 'Admin sudah terdaftar. Gunakan Dashboard Admin untuk membuat admin tambahan.'], 409);
}

$email = 'admin@pawmatch.test';
$cek = $pdo->prepare('SELECT id FROM users WHERE email = ?');
$cek->execute([$email]);
if ($cek->fetch()) respond(['message' => 'Email admin awal sudah digunakan.'], 409);
$pdo->prepare("INSERT INTO users (nama, email, password, role) VALUES ('Admin PawMatch', ?, ?, 'admin')")
    ->execute([$email, password_hash('admin123', PASSWORD_DEFAULT)]);
respond(['message' => 'Admin awal dibuat: admin@pawmatch.test / admin123. Segera ganti kata sandi setelah login.']);
