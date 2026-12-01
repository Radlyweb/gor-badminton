<?php
require __DIR__ . '/../config/db.php';

$tglMulai   = $_GET['dari'] ?? date('Y-m-01');
$tglSelesai = $_GET['sampai'] ?? date('Y-m-t');

if (!tanggal_valid($tglMulai))   $tglMulai   = date('Y-m-01');
if (!tanggal_valid($tglSelesai)) $tglSelesai = date('Y-m-t');

$stRingkas = $pdo->prepare("
    SELECT
        COUNT(DISTINCT p.id_pesanan) AS total_pemesanan,
        COUNT(DISTINCT p.id_pesanan) FILTER (WHERE p.status_pemesanan <> 'Dibatalkan') AS pemesanan_aktif,
        COUNT(DISTINCT p.id_pesanan) FILTER (WHERE p.status_pemesanan = 'Dibatalkan') AS pemesanan_batal,
        COALESCE(SUM(pb.jumlah_bayar) FILTER (WHERE pb.status_pembayaran = 'Berhasil'), 0) AS total_pendapatan
    FROM pesanan p
    LEFT JOIN pembayaran pb ON p.id_pesanan = pb.id_pesanan
    WHERE p.tanggal_pemesanan BETWEEN ? AND ?
");
$stRingkas->execute([$tglMulai, $tglSelesai]);
$ringkas = $stRingkas->fetch();

$stDetail = $pdo->prepare("
    SELECT
        p.tanggal_pemesanan,
        COUNT(DISTINCT p.id_pesanan) AS jumlah_pesanan,
        COUNT(DISTINCT p.id_pesanan) FILTER (WHERE pb.status_pembayaran = 'Berhasil') AS pesanan_lunas,
        COALESCE(SUM(pb.jumlah_bayar) FILTER (WHERE pb.status_pembayaran = 'Berhasil'), 0) AS pendapatan_harian
    FROM pesanan p
    LEFT JOIN pembayaran pb ON p.id_pesanan = pb.id_pesanan
    WHERE p.tanggal_pemesanan BETWEEN ? AND ?
    GROUP BY p.tanggal_pemesanan
    ORDER BY p.tanggal_pemesanan DESC
");
$stDetail->execute([$tglMulai, $tglSelesai]);
$rincianHarian = $stDetail->fetchAll();

$base  = '../';
$title = 'Laporan Pemesanan & Pendapatan - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<h1>Laporan Pemesanan &amp; Pendapatan Periode</h1>

<div class="card">
  <form method="get" style="display:flex;flex-wrap:wrap;gap:12px;align-items:end">
    <div>
      <label for="dari" style="margin-top:0">Dari Tanggal</label>
      <input type="date" name="dari" id="dari" value="<?= e($tglMulai) ?>" required>
    </div>
    <div>
      <label for="sampai" style="margin-top:0">Sampai Tanggal</label>
      <input type="date" name="sampai" id="sampai" value="<?= e($tglSelesai) ?>" required>
    </div>
    <button class="btn btn-info" type="submit" style="height:38px">Tampilkan Laporan</button>
  </form>
</div>

<div class="grid">
  <div class="stat"><b><?= (int)$ringkas['total_pemesanan'] ?></b>Total Pemesanan</div>
  <div class="stat"><b><?= (int)$ringkas['pemesanan_aktif'] ?></b>Pemesanan Aktif</div>
  <div class="stat"><b><?= (int)$ringkas['pemesanan_batal'] ?></b>Pemesanan Dibatalkan</div>
  <div class="stat"><b><?= rupiah($ringkas['total_pendapatan']) ?></b>Total Pendapatan Lunas</div>
</div>

<div class="card">
  <h2>Rincian Pemesanan &amp; Pendapatan (<?= e($tglMulai) ?> s.d. <?= e($tglSelesai) ?>)</h2>
  <table>
    <thead>
      <tr>
        <th>Tanggal Pemesanan</th>
        <th>Total Pemesanan</th>
        <th>Pesanan Terbayar (Berhasil)</th>
        <th>Pendapatan Terverifikasi</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rincianHarian): ?>
        <tr><td colspan="4">Tidak ada transaksi pada rentang tanggal yang dipilih.</td></tr>
      <?php endif; ?>
      <?php foreach ($rincianHarian as $rh): ?>
        <tr>
          <td><strong><?= e($rh['tanggal_pemesanan']) ?></strong></td>
          <td><?= (int)$rh['jumlah_pesanan'] ?> transaksi</td>
          <td><?= (int)$rh['pesanan_lunas'] ?> transaksi</td>
          <td><strong><?= rupiah($rh['pendapatan_harian']) ?></strong></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
