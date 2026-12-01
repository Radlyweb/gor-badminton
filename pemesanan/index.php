<?php
// READ: daftar pemesanan beserta jadwal, status pembayaran, dan jenis pembayaran (sesuai Fase 3)
require __DIR__ . '/../config/db.php';

$rows = $pdo->query("
    SELECT
        pm.id_pemesanan,
        pm.tanggal_pesan,
        pl.nama AS nama_pelanggan,
        pl.no_telepon,
        l.nama_lapangan,
        l.harga AS harga_per_jam,
        jl.tanggal AS tanggal_main,
        jl.waktu_mulai,
        jl.waktu_selesai,
        (EXTRACT(EPOCH FROM (jl.waktu_selesai - jl.waktu_mulai)) / 3600) * l.harga AS total_biaya,
        COALESCE(SUM(pb.jumlah_bayar), 0) AS total_terbayar,
        CASE
            WHEN COUNT(pb.id_pembayaran) = 0 THEN 'Belum Bayar'
            WHEN BOOL_OR(pb.jenis_pembayaran = 'Pelunasan') THEN 'Lunas'
            ELSE 'Baru DP (Belum Lunas)'
        END AS status_pembayaran,
        STRING_AGG(DISTINCT pb.jenis_pembayaran, ', ') AS daftar_jenis_pembayaran
    FROM pemesanan pm
    JOIN pelanggan pl       ON pm.id_pelanggan = pl.id_pelanggan
    JOIN jadwal_lapangan jl ON pm.id_jadwal    = jl.id_jadwal
    JOIN lapangan l         ON jl.id_lapangan  = l.id_lapangan
    LEFT JOIN pembayaran pb ON pm.id_pemesanan = pb.id_pemesanan
    GROUP BY pm.id_pemesanan, pm.tanggal_pesan, pl.nama, pl.no_telepon,
             l.nama_lapangan, l.harga, jl.tanggal, jl.waktu_mulai, jl.waktu_selesai
    ORDER BY pm.id_pemesanan DESC
")->fetchAll();

$base  = '../';
$title = 'Daftar Pemesanan - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<div class="top">
  <h1>Daftar Pemesanan Lapangan</h1>
  <div>
    <a class="btn btn-info" href="../lapangan/index.php">Cek Jadwal Giliran</a>
    <a class="btn btn-add" href="create.php">+ Buat Pemesanan Baru</a>
  </div>
</div>

<div class="card">
<table>
  <thead>
    <tr>
      <th>ID</th>
      <th>Pelanggan</th>
      <th>Jadwal Main (1 Lapangan)</th>
      <th>Total Biaya</th>
      <th>Terbayar</th>
      <th>Status Pembayaran</th>
      <th>Jenis Pembayaran</th>
      <th>Aksi</th>
    </tr>
  </thead>
  <tbody>
  <?php if (!$rows): ?>
    <tr><td colspan="8">Belum ada data pemesanan.</td></tr>
  <?php endif; ?>
  <?php foreach ($rows as $r):
      $stBayar = $r['status_pembayaran'];
      $bayarCls = $stBayar === 'Lunas' ? 'b-lunas'
                : ($stBayar === 'Baru DP (Belum Lunas)' ? 'b-dp' : 'b-belum');
      $isLunas = ($stBayar === 'Lunas');
  ?>
    <tr>
      <td>#<?= (int)$r['id_pemesanan'] ?></td>
      <td>
        <strong><?= e($r['nama_pelanggan']) ?></strong><br>
        <small style="color:#6b7280"><?= e($r['no_telepon']) ?></small>
      </td>
      <td>
        <?= e($r['tanggal_main']) ?><br>
        <strong><?= e(substr($r['waktu_mulai'], 0, 5)) ?> - <?= e(substr($r['waktu_selesai'], 0, 5)) ?></strong>
      </td>
      <td><?= rupiah($r['total_biaya']) ?></td>
      <td><strong><?= rupiah($r['total_terbayar']) ?></strong></td>
      <td><span class="badge <?= $bayarCls ?>"><?= e($stBayar) ?></span></td>
      <td>
        <?php if ($r['daftar_jenis_pembayaran']): ?>
          <strong><?= e($r['daftar_jenis_pembayaran']) ?></strong>
        <?php else: ?>
          <span style="color:#9ca3af">-</span>
        <?php endif; ?>
      </td>
      <td style="white-space:nowrap">
        <a class="btn btn-edit" href="edit.php?id=<?= (int)$r['id_pemesanan'] ?>">Edit Status/Bayar</a>
        <a class="btn btn-info" href="detail.php?id=<?= (int)$r['id_pemesanan'] ?>">Detail</a>
        <?php if (!$isLunas): ?>
          <form class="inline" method="post" action="delete.php"
                onsubmit="return confirm('Batalkan dan hapus pemesanan #<?= (int)$r['id_pemesanan'] ?>?');">
            <input type="hidden" name="id" value="<?= (int)$r['id_pemesanan'] ?>">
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
