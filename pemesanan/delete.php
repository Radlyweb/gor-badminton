<?php
// DELETE: batalkan & hapus pemesanan yang belum Lunas, lalu kembalikan slot jadwal agar tersedia kembali
require __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !ctype_digit((string)($_POST['id'] ?? ''))) {
    flash('Permintaan pembatalan tidak valid.', 'err');
    header('Location: index.php');
    exit;
}

$id = (int)$_POST['id'];

try {
    $pdo->beginTransaction();

    $st = $pdo->prepare("SELECT id_jadwal FROM pemesanan WHERE id_pemesanan = ? FOR UPDATE");
    $st->execute([$id]);
    $row = $st->fetch();

    if (!$row) {
        $pdo->rollBack();
        flash('Data pemesanan tidak ditemukan.', 'err');
        header('Location: index.php');
        exit;
    }

    $stLunas = $pdo->prepare("SELECT COUNT(*) FROM pembayaran WHERE id_pemesanan = ? AND jenis_pembayaran = 'Pelunasan'");
    $stLunas->execute([$id]);
    if ((int)$stLunas->fetchColumn() > 0) {
        $pdo->rollBack();
        flash('DITOLAK: Pemesanan yang sudah berstatus Lunas tidak dapat dibatalkan.', 'err');
        header('Location: index.php');
        exit;
    }

    $idJadwal = (int)$row['id_jadwal'];

    // Hapus pemesanan (pembayaran DP ikut terhapus karena ON DELETE CASCADE)
    $pdo->prepare("DELETE FROM pemesanan WHERE id_pemesanan = ?")->execute([$id]);

    // Bebaskan slot jadwal agar bisa dipesan pelanggan lain
    $pdo->prepare("DELETE FROM jadwal_lapangan WHERE id_jadwal = ?")->execute([$idJadwal]);

    $pdo->commit();
    flash("Pemesanan #$id berhasil dibatalkan dan slot jadwal kembali tersedia.");
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash('Gagal membatalkan pemesanan: ' . $ex->getMessage(), 'err');
}

header('Location: index.php');
exit;
