<?php
// Autentikasi: ?aksi=register | login | logout | me
//              | request_reset | reset_password | change_password
//              | google_login | google_callback
require 'config.php';
$aksi = $_GET['aksi'] ?? '';

function googleRedirectUri() {
    if (GOOGLE_REDIRECT_URI !== '') return GOOGLE_REDIRECT_URI;
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    return "{$scheme}://{$host}{$dir}/auth.php?aksi=google_callback";
}

function httpJsonRequest($url, $method = 'GET', $postFields = null, $headers = []) {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($postFields !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
        }
        $body = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            return ['ok' => false, 'error' => $err ?: 'Gagal menghubungi server Google'];
        }
        return ['ok' => true, 'data' => json_decode($body, true) ?: []];
    }

    $opts = [
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'timeout' => 15,
            'ignore_errors' => true,
        ]
    ];
    if ($postFields !== null) {
        $opts['http']['content'] = $postFields;
    }
    $body = @file_get_contents($url, false, stream_context_create($opts));
    if ($body === false) {
        return ['ok' => false, 'error' => 'Gagal menghubungi server Google'];
    }
    return ['ok' => true, 'data' => json_decode($body, true) ?: []];
}

function redirectLoginError($msg) {
    header('Location: ../login.html?oauth_error=' . urlencode($msg));
    exit;
}

function sendPasswordResetOtp($email, $name, $otp) {
    if (!function_exists('mail')) return false;

    $subject = '=?UTF-8?B?' . base64_encode('Kode OTP reset kata sandi PawMatch') . '?=';
    $message = "Halo {$name},\r\n\r\n";
    $message .= "Kode OTP reset kata sandi PawMatch Anda adalah: {$otp}\r\n";
    $message .= "Kode berlaku selama 10 menit dan hanya dapat digunakan sekali.\r\n\r\n";
    $message .= "Jika Anda tidak meminta reset, abaikan email ini.\r\n";
    $headers = [
        'From: PawMatch <' . PASSWORD_RESET_FROM_EMAIL . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
    ];

    return @mail($email, $subject, $message, implode("\r\n", $headers));
}

if ($aksi === 'me') {
    respond(['user' => currentUser()]);
}

if ($aksi === 'logout') {
    $u = currentUser();
    if ($u && ($u['role'] ?? '') === 'admin') {
        logAdmin($pdo, $u['id'], 'Logout Admin', 'Keluar dari sesi admin');
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
    respond(['message' => 'Berhasil keluar']);
}

if ($aksi === 'google_login') {
    if (GOOGLE_CLIENT_ID === '' || GOOGLE_CLIENT_SECRET === '') {
        redirectLoginError('Login Google belum dikonfigurasi. Atur Client ID dan Client Secret di api/config.local.php.');
    }
    $state = bin2hex(random_bytes(16));
    $_SESSION['google_oauth_state'] = $state;
    $params = [
        'client_id' => GOOGLE_CLIENT_ID,
        'redirect_uri' => googleRedirectUri(),
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $state,
        'access_type' => 'online',
        'prompt' => 'select_account',
    ];
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
    exit;
}

if ($aksi === 'google_callback') {
    if (!empty($_GET['error'])) {
        redirectLoginError('Login Google dibatalkan atau ditolak.');
    }
    $code = $_GET['code'] ?? '';
    $state = $_GET['state'] ?? '';
    $savedState = $_SESSION['google_oauth_state'] ?? '';
    unset($_SESSION['google_oauth_state']);

    if ($code === '' || $state === '' || !hash_equals($savedState, $state)) {
        redirectLoginError('Sesi OAuth tidak valid. Silakan coba lagi.');
    }
    if (GOOGLE_CLIENT_ID === '' || GOOGLE_CLIENT_SECRET === '') {
        redirectLoginError('Google OAuth belum dikonfigurasi di server.');
    }

    $tokenRes = httpJsonRequest(
        'https://oauth2.googleapis.com/token',
        'POST',
        http_build_query([
            'code' => $code,
            'client_id' => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'redirect_uri' => googleRedirectUri(),
            'grant_type' => 'authorization_code',
        ]),
        ['Content-Type: application/x-www-form-urlencoded']
    );

    if (!$tokenRes['ok'] || empty($tokenRes['data']['access_token'])) {
        redirectLoginError('Gagal menukar kode otorisasi Google.');
    }

    $userRes = httpJsonRequest(
        'https://www.googleapis.com/oauth2/v3/userinfo',
        'GET',
        null,
        ['Authorization: Bearer ' . $tokenRes['data']['access_token']]
    );

    if (!$userRes['ok'] || empty($userRes['data']['email']) || empty($userRes['data']['sub'])) {
        redirectLoginError('Gagal mengambil profil akun Google.');
    }

    $gUser = $userRes['data'];
    if (($gUser['email_verified'] ?? false) !== true) {
        redirectLoginError('Google belum memverifikasi alamat email akun ini.');
    }
    $email = strtolower(trim($gUser['email']));
    $googleId = trim($gUser['sub']);
    $nama = trim($gUser['name'] ?? '') ?: explode('@', $email)[0];

    ensureAuthSchema($pdo);
    $st = $pdo->prepare('SELECT * FROM users WHERE google_id = ? LIMIT 1');
    $st->execute([$googleId]);
    $u = $st->fetch();
    if (!$u) {
        $st = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $st->execute([$email]);
        $u = $st->fetch();
    }

    if ($u) {
        if ($u['role'] === 'admin') {
            redirectLoginError('Login Google hanya untuk pengguna. Admin silakan masuk menggunakan email dan kata sandi.');
        }
        if (!empty($u['google_id']) && !hash_equals((string)$u['google_id'], $googleId)) {
            redirectLoginError('Akun Google ini tidak cocok dengan akun PawMatch yang terhubung.');
        }
        if (empty($u['google_id'])) {
            $pdo->prepare('UPDATE users SET google_id = ? WHERE id = ?')->execute([$googleId, $u['id']]);
        }
    } else {
        $ins = $pdo->prepare("INSERT INTO users (nama, email, password, google_id, auth_provider, role) VALUES (?, ?, '', ?, 'google', 'user')");
        $ins->execute([$nama, $email, $googleId]);
        $newId = (int)$pdo->lastInsertId();
        $u = [
            'id' => $newId,
            'nama' => $nama,
            'email' => $email,
            'role' => 'user',
            'auth_provider' => 'google',
        ];
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int)$u['id'],
        'nama' => $u['nama'],
        'email' => $u['email'],
        'role' => 'user',
        'auth_provider' => $u['auth_provider'] ?? 'google',
    ];
    header('Location: ../hewan.html');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['message' => 'Method harus POST'], 405);
