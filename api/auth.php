<?php
// Autentikasi: ?aksi=register | login | logout | me
require 'config.php';
$aksi = $_GET['aksi'] ?? '';

if ($aksi === 'cek_admin') {
    $ada = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0;
    respond(['has_admin' => $ada]);
}

if ($aksi === 'me') {
    respond(['user' => currentUser()]);
}

if ($aksi === 'logout') {
    $u = currentUser();
    if ($u && ($u['role'] ?? '') === 'admin') {
        logAdmin($pdo, $u['id'], 'Logout Admin', 'Keluar dari sesi admin');
    }
    session_destroy();
    respond(['message' => 'Berhasil keluar']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['message' => 'Method harus POST'], 405);
$d = body();

if ($aksi === 'register' || $aksi === 'register_admin') {
    $nama = trim($d['nama'] ?? '');
    $email = strtolower(trim($d['email'] ?? ''));
    $pass = $d['password'] ?? '';
    $isAdmin = $aksi === 'register_admin';

    if ($nama === '' || $email === '' || $pass === '') respond(['message' => 'Data belum lengkap'], 400);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond(['message' => 'Format email tidak valid'], 400);
    if (strlen($pass) < 6) respond(['message' => 'Kata sandi minimal 6 karakter'], 400);

    $cek = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $cek->execute([$email]);
    if ($cek->fetch()) respond(['message' => 'Email sudah terdaftar'], 409);

    $role = $isAdmin ? 'admin' : 'user';
    $tokenId = null;

    $pdo->beginTransaction();
    if ($isAdmin) {
        $adaAdmin = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0;
        if ($adaAdmin) {
            $kode = strtoupper(trim($d['token'] ?? ''));
            if ($kode === '') {
                $pdo->rollBack();
                respond(['message' => 'Kode token admin wajib diisi'], 400);
            }
            $tk = $pdo->prepare('SELECT id FROM admin_tokens WHERE token = ? AND dipakai_oleh IS NULL FOR UPDATE');
            $tk->execute([$kode]);
            $rowTk = $tk->fetch();
            if (!$rowTk) {
                $pdo->rollBack();
                respond(['message' => 'Kode token admin tidak valid atau sudah digunakan'], 403);
            }
            $tokenId = (int)$rowTk['id'];
        }
    }

    $st = $pdo->prepare('INSERT INTO users (nama, email, password, role) VALUES (?, ?, ?, ?)');
    $st->execute([$nama, $email, password_hash($pass, PASSWORD_DEFAULT), $role]);
    $newId = (int)$pdo->lastInsertId();

    if ($tokenId !== null) {
        $pdo->prepare('UPDATE admin_tokens SET dipakai_oleh = ?, dipakai_at = NOW() WHERE id = ?')
            ->execute([$newId, $tokenId]);
    }
    $pdo->commit();

    $_SESSION['user'] = ['id' => $newId, 'nama' => $nama, 'email' => $email, 'role' => $role];
    if ($isAdmin) logAdmin($pdo, $newId, 'Registrasi Admin', "Admin baru terdaftar: $email");
    respond(['message' => 'Pendaftaran berhasil', 'user' => $_SESSION['user']], 201);
}

if ($aksi === 'login') {
    $email = strtolower(trim($d['email'] ?? ''));
    $pass = $d['password'] ?? '';

    $st = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();

    if (!$u || !password_verify($pass, $u['password'])) respond(['message' => 'Email atau kata sandi salah'], 401);

    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int)$u['id'], 'nama' => $u['nama'], 'email' => $u['email'], 'role' => $u['role']];
    if ($u['role'] === 'admin') logAdmin($pdo, $u['id'], 'Login Admin', "Login dari {$_SERVER['REMOTE_ADDR']}");
    respond(['message' => 'Login berhasil', 'user' => $_SESSION['user']]);
}

respond(['message' => 'Aksi tidak dikenal'], 400);
