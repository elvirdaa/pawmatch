<?php
// Khusus admin: statistik, pengajuan, admin_buat, status, hewan_simpan, hewan_hapus
require 'config.php';
requireAdmin();
$aksi = $_GET['aksi'] ?? '';

if ($aksi === 'statistik') {
    $q = fn($sql) => (int)$pdo->query($sql)->fetchColumn();
    respond([
        'hewan_aktif'  => $q("SELECT COUNT(*) FROM hewan WHERE status = 'tersedia'"),
        'pengajuan_baru' => $q("SELECT COUNT(*) FROM adopsi WHERE status = 'menunggu'"),
        'teradopsi'    => $q("SELECT COUNT(*) FROM hewan WHERE status = 'diadopsi'"),
        'total_user'   => $q("SELECT COUNT(*) FROM users WHERE role = 'user'"),
        'per_bulan'    => $pdo->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS bulan, COUNT(*) AS jumlah
             FROM adopsi GROUP BY bulan ORDER BY bulan DESC LIMIT 6"
        )->fetchAll(),
    ]);
}

if ($aksi === 'pengajuan') {
    respond($pdo->query(
        'SELECT a.id, a.status, a.alasan, a.catatan_admin, a.created_at,
                h.nama AS nama_hewan, u.nama AS pemohon
         FROM adopsi a
         JOIN hewan h ON a.hewan_id = h.id
         JOIN users u ON a.user_id = u.id
         ORDER BY a.created_at DESC'
    )->fetchAll());
}

if ($aksi === 'log_aktivitas') {
    respond($pdo->query(
        'SELECT l.id, l.aksi, l.detail, l.created_at, u.nama AS nama_admin, u.email AS email_admin
         FROM admin_logs l
         JOIN users u ON l.admin_id = u.id
         ORDER BY l.created_at DESC, l.id DESC
         LIMIT 50'
    )->fetchAll());
}

if ($aksi === 'users_list') {
    respond($pdo->query(
        'SELECT id, nama, email, role, created_at FROM users ORDER BY role DESC, nama ASC'
    )->fetchAll());
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['message' => 'Method harus POST'], 405);
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$d = stripos($contentType, 'multipart/form-data') === 0 ? $_POST : body();

if ($aksi === 'admin_buat') {
    $nama = trim($d['nama'] ?? '');
    $email = strtolower(trim($d['email'] ?? ''));
    $password = $d['password'] ?? '';

    if ($nama === '' || $email === '' || $password === '') {
        respond(['message' => 'Nama, email, dan kata sandi wajib diisi'], 400);
    }
    if (strlen($nama) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        respond(['message' => 'Nama atau format email tidak valid'], 400);
    }
    if (strlen($password) < 6) {
        respond(['message' => 'Kata sandi minimal 6 karakter'], 400);
    }

    $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $check->execute([$email]);
    if ($check->fetch()) respond(['message' => 'Email sudah terdaftar'], 409);

    try {
        $pdo->prepare("INSERT INTO users (nama, email, password, role) VALUES (?, ?, ?, 'admin')")
            ->execute([$nama, $email, password_hash($password, PASSWORD_DEFAULT)]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            respond(['message' => 'Email sudah terdaftar'], 409);
        }
        throw $e;
    }

    logAdmin($pdo, currentUser()['id'], 'Buat Akun Admin', "Mendaftarkan admin baru: $email");
    respond(['message' => 'Akun admin berhasil dibuat'], 201);
}

