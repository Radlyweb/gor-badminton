<?php
// UPDATE: edit status pembayaran, jenis pembayaran, nominal bayar, serta jadwal main (jika belum lunas)
require __DIR__ . '/../config/db.php';

$id = $_GET['id'] ?? ($_POST['id'] ?? '');
if (!ctype_digit((string)$id)) {
    flash('ID pemesanan tidak valid.', 'err');
    header('Location: index.php');
    exit;
}

$st = $pdo->prepare("
    SELECT pm.*, pl.nama AS nama_pelanggan, pl.no_telepon,
           jl.id_lapangan, jl.tanggal AS tanggal_main, jl.waktu_mulai, jl.waktu_selesai,
           l.nama_lapangan, l.harga AS harga_per_jam
    FROM pemesanan pm
    JOIN pelanggan pl       ON pm.id_pelanggan = pl.id_pelanggan
    JOIN jadwal_lapangan jl ON pm.id_jadwal    = jl.id_jadwal
    JOIN lapangan l         ON jl.id_lapangan  = l.id_lapangan
    WHERE pm.id_pemesanan = ?
");
$st->execute([$id]);
$data = $st->fetch();
if (!$data) {
    flash('Data pemesanan tidak ditemukan.', 'err');
    header('Location: index.php');
    exit;
}

$stPay = $pdo->prepare("SELECT * FROM pembayaran WHERE id_pemesanan = ? ORDER BY id_pembayaran DESC");
$stPay->execute([$id]);
$payments = $stPay->fetchAll();

$daftarAdmin = $pdo->query("SELECT id_karyawan, nama FROM karyawan WHERE jabatan = 'Admin' ORDER BY id_karyawan")->fetchAll();
$defaultAdminId = $daftarAdmin ? (string)$daftarAdmin[0]['id_karyawan'] : '';

$tarifPerJam = (float)$data['harga_per_jam'];
$durasiAwal  = max(1, (int)substr($data['waktu_selesai'], 0, 2) - (int)substr($data['waktu_mulai'], 0, 2));
$totalAwal   = $durasiAwal * $tarifPerJam;

// Tentukan status & jenis pembayaran saat ini
$wasLunas = false;
foreach ($payments as $pRow) {
    if ($pRow['jenis_pembayaran'] === 'Pelunasan') {
        $wasLunas = true;
        break;
    }
}
$latestPay = $payments[0] ?? null;
$currStatusBayar = count($payments) === 0 ? 'Belum Bayar' : ($wasLunas ? 'Lunas' : 'Baru DP (Belum Lunas)');
$currJenisBayar  = $latestPay ? $latestPay['jenis_pembayaran'] : 'Pelunasan';
$currJumlahBayar = $latestPay ? (string)(int)$latestPay['jumlah_bayar'] : (string)(int)$totalAwal;
$currAdminId     = $latestPay ? (string)$latestPay['id_admin'] : $defaultAdminId;

// Variabel kontrol tampilan form jadwal didefinisikan di luar blok POST agar tidak memicu Undefined variable
$editJadwal = !$wasLunas;

$errors = [];
$old = [
    'status_pembayaran' => $currStatusBayar,
    'jenis_pembayaran'  => $currJenisBayar,
    'jumlah_bayar'      => $currJumlahBayar,
    'id_admin'          => $currAdminId,
    'tanggal_main'      => $data['tanggal_main'],
    'jam_mulai'         => (string)(int)substr($data['waktu_mulai'], 0, 2),
    'durasi'            => (string)$durasiAwal,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['status_pembayaran'] = trim($_POST['status_pembayaran'] ?? 'Belum Bayar');
    $old['jenis_pembayaran']  = trim($_POST['jenis_pembayaran'] ?? 'Pelunasan');
    $old['jumlah_bayar']      = trim($_POST['jumlah_bayar'] ?? '0');
    $old['id_admin']          = trim($_POST['id_admin'] ?? $defaultAdminId);

    if (!in_array($old['status_pembayaran'], ['Belum Bayar', 'Baru DP (Belum Lunas)', 'Lunas'], true)) {
        $errors[] = 'Status pembayaran tidak valid.';
    }
    if (!in_array($old['jenis_pembayaran'], ['DP', 'Pelunasan', 'Transaksi Tambahan'], true)) {
        $errors[] = 'Jenis pembayaran tidak valid.';
    }
    if ($wasLunas && $old['status_pembayaran'] === 'Belum Bayar') {
        $errors[] = 'Pemesanan yang sudah berstatus Lunas tidak dapat dikembalikan menjadi Belum Bayar.';
    }

    if ($editJadwal) {
        $old['tanggal_main'] = trim($_POST['tanggal_main'] ?? '');
        $old['jam_mulai']    = trim($_POST['jam_mulai'] ?? '');
        $old['durasi']       = trim($_POST['durasi'] ?? '');

        if (!tanggal_valid($old['tanggal_main'])) {
            $errors[] = 'Tanggal pemakaian tidak valid.';
        }

        $jamMulai   = (int)$old['jam_mulai'];
        $durasi     = (int)$old['durasi'];
        $jamSelesai = $jamMulai + $durasi;

        if ($jamMulai < 10 || $durasi < 1 || $jamSelesai > 22) {
            $errors[] = 'Jam operasional GOR adalah pukul 10:00 hingga 22:00 (sewa per jam).';
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            // 1. Update jadwal_lapangan jika pesanan belum lunas
            if ($editJadwal) {
                $wMulai   = sprintf('%02d:00:00', $jamMulai);
                $wSelesai = sprintf('%02d:00:00', $jamSelesai);

                $stBentrok = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM jadwal_lapangan
                    WHERE id_lapangan = ?
                      AND tanggal = ?
                      AND id_jadwal <> ?
                      AND (?::time < waktu_selesai AND ?::time > waktu_mulai)
                ");
                $stBentrok->execute([
                    $data['id_lapangan'],
                    $old['tanggal_main'],
                    $data['id_jadwal'],
                    $wMulai,
                    $wSelesai
                ]);

                if ((int)$stBentrok->fetchColumn() > 0) {
                    throw new RuntimeException('Jadwal baru bentrok dengan slot lain yang sudah terdaftar.');
                }

                $pdo->prepare("
                    UPDATE jadwal_lapangan
                    SET tanggal = ?, waktu_mulai = ?, waktu_selesai = ?
                    WHERE id_jadwal = ?
                ")->execute([$old['tanggal_main'], $wMulai, $wSelesai, $data['id_jadwal']]);
            }

            // Hitung ulang total tagihan berdasarkan durasi terkini
            $durasiTerkini = $editJadwal ? $durasi : $durasiAwal;
            $totalTagihan  = $durasiTerkini * $tarifPerJam;

            // 2. Sinkronisasi tabel PEMBAYARAN (Status Pembayaran & Jenis Pembayaran Editable)
            if ($old['status_pembayaran'] === 'Belum Bayar') {
                $pdo->prepare("DELETE FROM pembayaran WHERE id_pemesanan = ?")->execute([$id]);
            } else {
                if ($old['id_admin'] === '' || !ctype_digit($old['id_admin'])) {
                    throw new RuntimeException('Admin verifikator wajib dipilih.');
                }

                $jenisFinal = $old['jenis_pembayaran'];
                if ($old['status_pembayaran'] === 'Lunas' && $jenisFinal === 'DP') {
                    $jenisFinal = 'Pelunasan';
                } elseif ($old['status_pembayaran'] === 'Baru DP (Belum Lunas)' && $jenisFinal === 'Pelunasan') {
                    $jenisFinal = 'DP';
                }

                $nominalFinal = (is_numeric($old['jumlah_bayar']) && (float)$old['jumlah_bayar'] > 0)
                              ? (float)$old['jumlah_bayar']
                              : $totalTagihan;

                if ($latestPay) {
                    $pdo->prepare("
                        UPDATE pembayaran
                        SET jenis_pembayaran = ?, jumlah_bayar = ?, id_admin = ?
                        WHERE id_pembayaran = ?
                    ")->execute([$jenisFinal, $nominalFinal, $old['id_admin'], $latestPay['id_pembayaran']]);
                } else {
                    $pdo->prepare("
                        INSERT INTO pembayaran (id_pemesanan, id_admin, jenis_pembayaran, jumlah_bayar, tanggal_bayar)
                        VALUES (?, ?, ?, ?, CURRENT_DATE)
                    ")->execute([$id, $old['id_admin'], $jenisFinal, $nominalFinal]);
                }
            }

            $pdo->commit();
            flash("Status & pembayaran pemesanan #$id berhasil diperbarui.");
            header('Location: index.php');
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $ex->getMessage();
        }
    }
}

$base  = '../';
$title = 'Edit Status & Pembayaran - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<div class="top">
  <h1>Edit Status &amp; Pembayaran Pemesanan #<?= (int)$id ?></h1>
  <a class="btn btn-gray" href="index.php">&larr; Kembali</a>
</div>

<div class="card">
  <p style="margin-top:0;font-size:14px">
    Pemesan: <strong><?= e($data['nama_pelanggan']) ?></strong> (<?= e($data['no_telepon']) ?>) &bull;
    Tarif Lapangan: <strong><?= rupiah($tarifPerJam) ?>/jam</strong>
  </p>

  <?php foreach ($errors as $er): ?><div class="msg err"><?= e($er) ?></div><?php endforeach; ?>

  <form method="post">
    <input type="hidden" name="id" value="<?= (int)$id ?>">

    <h2>1. Status &amp; Jenis Pembayaran</h2>

    <label for="status_pembayaran">Status Pembayaran *</label>
    <select name="status_pembayaran" id="status_pembayaran" required>
      <?php foreach (['Belum Bayar', 'Baru DP (Belum Lunas)', 'Lunas'] as $sbOpt): ?>
        <option value="<?= $sbOpt ?>" <?= $old['status_pembayaran'] === $sbOpt ? 'selected' : '' ?>><?= $sbOpt ?></option>
      <?php endforeach; ?>
    </select>

    <label for="jenis_pembayaran">Jenis Pembayaran *</label>
    <select name="jenis_pembayaran" id="jenis_pembayaran" required>
      <?php foreach (['DP', 'Pelunasan', 'Transaksi Tambahan'] as $jpOpt): ?>
        <option value="<?= $jpOpt ?>" <?= $old['jenis_pembayaran'] === $jpOpt ? 'selected' : '' ?>><?= $jpOpt ?></option>
      <?php endforeach; ?>
    </select>

    <label for="jumlah_bayar">Nominal Pembayaran (Rp)</label>
    <input type="number" name="jumlah_bayar" id="jumlah_bayar" step="1000" min="0" value="<?= e($old['jumlah_bayar']) ?>">

    <label for="id_admin">Admin Verifikator *</label>
    <select name="id_admin" id="id_admin" required>
      <?php foreach ($daftarAdmin as $adm): ?>
        <option value="<?= (int)$adm['id_karyawan'] ?>" <?= $old['id_admin'] == $adm['id_karyawan'] ? 'selected' : '' ?>>
          <?= e($adm['nama']) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <?php if ($editJadwal): ?>
      <hr style="border:0;border-top:1px solid #e5e7eb;margin:22px 0">
      <h2>2. Jadwal Giliran Lapangan</h2>

      <label for="tanggal_main">Tanggal Pemakaian *</label>
      <input type="date" name="tanggal_main" id="tanggal_main" value="<?= e($old['tanggal_main']) ?>" required>

      <label for="jam_mulai">Jam Mulai (10:00 – 21:00) *</label>
      <select name="jam_mulai" id="jam_mulai" required>
        <?php for ($j = 10; $j <= 21; $j++): ?>
          <option value="<?= $j ?>" <?= (int)$old['jam_mulai'] === $j ? 'selected' : '' ?>><?= sprintf('%02d:00', $j) ?></option>
        <?php endfor; ?>
      </select>

      <label for="durasi">Durasi Sewa (Per Jam) *</label>
      <select name="durasi" id="durasi" required>
        <?php for ($d = 1; $d <= 12; $d++): ?>
          <option value="<?= $d ?>" <?= (int)$old['durasi'] === $d ? 'selected' : '' ?>>
            <?= $d ?> Jam (<?= rupiah($d * $tarifPerJam) ?>)
          </option>
        <?php endfor; ?>
      </select>
    <?php endif; ?>

    <div class="actions">
      <button class="btn btn-edit" type="submit">Simpan Perubahan</button>
      <a class="btn btn-gray" href="index.php">Batal</a>
    </div>
  </form>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