$d = body();

if ($aksi === 'register_admin') {
    respond(['message' => 'Pendaftaran admin hanya dapat dilakukan oleh admin yang sudah login'], 403);
}

if ($aksi === 'register') {
    $nama = trim($d['nama'] ?? '');
    $email = strtolower(trim($d['email'] ?? ''));
    $pass = $d['password'] ?? '';

    if ($nama === '' || $email === '' || $pass === '') respond(['message' => 'Data belum lengkap'], 400);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond(['message' => 'Format email tidak valid'], 400);
    if (strlen($pass) < 6) respond(['message' => 'Kata sandi minimal 6 karakter'], 400);

    $cek = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $cek->execute([$email]);
    if ($cek->fetch()) respond(['message' => 'Email sudah terdaftar'], 409);

    $role = 'user';
    $st = $pdo->prepare("INSERT INTO users (nama, email, password, role) VALUES (?, ?, ?, 'user')");
    $st->execute([$nama, $email, password_hash($pass, PASSWORD_DEFAULT)]);
    $newId = (int)$pdo->lastInsertId();

    $_SESSION['user'] = ['id' => $newId, 'nama' => $nama, 'email' => $email, 'role' => $role];
    respond(['message' => 'Pendaftaran berhasil', 'user' => $_SESSION['user']], 201);
}

if ($aksi === 'login') {
    $email = strtolower(trim($d['email'] ?? ''));
    $pass = $d['password'] ?? '';

    $st = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();

    if ($u && $u['password'] === '') {
        respond(['message' => 'Akun ini terdaftar melalui Google. Silakan masuk dengan Google atau reset password terlebih dahulu.'], 401);
    }
    if (!$u || !password_verify($pass, $u['password'])) respond(['message' => 'Email atau kata sandi salah'], 401);

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id' => (int)$u['id'],
        'nama' => $u['nama'],
        'email' => $u['email'],
        'role' => $u['role'],
        'auth_provider' => $u['auth_provider'] ?? 'local',
    ];
    if ($u['role'] === 'admin') logAdmin($pdo, $u['id'], 'Login Admin', "Login dari {$_SERVER['REMOTE_ADDR']}");
    respond(['message' => 'Login berhasil', 'user' => $_SESSION['user']]);
}

