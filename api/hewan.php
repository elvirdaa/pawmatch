<?php
// GET: daftar hewan (publik). Jika user login & sudah isi preferensi, ikut dihitung skor match.
require 'config.php';

$hewan = $pdo->query(
    "SELECT * FROM hewan WHERE status IS NULL OR status <> 'diadopsi' ORDER BY id"
)->fetchAll();

$u = currentUser();
$pref = null;
if ($u) {
    $st = $pdo->prepare('SELECT * FROM preferensi_user WHERE user_id = ?');
    $st->execute([$u['id']]);
    $pref = $st->fetch();
}

foreach ($hewan as &$h) {
    $h['skor_kecocokan'] = $pref ? hitungSkor($h, $pref) : null;
}
respond($hewan);
