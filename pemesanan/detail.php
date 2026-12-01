<?php
// DETAIL PEMESANAN: rincian jadwal, riwayat pembayaran bertahap (DP / Pelunasan / Transaksi Tambahan)
require __DIR__ . '/../config/db.php';

$id = $_GET['id'] ?? ($_POST['id_pemesanan'] ?? '');
if (!ctype_digit((string)$id)) {
    flash('ID pemesanan tidak valid.', 'err');
    header('Location: index.php');
    exit;
}

$st = $pdo->prepare("
    SELECT pm.*, pl.nama AS nama_pelanggan, pl.no_telepon,
           jl.tanggal AS tanggal_main, jl.waktu_mulai, jl.waktu_selesai, jl.status_ketersediaan,
           l.nama_lapangan, l.harga AS harga_per_jam
    FROM pemesanan pm
    JOIN pelanggan pl       ON pm.id_pelanggan = pl.id_pelanggan
    JOIN jadwal_lapangan jl ON pm.id_jadwal    = jl.id_jadwal
    JOIN lapangan l         ON jl.id_lapangan  = l.id_lapangan
    WHERE pm.id_pemesanan = ?
");
$st->execute([$id]);
$pesanan = $st->fetch();

if (!$pesanan) {
    flash('Data pemesanan tidak ditemukan.', 'err');
    header('Location: index.php');
    exit;
}

$daftarAdmin = $pdo->query("SELECT id_karyawan, nama FROM karyawan WHERE jabatan = 'Admin' ORDER BY id_karyawan")->fetchAll();
$errors = [];

// Aksi tambah catatan pembayaran (misal: pelunasan setelah DP atau transaksi tambahan)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'tambah_pembayaran') {
    $jenisBayar  = trim($_POST['jenis_pembayaran'] ?? '');
    $jumlahBayar = trim($_POST['jumlah_bayar'] ?? '');
    $idAdmin     = trim($_POST['id_admin'] ?? '');

    if (!in_array($jenisBayar, ['DP', 'Pelunasan', 'Transaksi Tambahan'], true)) {
        $errors[] = 'Jenis pembayaran tidak valid.';
    }
    if (!is_numeric($jumlahBayar) || (float)$jumlahBayar <= 0) {
        $errors[] = 'Jumlah pembayaran harus lebih besar dari 0.';
    }
    if (!ctype_digit($idAdmin)) {
        $errors[] = 'Admin verifikator wajib dipilih.';
    }

    if (!$errors) {
        try {
            $pdo->prepare("
                INSERT INTO pembayaran (id_pemesanan, id_admin, jenis_pembayaran, jumlah_bayar, tanggal_bayar)
                VALUES (?, ?, ?, ?, CURRENT_DATE)
            ")->execute([$id, $idAdmin, $jenisBayar, (float)$jumlahBayar]);

            flash('Catatan pembayaran berhasil ditambahkan.');
            header('Location: detail.php?id=' . (int)$id);
            exit;
        } catch (Throwable $ex) {
            $errors[] = $ex->getMessage();
        }
    }
}

$stPay = $pdo->prepare("
    SELECT pb.*, k.nama AS nama_admin
    FROM pembayaran pb
    JOIN karyawan k ON pb.id_admin = k.id_karyawan
    WHERE pb.id_pemesanan = ?
    ORDER BY pb.id_pembayaran ASC
");
$stPay->execute([$id]);
$payments = $stPay->fetchAll();

$durasiJam   = max(1, (int)substr($pesanan['waktu_selesai'], 0, 2) - (int)substr($pesanan['waktu_mulai'], 0, 2));
$totalSewa   = $durasiJam * (float)$pesanan['harga_per_jam'];
$totalBayar  = array_sum(array_column($payments, 'jumlah_bayar'));
$sisaTagihan = max(0, $totalSewa - $totalBayar);

$isLunas = false;
foreach ($payments as $pRow) {
    if ($pRow['jenis_pembayaran'] === 'Pelunasan') {
        $isLunas = true;
        break;
    }
}
$statusBayar = count($payments) === 0 ? 'Belum Bayar' : ($isLunas ? 'Lunas' : 'Baru DP (Belum Lunas)');

$base  = '../';
$title = 'Detail Pemesanan #' . (int)$id . ' - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<div class="top">
  <h1>Detail Pemesanan #<?= (int)$id ?></h1>
  <div>
    <a class="btn btn-edit" href="edit.php?id=<?= (int)$id ?>">Edit Status/Bayar</a>
    <a class="btn btn-gray" href="index.php">&larr; Kembali</a>
  </div>
</div>

<?php foreach ($errors as $er): ?>
  <div class="msg err"><?= e($er) ?></div>
<?php endforeach; ?>

<div class="card">
  <h2>Informasi Pemesanan &amp; Jadwal Lapangan</h2>
  <table>
    <tr><th style="width:220px">Nama Pelanggan</th><td><strong><?= e($pesanan['nama_pelanggan']) ?></strong> (<?= e($pesanan['no_telepon']) ?>)</td></tr>
    <tr><th>Tanggal Pemesanan</th><td><?= e($pesanan['tanggal_pesan']) ?></td></tr>
    <tr><th>Lapangan</th><td><?= e($pesanan['nama_lapangan']) ?> (<?= rupiah($pesanan['harga_per_jam']) ?>/jam)</td></tr>
    <tr><th>Jadwal Giliran</th><td><?= e($pesanan['tanggal_main']) ?> pukul <strong><?= e(substr($pesanan['waktu_mulai'], 0, 5)) ?> - <?= e(substr($pesanan['waktu_selesai'], 0, 5)) ?></strong> (<?= $durasiJam ?> jam)</td></tr>
    <tr><th>Total Biaya Sewa</th><td><strong><?= rupiah($totalSewa) ?></strong></td></tr>
    <tr>
      <th>Status Pembayaran</th>
      <td>
        <span class="badge <?= $statusBayar === 'Lunas' ? 'b-lunas' : ($statusBayar === 'Baru DP (Belum Lunas)' ? 'b-dp' : 'b-belum') ?>">
          <?= e($statusBayar) ?>
        </span>
      </td>
    </tr>
  </table>
</div>

<div class="card">
  <h2>Riwayat Transaksi Pembayaran</h2>
  <table>
    <thead>
      <tr>
        <th>ID Bayar</th>
        <th>Tanggal Bayar</th>
        <th>Jenis Pembayaran</th>
        <th>Jumlah Bayar</th>
        <th>Admin Verifikator</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$payments): ?>
        <tr><td colspan="5">Belum ada transaksi pembayaran tercatat.</td></tr>
      <?php endif; ?>
      <?php foreach ($payments as $pb): ?>
        <tr>
          <td>#<?= (int)$pb['id_pembayaran'] ?></td>
          <td><?= e($pb['tanggal_bayar']) ?></td>
          <td><strong><?= e($pb['jenis_pembayaran']) ?></strong></td>
          <td><?= rupiah($pb['jumlah_bayar']) ?></td>
          <td><?= e($pb['nama_admin']) ?></td>
        </tr>
      <?php endforeach; ?>
      <tr>
        <th colspan="3" style="text-align:right">Total Sudah Dibayar:</th>
        <th colspan="2"><?= rupiah($totalBayar) ?> (Sisa Tagihan Sewa: <?= rupiah($sisaTagihan) ?>)</th>
      </tr>
    </tbody>
  </table>
</div>

<div class="card">
  <h2>Tambah Pembayaran (Pelunasan / DP / Transaksi Tambahan)</h2>
  <form method="post">
    <input type="hidden" name="aksi" value="tambah_pembayaran">
    <input type="hidden" name="id_pemesanan" value="<?= (int)$id ?>">

    <label for="jenis_pembayaran">Jenis Pembayaran *</label>
    <select name="jenis_pembayaran" id="jenis_pembayaran" required>
      <option value="Pelunasan">Pelunasan</option>
      <option value="DP">DP</option>
      <option value="Transaksi Tambahan">Transaksi Tambahan</option>
    </select>

    <label for="jumlah_bayar">Jumlah Bayar (Rp) *</label>
    <input type="number" name="jumlah_bayar" id="jumlah_bayar" step="1000" min="1000" value="<?= (int)($sisaTagihan > 0 ? $sisaTagihan : $tarifPerJam) ?>" required>

    <label for="id_admin">Admin Verifikator *</label>
    <select name="id_admin" id="id_admin" required>
      <?php foreach ($daftarAdmin as $adm): ?>
        <option value="<?= (int)$adm['id_karyawan'] ?>"><?= e($adm['nama']) ?></option>
      <?php endforeach; ?>
    </select>

    <div class="actions">
      <button class="btn btn-add" type="submit">+ Simpan Pembayaran</button>
    </div>
  </form>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
