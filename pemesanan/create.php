<?php
// CREATE: buat pemesanan baru pada 1 lapangan bergiliran per jam (skema Fase 3)
require __DIR__ . '/../config/db.php';

$idPelangganUrl = trim($_GET['id_pelanggan'] ?? '');
$daftarPelanggan = $pdo->query("SELECT id_pelanggan, nama, no_telepon FROM pelanggan ORDER BY nama")->fetchAll();
$daftarAdmin = $pdo->query("SELECT id_karyawan, nama FROM karyawan WHERE jabatan = 'Admin' ORDER BY id_karyawan")->fetchAll();

if (!$daftarPelanggan) {
    flash('Silakan tambahkan data pelanggan terlebih dahulu sebelum memesan lapangan.', 'err');
    header('Location: ../pelanggan/index.php');
    exit;
}

$lapanganTunggal = $pdo->query("SELECT * FROM lapangan ORDER BY id_lapangan LIMIT 1")->fetch();
if (!$lapanganTunggal) {
    die('Data lapangan belum tersedia di database.');
}
$tarifPerJam = (float)$lapanganTunggal['harga'];
$defaultAdminId = $daftarAdmin ? (string)$daftarAdmin[0]['id_karyawan'] : '';

$errors = [];
$old = [
    'id_pelanggan'      => $idPelangganUrl,
    'tanggal_main'      => date('Y-m-d'),
    'jam_mulai'         => '10',
    'durasi'            => '1',
    'status_pembayaran' => 'Lunas',
    'jenis_pembayaran'  => 'Pelunasan',
    'id_admin'          => $defaultAdminId,
    'jumlah_bayar'      => (string)(int)$tarifPerJam,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['id_pelanggan']      = trim($_POST['id_pelanggan'] ?? '');
    $old['tanggal_main']      = trim($_POST['tanggal_main'] ?? '');
    $old['jam_mulai']         = trim($_POST['jam_mulai'] ?? '');
    $old['durasi']            = trim($_POST['durasi'] ?? '');
    $old['status_pembayaran'] = trim($_POST['status_pembayaran'] ?? 'Lunas');
    $old['jenis_pembayaran']  = trim($_POST['jenis_pembayaran'] ?? 'Pelunasan');
    $old['id_admin']          = trim($_POST['id_admin'] ?? $defaultAdminId);
    $old['jumlah_bayar']      = trim($_POST['jumlah_bayar'] ?? '');

    if ($old['id_pelanggan'] === '' || !ctype_digit($old['id_pelanggan'])) {
        $errors[] = 'Pelanggan wajib dipilih.';
    }
    if (!tanggal_valid($old['tanggal_main'])) {
        $errors[] = 'Tanggal pemakaian tidak valid.';
    } elseif ($old['tanggal_main'] < date('Y-m-d')) {
        $errors[] = 'Tanggal pemakaian tidak boleh di masa lalu.';
    }

    if (!ctype_digit($old['jam_mulai']) || !ctype_digit($old['durasi'])) {
        $errors[] = 'Jam mulai dan durasi sewa harus berupa angka jam penuh.';
    } else {
        $jamMulai   = (int)$old['jam_mulai'];
        $durasi     = (int)$old['durasi'];
        $jamSelesai = $jamMulai + $durasi;

        if ($jamMulai < 10 || $jamMulai > 21) {
            $errors[] = 'Jam mulai harus antara pukul 10:00 sampai 21:00.';
        }
        if ($durasi < 1 || $jamSelesai > 22) {
            $errors[] = 'Jam operasional GOR adalah pukul 10:00 hingga 22:00 (selesai maksimal 22:00).';
        }
    }

    if (!in_array($old['status_pembayaran'], ['Belum Bayar', 'Baru DP (Belum Lunas)', 'Lunas'], true)) {
        $errors[] = 'Status pembayaran tidak valid.';
    }
    if (!in_array($old['jenis_pembayaran'], ['DP', 'Pelunasan', 'Transaksi Tambahan'], true)) {
        $errors[] = 'Jenis pembayaran tidak valid.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $waktuMulaiStr   = sprintf('%02d:00:00', $jamMulai);
            $waktuSelesaiStr = sprintf('%02d:00:00', $jamSelesai);
            $totalBiaya      = $durasi * $tarifPerJam;

            // 1. Cek bentrok di tabel jadwal_lapangan
            $stBentrok = $pdo->prepare("
                SELECT jl.id_jadwal, jl.waktu_mulai, jl.waktu_selesai, jl.status_ketersediaan, pm.id_pemesanan
                FROM jadwal_lapangan jl
                LEFT JOIN pemesanan pm ON jl.id_jadwal = pm.id_jadwal
                WHERE jl.id_lapangan = ?
                  AND jl.tanggal = ?
                  AND (?::time < jl.waktu_selesai AND ?::time > jl.waktu_mulai)
                FOR UPDATE OF jl
            ");
            $stBentrok->execute([$lapanganTunggal['id_lapangan'], $old['tanggal_main'], $waktuMulaiStr, $waktuSelesaiStr]);
            $overlaps = $stBentrok->fetchAll();

            $idJadwalDipakai = null;
            foreach ($overlaps as $ov) {
                $samaPersis = ($ov['waktu_mulai'] === $waktuMulaiStr && $ov['waktu_selesai'] === $waktuSelesaiStr);
                if ($samaPersis && $ov['id_pemesanan'] === null && $ov['status_ketersediaan'] === 'Tersedia') {
                    $idJadwalDipakai = (int)$ov['id_jadwal'];
                } else {
                    throw new RuntimeException("Jadwal bentrok! Lapangan sudah terisi atau tidak tersedia pada tanggal {$old['tanggal_main']} pukul {$waktuMulaiStr} - {$waktuSelesaiStr}.");
                }
            }

            // 2. Gunakan slot tersedia yang ada atau buat baris baru di jadwal_lapangan
            if ($idJadwalDipakai !== null) {
                $pdo->prepare("UPDATE jadwal_lapangan SET status_ketersediaan = 'Tidak Tersedia' WHERE id_jadwal = ?")
                    ->execute([$idJadwalDipakai]);
            } else {
                $stInsJadwal = $pdo->prepare("
                    INSERT INTO jadwal_lapangan (id_lapangan, tanggal, waktu_mulai, waktu_selesai, status_ketersediaan)
                    VALUES (?, ?, ?, ?, 'Tidak Tersedia')
                    RETURNING id_jadwal
                ");
                $stInsJadwal->execute([$lapanganTunggal['id_lapangan'], $old['tanggal_main'], $waktuMulaiStr, $waktuSelesaiStr]);
                $idJadwalDipakai = (int)$stInsJadwal->fetchColumn();
            }

            // 3. Simpan ke tabel PEMESANAN
            $stPesan = $pdo->prepare("
                INSERT INTO pemesanan (id_pelanggan, id_jadwal, tanggal_pesan)
                VALUES (?, ?, CURRENT_DATE)
                RETURNING id_pemesanan
            ");
            $stPesan->execute([$old['id_pelanggan'], $idJadwalDipakai]);
            $idPemesanan = (int)$stPesan->fetchColumn();

            // 4. Simpan ke tabel PEMBAYARAN jika status bukan 'Belum Bayar'
            if ($old['status_pembayaran'] !== 'Belum Bayar') {
                if ($old['id_admin'] === '' || !ctype_digit($old['id_admin'])) {
                    throw new RuntimeException('Admin verifikator pembayaran wajib dipilih.');
                }
                $jenisFinal = ($old['status_pembayaran'] === 'Lunas' && $old['jenis_pembayaran'] === 'DP')
                            ? 'Pelunasan'
                            : $old['jenis_pembayaran'];
                $nominalBayar = (is_numeric($old['jumlah_bayar']) && (float)$old['jumlah_bayar'] > 0)
                              ? (float)$old['jumlah_bayar']
                              : $totalBiaya;

                $stBayar = $pdo->prepare("
                    INSERT INTO pembayaran (id_pemesanan, id_admin, jenis_pembayaran, jumlah_bayar, tanggal_bayar)
                    VALUES (?, ?, ?, ?, CURRENT_DATE)
                ");
                $stBayar->execute([$idPemesanan, $old['id_admin'], $jenisFinal, $nominalBayar]);
            }

            $pdo->commit();
            flash("Pemesanan #$idPemesanan berhasil dibuat! Total biaya sewa: " . rupiah($totalBiaya) . ".");
            header('Location: index.php');
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $ex->getMessage();
        }
    }
}

$base  = '../';
$title = 'Buat Pemesanan Lapangan - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<div class="top">
  <h1>Form Pemesanan Lapangan</h1>
  <a class="btn btn-info" href="../pelanggan/index.php">+ Tambah Pelanggan Baru</a>
</div>

<div class="card">
  <?php foreach ($errors as $er): ?>
    <div class="msg err"><?= e($er) ?></div>
  <?php endforeach; ?>

  <div class="info-box" style="margin-bottom:14px">
    <strong>Fasilitas:</strong> <?= e($lapanganTunggal['nama_lapangan']) ?> (1 Lapangan Bergiliran Per Jam)<br>
    <strong>Harga Sewa:</strong> <?= rupiah($tarifPerJam) ?> / jam &bull; Jam Buka: <strong>10:00 – 22:00</strong>
  </div>

  <form method="post">
    <label for="id_pelanggan">Pelanggan Terdaftar *</label>
    <select name="id_pelanggan" id="id_pelanggan" required>
      <option value="">-- Pilih Pelanggan --</option>
      <?php foreach ($daftarPelanggan as $p): ?>
        <option value="<?= (int)$p['id_pelanggan'] ?>" <?= $old['id_pelanggan'] == $p['id_pelanggan'] ? 'selected' : '' ?>>
          <?= e($p['nama']) ?> (<?= e($p['no_telepon']) ?>)
        </option>
      <?php endforeach; ?>
    </select>
    <small class="hint">Jika pelanggan belum terdaftar, tambahkan dulu di menu <a href="../pelanggan/index.php">Data Pelanggan</a>.</small>

    <label for="tanggal_main">Tanggal Pemakaian *</label>
    <input type="date" name="tanggal_main" id="tanggal_main" min="<?= date('Y-m-d') ?>" value="<?= e($old['tanggal_main']) ?>" required>

    <label for="jam_mulai">Jam Mulai (10:00 – 21:00) *</label>
    <select name="jam_mulai" id="jam_mulai" required>
      <?php for ($j = 10; $j <= 21; $j++): ?>
        <option value="<?= $j ?>" <?= (int)$old['jam_mulai'] === $j ? 'selected' : '' ?>>
          <?= sprintf('%02d:00', $j) ?>
        </option>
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
    <small class="hint">Waktu selesai maksimal pukul 22:00.</small>

    <label for="status_pembayaran">Status Pembayaran *</label>
    <select name="status_pembayaran" id="status_pembayaran" required>
      <option value="Lunas" <?= $old['status_pembayaran'] === 'Lunas' ? 'selected' : '' ?>>Lunas</option>
      <option value="Baru DP (Belum Lunas)" <?= $old['status_pembayaran'] === 'Baru DP (Belum Lunas)' ? 'selected' : '' ?>>Baru DP (Belum Lunas)</option>
      <option value="Belum Bayar" <?= $old['status_pembayaran'] === 'Belum Bayar' ? 'selected' : '' ?>>Belum Bayar</option>
    </select>

    <label for="jenis_pembayaran">Jenis Pembayaran *</label>
    <select name="jenis_pembayaran" id="jenis_pembayaran" required>
      <?php foreach (['Pelunasan', 'DP', 'Transaksi Tambahan'] as $jp): ?>
        <option value="<?= $jp ?>" <?= $old['jenis_pembayaran'] === $jp ? 'selected' : '' ?>><?= $jp ?></option>
      <?php endforeach; ?>
    </select>

    <label for="jumlah_bayar">Nominal Dibayarkan (Rp)</label>
    <input type="number" name="jumlah_bayar" id="jumlah_bayar" step="1000" min="0" value="<?= e($old['jumlah_bayar']) ?>">
    <small class="hint">Otomatis mengikuti total biaya sewa (dapat disesuaikan jika pembayaran DP).</small>

    <label for="id_admin">Admin Verifikator *</label>
    <select name="id_admin" id="id_admin" required>
      <?php foreach ($daftarAdmin as $adm): ?>
        <option value="<?= (int)$adm['id_karyawan'] ?>" <?= $old['id_admin'] == $adm['id_karyawan'] ? 'selected' : '' ?>>
          <?= e($adm['nama']) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <div class="info-box" style="margin-top:16px">
      Ringkasan Jadwal &amp; Biaya: <strong id="estimasiText"></strong>
    </div>

    <div class="actions">
      <button class="btn btn-add" type="submit">Simpan Pemesanan</button>
      <a class="btn btn-gray" href="index.php">Batal</a>
    </div>
  </form>
</div>

<script>
const TARIF_PER_JAM = <?= json_encode($tarifPerJam) ?>;
function hitungEstimasi(updateNominal = true) {
  const jamMulai = parseInt(document.getElementById('jam_mulai').value, 10);
  const durasi = parseInt(document.getElementById('durasi').value, 10);
  const statusBayar = document.getElementById('status_pembayaran').value;
  const jenisSelect = document.getElementById('jenis_pembayaran');
  const bayarInput = document.getElementById('jumlah_bayar');
  const jamSelesai = jamMulai + durasi;
  const out = document.getElementById('estimasiText');

  if (statusBayar === 'Lunas') {
    jenisSelect.value = 'Pelunasan';
  } else if (statusBayar === 'Baru DP (Belum Lunas)' && jenisSelect.value === 'Pelunasan') {
    jenisSelect.value = 'DP';
  }

  if (jamSelesai > 22) {
    out.style.color = '#dc2626';
    out.textContent = 'Melebihi jam tutup GOR (22:00)! Kurangi durasi atau majukan jam mulai.';
    return;
  }
  out.style.color = '#0f766e';
  const jamStr = String(jamMulai).padStart(2, '0') + ':00 - ' + String(jamSelesai).padStart(2, '0') + ':00';
  const total = TARIF_PER_JAM * durasi;
  if (updateNominal) {
    bayarInput.value = statusBayar === 'Belum Bayar' ? 0 : total;
  }
  out.textContent = jamStr + ' (' + durasi + ' jam) = Rp ' + total.toLocaleString('id-ID');
}
document.getElementById('jam_mulai').addEventListener('change', () => hitungEstimasi(true));
document.getElementById('durasi').addEventListener('change', () => hitungEstimasi(true));
document.getElementById('status_pembayaran').addEventListener('change', () => hitungEstimasi(true));
hitungEstimasi(false);
</script>

<?php require __DIR__ . '/../layout/footer.php'; ?>
