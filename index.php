<?php
require __DIR__ . '/config/db.php';

$lapangan = $pdo->query("SELECT * FROM lapangan ORDER BY id_lapangan LIMIT 1")->fetch();
$tarif = $lapangan ? (float)$lapangan['harga'] : 40000;

$stat = $pdo->query("
    SELECT
      (SELECT COUNT(*) FROM pelanggan) AS total_pelanggan,
      (SELECT COUNT(*) FROM pemesanan) AS total_pemesanan,
      (SELECT COALESCE(SUM(jumlah_bayar), 0) FROM pembayaran) AS total_pemasukan
")->fetch();

// Cek slot jadwal hari ini pada 1 lapangan utama (10:00 - 22:00)
$hariIni = date('Y-m-d');
$slotToday = [];
if ($lapangan) {
    $stToday = $pdo->prepare("
        SELECT jl.waktu_mulai, jl.waktu_selesai, jl.status_ketersediaan, pl.nama AS nama_pelanggan
        FROM jadwal_lapangan jl
        LEFT JOIN pemesanan pm ON jl.id_jadwal = pm.id_jadwal
        LEFT JOIN pelanggan pl ON pm.id_pelanggan = pl.id_pelanggan
        WHERE jl.id_lapangan = ?
          AND jl.tanggal = ?
    ");
    $stToday->execute([$lapangan['id_lapangan'], $hariIni]);
    foreach ($stToday->fetchAll() as $row) {
        $startH = (int)substr($row['waktu_mulai'], 0, 2);
        $endH   = (int)substr($row['waktu_selesai'], 0, 2);
        for ($h = $startH; $h < $endH; $h++) {
            if ($row['nama_pelanggan'] !== null) {
                $slotToday[$h] = ['tipe' => 'busy', 'label' => 'Terisi (' . $row['nama_pelanggan'] . ')'];
            } elseif ($row['status_ketersediaan'] !== 'Tersedia') {
                $slotToday[$h] = ['tipe' => 'closed', 'label' => 'Tidak Tersedia'];
            }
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
  <div class="stat"><b><?= e($stat['total_pemesanan']) ?></b>Total Pemesanan</div>
  <div class="stat"><b><?= rupiah($stat['total_pemasukan']) ?></b>Total Pemasukan Tercatat</div>
</div>

<div class="card">
  <h2>Ketentuan &amp; Alur Sistem (Sesuai Desain Basis Data Fase 1–3)</h2>
  <ul class="rules-list">
    <li><strong>1 Lapangan Utama Bergiliran Per Jam:</strong> GOR menyediakan 1 lapangan utama (<em><?= e($lapangan['nama_lapangan'] ?? 'Lapangan Badminton Utama') ?></em>) dengan tarif <strong><?= rupiah($tarif) ?>/jam</strong> yang digunakan bergiliran per jam mulai pukul <strong>10:00 – 22:00</strong>.</li>
    <li><strong>Registrasi Pelanggan:</strong> Setiap pelanggan wajib terdaftar pada tabel <code>pelanggan</code> (Nama dan Nomor Telepon unik) sebelum melakukan pemesanan.</li>
    <li><strong>Pencegahan Bentrok Jadwal:</strong> Sistem memeriksa tabel <code>jadwal_lapangan</code> sebelum pemesanan disimpan sehingga tidak terjadi <em>double-booking</em> pada jam yang sama.</li>
    <li><strong>Status &amp; Jenis Pembayaran Editable:</strong> Admin dapat memperbarui <em>Status Pembayaran</em> (<code>Belum Bayar</code>, <code>Baru DP (Belum Lunas)</code>, <code>Lunas</code>) dan <em>Jenis Pembayaran</em> (<code>DP</code>, <code>Pelunasan</code>, <code>Transaksi Tambahan</code>) sesuai tabel <code>pembayaran</code> Fase 3.</li>
    <li><strong>Kebijakan Pembatalan:</strong> Pemesanan yang sudah berstatus <strong>Lunas</strong> tidak dapat dibatalkan.</li>
  </ul>

  <div class="actions">
    <a class="btn btn-add" href="pelanggan/index.php">1. Kelola Data Pelanggan</a>
    <a class="btn btn-info" href="lapangan/index.php">2. Cek Jadwal Lapangan</a>
    <a class="btn btn-gray" href="pemesanan/index.php">3. Kelola &amp; Edit Pemesanan</a>
  </div>
</div>

<?php if ($lapangan): ?>
<div class="card">
  <h2>Jadwal Giliran Lapangan Hari Ini (<?= e($hariIni) ?>)</h2>
  <div class="slot-grid">
    <?php for ($jam = 10; $jam <= 21; $jam++):
      $labelJam = sprintf('%02d:00 - %02d:00', $jam, $jam + 1);
      $info = $slotToday[$jam] ?? null;
      if ($info && $info['tipe'] === 'busy'): ?>
        <div class="slot busy"><?= $labelJam ?><br><small><?= e($info['label']) ?></small></div>
      <?php elseif ($info && $info['tipe'] === 'closed'): ?>
        <div class="slot closed"><?= $labelJam ?><br><small><?= e($info['label']) ?></small></div>
      <?php else: ?>
        <div class="slot free"><?= $labelJam ?><br><small>Tersedia</small></div>
      <?php endif; ?>
    <?php endfor; ?>
  </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/layout/footer.php'; ?>
