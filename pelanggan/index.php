<?php
require __DIR__ . '/../config/db.php';

$errors = [];
$old = [
    'nama_pelanggan' => '',
    'no_hp'          => '',
    'email'          => '',
    'alamat'         => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['nama_pelanggan'] = trim($_POST['nama_pelanggan'] ?? '');
    $old['no_hp']          = trim($_POST['no_hp'] ?? '');
    $old['email']          = trim($_POST['email'] ?? '');
    $old['alamat']         = trim($_POST['alamat'] ?? '');

    if ($old['nama_pelanggan'] === '') $errors[] = 'Nama pelanggan wajib diisi.';
    if ($old['no_hp'] === '')          $errors[] = 'Nomor HP wajib diisi.';
    if ($old['email'] === '' || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    }
    if ($old['alamat'] === '')         $errors[] = 'Alamat wajib diisi.';

    if (!$errors) {
        try {
            $st = $pdo->prepare("
                INSERT INTO pelanggan (nama_pelanggan, no_hp, email, alamat)
                VALUES (?, ?, ?, ?)
                RETURNING id_pelanggan
            ");
            $st->execute([$old['nama_pelanggan'], $old['no_hp'], $old['email'], $old['alamat']]);
            $newId = (int)$st->fetchColumn();

            flash('Pelanggan baru berhasil ditambahkan! Silakan lanjut mencatat pemesanan.');
            header('Location: ../pemesanan/create.php?id_pelanggan=' . $newId);
            exit;
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23505') {
                $errors[] = 'Email sudah terdaftar pada pelanggan lain (constraint UNIQUE pada email).';
            } else {
                $errors[] = 'Gagal menyimpan pelanggan: ' . $ex->getMessage();
            }
        }
    }
}

$cari = trim($_GET['q'] ?? '');
if ($cari !== '') {
    $stList = $pdo->prepare("
        SELECT pl.*, COUNT(p.id_pesanan) AS jumlah_pesanan
        FROM pelanggan pl
        LEFT JOIN pesanan p ON pl.id_pelanggan = p.id_pelanggan
        WHERE pl.nama_pelanggan ILIKE ? OR pl.email ILIKE ? OR pl.no_hp ILIKE ?
        GROUP BY pl.id_pelanggan
        ORDER BY pl.id_pelanggan ASC
    ");
    $like = '%' . $cari . '%';
    $stList->execute([$like, $like, $like]);
    $daftarPelanggan = $stList->fetchAll();
} else {
    $daftarPelanggan = $pdo->query("
        SELECT pl.*, COUNT(p.id_pesanan) AS jumlah_pesanan
        FROM pelanggan pl
        LEFT JOIN pesanan p ON pl.id_pelanggan = p.id_pelanggan
        GROUP BY pl.id_pelanggan
        ORDER BY pl.id_pelanggan ASC
    ")->fetchAll();
}

$base  = '../';
$title = 'Data Pelanggan - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<h1>Data &amp; Registrasi Pelanggan</h1>

<div class="card">
  <h2>Tambah Pelanggan Baru</h2>
  <p style="font-size:14px;color:#4b5563;margin-top:0">
    Sesuai skema tabel <code>pelanggan</code> (Fase 1 &amp; Fase 2), data pelanggan mencatat <code>nama_pelanggan</code>, <code>no_hp</code>, <code>email</code> (unik), dan <code>alamat</code>.
  </p>

  <?php foreach ($errors as $er): ?>
    <div class="msg err"><?= e($er) ?></div>
  <?php endforeach; ?>

  <form method="post">
    <label for="nama_pelanggan">Nama Lengkap Pelanggan *</label>
    <input type="text" name="nama_pelanggan" id="nama_pelanggan" value="<?= e($old['nama_pelanggan']) ?>" placeholder="Contoh: Nadia Putri" required>

    <label for="no_hp">Nomor HP *</label>
    <input type="text" name="no_hp" id="no_hp" value="<?= e($old['no_hp']) ?>" placeholder="Contoh: 081234567899" required>

    <label for="email">Email (Unik) *</label>
    <input type="email" name="email" id="email" value="<?= e($old['email']) ?>" placeholder="Contoh: nadia@mail.com" required>

    <label for="alamat">Alamat Lengkap *</label>
    <textarea name="alamat" id="alamat" rows="2" placeholder="Contoh: Jl. Babakan Raya No. 12, Bogor" required><?= e($old['alamat']) ?></textarea>

    <div class="actions">
      <button class="btn btn-add" type="submit">Simpan &amp; Lanjut Pesan</button>
      <a class="btn btn-gray" href="../index.php">Kembali</a>
    </div>
  </form>
</div>

<div class="card">
  <div class="top">
    <h2 style="margin:0">Daftar Pelanggan Terdaftar (<?= count($daftarPelanggan) ?>)</h2>
    <form method="get" style="display:flex;gap:8px">
      <input type="text" name="q" value="<?= e($cari) ?>" placeholder="Cari nama / email / HP..." style="width:240px">
      <button class="btn btn-info" type="submit">Cari</button>
      <?php if ($cari !== ''): ?>
        <a class="btn btn-gray" href="index.php">Reset</a>
      <?php endif; ?>
    </form>
  </div>

  <table>
    <thead>
      <tr>
        <th>ID</th>
        <th>Nama Pelanggan</th>
        <th>No. HP</th>
        <th>Email</th>
        <th>Alamat</th>
        <th>Riwayat</th>
        <th>Aksi</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$daftarPelanggan): ?>
        <tr><td colspan="7">Data pelanggan tidak ditemukan.</td></tr>
      <?php endif; ?>
      <?php foreach ($daftarPelanggan as $p): ?>
        <tr>
          <td>#<?= (int)$p['id_pelanggan'] ?></td>
          <td><strong><?= e($p['nama_pelanggan']) ?></strong></td>
          <td><?= e($p['no_hp']) ?></td>
          <td><?= e($p['email']) ?></td>
          <td><?= e($p['alamat']) ?></td>
          <td>
            <a href="../pemesanan/index.php?id_pelanggan=<?= (int)$p['id_pelanggan'] ?>">
              <?= (int)$p['jumlah_pesanan'] ?> pesanan
            </a>
          </td>
          <td style="white-space:nowrap">
            <a class="btn btn-add" href="../pemesanan/create.php?id_pelanggan=<?= (int)$p['id_pelanggan'] ?>">Pesan</a>
            <a class="btn btn-edit" href="edit.php?id=<?= (int)$p['id_pelanggan'] ?>">Edit</a>
            <form class="inline" method="post" action="delete.php"
                  onsubmit="return confirm('Hapus pelanggan <?= e($p['nama_pelanggan']) ?>?');">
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