// Update status pengajuan + kirim notifikasi otomatis ke user
if ($aksi === 'status') {
    $id = (int)($d['id'] ?? 0);
    $status = $d['status'] ?? '';
    $catatan = trim($d['catatan_admin'] ?? '') ?: null;
    if (!in_array($status, ['menunggu', 'diterima', 'ditolak'], true)) respond(['message' => 'Status tidak valid'], 400);

    $pdo->beginTransaction();
    $pdo->prepare('UPDATE adopsi SET status = ?, catatan_admin = ? WHERE id = ?')->execute([$status, $catatan, $id]);

    $st = $pdo->prepare('SELECT a.user_id, a.hewan_id, h.nama FROM adopsi a JOIN hewan h ON a.hewan_id = h.id WHERE a.id = ?');
    $st->execute([$id]);
    $a = $st->fetch();
    if (!$a) { $pdo->rollBack(); respond(['message' => 'Pengajuan tidak ditemukan'], 404); }

    if ($status === 'diterima') {
        $pdo->prepare("UPDATE hewan SET status = 'diadopsi' WHERE id = ?")->execute([$a['hewan_id']]);
    }
    if ($status !== 'menunggu') {
        $ok = $status === 'diterima';
        $info = $catatan ? ' ' . ($ok ? 'Catatan' : 'Alasan') . ': ' . $catatan : '';
        $judul = $ok ? 'Pengajuan Adopsi Disetujui!' : 'Update Pengajuan Adopsi';
        $pesan = $ok
            ? "Selamat! Pengajuan adopsi untuk {$a['nama']} telah disetujui.$info"
            : "Mohon maaf, pengajuan adopsi untuk {$a['nama']} belum dapat disetujui.$info";
        $pdo->prepare('INSERT INTO notifikasi (user_id, adopsi_id, judul, pesan) VALUES (?, ?, ?, ?)')
            ->execute([$a['user_id'], $id, $judul, $pesan]);
    }
    $pdo->commit();
    logAdmin(
        $pdo,
        currentUser()['id'],
        'Ubah Status Pengajuan',
        "Pengajuan #{$id} ({$a['nama']}) -> {$status}" . ($catatan ? " ({$catatan})" : '')
    );
    respond(['message' => 'Status diperbarui & notifikasi terkirim ke user']);
}

// Tambah / ubah data hewan (CRUD admin)
if ($aksi === 'hewan_simpan') {
    if (
        empty($_POST) && empty($_FILES)
        && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
        && stripos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data') !== false
    ) {
        respond(['message' => 'Ukuran foto melebihi batas upload server.'], 400);
    }

    $f = ['nama', 'jenis', 'ras', 'umur', 'jenis_kelamin', 'berat', 'ukuran', 'tingkat_energi', 'deskripsi', 'lokasi', 'status'];
    $vals = [];
    foreach ($f as $k) {
        $vals[$k] = isset($d[$k]) ? trim((string)$d[$k]) : null;
    }
    $vals['ramah_anak'] = !empty($d['ramah_anak']) ? 1 : 0;
    $vals['ramah_hewan_lain'] = !empty($d['ramah_hewan_lain']) ? 1 : 0;
    if (!$vals['nama'] || !$vals['jenis']) respond(['message' => 'Nama dan jenis wajib diisi'], 400);

    $id = !empty($d['id']) ? (int)$d['id'] : 0;
    $oldPhoto = null;
    if ($id) {
        $st = $pdo->prepare('SELECT foto FROM hewan WHERE id = ?');
        $st->execute([$id]);
        $oldPhoto = $st->fetchColumn();
        if ($oldPhoto === false) respond(['message' => 'Data hewan tidak ditemukan'], 404);
    }

    $newPhoto = null;
    $upload = $_FILES['foto'] ?? null;
    if ($upload && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($upload['error'] !== UPLOAD_ERR_OK) {
            respond(['message' => 'Foto gagal diunggah. Pastikan ukuran file maksimal 2 MB.'], 400);
        }
        if ($upload['size'] > 2 * 1024 * 1024) {
            respond(['message' => 'Ukuran foto maksimal 2 MB.'], 400);
        }
        $image = @getimagesize($upload['tmp_name']);
        $mime = $image['mime'] ?? '';
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!$image || !isset($extensions[$mime])) {
            respond(['message' => 'Format foto harus JPG, PNG, atau WebP.'], 400);
        }

        $uploadDir = dirname(__DIR__) . '/uploads/hewan';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            respond(['message' => 'Folder penyimpanan foto tidak dapat dibuat.'], 500);
        }
        $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        $newPhoto = 'uploads/hewan/' . $filename;
        if (!move_uploaded_file($upload['tmp_name'], dirname(__DIR__) . '/' . $newPhoto)) {
            respond(['message' => 'Foto gagal disimpan di server.'], 500);
        }
    }

    $vals['foto'] = $newPhoto ?: ($id ? $oldPhoto : null);
    try {
        if ($id) {
            $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($vals)));
            $vals['id'] = $id;
            $pdo->prepare("UPDATE hewan SET $set WHERE id = :id")->execute($vals);
        } else {
            $cols = implode(', ', array_keys($vals));
            $ph = ':' . implode(', :', array_keys($vals));
            $pdo->prepare("INSERT INTO hewan ($cols) VALUES ($ph)")->execute($vals);
        }
    } catch (Throwable $e) {
        if ($newPhoto && is_file(dirname(__DIR__) . '/' . $newPhoto)) {
            unlink(dirname(__DIR__) . '/' . $newPhoto);
        }
        throw $e;
    }

    if ($newPhoto && preg_match('~^uploads/hewan/[a-f0-9]{32}\.(?:jpg|png|webp)$~i', (string)$oldPhoto)) {
        $oldPath = dirname(__DIR__) . '/' . $oldPhoto;
        if (is_file($oldPath)) unlink($oldPath);
    }
    if ($id) {
        logAdmin($pdo, currentUser()['id'], 'Edit Hewan', "Mengedit hewan #{$id} ({$vals['nama']})");
        respond(['message' => 'Data hewan diperbarui']);
    }
    logAdmin($pdo, currentUser()['id'], 'Tambah Hewan', "Menambahkan hewan baru: {$vals['nama']} ({$vals['jenis']})");
    respond(['message' => 'Hewan berhasil ditambahkan'], 201);
}

