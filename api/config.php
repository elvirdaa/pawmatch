<?php
// Konfigurasi koneksi database & helper umum (dipakai semua endpoint)
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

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

function appConfigValue($key, $environmentName, $default = '') {
    static $localSettings = null;
    if ($localSettings === null) {
        $localFile = __DIR__ . '/config.local.php';
        $localSettings = is_file($localFile) ? require $localFile : [];
        if (!is_array($localSettings)) {
            respond(['message' => 'api/config.local.php harus mengembalikan array konfigurasi'], 500);
        }
    }

    $value = $localSettings[$key] ?? '';
    if (!is_string($value) || trim($value) === '') {
        $value = getenv($environmentName);
    }
    return is_string($value) && trim($value) !== '' ? trim($value) : $default;
}

define('GOOGLE_CLIENT_ID', appConfigValue('google_client_id', 'PAWMATCH_GOOGLE_CLIENT_ID'));
define('GOOGLE_CLIENT_SECRET', appConfigValue('google_client_secret', 'PAWMATCH_GOOGLE_CLIENT_SECRET'));
define('GOOGLE_REDIRECT_URI', appConfigValue('google_redirect_uri', 'PAWMATCH_GOOGLE_REDIRECT_URI'));
define('PASSWORD_RESET_FROM_EMAIL', appConfigValue('password_reset_from_email', 'PAWMATCH_PASSWORD_RESET_FROM_EMAIL'));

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
    error_log('PawMatch database connection failed: ' . $e->getMessage());
    respond(['message' => 'Koneksi database gagal'], 500);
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
    $st = $GLOBALS['pdo']->prepare('SELECT role FROM users WHERE id = ?');
    $st->execute([(int)$u['id']]);
    $role = $st->fetchColumn();
    if ($role === false) {
        unset($_SESSION['user']);
        respond(['message' => 'Akun admin tidak ditemukan. Silakan masuk kembali'], 401);
    }
    if ($role !== 'admin' || $u['role'] !== 'admin') {
        respond(['message' => 'Akses khusus admin'], 403);
    }
    return $u;
}

function logAdmin($pdo, $adminId, $aksi, $detail = null) {
    try {
        $pdo->prepare('INSERT INTO admin_logs (admin_id, aksi, detail) VALUES (?, ?, ?)')
            ->execute([(int)$adminId, $aksi, $detail]);
    } catch (Throwable $e) {
        // Jangan gagalkan aksi utama (mis. logout) jika tabel log belum tersedia
    }
}

/**
 * Pastikan kolom Google OAuth & tabel password_resets tersedia pada DB lama.
 */
function ensureAuthSchema($pdo) {
    if (($_SESSION['_auth_schema_version'] ?? 0) >= 2) return;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('google_id', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN google_id VARCHAR(100) NULL UNIQUE AFTER password");
        }
        if (!in_array('auth_provider', $cols, true)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN auth_provider ENUM('local', 'google') DEFAULT 'local' AFTER google_id");
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS password_resets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            token VARCHAR(255) NOT NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            expires_at DATETIME NOT NULL,
            used_at TIMESTAMP NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )");

        $resetColumns = $pdo->query("SHOW COLUMNS FROM password_resets")->fetchAll(PDO::FETCH_ASSOC);
        $resetColumnTypes = [];
        foreach ($resetColumns as $column) {
            $resetColumnTypes[$column['Field']] = strtolower($column['Type']);
        }
        if (!isset($resetColumnTypes['attempts'])) {
            $pdo->exec("ALTER TABLE password_resets ADD COLUMN attempts TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER token");
            $pdo->exec("UPDATE password_resets SET used_at = NOW() WHERE used_at IS NULL");
        }
        if (($resetColumnTypes['token'] ?? '') !== 'varchar(255)') {
            $pdo->exec("ALTER TABLE password_resets MODIFY token VARCHAR(255) NOT NULL");
        }
        unset($_SESSION['_auth_schema_ok']);
        $_SESSION['_auth_schema_version'] = 2;
    } catch (Throwable $e) {
        // Abaikan jika gagal; endpoint akan menangani error query jika ada
    }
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