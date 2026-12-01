<?php
// BATALKAN PESANAN: Mengubah status_pemesanan menjadi 'Dibatalkan' (riwayat tetap tersimpan, slot kembali kosong)
// Trigger trg_cegah_batal_setelah_bayar otomatis menolak pembatalan jika pembayaran sudah 'Berhasil'.
require __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !ctype_digit((string)($_POST['id'] ?? ''))) {
    flash('Permintaan pembatalan tidak valid.', 'err');
    header('Location: index.php');
    exit;
}

$id = (int)$_POST['id'];

try {
    $pdo->beginTransaction();

    $pdo->prepare("UPDATE pesanan SET status_pemesanan = 'Dibatalkan' WHERE id_pesanan = ?")
        ->execute([$id]);

    // Jika ada pembayaran berstatus 'Menunggu', ubah menjadi 'Gagal'
    $pdo->prepare("
        UPDATE pembayaran
        SET status_pembayaran = 'Gagal'
        WHERE id_pesanan = ? AND status_pembayaran = 'Menunggu'
    ")->execute([$id]);

    $pdo->commit();
    flash("Pemesanan #$id berhasil dibatalkan dan slot jadwal kembali tersedia.");
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    flash('DITOLAK: ' . $ex->getMessage(), 'err');
}

header('Location: index.php');
exit;
