<?php
// DETAIL PEMESANAN: Menampilkan seluruh detail_pesanan & 1 pembayaran (Fase 1 & Fase 2)
require __DIR__ . '/../config/db.php';

$id = $_GET['id'] ?? ($_POST['id_pesanan'] ?? '');
if (!ctype_digit((string)$id)) {
    flash('ID pemesanan tidak valid.', 'err');
    header('Location: index.php');
    exit;
}

$st = $pdo->prepare("
    SELECT p.*, pl.nama_pelanggan, pl.no_hp, pl.email, pl.alamat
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

$lapangan = $pdo->query("SELECT * FROM lapangan ORDER BY id_lapangan LIMIT 1")->fetch();
$daftarAdmin = $pdo->query("
    SELECT a.id_karyawan, k.nama_karyawan
    FROM admin a JOIN karyawan k ON a.id_karyawan = k.id_karyawan
    ORDER BY a.id_karyawan
")->fetchAll();

$errors = [];

// Aksi 1: Tambah slot detail_pesanan tambahan ke dalam pesanan yang masih 'Menunggu Pembayaran'
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'tambah_detail') {
    if ($pesanan['status_pemesanan'] !== 'Menunggu Pembayaran') {
        $errors[] = 'Detail jadwal hanya dapat ditambahkan saat pesanan berstatus Menunggu Pembayaran.';
    } else {
        $tgl = trim($_POST['tanggal_pakai'] ?? '');
        $jm  = (int)($_POST['jam_mulai'] ?? 0);
        $dur = (int)($_POST['durasi'] ?? 0);
        $adm = (int)($_POST['id_karyawan'] ?? 0);

        if (!tanggal_valid($tgl) || $jm < 8 || $dur < 1 || ($jm + $dur) > 22 || $adm <= 0) {
            $errors[] = 'Input jadwal tambahan tidak valid (jam operasional 08:00 - 22:00).';
        } else {
            try {
                $pdo->prepare("
                    INSERT INTO detail_pesanan (id_pesanan, id_lapangan, id_karyawan, tanggal_pakai, jam_mulai, jam_selesai)
                    VALUES (?, ?, ?, ?, ?, ?)
                ")->execute([
                    (int)$id,
                    (int)$lapangan['id_lapangan'],
                    $adm,
                    $tgl,
                    sprintf('%02d:00:00', $jm),
                    sprintf('%02d:00:00', $jm + $dur),
                ]);
                flash('Detail jadwal berhasil ditambahkan ke pesanan #' . (int)$id . '.');
                header('Location: detail.php?id=' . (int)$id);
                exit;
            } catch (Throwable $ex) {
                $errors[] = $ex->getMessage();
            }
        }
    }
}

// Aksi 2: Catat 1 pembayaran lunas (jika belum ada catatan pembayaran)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'catat_pembayaran') {
    $metode = trim($_POST['metode_pembayaran'] ?? '');
    $jumlah = trim($_POST['jumlah_bayar'] ?? '');
    $statusB = trim($_POST['status_pembayaran'] ?? 'Berhasil');

    if (!in_array($metode, ['QRIS', 'Transfer Bank', 'E-Wallet', 'Tunai'], true)) {
        $errors[] = 'Metode pembayaran tidak valid.';
    }
    if (!in_array($statusB, ['Menunggu', 'Berhasil', 'Gagal'], true)) {
        $errors[] = 'Status pembayaran tidak valid.';
    }
    if (!is_numeric($jumlah) || (float)$jumlah < 0) {
        $errors[] = 'Jumlah pembayaran tidak boleh negatif.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("
                INSERT INTO pembayaran (id_pesanan, tanggal_bayar, metode_pembayaran, jumlah_bayar, status_pembayaran)
                VALUES (?, CURRENT_DATE, ?, ?, ?)
            ")->execute([(int)$id, $metode, (float)$jumlah, $statusB]);

            if ($statusB === 'Berhasil' && $pesanan['status_pemesanan'] === 'Menunggu Pembayaran') {
                $pdo->prepare("UPDATE pesanan SET status_pemesanan = 'Dikonfirmasi' WHERE id_pesanan = ?")
                    ->execute([(int)$id]);
            }

            $pdo->commit();
            flash('Pembayaran berhasil dicatat untuk pesanan #' . (int)$id . '.');
            header('Location: detail.php?id=' . (int)$id);
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Gagal mencatat pembayaran (satu pesanan maksimal 1 pembayaran): ' . $ex->getMessage();
        }
    }
}

