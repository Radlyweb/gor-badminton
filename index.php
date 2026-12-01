<?php
require __DIR__ . '/config/db.php';

$lapangan = $pdo->query("
    SELECT l.*, k.nama_karyawan AS nama_petugas, pt.shift_kerja, k.id_owner
    FROM lapangan l
    JOIN karyawan k ON l.id_karyawan = k.id_karyawan
    LEFT JOIN petugas_lapangan pt ON k.id_karyawan = pt.id_karyawan
    ORDER BY l.id_lapangan
    LIMIT 1
")->fetch();

$tarif = $lapangan ? (float)$lapangan['tarif_per_jam'] : 40000;

$stat = $pdo->query("
    SELECT
      (SELECT COUNT(*) FROM pelanggan) AS total_pelanggan,
      (SELECT COUNT(*) FROM pesanan WHERE status_pemesanan <> 'Dibatalkan') AS pesanan_aktif,
      (SELECT COUNT(*) FROM pesanan p
       LEFT JOIN pembayaran pb ON p.id_pesanan = pb.id_pesanan
       WHERE p.status_pemesanan <> 'Dibatalkan'
         AND (pb.id_pembayaran IS NULL OR pb.status_pembayaran <> 'Berhasil')) AS belum_lunas,
      (SELECT COALESCE(SUM(jumlah_bayar), 0) FROM pembayaran WHERE status_pembayaran = 'Berhasil') AS total_pendapatan
")->fetch();

// Cek slot jadwal hari ini pada 1 lapangan utama (08:00 - 22:00)
$hariIni = date('Y-m-d');
$slotToday = [];
if ($lapangan) {
    $stToday = $pdo->prepare("
        SELECT d.jam_mulai, d.jam_selesai, p.status_pemesanan, pl.nama_pelanggan
        FROM detail_pesanan d
        JOIN pesanan p ON d.id_pesanan = p.id_pesanan
        JOIN pelanggan pl ON p.id_pelanggan = pl.id_pelanggan
        WHERE d.id_lapangan = ?
          AND d.tanggal_pakai = ?
          AND p.status_pemesanan <> 'Dibatalkan'
    ");
    $stToday->execute([$lapangan['id_lapangan'], $hariIni]);
    foreach ($stToday->fetchAll() as $row) {
        $startH = (int)substr($row['jam_mulai'], 0, 2);
        $endH   = (int)substr($row['jam_selesai'], 0, 2);
        for ($h = $startH; $h < $endH; $h++) {
            $slotToday[$h] = [
                'tipe'  => 'busy',
                'label' => 'Terisi (' . $row['nama_pelanggan'] . ')',
            ];
        }
    }
}

$base  = '';
$title = 'Beranda - SIP-GOB Badminton';
require __DIR__ . '/layout/header.php';
?>
<h1>Sistem Informasi Pemesanan Gedung Olahraga Badminton (SIP-GOB)</h1>

<div class="grid">
  <div class="stat"><b><?= rupiah($tarif) ?></b>Tarif Sewa / Jam (1 Lapangan)</div>
  <div class="stat"><b><?= e($stat['total_pelanggan']) ?></b>Pelanggan Terdaftar</div>
  <div class="stat"><b><?= e($stat['pesanan_aktif']) ?></b>Pemesanan Aktif</div>
  <div class="stat"><b><?= rupiah($stat['total_pendapatan']) ?></b>Pendapatan Terverifikasi</div>
</div>

<div class="card">
  <h2>Ringkasan Ketentuan Sistem (Sesuai Fase 1 &amp; Fase 2)</h2>
  <ul class="rules-list">
    <li><strong>1 Lapangan Utama (LPG01):</strong> Sistem mengelola 1 lapangan badminton (ID #<?= e($lapangan['id_lapangan'] ?? 1) ?>) dengan tarif <strong><?= rupiah($tarif) ?>/jam</strong>, status saat ini <strong><?= e($lapangan['status_lapangan'] ?? 'Tersedia') ?></strong>, dan petugas penanggung jawab <strong><?= e($lapangan['nama_petugas'] ?? '-') ?></strong> (Shift <?= e($lapangan['shift_kerja'] ?? '-') ?>).</li>
    <li><strong>Satu Pesanan Banyak Detail Jadwal:</strong> Setiap <code>pesanan</code> dapat memuat satu atau lebih baris <code>detail_pesanan</code> (tanggal pakai, jam mulai, jam selesai, dan subtotal otomatis).</li>
    <li><strong>Bayar Langsung Lunas (1 Pembayaran per Pesanan):</strong> Sesuai aturan Fase 1 &amp; Fase 2, satu pesanan maksimal memiliki 1 catatan <code>pembayaran</code> (<code>UNIQUE</code>) dengan metode <code>QRIS</code>, <code>Transfer Bank</code>, <code>E-Wallet</code>, atau <code>Tunai</code>.</li>
    <li><strong>Proteksi Aturan Bisnis:</strong> Sistem mencegah bentrok jadwal pada jam yang sama, melarang penghapusan pelanggan yang sudah memiliki transaksi, dan menolak pembatalan pesanan yang pembayarannya sudah <strong>Berhasil</strong>.</li>
  </ul>

  <div class="actions">
    <a class="btn btn-add" href="pemesanan/create.php">+ Buat Pemesanan Baru</a>
    <a class="btn btn-info" href="lapangan/index.php">Cek Ketersediaan Lapangan</a>
    <a class="btn btn-gray" href="pelanggan/index.php">Kelola Pelanggan</a>
    <a class="btn btn-edit" href="pemesanan/index.php?filter=belum_bayar">Belum Dibayar (<?= (int)$stat['belum_lunas'] ?>)</a>
  </div>
</div>

<?php if ($lapangan): ?>
<div class="card">
  <h2>Jadwal Pemakaian Lapangan Hari Ini (<?= e($hariIni) ?>)</h2>
  <?php if ($lapangan['status_lapangan'] !== 'Tersedia'): ?>
    <div class="msg err">Lapangan sedang berstatus <strong><?= e($lapangan['status_lapangan']) ?></strong> sehingga tidak dapat menerima pemesanan baru.</div>
  <?php endif; ?>
  <div class="slot-grid">
    <?php for ($jam = 8; $jam <= 21; $jam++):
      $labelJam = sprintf('%02d:00 - %02d:00', $jam, $jam + 1);
      $info = $slotToday[$jam] ?? null;
      if ($info && $info['tipe'] === 'busy'): ?>
        <div class="slot busy"><?= $labelJam ?><br><small><?= e($info['label']) ?></small></div>
      <?php elseif ($lapangan['status_lapangan'] !== 'Tersedia'): ?>
        <div class="slot closed"><?= $labelJam ?><br><small><?= e($lapangan['status_lapangan']) ?></small></div>
      <?php else: ?>
        <div class="slot free"><?= $labelJam ?><br><small>Tersedia</small></div>
      <?php endif; ?>
    <?php endfor; ?>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/layout/footer.php'; ?>
