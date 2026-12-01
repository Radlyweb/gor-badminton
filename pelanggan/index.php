<?php
require __DIR__ . '/../config/db.php';

$errors = [];
$old = [
    'nama'       => '',
    'no_telepon' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['nama']       = trim($_POST['nama'] ?? '');
    $old['no_telepon'] = trim($_POST['no_telepon'] ?? '');

    if ($old['nama'] === '')       $errors[] = 'Nama pelanggan wajib diisi.';
    if ($old['no_telepon'] === '') $errors[] = 'Nomor telepon wajib diisi.';

    if (!$errors) {
        $cek = $pdo->prepare("SELECT id_pelanggan FROM pelanggan WHERE no_telepon = ?");
        $cek->execute([$old['no_telepon']]);
        $existingId = $cek->fetchColumn();

        if ($existingId) {
            flash('Nomor telepon sudah terdaftar. Anda diarahkan langsung ke form pemesanan.');
            header('Location: ../pemesanan/create.php?id_pelanggan=' . (int)$existingId);
            exit;
        }

        try {
            $st = $pdo->prepare("
                INSERT INTO pelanggan (nama, no_telepon)
                VALUES (?, ?)
                RETURNING id_pelanggan
            ");
            $st->execute([$old['nama'], $old['no_telepon']]);
            $newId = (int)$st->fetchColumn();

            flash('Pelanggan baru berhasil ditambahkan! Silakan lanjut pilih jadwal pemesanan.');
            header('Location: ../pemesanan/create.php?id_pelanggan=' . $newId);
            exit;
        } catch (PDOException $ex) {
            $errors[] = 'Gagal menyimpan data pelanggan: ' . $ex->getMessage();
        }
    }
}

$daftarPelanggan = $pdo->query("
    SELECT p.id_pelanggan, p.nama, p.no_telepon,
           COUNT(pm.id_pemesanan) AS jumlah_pesanan
    FROM pelanggan p
    LEFT JOIN pemesanan pm ON p.id_pelanggan = pm.id_pelanggan
    GROUP BY p.id_pelanggan, p.nama, p.no_telepon
    ORDER BY p.id_pelanggan DESC
")->fetchAll();

$base  = '../';
$title = 'Data Pelanggan - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<h1>Data &amp; Registrasi Pelanggan</h1>

<div class="card">
  <h2>Tambah Pelanggan Baru</h2>
  <p style="font-size:14px;color:#4b5563;margin-top:0">
    Sesuai skema tabel <code>pelanggan</code> (Fase 3), setiap pelanggan dicatat dengan <strong>Nama</strong> dan <strong>Nomor Telepon</strong> unik sebelum memesan lapangan.
  </p>

  <?php foreach ($errors as $er): ?>
    <div class="msg err"><?= e($er) ?></div>
  <?php endforeach; ?>

  <form method="post">
    <label for="nama">Nama Lengkap Pelanggan *</label>
    <input type="text" name="nama" id="nama" value="<?= e($old['nama']) ?>" placeholder="Contoh: Budi Santoso" required>

    <label for="no_telepon">Nomor Telepon / HP *</label>
    <input type="text" name="no_telepon" id="no_telepon" value="<?= e($old['no_telepon']) ?>" placeholder="Contoh: 081234567890" required>

    <div class="actions">
      <button class="btn btn-add" type="submit">Simpan &amp; Lanjut Pesan</button>
      <a class="btn btn-gray" href="../index.php">Kembali</a>
    </div>
  </form>
</div>

<div class="card">
  <h2>Daftar Pelanggan Terdaftar</h2>
  <table>
    <thead>
      <tr>
        <th>ID</th>
        <th>Nama Pelanggan</th>
        <th>Nomor Telepon</th>
        <th>Riwayat Pesanan</th>
        <th>Aksi</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$daftarPelanggan): ?>
        <tr><td colspan="5">Belum ada data pelanggan.</td></tr>
      <?php endif; ?>
      <?php foreach ($daftarPelanggan as $p): ?>
        <tr>
          <td><?= (int)$p['id_pelanggan'] ?></td>
          <td><strong><?= e($p['nama']) ?></strong></td>
          <td><?= e($p['no_telepon']) ?></td>
          <td><?= (int)$p['jumlah_pesanan'] ?> transaksi</td>
          <td style="white-space:nowrap">
            <a class="btn btn-add" href="../pemesanan/create.php?id_pelanggan=<?= (int)$p['id_pelanggan'] ?>">Pesan Lapangan</a>
            <a class="btn btn-edit" href="edit.php?id=<?= (int)$p['id_pelanggan'] ?>">Edit</a>
            <form class="inline" method="post" action="delete.php"
                  onsubmit="return confirm('Hapus data pelanggan <?= e($p['nama']) ?>?');">
              <input type="hidden" name="id" value="<?= (int)$p['id_pelanggan'] ?>">
              <button class="btn btn-del" type="submit">Hapus</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