if ($aksi === 'request_reset') {
    ensureAuthSchema($pdo);
    $email = strtolower(trim($d['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond(['message' => 'Format email tidak valid'], 400);

    if (!filter_var(PASSWORD_RESET_FROM_EMAIL, FILTER_VALIDATE_EMAIL)) {
        respond(['message' => 'Email reset belum dikonfigurasi. Atur email pengirim di api/config.local.php dan konfigurasi SMTP XAMPP.'], 503);
    }

    $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT id, nama FROM users WHERE email = ? FOR UPDATE');
    $st->execute([$email]);
    $u = $st->fetch();
    $genericMessage = 'Jika email terdaftar, kode OTP akan dikirim dan berlaku selama 10 menit.';
    if (!$u) {
        $pdo->rollBack();
        respond(['message' => $genericMessage], 202);
    }

    $st = $pdo->prepare(
        'SELECT id FROM password_resets
         WHERE user_id = ? AND used_at IS NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
         LIMIT 1'
    );
    $st->execute([$u['id']]);
    if ($st->fetch()) {
        $pdo->rollBack();
        respond(['message' => $genericMessage], 202);
    }

    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $otpHash = password_hash($otp, PASSWORD_DEFAULT);
    $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
        ->execute([$u['id']]);
    $pdo->prepare('INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))')
        ->execute([$u['id'], $otpHash]);
    $pdo->commit();

    if (!sendPasswordResetOtp($email, $u['nama'], $otp)) {
        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE token = ? AND used_at IS NULL')
            ->execute([$otpHash]);
        error_log('PawMatch could not send a password reset OTP using the configured mail transport.');
        respond(['message' => 'Email OTP tidak dapat dikirim. Periksa konfigurasi SMTP XAMPP dan coba lagi.'], 503);
    }

    respond(['message' => $genericMessage], 202);
}

if ($aksi === 'reset_password') {
    ensureAuthSchema($pdo);
    $emailInput = $d['email'] ?? '';
    $codeInput = $d['code'] ?? '';
    $pass = $d['password'] ?? '';

    if (!is_string($emailInput) || !is_string($codeInput) || !is_string($pass)) {
        respond(['message' => 'Email, kode OTP, dan kata sandi wajib diisi'], 400);
    }
    $email = strtolower(trim($emailInput));
    $code = trim($codeInput);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/\A[0-9]{6}\z/', $code) || $pass === '') {
        respond(['message' => 'Email atau kode OTP tidak valid'], 400);
    }
    if (strlen($pass) < 6) respond(['message' => 'Kata sandi baru minimal 6 karakter'], 400);

    $pdo->beginTransaction();
    $st = $pdo->prepare(
        'SELECT pr.id AS reset_id, pr.token, pr.attempts, u.id AS user_id, u.role, u.email
         FROM password_resets pr
         JOIN users u ON pr.user_id = u.id
         WHERE u.email = ? AND pr.used_at IS NULL AND pr.expires_at >= NOW()
         ORDER BY pr.id DESC LIMIT 1
         FOR UPDATE'
    );
    $st->execute([$email]);
    $row = $st->fetch();
    if (!$row) {
        $pdo->rollBack();
        respond(['message' => 'Kode OTP tidak valid atau sudah kedaluwarsa'], 400);
    }

    $attempts = (int)$row['attempts'];
    if ($attempts >= 5) {
        $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')
            ->execute([$row['reset_id']]);
        $pdo->commit();
        respond(['message' => 'Kode OTP melewati batas percobaan. Minta kode baru.'], 429);
    }

    if (!password_verify($code, $row['token'])) {
        $attempts++;
        if ($attempts >= 5) {
            $pdo->prepare('UPDATE password_resets SET attempts = ?, used_at = NOW() WHERE id = ?')
                ->execute([$attempts, $row['reset_id']]);
            $pdo->commit();
            respond(['message' => 'Batas percobaan tercapai. Minta kode OTP baru.'], 429);
        }
        $pdo->prepare('UPDATE password_resets SET attempts = ? WHERE id = ?')
            ->execute([$attempts, $row['reset_id']]);
        $pdo->commit();
        respond(['message' => 'Kode OTP salah. Periksa kode dari email Anda.'], 400);
    }

    $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
        ->execute([password_hash($pass, PASSWORD_DEFAULT), $row['user_id']]);
    $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
        ->execute([$row['user_id']]);
    $pdo->commit();

    if ($row['role'] === 'admin') {
        logAdmin($pdo, $row['user_id'], 'Reset Password Admin', "Reset password akun {$row['email']}");
    }
    respond(['message' => 'Kata sandi berhasil direset. Silakan masuk dengan kata sandi baru.']);
}

if ($aksi === 'change_password') {
    $u = requireLogin();
    $oldPass = $d['old_password'] ?? '';
    $newPass = $d['new_password'] ?? '';

    if (strlen($newPass) < 6) respond(['message' => 'Kata sandi baru minimal 6 karakter'], 400);

    $st = $pdo->prepare('SELECT id, password, role, email FROM users WHERE id = ?');
    $st->execute([$u['id']]);
    $row = $st->fetch();
    if (!$row) respond(['message' => 'Akun tidak ditemukan'], 404);

    if ($row['password'] !== '' && !password_verify($oldPass, $row['password'])) {
        respond(['message' => 'Kata sandi lama salah'], 401);
    }

    $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
        ->execute([password_hash($newPass, PASSWORD_DEFAULT), $u['id']]);

    if ($row['role'] === 'admin') {
        logAdmin($pdo, $u['id'], 'Ubah Password Admin', 'Admin mengubah kata sandi akun sendiri');
    }
    respond(['message' => 'Kata sandi berhasil diperbarui']);
}

respond(['message' => 'Aksi tidak dikenal'], 400);
