<?php
// UPDATE: Perbarui status pemesanan & informasi/status verifikasi pembayaran (Fase 1 & Fase 2)
require __DIR__ . '/../config/db.php';

$id = $_GET['id'] ?? ($_POST['id'] ?? '');
if (!ctype_digit((string)$id)) {
    flash('ID pemesanan tidak valid.', 'err');
    header('Location: index.php');
    exit;
}

$st = $pdo->prepare("
    SELECT p.*, pl.nama_pelanggan, pl.no_hp,
           COALESCE((SELECT SUM(subtotal) FROM detail_pesanan WHERE id_pesanan = p.id_pesanan), 0) AS total_tagihan
    FROM pesanan p
    JOIN pelanggan pl ON p.id_pelanggan = pl.id_pelanggan
    WHERE p.id_pesanan = ?
");
$st->execute([(int)$id]);
$pesanan = $st->fetch();
if (!$pesanan) {
    flash('Data pemesanan tidak ditemukan.', 'err');
    header('Location: index.php');
    exit;
}

$stPay = $pdo->prepare("SELECT * FROM pembayaran WHERE id_pesanan = ?");
$stPay->execute([(int)$id]);
$pembayaran = $stPay->fetch();

$errors = [];
$old = [
    'status_pemesanan'  => $pesanan['status_pemesanan'],
    'ada_pembayaran'    => $pembayaran ? 'ya' : 'tidak',
    'tanggal_bayar'     => $pembayaran ? $pembayaran['tanggal_bayar'] : date('Y-m-d'),
    'metode_pembayaran' => $pembayaran ? $pembayaran['metode_pembayaran'] : 'QRIS',
    'jumlah_bayar'      => $pembayaran ? (string)(int)$pembayaran['jumlah_bayar'] : (string)(int)$pesanan['total_tagihan'],
    'status_pembayaran' => $pembayaran ? $pembayaran['status_pembayaran'] : 'Berhasil',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['status_pemesanan']  = trim($_POST['status_pemesanan'] ?? '');
    $old['ada_pembayaran']    = trim($_POST['ada_pembayaran'] ?? 'tidak');
    $old['tanggal_bayar']     = trim($_POST['tanggal_bayar'] ?? date('Y-m-d'));
    $old['metode_pembayaran'] = trim($_POST['metode_pembayaran'] ?? 'QRIS');
    $old['jumlah_bayar']      = trim($_POST['jumlah_bayar'] ?? '0');
    $old['status_pembayaran'] = trim($_POST['status_pembayaran'] ?? 'Menunggu');

    if (!in_array($old['status_pemesanan'], ['Menunggu Pembayaran', 'Dikonfirmasi', 'Selesai', 'Dibatalkan'], true)) {
        $errors[] = 'Status pemesanan tidak valid.';
    }

    if ($old['ada_pembayaran'] === 'ya') {
        if (!tanggal_valid($old['tanggal_bayar'])) {
            $errors[] = 'Tanggal bayar tidak valid.';
        }
        if (!in_array($old['metode_pembayaran'], ['QRIS', 'Transfer Bank', 'E-Wallet', 'Tunai'], true)) {
            $errors[] = 'Metode pembayaran tidak valid.';
        }
        if (!in_array($old['status_pembayaran'], ['Menunggu', 'Berhasil', 'Gagal'], true)) {
            $errors[] = 'Status pembayaran tidak valid.';
        }
        if (!is_numeric($old['jumlah_bayar']) || (float)$old['jumlah_bayar'] < 0) {
            $errors[] = 'Jumlah pembayaran tidak boleh negatif.';
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            // 1. Kelola tabel PEMBAYARAN terlebih dahulu (1 pesanan maks 1 pembayaran)
            if ($old['ada_pembayaran'] === 'ya') {
                if ($pembayaran) {
                    $pdo->prepare("
                        UPDATE pembayaran
                        SET tanggal_bayar = ?, metode_pembayaran = ?, jumlah_bayar = ?, status_pembayaran = ?
                        WHERE id_pesanan = ?
                    ")->execute([
                        $old['tanggal_bayar'],
                        $old['metode_pembayaran'],
                        (float)$old['jumlah_bayar'],
                        $old['status_pembayaran'],
                        (int)$id,
                    ]);
                } else {
                    $pdo->prepare("
                        INSERT INTO pembayaran (id_pesanan, tanggal_bayar, metode_pembayaran, jumlah_bayar, status_pembayaran)
                        VALUES (?, ?, ?, ?, ?)
                    ")->execute([
                        (int)$id,
                        $old['tanggal_bayar'],
                        $old['metode_pembayaran'],
                        (float)$old['jumlah_bayar'],
                        $old['status_pembayaran'],
                    ]);
                }

                // Jika status pembayaran menjadi Berhasil dan status pesanan masih Menunggu Pembayaran, otomatis Dikonfirmasi
                if ($old['status_pembayaran'] === 'Berhasil' && $old['status_pemesanan'] === 'Menunggu Pembayaran') {
                    $old['status_pemesanan'] = 'Dikonfirmasi';
                }
            }

            // 2. Update status_pemesanan (Trigger 3 akan menolak jika sudah Berhasil dibayar namun diubah ke Dibatalkan)
            $pdo->prepare("UPDATE pesanan SET status_pemesanan = ? WHERE id_pesanan = ?")
                ->execute([$old['status_pemesanan'], (int)$id]);

            $pdo->commit();
            flash('Perubahan pemesanan & pembayaran #' . (int)$id . ' berhasil disimpan.');
            header('Location: detail.php?id=' . (int)$id);
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $ex->getMessage();
        }
    }
}

