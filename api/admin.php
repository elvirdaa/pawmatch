<?php
// Khusus admin: ?aksi=statistik | pengajuan | status (POST) | hewan_simpan (POST) | hewan_hapus (POST)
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

if ($aksi === 'token_list') {
    respond($pdo->query(
        'SELECT t.id, t.token, t.created_at, t.dipakai_at,
                u1.nama AS pembuat, u2.nama AS pemakai, u2.email AS email_pemakai
         FROM admin_tokens t
         JOIN users u1 ON t.dibuat_oleh = u1.id
         LEFT JOIN users u2 ON t.dipakai_oleh = u2.id
         ORDER BY t.created_at DESC'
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['message' => 'Method harus POST'], 405);
$d = body();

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
    $f = ['nama', 'jenis', 'ras', 'umur', 'jenis_kelamin', 'berat', 'ukuran', 'tingkat_energi', 'deskripsi', 'lokasi', 'foto', 'status'];
    $vals = [];
    foreach ($f as $k) $vals[$k] = $d[$k] ?? null;
    $vals['ramah_anak'] = !empty($d['ramah_anak']) ? 1 : 0;
    $vals['ramah_hewan_lain'] = !empty($d['ramah_hewan_lain']) ? 1 : 0;
    if (!$vals['nama'] || !$vals['jenis']) respond(['message' => 'Nama dan jenis wajib diisi'], 400);

    if (!empty($d['id'])) {
        $set = implode(', ', array_map(fn($k) => "$k = :$k", array_keys($vals)));
        $vals['id'] = (int)$d['id'];
        $pdo->prepare("UPDATE hewan SET $set WHERE id = :id")->execute($vals);
        logAdmin($pdo, currentUser()['id'], 'Edit Hewan', "Mengedit hewan #{$vals['id']} ({$vals['nama']})");
        respond(['message' => 'Data hewan diperbarui']);
    }
    $cols = implode(', ', array_keys($vals));
    $ph = ':' . implode(', :', array_keys($vals));
    $pdo->prepare("INSERT INTO hewan ($cols) VALUES ($ph)")->execute($vals);
    logAdmin($pdo, currentUser()['id'], 'Tambah Hewan', "Menambahkan hewan baru: {$vals['nama']} ({$vals['jenis']})");
    respond(['message' => 'Hewan berhasil ditambahkan'], 201);
}

if ($aksi === 'hewan_hapus') {
    $id = (int)($d['id'] ?? 0);
    $st = $pdo->prepare('SELECT nama FROM hewan WHERE id = ?');
    $st->execute([$id]);
    $nama = $st->fetchColumn() ?: "#$id";
    $pdo->prepare('DELETE FROM hewan WHERE id = ?')->execute([$id]);
    logAdmin($pdo, currentUser()['id'], 'Hapus Hewan', "Menghapus hewan: $nama");
    respond(['message' => 'Hewan dihapus']);
}

if ($aksi === 'token_buat') {
    $token = 'PM-' . strtoupper(bin2hex(random_bytes(4)));
    $pdo->prepare('INSERT INTO admin_tokens (token, dibuat_oleh) VALUES (?, ?)')
        ->execute([$token, currentUser()['id']]);
    logAdmin($pdo, currentUser()['id'], 'Buat Kode Register', "Membuat kode token $token");
    respond(['message' => 'Kode register admin berhasil dibuat', 'token' => $token], 201);
}

respond(['message' => 'Aksi tidak dikenal'], 400);
