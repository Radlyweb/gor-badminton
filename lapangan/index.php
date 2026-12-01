<?php
require __DIR__ . '/../config/db.php';

$tanggalCek = $_GET['tanggal'] ?? date('Y-m-d');
if (!tanggal_valid($tanggalCek)) {
    $tanggalCek = date('Y-m-d');
}

// Update informasi 1 lapangan utama (nama_lapangan & harga pada tabel lapangan Fase 3)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'update_lapangan') {
    $idLap = $_POST['id_lapangan'] ?? '';
    $namaLap = trim($_POST['nama_lapangan'] ?? '');
    $hargaLap = $_POST['harga'] ?? '';

    if (ctype_digit((string)$idLap) && $namaLap !== '' && is_numeric($hargaLap) && (float)$hargaLap > 0) {
        $pdo->prepare("UPDATE lapangan SET nama_lapangan = ?, harga = ? WHERE id_lapangan = ?")
            ->execute([$namaLap, (float)$hargaLap, $idLap]);
        flash('Informasi lapangan berhasil diperbarui.');
        header('Location: index.php?tanggal=' . urlencode($tanggalCek));
        exit;
    } else {
        flash('Nama lapangan wajib diisi dan harga harus lebih dari 0.', 'err');
    }
}

$lap = $pdo->query("SELECT * FROM lapangan ORDER BY id_lapangan LIMIT 1")->fetch();

// Ambil jadwal terisi / tidak tersedia dari tabel jadwal_lapangan pada tanggal yang dipilih
$slotMap = [];
if ($lap) {
    $stBooked = $pdo->prepare("
        SELECT jl.waktu_mulai, jl.waktu_selesai, jl.status_ketersediaan, pl.nama AS nama_pelanggan
        FROM jadwal_lapangan jl
        LEFT JOIN pemesanan pm ON jl.id_jadwal = pm.id_jadwal
        LEFT JOIN pelanggan pl ON pm.id_pelanggan = pl.id_pelanggan
        WHERE jl.id_lapangan = ?
          AND jl.tanggal = ?
    ");
    $stBooked->execute([$lap['id_lapangan'], $tanggalCek]);
    foreach ($stBooked->fetchAll() as $b) {
        $startH = (int)substr($b['waktu_mulai'], 0, 2);
        $endH   = (int)substr($b['waktu_selesai'], 0, 2);
        for ($h = $startH; $h < $endH; $h++) {
            if ($b['nama_pelanggan'] !== null) {
                $slotMap[$h] = ['tipe' => 'busy', 'label' => 'Terisi (' . $b['nama_pelanggan'] . ')'];
            } elseif ($b['status_ketersediaan'] !== 'Tersedia') {
                $slotMap[$h] = ['tipe' => 'closed', 'label' => 'Tidak Tersedia'];
            }
        }
    }
}

$base  = '../';
$title = 'Jadwal Giliran Lapangan - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<div class="top">
  <h1>Jadwal Giliran Lapangan</h1>
  <a class="btn btn-add" href="../pemesanan/create.php">+ Pesan Lapangan</a>
</div>

<div class="card">
  <h2>Cek Slot Jam Tersedia (10:00 – 22:00)</h2>
  <p style="font-size:14px;color:#4b5563;margin-top:0">
    Tersedia <strong>1 lapangan utama</strong> yang digunakan secara bergiliran per jam dengan tarif <strong><?= rupiah($lap['harga'] ?? 40000) ?>/jam</strong>.
  </p>

  <form method="get" style="display:flex;flex-wrap:wrap;gap:10px;align-items:end;margin-bottom:16px">
    <div>
      <label for="tanggal" style="margin-top:0">Pilih Tanggal Main</label>
      <input type="date" name="tanggal" id="tanggal" value="<?= e($tanggalCek) ?>" required>
    </div>
    <button class="btn btn-info" type="submit" style="height:38px">Tampilkan Jadwal</button>
  </form>

  <?php if ($lap): ?>
    <div style="border-top:1px solid #e5e7eb;padding-top:14px;margin-top:14px">
      <div style="margin-bottom:8px">
        <strong><?= e($lap['nama_lapangan']) ?></strong> — <strong><?= rupiah($lap['harga']) ?>/jam</strong>
      </div>

      <div class="slot-grid">
        <?php for ($jam = 10; $jam <= 21; $jam++):
          $labelJam = sprintf('%02d:00 - %02d:00', $jam, $jam + 1);
          $info = $slotMap[$jam] ?? null;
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
  <?php else: ?>
    <div class="msg err">Data lapangan belum tersedia di database. Jalankan skrip SQL Fase 3 terlebih dahulu.</div>
  <?php endif; ?>
</div>

<?php if ($lap): ?>
<div class="card">
  <h2>Pengaturan Lapangan Utama</h2>
  <table>
    <thead>
      <tr>
        <th>ID</th>
        <th>Nama Lapangan</th>
        <th>Tarif Sewa per Jam (Rp)</th>
        <th>Aksi</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <form method="post">
          <input type="hidden" name="aksi" value="update_lapangan">
          <input type="hidden" name="id_lapangan" value="<?= (int)$lap['id_lapangan'] ?>">
          <td>#<?= (int)$lap['id_lapangan'] ?></td>
          <td><input type="text" name="nama_lapangan" value="<?= e($lap['nama_lapangan']) ?>" required></td>
          <td><input type="number" name="harga" step="1000" min="1000" value="<?= (int)$lap['harga'] ?>" required></td>
          <td><button class="btn btn-edit" type="submit">Simpan Perubahan</button></td>
        </form>
      </tr>
    </tbody>
  </table>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../layout/footer.php'; ?>