$base  = '../';
$title = 'Edit Pemesanan #' . (int)$id . ' - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<div class="top">
  <h1>Edit Status Pemesanan &amp; Pembayaran #<?= (int)$id ?></h1>
  <a class="btn btn-gray" href="index.php">&larr; Kembali</a>
</div>

<div class="card">
  <p style="margin-top:0;font-size:14px">
    Pelanggan: <strong><?= e($pesanan['nama_pelanggan']) ?></strong> (<?= e($pesanan['no_hp']) ?>) &bull;
    Total Tagihan Jadwal: <strong><?= rupiah($pesanan['total_tagihan']) ?></strong>
  </p>

  <?php foreach ($errors as $er): ?>
    <div class="msg err"><?= e($er) ?></div>
  <?php endforeach; ?>

  <form method="post">
    <input type="hidden" name="id" value="<?= (int)$id ?>">

    <h2>1. Status Pemesanan</h2>
    <label for="status_pemesanan">Status Pemesanan *</label>
    <select name="status_pemesanan" id="status_pemesanan" required>
      <?php foreach (['Menunggu Pembayaran', 'Dikonfirmasi', 'Selesai', 'Dibatalkan'] as $stOpt): ?>
        <option value="<?= $stOpt ?>" <?= $old['status_pemesanan'] === $stOpt ? 'selected' : '' ?>><?= $stOpt ?></option>
      <?php endforeach; ?>
    </select>
    <small class="hint">Aturan Fase 1: Pesanan yang sudah dibayar (<code>Berhasil</code>) tidak dapat diubah menjadi <code>Dibatalkan</code>.</small>

    <hr style="border:0;border-top:1px solid #e5e7eb;margin:20px 0">
    <h2>2. Data Pembayaran (Maksimal 1 Pembayaran per Pesanan)</h2>

    <?php if ($pembayaran): ?>
      <input type="hidden" name="ada_pembayaran" value="ya">
    <?php else: ?>
      <label for="ada_pembayaran">Catat Pembayaran Sekarang?</label>
      <select name="ada_pembayaran" id="ada_pembayaran">
        <option value="tidak" <?= $old['ada_pembayaran'] === 'tidak' ? 'selected' : '' ?>>Belum Ada Pembayaran</option>
        <option value="ya" <?= $old['ada_pembayaran'] === 'ya' ? 'selected' : '' ?>>Ya, Catat Pembayaran</option>
      </select>
    <?php endif; ?>

    <label for="tanggal_bayar">Tanggal Pembayaran</label>
    <input type="date" name="tanggal_bayar" id="tanggal_bayar" value="<?= e($old['tanggal_bayar']) ?>">

    <label for="metode_pembayaran">Metode Pembayaran</label>
    <select name="metode_pembayaran" id="metode_pembayaran">
      <?php foreach (['QRIS', 'Transfer Bank', 'E-Wallet', 'Tunai'] as $mp): ?>
        <option value="<?= $mp ?>" <?= $old['metode_pembayaran'] === $mp ? 'selected' : '' ?>><?= $mp ?></option>
      <?php endforeach; ?>
    </select>

    <label for="jumlah_bayar">Jumlah Dibayarkan (Rp)</label>
    <input type="number" name="jumlah_bayar" id="jumlah_bayar" step="1000" min="0" value="<?= e($old['jumlah_bayar']) ?>">

    <label for="status_pembayaran">Status Verifikasi Pembayaran</label>
    <select name="status_pembayaran" id="status_pembayaran">
      <?php foreach (['Menunggu', 'Berhasil', 'Gagal'] as $sb): ?>
        <option value="<?= $sb ?>" <?= $old['status_pembayaran'] === $sb ? 'selected' : '' ?>><?= $sb ?></option>
      <?php endforeach; ?>
    </select>

    <div class="actions">
      <button class="btn btn-edit" type="submit">Simpan Perubahan</button>
      <a class="btn btn-gray" href="detail.php?id=<?= (int)$id ?>">Batal</a>
    </div>
  </form>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
