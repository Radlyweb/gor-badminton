<?php
require __DIR__ . '/../config/db.php';

$idPelangganFilter = $_GET['id_pelanggan'] ?? '';
$filterStatus      = $_GET['filter'] ?? '';

$daftarPelanggan = $pdo->query("SELECT id_pelanggan, nama_pelanggan FROM pelanggan ORDER BY nama_pelanggan")->fetchAll();

$where  = [];
$params = [];

if (ctype_digit((string)$idPelangganFilter)) {
    $where[]  = "p.id_pelanggan = ?";
    $params[] = (int)$idPelangganFilter;
}

if ($filterStatus === 'belum_bayar') {
    $where[] = "p.status_pemesanan <> 'Dibatalkan' AND (pb.id_pembayaran IS NULL OR pb.status_pembayaran <> 'Berhasil')";
} elseif (in_array($filterStatus, ['Menunggu Pembayaran', 'Dikonfirmasi', 'Selesai', 'Dibatalkan'], true)) {
    $where[]  = "p.status_pemesanan = ?";
    $params[] = $filterStatus;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$sql = "
    SELECT
        p.id_pesanan,
        p.tanggal_pemesanan,
        p.status_pemesanan,
        pl.id_pelanggan,
        pl.nama_pelanggan,
        pl.no_hp,
        COALESCE(SUM(d.subtotal), 0) AS total_tagihan,
        COUNT(d.jam_mulai) AS jumlah_slot,
        STRING_AGG(
            TO_CHAR(d.tanggal_pakai, 'YYYY-MM-DD') || ' (' ||
            TO_CHAR(d.jam_mulai, 'HH24:MI') || '-' ||
            TO_CHAR(d.jam_selesai, 'HH24:MI') || ')',
            '<br>' ORDER BY d.tanggal_pakai, d.jam_mulai
        ) AS ringkasan_jadwal,
        pb.id_pembayaran,
        pb.metode_pembayaran,
        pb.jumlah_bayar,
        pb.status_pembayaran
    FROM pesanan p
    JOIN pelanggan pl ON p.id_pelanggan = pl.id_pelanggan
    LEFT JOIN detail_pesanan d ON p.id_pesanan = d.id_pesanan
    LEFT JOIN pembayaran pb ON p.id_pesanan = pb.id_pesanan
    $whereSql
    GROUP BY p.id_pesanan, p.tanggal_pemesanan, p.status_pemesanan,
             pl.id_pelanggan, pl.nama_pelanggan, pl.no_hp,
             pb.id_pembayaran, pb.metode_pembayaran, pb.jumlah_bayar, pb.status_pembayaran
    ORDER BY p.tanggal_pemesanan DESC, p.id_pesanan DESC
";

$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll();

$base  = '../';
$title = 'Data Pemesanan & Riwayat - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<div class="top">
  <h1>Daftar Pemesanan &amp; Riwayat Transaksi</h1>
  <div>
    <a class="btn btn-info" href="../lapangan/index.php">Cek Jadwal Lapangan</a>
    <a class="btn btn-add" href="create.php">+ Buat Pemesanan Baru</a>
  </div>
</div>

<div class="card">
  <form method="get" style="display:flex;flex-wrap:wrap;gap:12px;align-items:end">
    <div>
      <label for="id_pelanggan" style="margin-top:0">Filter Pelanggan (Riwayat)</label>
      <select name="id_pelanggan" id="id_pelanggan" style="width:230px">
        <option value="">-- Semua Pelanggan --</option>
        <?php foreach ($daftarPelanggan as $pl): ?>
          <option value="<?= (int)$pl['id_pelanggan'] ?>" <?= (string)$idPelangganFilter === (string)$pl['id_pelanggan'] ? 'selected' : '' ?>>
            <?= e($pl['nama_pelanggan']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="filter" style="margin-top:0">Filter Status</label>
      <select name="filter" id="filter" style="width:240px">
        <option value="">-- Semua Status --</option>
        <option value="belum_bayar" <?= $filterStatus === 'belum_bayar' ? 'selected' : '' ?>>Belum Dibayar / Belum Verifikasi</option>
        <?php foreach (['Menunggu Pembayaran', 'Dikonfirmasi', 'Selesai', 'Dibatalkan'] as $stOpt): ?>
          <option value="<?= $stOpt ?>" <?= $filterStatus === $stOpt ? 'selected' : '' ?>>Status: <?= $stOpt ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="btn btn-info" type="submit" style="height:38px">Terapkan Filter</button>
    <?php if ($idPelangganFilter !== '' || $filterStatus !== ''): ?>
      <a class="btn btn-gray" href="index.php" style="height:38px;line-height:24px">Reset</a>
    <?php endif; ?>
  </form>
</div>

<div class="card">
  <table>
    <thead>
      <tr>
        <th>ID</th>
        <th>Pelanggan</th>
        <th>Tgl Pesan</th>
        <th>Detail Jadwal (Lapangan #1)</th>
        <th>Total Tagihan</th>
        <th>Status Pesanan</th>
        <th>Pembayaran (Maks. 1)</th>
        <th>Aksi</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="8">Belum ada data pemesanan yang sesuai filter.</td></tr>
      <?php endif; ?>
      <?php foreach ($rows as $r):
        $stPesanan = $r['status_pemesanan'];
        $clsPesanan = $stPesanan === 'Selesai' ? 'b-info'
                    : ($stPesanan === 'Dikonfirmasi' ? 'b-ok'
                    : ($stPesanan === 'Dibatalkan' ? 'b-gray' : 'b-warn'));

        $stBayar = $r['status_pembayaran'] ?? 'Belum Bayar';
        $clsBayar = $stBayar === 'Berhasil' ? 'b-ok'
                  : ($stBayar === 'Menunggu' ? 'b-warn' : 'b-err');

        $sudahBayar = ($stBayar === 'Berhasil');
        $bisaBatal  = (!$sudahBayar && $stPesanan !== 'Dibatalkan' && $stPesanan !== 'Selesai');
      ?>
        <tr>
          <td>#<?= (int)$r['id_pesanan'] ?></td>
          <td>
            <strong><?= e($r['nama_pelanggan']) ?></strong><br>
            <small style="color:#6b7280"><?= e($r['no_hp']) ?></small>
          </td>
          <td><?= e($r['tanggal_pemesanan']) ?></td>
          <td><?= $r['ringkasan_jadwal'] ?: '-' ?></td>
          <td><strong><?= rupiah($r['total_tagihan']) ?></strong></td>
          <td><span class="badge <?= $clsPesanan ?>"><?= e($stPesanan) ?></span></td>
          <td>
            <span class="badge <?= $clsBayar ?>"><?= e($stBayar) ?></span>
            <?php if ($r['id_pembayaran']): ?>
              <br><small><?= e($r['metode_pembayaran']) ?> &bull; <?= rupiah($r['jumlah_bayar']) ?></small>
            <?php endif; ?>
          </td>
          <td style="white-space:nowrap">
            <a class="btn btn-info" href="detail.php?id=<?= (int)$r['id_pesanan'] ?>">Detail</a>
            <a class="btn btn-edit" href="edit.php?id=<?= (int)$r['id_pesanan'] ?>">Edit</a>
            <?php if ($bisaBatal): ?>
              <form class="inline" method="post" action="cancel.php"
                    onsubmit="return confirm('Batalkan pesanan #<?= (int)$r['id_pesanan'] ?>? Slot jadwal akan kembali tersedia.');">
                <input type="hidden" name="id" value="<?= (int)$r['id_pesanan'] ?>">
                <button class="btn btn-del" type="submit">Batalkan</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
