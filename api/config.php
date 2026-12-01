<?php
// Konfigurasi koneksi database & helper umum (dipakai semua endpoint)
session_start();
header('Content-Type: application/json; charset=utf-8');

const DB_HOST = '127.0.0.1';
const DB_PORT = '3306'; // Sesuaikan jika port MySQL di XAMPP bukan 3306
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'pawmatch';

function respond($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    respond([
        'message' => 'Koneksi database gagal',
        'detail' => $e->getMessage() // Hapus baris ini jika aplikasi sudah selesai
    ], 500);
}

// Baca body JSON (fallback ke $_POST)
function body() {
    $json = json_decode(file_get_contents('php://input'), true);
    return is_array($json) ? $json : $_POST;
}

function currentUser() {
    return $_SESSION['user'] ?? null;
}

function requireLogin() {
    $u = currentUser();
    if (!$u) respond(['message' => 'Silakan login terlebih dahulu'], 401);
    return $u;
}

function requireAdmin() {
    $u = requireLogin();
    if ($u['role'] !== 'admin') respond(['message' => 'Akses khusus admin'], 403);
    return $u;
}

function logAdmin($pdo, $adminId, $aksi, $detail = null) {
    $pdo->prepare('INSERT INTO admin_logs (admin_id, aksi, detail) VALUES (?, ?, ?)')
        ->execute([(int)$adminId, $aksi, $detail]);
}

// Hitung skor kecocokan hewan dengan preferensi user (maks 100)
function hitungSkor($h, $p) {
    $skor = 0;
    if ($p['preferensi_jenis'] === 'Semua' || strcasecmp($h['jenis'], $p['preferensi_jenis']) === 0) $skor += 30;
    if ($h['tingkat_energi'] === $p['tingkat_aktivitas']) $skor += 25;
    if ($h['ukuran'] === $p['preferensi_ukuran']) $skor += 20;
    if (!$p['punya_anak'] || $h['ramah_anak']) $skor += 15;
    if (!$p['punya_hewan_lain'] || $h['ramah_hewan_lain']) $skor += 10;
    return $skor;
}