$stDet = $pdo->prepare("
    SELECT d.*, l.tarif_per_jam, k.nama_karyawan AS nama_admin
    FROM detail_pesanan d
    JOIN lapangan l ON d.id_lapangan = l.id_lapangan
    JOIN karyawan k ON d.id_karyawan = k.id_karyawan
    WHERE d.id_pesanan = ?
    ORDER BY d.tanggal_pakai ASC, d.jam_mulai ASC
");
$stDet->execute([(int)$id]);
$details = $stDet->fetchAll();

$totalSubtotal = array_sum(array_column($details, 'subtotal'));

$stPay = $pdo->prepare("SELECT * FROM pembayaran WHERE id_pesanan = ?");
$stPay->execute([(int)$id]);
$pembayaran = $stPay->fetch();

$base  = '../';
$title = 'Detail Pemesanan #' . (int)$id . ' - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<div class="top">
  <h1>Detail Pemesanan #<?= (int)$id ?></h1>
  <div>
    <a class="btn btn-edit" href="edit.php?id=<?= (int)$id ?>">Edit Status / Pembayaran</a>
    <a class="btn btn-gray" href="index.php">&larr; Kembali</a>
  </div>
</div>

<?php foreach ($errors as $er): ?>
  <div class="msg err"><?= e($er) ?></div>
<?php endforeach; ?>

<div class="card">
  <h2>Informasi Utama Pemesanan</h2>
  <table>
    <tr><th style="width:220px">Pelanggan</th><td><strong><?= e($pesanan['nama_pelanggan']) ?></strong> (<?= e($pesanan['no_hp']) ?> &bull; <?= e($pesanan['email']) ?>)</td></tr>
    <tr><th>Tanggal Pemesanan</th><td><?= e($pesanan['tanggal_pemesanan']) ?></td></tr>
    <tr><th>Status Pemesanan</th><td><strong><?= e($pesanan['status_pemesanan']) ?></strong></td></tr>
    <tr><th>Total Biaya Sewa</th><td><strong><?= rupiah($totalSubtotal) ?></strong></td></tr>
  </table>
</div>

<div class="card">
  <h2>Rincian Jadwal Penggunaan Lapangan (<code>detail_pesanan</code>)</h2>
  <table>
    <thead>
      <tr>
        <th>Lapangan</th>
        <th>Tanggal Pakai</th>
        <th>Jam Mulai</th>
        <th>Jam Selesai</th>
        <th>Tarif / Jam</th>
        <th>Admin Pencatat</th>
        <th>Subtotal</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($details as $d): ?>
        <tr>
          <td>Lapangan #<?= (int)$d['id_lapangan'] ?></td>
          <td><?= e($d['tanggal_pakai']) ?></td>
          <td><?= e(substr($d['jam_mulai'], 0, 5)) ?></td>
          <td><?= e(substr($d['jam_selesai'], 0, 5)) ?></td>
          <td><?= rupiah($d['tarif_per_jam']) ?></td>
          <td><?= e($d['nama_admin']) ?></td>
          <td><strong><?= rupiah($d['subtotal']) ?></strong></td>
        </tr>
      <?php endforeach; ?>
      <tr>
        <th colspan="6" style="text-align:right">Total Tagihan Pesanan:</th>
        <th><?= rupiah($totalSubtotal) ?></th>
      </tr>
    </tbody>
  </table>

  <?php if ($pesanan['status_pemesanan'] === 'Menunggu Pembayaran' && $lapangan): ?>
    <hr style="border:0;border-top:1px solid #e5e7eb;margin:18px 0">
    <h3>+ Tambah Detail Jadwal ke Pesanan Ini</h3>
    <form method="post" style="display:flex;flex-wrap:wrap;gap:10px;align-items:end">
      <input type="hidden" name="aksi" value="tambah_detail">
      <input type="hidden" name="id_pesanan" value="<?= (int)$id ?>">
      <div>
        <label style="margin-top:0">Tanggal Pakai</label>
        <input type="date" name="tanggal_pakai" value="<?= date('Y-m-d') ?>" style="width:165px" required>
      </div>
      <div>
        <label style="margin-top:0">Jam Mulai</label>
        <select name="jam_mulai" style="width:115px" required>
          <?php for ($j = 8; $j <= 21; $j++): ?>
            <option value="<?= $j ?>"><?= sprintf('%02d:00', $j) ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div>
        <label style="margin-top:0">Durasi</label>
        <select name="durasi" style="width:140px" required>
          <?php for ($d = 1; $d <= 6; $d++): ?>
            <option value="<?= $d ?>"><?= $d ?> Jam</option>
          <?php endfor; ?>
        </select>
      </div>
      <div>
        <label style="margin-top:0">Admin</label>
        <select name="id_karyawan" style="width:170px" required>
          <?php foreach ($daftarAdmin as $adm): ?>
            <option value="<?= (int)$adm['id_karyawan'] ?>"><?= e($adm['nama_karyawan']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn btn-info" type="submit" style="height:38px">Tambah Slot</button>
    </form>
  <?php endif; ?>
</div>

<div class="card">
  <h2>Informasi Pembayaran (Maksimal 1 Pembayaran per Pesanan)</h2>
  <?php if ($pembayaran): ?>
    <table>
      <tr><th style="width:220px">ID Pembayaran</th><td>#<?= (int)$pembayaran['id_pembayaran'] ?></td></tr>
      <tr><th>Tanggal Bayar</th><td><?= e($pembayaran['tanggal_bayar']) ?></td></tr>
      <tr><th>Metode Pembayaran</th><td><strong><?= e($pembayaran['metode_pembayaran']) ?></strong></td></tr>
      <tr><th>Jumlah Dibayarkan</th><td><strong><?= rupiah($pembayaran['jumlah_bayar']) ?></strong></td></tr>
      <tr>
        <th>Status Pembayaran</th>
        <td>
          <span class="badge <?= $pembayaran['status_pembayaran'] === 'Berhasil' ? 'b-ok' : ($pembayaran['status_pembayaran'] === 'Menunggu' ? 'b-warn' : 'b-err') ?>">
            <?= e($pembayaran['status_pembayaran']) ?>
          </span>
        </td>
      </tr>
    </table>
  <?php elseif ($pesanan['status_pemesanan'] !== 'Dibatalkan'): ?>
    <p style="font-size:14px;color:#4b5563;margin-top:0">Pesanan ini belum memiliki catatan pembayaran. Catat pelunasan di bawah ini:</p>
    <form method="post">
      <input type="hidden" name="aksi" value="catat_pembayaran">
      <input type="hidden" name="id_pesanan" value="<?= (int)$id ?>">

      <label for="metode_pembayaran">Metode Pembayaran *</label>
      <select name="metode_pembayaran" id="metode_pembayaran" required>
        <?php foreach (['QRIS', 'Transfer Bank', 'E-Wallet', 'Tunai'] as $mp): ?>
          <option value="<?= $mp ?>"><?= $mp ?></option>
        <?php endforeach; ?>
      </select>

      <label for="jumlah_bayar">Jumlah Dibayarkan (Rp) *</label>
      <input type="number" name="jumlah_bayar" id="jumlah_bayar" step="1000" min="0" value="<?= (int)$totalSubtotal ?>" required>

      <label for="status_pembayaran">Status Pembayaran *</label>
      <select name="status_pembayaran" id="status_pembayaran" required>
        <option value="Berhasil">Berhasil (Lunas)</option>
        <option value="Menunggu">Menunggu</option>
        <option value="Gagal">Gagal</option>
      </select>

      <div class="actions">
        <button class="btn btn-add" type="submit">Simpan Pembayaran</button>
      </div>
    </form>
  <?php else: ?>
    <p style="font-size:14px;color:#6b7280;margin:0">Pesanan telah dibatalkan dan tidak memiliki transaksi pembayaran.</p>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
