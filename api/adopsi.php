<?php
// GET: riwayat pengajuan milik user | POST: ajukan adopsi baru
require 'config.php';
$u = requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($u['role'] === 'admin') respond(['message' => 'Admin tidak dapat mengajukan adopsi'], 403);
    $d = body();
    $hewanId = (int)($d['hewan_id'] ?? 0);
    $alasan = trim($d['alasan'] ?? '');
    if (!$hewanId || $alasan === '') respond(['message' => 'Data belum lengkap'], 400);

    $h = $pdo->prepare('SELECT status FROM hewan WHERE id = ?');
    $h->execute([$hewanId]);
    $row = $h->fetch();
    if (!$row) respond(['message' => 'Hewan tidak ditemukan'], 404);
    if ($row['status'] !== 'tersedia') respond(['message' => 'Hewan ini sedang tidak tersedia'], 409);

    $dup = $pdo->prepare("SELECT id FROM adopsi WHERE user_id = ? AND hewan_id = ? AND status = 'menunggu'");
    $dup->execute([$u['id'], $hewanId]);
    if ($dup->fetch()) respond(['message' => 'Kamu sudah mengajukan adopsi hewan ini'], 409);

    $pdo->prepare('INSERT INTO adopsi (user_id, hewan_id, alasan) VALUES (?, ?, ?)')
        ->execute([$u['id'], $hewanId, $alasan]);
    respond(['message' => 'Pengajuan adopsi berhasil dikirim', 'id' => (int)$pdo->lastInsertId()], 201);
}

$st = $pdo->prepare(
    'SELECT a.id, a.hewan_id, a.alasan, a.status, a.catatan_admin, a.created_at, h.nama AS nama_hewan
     FROM adopsi a JOIN hewan h ON a.hewan_id = h.id
     WHERE a.user_id = ? ORDER BY a.created_at DESC'
);
$st->execute([$u['id']]);
respond($st->fetchAll());
