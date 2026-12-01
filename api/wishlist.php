<?php
// GET: daftar wishlist user | POST {hewan_id}: toggle tambah/hapus
require 'config.php';
$u = requireLogin();
if ($u['role'] === 'admin') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') respond(['message' => 'Admin tidak menggunakan wishlist'], 403);
    respond([]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $hewanId = (int)(body()['hewan_id'] ?? 0);
    if (!$hewanId) respond(['message' => 'hewan_id wajib diisi'], 400);

    $cek = $pdo->prepare('SELECT id FROM wishlist WHERE user_id = ? AND hewan_id = ?');
    $cek->execute([$u['id'], $hewanId]);

    if ($cek->fetch()) {
        $pdo->prepare('DELETE FROM wishlist WHERE user_id = ? AND hewan_id = ?')->execute([$u['id'], $hewanId]);
        respond(['status' => 'removed', 'message' => 'Dihapus dari wishlist']);
    }
    $pdo->prepare('INSERT INTO wishlist (user_id, hewan_id) VALUES (?, ?)')->execute([$u['id'], $hewanId]);
    respond(['status' => 'added', 'message' => 'Ditambahkan ke wishlist']);
}

$st = $pdo->prepare('SELECT hewan_id FROM wishlist WHERE user_id = ? ORDER BY created_at DESC');
$st->execute([$u['id']]);
respond(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