if ($aksi === 'hewan_hapus') {
    $id = (int)($d['id'] ?? 0);
    $st = $pdo->prepare('SELECT nama, foto FROM hewan WHERE id = ?');
    $st->execute([$id]);
    $hewan = $st->fetch();
    $nama = $hewan['nama'] ?? "#$id";
    $pdo->prepare('DELETE FROM hewan WHERE id = ?')->execute([$id]);
    if ($hewan && preg_match('~^uploads/hewan/[a-f0-9]{32}\.(?:jpg|png|webp)$~i', (string)$hewan['foto'])) {
        $photoPath = dirname(__DIR__) . '/' . $hewan['foto'];
        if (is_file($photoPath)) unlink($photoPath);
    }
    logAdmin($pdo, currentUser()['id'], 'Hapus Hewan', "Menghapus hewan: $nama");
    respond(['message' => 'Hewan dihapus']);
}

if ($aksi === 'reset_user_password') {
    $userId = (int)($d['user_id'] ?? 0);
    $newPass = $d['new_password'] ?? '';
    if ($userId <= 0) respond(['message' => 'Pilih akun terlebih dahulu'], 400);
    if (strlen($newPass) < 6) respond(['message' => 'Kata sandi baru minimal 6 karakter'], 400);

    $st = $pdo->prepare('SELECT id, nama, email, role FROM users WHERE id = ?');
    $st->execute([$userId]);
    $target = $st->fetch();
    if (!$target) respond(['message' => 'Akun tidak ditemukan'], 404);

    $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
        ->execute([password_hash($newPass, PASSWORD_DEFAULT), $userId]);
    logAdmin($pdo, currentUser()['id'], 'Reset Password Akun', "Mereset password {$target['email']} ({$target['role']})");
    respond(['message' => "Password untuk {$target['email']} berhasil direset"]);
}

respond(['message' => 'Aksi tidak dikenal'], 400);
