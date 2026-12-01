<?php
// CREATE: Mencatat pemesanan baru beserta 1 atau lebih detail jadwal (Fase 1 & Fase 2)
require __DIR__ . '/../config/db.php';

$idPelangganUrl  = trim($_GET['id_pelanggan'] ?? '');
$daftarPelanggan = $pdo->query("SELECT id_pelanggan, nama_pelanggan, no_hp FROM pelanggan ORDER BY nama_pelanggan")->fetchAll();
$daftarAdmin     = $pdo->query("
    SELECT a.id_karyawan, k.nama_karyawan, a.level_akses
    FROM admin a
    JOIN karyawan k ON a.id_karyawan = k.id_karyawan
    ORDER BY a.id_karyawan
")->fetchAll();

if (!$daftarPelanggan) {
    flash('Tambahkan data pelanggan terlebih dahulu sebelum membuat pemesanan.', 'err');
    header('Location: ../pelanggan/index.php');
    exit;
}

$lapangan = $pdo->query("SELECT * FROM lapangan ORDER BY id_lapangan LIMIT 1")->fetch();
if (!$lapangan) {
    die('Data lapangan belum tersedia di database.');
}
$tarifPerJam    = (float)$lapangan['tarif_per_jam'];
$defaultAdminId = $daftarAdmin ? (string)$daftarAdmin[0]['id_karyawan'] : '';

$errors = [];
$old = [
    'id_pelanggan'      => $idPelangganUrl,
    'id_admin'          => $defaultAdminId,
    'opsi_pembayaran'   => 'lunas_sekarang',
    'metode_pembayaran' => 'QRIS',
    'slots' => [
        ['tanggal_pakai' => date('Y-m-d'), 'jam_mulai' => '08', 'durasi' => '1'],
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['id_pelanggan']      = trim($_POST['id_pelanggan'] ?? '');
    $old['id_admin']          = trim($_POST['id_admin'] ?? $defaultAdminId);
    $old['opsi_pembayaran']   = trim($_POST['opsi_pembayaran'] ?? 'lunas_sekarang');
    $old['metode_pembayaran'] = trim($_POST['metode_pembayaran'] ?? 'QRIS');

    $tglArr    = $_POST['tanggal_pakai'] ?? [];
    $mulaiArr  = $_POST['jam_mulai'] ?? [];
    $durasiArr = $_POST['durasi'] ?? [];

    $parsedSlots = [];
    $old['slots'] = [];
    $countRows = max(count($tglArr), count($mulaiArr), count($durasiArr));

    for ($i = 0; $i < $countRows; $i++) {
        $tgl = trim($tglArr[$i] ?? '');
        $jm  = trim($mulaiArr[$i] ?? '');
        $dur = trim($durasiArr[$i] ?? '');
        $old['slots'][] = ['tanggal_pakai' => $tgl, 'jam_mulai' => $jm, 'durasi' => $dur];

        if (!tanggal_valid($tgl)) {
            $errors[] = 'Baris jadwal #' . ($i + 1) . ': tanggal pemakaian tidak valid.';
            continue;
        }
        if (!ctype_digit($jm) || !ctype_digit($dur)) {
            $errors[] = 'Baris jadwal #' . ($i + 1) . ': jam mulai dan durasi wajib dipilih.';
            continue;
        }

        $jamMulaiInt   = (int)$jm;
        $durasiInt     = (int)$dur;
        $jamSelesaiInt = $jamMulaiInt + $durasiInt;

        if ($jamMulaiInt < 8 || $jamMulaiInt > 21 || $durasiInt < 1 || $jamSelesaiInt > 22) {
            $errors[] = 'Baris jadwal #' . ($i + 1) . ': jam operasional lapangan adalah pukul 08:00 - 22:00.';
            continue;
        }

        $parsedSlots[] = [
            'tanggal_pakai' => $tgl,
            'jam_mulai'     => sprintf('%02d:00:00', $jamMulaiInt),
            'jam_selesai'   => sprintf('%02d:00:00', $jamSelesaiInt),
            'durasi'        => $durasiInt,
        ];
    }

    if (!$parsedSlots) {
        $errors[] = 'Setiap pemesanan harus memiliki minimal 1 detail jadwal yang valid.';
    }

    // Cek bentrok antar-slot dalam 1 form yang sama
    for ($a = 0; $a < count($parsedSlots); $a++) {
        for ($b = $a + 1; $b < count($parsedSlots); $b++) {
            if (
                $parsedSlots[$a]['tanggal_pakai'] === $parsedSlots[$b]['tanggal_pakai'] &&
                $parsedSlots[$a]['jam_mulai'] < $parsedSlots[$b]['jam_selesai'] &&
                $parsedSlots[$a]['jam_selesai'] > $parsedSlots[$b]['jam_mulai']
            ) {
                $errors[] = 'Terdapat jadwal yang bertumpang tindih di dalam formulir pada tanggal ' . $parsedSlots[$a]['tanggal_pakai'] . '.';
            }
        }
    }

    if (!ctype_digit($old['id_pelanggan'])) {
        $errors[] = 'Pelanggan wajib dipilih.';
    }
    if (!ctype_digit($old['id_admin'])) {
        $errors[] = 'Admin pencatat pemesanan wajib dipilih.';
    }
    if (!in_array($old['metode_pembayaran'], ['QRIS', 'Transfer Bank', 'E-Wallet', 'Tunai'], true)) {
        $errors[] = 'Metode pembayaran tidak valid.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $statusPesananAwal = ($old['opsi_pembayaran'] === 'lunas_sekarang')
                ? 'Dikonfirmasi'
                : 'Menunggu Pembayaran';

            // 1. Insert ke tabel PESANAN
            $stPes = $pdo->prepare("
                INSERT INTO pesanan (id_pelanggan, tanggal_pemesanan, status_pemesanan)
                VALUES (?, CURRENT_DATE, ?)
                RETURNING id_pesanan
            ");
            $stPes->execute([(int)$old['id_pelanggan'], $statusPesananAwal]);
            $idPesananBaru = (int)$stPes->fetchColumn();

            // 2. Insert 1..* ke tabel DETAIL_PESANAN (subtotal dihitung otomatis oleh Trigger 1)
            $stDet = $pdo->prepare("
                INSERT INTO detail_pesanan (id_pesanan, id_lapangan, id_karyawan, tanggal_pakai, jam_mulai, jam_selesai)
                VALUES (?, ?, ?, ?, ?, ?)
                RETURNING subtotal
            ");

            $totalTagihan = 0;
            foreach ($parsedSlots as $sl) {
                $stDet->execute([
                    $idPesananBaru,
                    (int)$lapangan['id_lapangan'],
                    (int)$old['id_admin'],
                    $sl['tanggal_pakai'],
                    $sl['jam_mulai'],
                    $sl['jam_selesai'],
                ]);
                $totalTagihan += (float)$stDet->fetchColumn();
            }

            // 3. Insert ke tabel PEMBAYARAN jika langsung bayar lunas atau dicatat Menunggu
            if ($old['opsi_pembayaran'] === 'lunas_sekarang') {
                $pdo->prepare("
                    INSERT INTO pembayaran (id_pesanan, tanggal_bayar, metode_pembayaran, jumlah_bayar, status_pembayaran)
                    VALUES (?, CURRENT_DATE, ?, ?, 'Berhasil')
                ")->execute([$idPesananBaru, $old['metode_pembayaran'], $totalTagihan]);
            } elseif ($old['opsi_pembayaran'] === 'menunggu_verifikasi') {
                $pdo->prepare("
                    INSERT INTO pembayaran (id_pesanan, tanggal_bayar, metode_pembayaran, jumlah_bayar, status_pembayaran)
                    VALUES (?, CURRENT_DATE, ?, ?, 'Menunggu')
                ")->execute([$idPesananBaru, $old['metode_pembayaran'], $totalTagihan]);
            }

            $pdo->commit();
            flash("Pemesanan #$idPesananBaru berhasil disimpan (" . count($parsedSlots) . " detail jadwal, total " . rupiah($totalTagihan) . ").");
            header('Location: detail.php?id=' . $idPesananBaru);
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $ex->getMessage();
        }
    }
}

$base  = '../';
$title = 'Buat Pemesanan Baru - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<div class="top">
  <h1>Catat Pemesanan Lapangan Baru</h1>
  <a class="btn btn-info" href="../pelanggan/index.php">+ Tambah Pelanggan Baru</a>
</div>

<div class="card">
  <?php foreach ($errors as $er): ?>
    <div class="msg err"><?= e($er) ?></div>
  <?php endforeach; ?>

  <div class="info-box" style="margin-bottom:14px">
    <strong>Lapangan #<?= (int)$lapangan['id_lapangan'] ?></strong> &bull;
    Tarif: <strong><?= rupiah($tarifPerJam) ?>/jam</strong> &bull;
    Status: <strong><?= e($lapangan['status_lapangan']) ?></strong> &bull;
    Jam Buka: <strong>08:00 – 22:00</strong>
  </div>

  <form method="post">
    <label for="id_pelanggan">Pelanggan Terdaftar *</label>
    <select name="id_pelanggan" id="id_pelanggan" required>
      <option value="">-- Pilih Pelanggan --</option>
      <?php foreach ($daftarPelanggan as $pl): ?>
        <option value="<?= (int)$pl['id_pelanggan'] ?>" <?= (string)$old['id_pelanggan'] === (string)$pl['id_pelanggan'] ? 'selected' : '' ?>>
          <?= e($pl['nama_pelanggan']) ?> (<?= e($pl['no_hp']) ?>)
        </option>
      <?php endforeach; ?>
    </select>

    <label for="id_admin">Admin Pencatat Transaksi *</label>
    <select name="id_admin" id="id_admin" required>
      <?php foreach ($daftarAdmin as $adm): ?>
        <option value="<?= (int)$adm['id_karyawan'] ?>" <?= (string)$old['id_admin'] === (string)$adm['id_karyawan'] ? 'selected' : '' ?>>
          <?= e($adm['nama_karyawan']) ?> (<?= e($adm['level_akses']) ?>)
        </option>
      <?php endforeach; ?>
    </select>

    <hr style="border:0;border-top:1px solid #e5e7eb;margin:20px 0">
    <div class="top" style="margin-bottom:8px">
      <h2 style="margin:0">Detail Jadwal Pemakaian (1 atau Lebih Slot)</h2>
      <button type="button" class="btn btn-info" onclick="tambahSlot()">+ Tambah Baris Jadwal</button>
    </div>

    <div id="slotContainer">
      <?php foreach ($old['slots'] as $idx => $sl): ?>
        <div class="slot-row" style="display:flex;flex-wrap:wrap;gap:10px;align-items:end;padding:12px;border:1px solid #e5e7eb;border-radius:8px;margin-bottom:10px;background:#f9fafb">
          <div>
            <label style="margin-top:0">Tanggal Pakai *</label>
            <input type="date" name="tanggal_pakai[]" value="<?= e($sl['tanggal_pakai']) ?>" style="width:170px" required>
          </div>
          <div>
            <label style="margin-top:0">Jam Mulai *</label>
            <select name="jam_mulai[]" class="sel-mulai" onchange="hitungTotal()" style="width:120px" required>
              <?php for ($j = 8; $j <= 21; $j++): $v = sprintf('%02d', $j); ?>
                <option value="<?= $v ?>" <?= (string)$sl['jam_mulai'] === $v ? 'selected' : '' ?>><?= $v ?>:00</option>
              <?php endfor; ?>
            </select>
          </div>
          <div>
            <label style="margin-top:0">Durasi *</label>
            <select name="durasi[]" class="sel-durasi" onchange="hitungTotal()" style="width:180px" required>
              <?php for ($d = 1; $d <= 6; $d++): ?>
                <option value="<?= $d ?>" <?= (string)$sl['durasi'] === (string)$d ? 'selected' : '' ?>>
                  <?= $d ?> Jam (<?= rupiah($d * $tarifPerJam) ?>)
                </option>
              <?php endfor; ?>
            </select>
          </div>
          <div>
            <button type="button" class="btn btn-del" onclick="hapusSlot(this)">Hapus</button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="info-box" style="margin:12px 0">
      Estimasi Total Biaya Sewa: <strong id="estimasiTotal"><?= rupiah($tarifPerJam) ?></strong>
    </div>

    <hr style="border:0;border-top:1px solid #e5e7eb;margin:20px 0">
    <h2>Pembayaran (Sistem Bayar Langsung Lunas — Maks. 1 Pembayaran)</h2>

    <label for="opsi_pembayaran">Status Pembayaran Saat Pemesanan *</label>
    <select name="opsi_pembayaran" id="opsi_pembayaran" required>
      <option value="lunas_sekarang" <?= $old['opsi_pembayaran'] === 'lunas_sekarang' ? 'selected' : '' ?>>
        Bayar Lunas Sekarang (Status Pesanan: Dikonfirmasi, Bayar: Berhasil)
      </option>
      <option value="menunggu_verifikasi" <?= $old['opsi_pembayaran'] === 'menunggu_verifikasi' ? 'selected' : '' ?>>
        Catat Pembayaran Menunggu Verifikasi (Status Bayar: Menunggu)
      </option>
      <option value="belum_bayar" <?= $old['opsi_pembayaran'] === 'belum_bayar' ? 'selected' : '' ?>>
        Belum Bayar (Status Pesanan: Menunggu Pembayaran)
      </option>
    </select>

    <label for="metode_pembayaran">Metode Pembayaran *</label>
    <select name="metode_pembayaran" id="metode_pembayaran" required>
      <?php foreach (['QRIS', 'Transfer Bank', 'E-Wallet', 'Tunai'] as $mp): ?>
        <option value="<?= $mp ?>" <?= $old['metode_pembayaran'] === $mp ? 'selected' : '' ?>><?= $mp ?></option>
      <?php endforeach; ?>
    </select>

    <div class="actions">
      <button class="btn btn-add" type="submit">Simpan Pemesanan</button>
      <a class="btn btn-gray" href="index.php">Batal</a>
    </div>
  </form>
</div>

<script>
const TARIF = <?= json_encode($tarifPerJam) ?>;

function tambahSlot() {
  const container = document.getElementById('slotContainer');
  const firstRow = container.querySelector('.slot-row');
  const clone = firstRow.cloneNode(true);
  container.appendChild(clone);
  hitungTotal();
}

function hapusSlot(btn) {
  const container = document.getElementById('slotContainer');
  if (container.querySelectorAll('.slot-row').length <= 1) {
    alert('Minimal harus terdapat 1 detail jadwal dalam satu pemesanan.');
    return;
  }
  btn.closest('.slot-row').remove();
  hitungTotal();
}

function hitungTotal() {
  let totalJam = 0;
  document.querySelectorAll('.sel-durasi').forEach(sel => {
    totalJam += parseInt(sel.value || '0', 10);
  });
  const total = totalJam * TARIF;
  document.getElementById('estimasiTotal').textContent =
    totalJam + ' jam = Rp ' + total.toLocaleString('id-ID');
}
hitungTotal();
</script>

<?php require __DIR__ . '/../layout/footer.php'; ?>
