<?php
require __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !ctype_digit((string)($_POST['id'] ?? ''))) {
    flash('Permintaan hapus tidak valid.', 'err');
    header('Location: index.php');
    exit;
}

$id = (int)$_POST['id'];
try {
    $del = $pdo->prepare("DELETE FROM pelanggan WHERE id_pelanggan = ?");
    $del->execute([$id]);
    flash('Data pelanggan berhasil dihapus.');
} catch (PDOException $ex) {
    flash('Tidak dapat menghapus pelanggan karena masih memiliki riwayat pemesanan (ON DELETE RESTRICT).', 'err');
}

header('Location: index.php');
exit;
