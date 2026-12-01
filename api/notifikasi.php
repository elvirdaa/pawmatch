<?php
// GET: daftar notifikasi user | POST {id}: tandai sudah dibaca
require 'config.php';
$u = requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)(body()['id'] ?? 0);
    $pdo->prepare('UPDATE notifikasi SET dibaca = 1 WHERE id = ? AND user_id = ?')->execute([$id, $u['id']]);
    respond(['message' => 'Notifikasi ditandai sudah dibaca']);
}

$st = $pdo->prepare('SELECT * FROM notifikasi WHERE user_id = ? ORDER BY created_at DESC');
$st->execute([$u['id']]);
respond($st->fetchAll());
