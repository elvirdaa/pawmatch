<?php
// GET: ambil preferensi user | POST: simpan/update preferensi (kuesioner)
require 'config.php';
$u = requireLogin();
if ($u['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    respond(['message' => 'Admin tidak mengisi preferensi adopsi'], 403);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $d = body();
    $st = $pdo->prepare(
        'INSERT INTO preferensi_user (user_id, preferensi_jenis, preferensi_ukuran, tingkat_aktivitas, punya_anak, punya_hewan_lain)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            preferensi_jenis = VALUES(preferensi_jenis),
            preferensi_ukuran = VALUES(preferensi_ukuran),
            tingkat_aktivitas = VALUES(tingkat_aktivitas),
            punya_anak = VALUES(punya_anak),
            punya_hewan_lain = VALUES(punya_hewan_lain)'
    );
    $st->execute([
        $u['id'],
        $d['jenis_hewan'] ?? 'Semua',
        $d['ukuran'] ?? 'sedang',
        $d['tingkat_energi'] ?? 'sedang',
        !empty($d['punya_anak']) ? 1 : 0,
        !empty($d['punya_hewan_lain']) ? 1 : 0,
    ]);
    respond(['message' => 'Preferensi berhasil disimpan']);
}

$st = $pdo->prepare('SELECT * FROM preferensi_user WHERE user_id = ?');
$st->execute([$u['id']]);
respond($st->fetch() ?: null);
