<?php
require __DIR__ . '/../config/db.php';

$tanggalCek = $_GET['tanggal'] ?? date('Y-m-d');
if (!tanggal_valid($tanggalCek)) {
    $tanggalCek = date('Y-m-d');
}

$jamCekMulai   = $_GET['jam_mulai'] ?? '';
$jamCekSelesai = $_GET['jam_selesai'] ?? '';
$hasilCekSlot  = null;

// Admin: perbarui tarif_per_jam, status_lapangan, dan petugas penanggung jawab
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'update_lapangan') {
    $idLap      = $_POST['id_lapangan'] ?? '';
    $tarifBaru  = $_POST['tarif_per_jam'] ?? '';
    $statusBaru = $_POST['status_lapangan'] ?? '';
    $idPetugas  = $_POST['id_karyawan'] ?? '';

    $validStatus = ['Tersedia', 'Tidak Tersedia', 'Dalam Perawatan'];
    if (
        ctype_digit((string)$idLap) &&
        is_numeric($tarifBaru) && (float)$tarifBaru > 0 &&
        in_array($statusBaru, $validStatus, true) &&
        ctype_digit((string)$idPetugas)
    ) {
        try {
            $pdo->prepare("
                UPDATE lapangan
                SET tarif_per_jam = ?, status_lapangan = ?, id_karyawan = ?
                WHERE id_lapangan = ?
            ")->execute([(float)$tarifBaru, $statusBaru, (int)$idPetugas, (int)$idLap]);
            flash('Data lapangan berhasil diperbarui.');
            header('Location: index.php?tanggal=' . urlencode($tanggalCek));
            exit;
        } catch (PDOException $ex) {
            flash('Gagal memperbarui lapangan: ' . $ex->getMessage(), 'err');
        }
    } else {
        flash('Pastikan tarif > 0, status lapangan valid, dan petugas lapangan dipilih.', 'err');
    }
}

$lap = $pdo->query("
    SELECT l.*, k.nama_karyawan AS nama_petugas, pt.shift_kerja, k.id_owner
    FROM lapangan l
    JOIN karyawan k ON l.id_karyawan = k.id_karyawan
    LEFT JOIN petugas_lapangan pt ON k.id_karyawan = pt.id_karyawan
    ORDER BY l.id_lapangan
    LIMIT 1
")->fetch();

$daftarPetugas = $pdo->query("
    SELECT k.id_karyawan, k.nama_karyawan, pt.shift_kerja
    FROM petugas_lapangan pt
    JOIN karyawan k ON pt.id_karyawan = k.id_karyawan
    ORDER BY k.id_karyawan
")->fetchAll();

// Pengecekan spesifik tanggal & rentang waktu (Objective 4 Fase 1)
if ($lap && $jamCekMulai !== '' && $jamCekSelesai !== '') {
    if ($jamCekSelesai <= $jamCekMulai) {
        $hasilCekSlot = ['ok' => false, 'msg' => 'Waktu selesai harus lebih akhir daripada waktu mulai.'];
    } elseif ($lap['status_lapangan'] !== 'Tersedia') {
        $hasilCekSlot = ['ok' => false, 'msg' => "Lapangan tidak tersedia karena berstatus '{$lap['status_lapangan']}'."];
    } else {
        $stSlot = $pdo->prepare("
            SELECT d.jam_mulai, d.jam_selesai, pl.nama_pelanggan
            FROM detail_pesanan d
            JOIN pesanan p ON d.id_pesanan = p.id_pesanan
            JOIN pelanggan pl ON p.id_pelanggan = pl.id_pelanggan
            WHERE d.id_lapangan = ?
              AND d.tanggal_pakai = ?
              AND d.jam_mulai < ?::time
              AND d.jam_selesai > ?::time
              AND p.status_pemesanan <> 'Dibatalkan'
            LIMIT 1
        ");
        $stSlot->execute([$lap['id_lapangan'], $tanggalCek, $jamCekSelesai, $jamCekMulai]);
        $bentrok = $stSlot->fetch();
        if ($bentrok) {
            $hasilCekSlot = [
                'ok'  => false,
                'msg' => "TIDAK TERSEDIA: Bentrok dengan pemesanan atas nama {$bentrok['nama_pelanggan']} (" .
                         substr($bentrok['jam_mulai'], 0, 5) . " - " . substr($bentrok['jam_selesai'], 0, 5) . ")."
            ];
        } else {
            $hasilCekSlot = [
                'ok'  => true,
                'msg' => "TERSEDIA: Lapangan #1 dapat dipesan pada {$tanggalCek} pukul {$jamCekMulai} - {$jamCekSelesai}."
            ];
        }
    }
}

// Ambil seluruh slot aktif pada tanggal terpilih untuk tampilan grid per jam
$slotMap = [];
if ($lap) {
    $stBooked = $pdo->prepare("
        SELECT d.jam_mulai, d.jam_selesai, pl.nama_pelanggan, p.status_pemesanan
        FROM detail_pesanan d
        JOIN pesanan p ON d.id_pesanan = p.id_pesanan
        JOIN pelanggan pl ON p.id_pelanggan = pl.id_pelanggan
        WHERE d.id_lapangan = ?
          AND d.tanggal_pakai = ?
          AND p.status_pemesanan <> 'Dibatalkan'
    ");
    $stBooked->execute([$lap['id_lapangan'], $tanggalCek]);
    foreach ($stBooked->fetchAll() as $b) {
        $startH = (int)substr($b['jam_mulai'], 0, 2);
        $endH   = (int)substr($b['jam_selesai'], 0, 2);
        for ($h = $startH; $h < $endH; $h++) {
            $slotMap[$h] = 'Terisi (' . $b['nama_pelanggan'] . ')';
        }
    }
}

$base  = '../';
$title = 'Jadwal & Ketersediaan Lapangan - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<div class="top">
  <h1>Jadwal &amp; Ketersediaan Lapangan</h1>
  <a class="btn btn-add" href="../pemesanan/create.php">+ Buat Pemesanan</a>
</div>

<div class="card">
  <h2>Periksa Ketersediaan Berdasarkan Tanggal &amp; Rentang Waktu</h2>
  <form method="get" style="display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin-bottom:14px">
    <div>
      <label for="tanggal" style="margin-top:0">Tanggal Pemakaian</label>
      <input type="date" name="tanggal" id="tanggal" value="<?= e($tanggalCek) ?>" required>
    </div>
    <div>
      <label for="jam_mulai" style="margin-top:0">Jam Mulai (Opsional)</label>
      <select name="jam_mulai" id="jam_mulai">
        <option value="">-- Semua Jam --</option>
        <?php for ($j = 8; $j <= 21; $j++): $v = sprintf('%02d:00', $j); ?>
          <option value="<?= $v ?>" <?= $jamCekMulai === $v ? 'selected' : '' ?>><?= $v ?></option>
        <?php endfor; ?>
      </select>
    </div>
    <div>
      <label for="jam_selesai" style="margin-top:0">Jam Selesai (Opsional)</label>
      <select name="jam_selesai" id="jam_selesai">
        <option value="">-- Semua Jam --</option>
        <?php for ($j = 9; $j <= 22; $j++): $v = sprintf('%02d:00', $j); ?>
          <option value="<?= $v ?>" <?= $jamCekSelesai === $v ? 'selected' : '' ?>><?= $v ?></option>
        <?php endfor; ?>
      </select>
    </div>
    <button class="btn btn-info" type="submit" style="height:38px">Cek Ketersediaan</button>
  </form>

  <?php if ($hasilCekSlot !== null): ?>
    <div class="msg <?= $hasilCekSlot['ok'] ? 'ok' : 'err' ?>"><?= e($hasilCekSlot['msg']) ?></div>
  <?php endif; ?>

  <?php if ($lap): ?>
    <div style="border-top:1px solid #e5e7eb;padding-top:14px;margin-top:10px">
      <div style="margin-bottom:10px">
        <strong>Lapangan #<?= (int)$lap['id_lapangan'] ?> (Owner #<?= (int)$lap['id_owner'] ?>)</strong>
        &bull; Tarif: <strong><?= rupiah($lap['tarif_per_jam']) ?>/jam</strong>
        &bull; Status: <span class="badge <?= $lap['status_lapangan'] === 'Tersedia' ? 'b-ok' : 'b-warn' ?>"><?= e($lap['status_lapangan']) ?></span>
        &bull; Petugas: <strong><?= e($lap['nama_petugas']) ?></strong> (Shift <?= e($lap['shift_kerja']) ?>)
      </div>

      <div class="slot-grid">
        <?php for ($jam = 8; $jam <= 21; $jam++):
          $labelJam = sprintf('%02d:00 - %02d:00', $jam, $jam + 1);
          $bookedBy = $slotMap[$jam] ?? null;
          if ($bookedBy !== null): ?>
            <div class="slot busy"><?= $labelJam ?><br><small><?= e($bookedBy) ?></small></div>
          <?php elseif ($lap['status_lapangan'] !== 'Tersedia'): ?>
            <div class="slot closed"><?= $labelJam ?><br><small><?= e($lap['status_lapangan']) ?></small></div>
          <?php else: ?>
            <div class="slot free"><?= $labelJam ?><br><small>Tersedia</small></div>
          <?php endif; ?>
        <?php endfor; ?>
      </div>
    </div>
  <?php else: ?>
    <div class="msg err">Data lapangan belum tersedia. Jalankan skrip <code>db/sip_gob_fase1_fase2.sql</code> terlebih dahulu.</div>
  <?php endif; ?>
</div>

<?php if ($lap): ?>
<div class="card">
  <h2>Pengaturan Operasional Lapangan (Admin)</h2>
  <p style="font-size:14px;color:#4b5563;margin-top:0">
    Memperbarui tarif sewa per jam, status kondisi lapangan (<code>Tersedia</code>, <code>Tidak Tersedia</code>, <code>Dalam Perawatan</code>), atau petugas lapangan penanggung jawab.
  </p>
  <form method="post">
    <input type="hidden" name="aksi" value="update_lapangan">
    <input type="hidden" name="id_lapangan" value="<?= (int)$lap['id_lapangan'] ?>">

    <label for="tarif_per_jam">Tarif Sewa per Jam (Rp) *</label>
    <input type="number" name="tarif_per_jam" id="tarif_per_jam" step="1000" min="1000" value="<?= (int)$lap['tarif_per_jam'] ?>" required>

    <label for="status_lapangan">Status Lapangan *</label>
    <select name="status_lapangan" id="status_lapangan" required>
      <?php foreach (['Tersedia', 'Tidak Tersedia', 'Dalam Perawatan'] as $stOpt): ?>
        <option value="<?= $stOpt ?>" <?= $lap['status_lapangan'] === $stOpt ? 'selected' : '' ?>><?= $stOpt ?></option>
      <?php endforeach; ?>
    </select>

    <label for="id_karyawan">Petugas Lapangan Penanggung Jawab *</label>
    <select name="id_karyawan" id="id_karyawan" required>
      <?php foreach ($daftarPetugas as $pt): ?>
        <option value="<?= (int)$pt['id_karyawan'] ?>" <?= (int)$lap['id_karyawan'] === (int)$pt['id_karyawan'] ? 'selected' : '' ?>>
          <?= e($pt['nama_karyawan']) ?> (Shift <?= e($pt['shift_kerja']) ?>)
        </option>
      <?php endforeach; ?>
    </select>

    <div class="actions">
      <button class="btn btn-edit" type="submit">Simpan Perubahan Lapangan</button>
    </div>
  </form>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../layout/footer.php'; ?>
