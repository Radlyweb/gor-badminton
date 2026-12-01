<?php
require __DIR__ . '/../config/db.php';

$id = $_GET['id'] ?? ($_POST['id'] ?? '');
if (!ctype_digit((string)$id)) {
    flash('ID pelanggan tidak valid.', 'err');
    header('Location: index.php');
    exit;
}

$st = $pdo->prepare("SELECT * FROM pelanggan WHERE id_pelanggan = ?");
$st->execute([$id]);
$pel = $st->fetch();
if (!$pel) {
    flash('Data pelanggan tidak ditemukan.', 'err');
    header('Location: index.php');
    exit;
}

$errors = [];
$old = [
    'nama'       => $pel['nama'],
    'no_telepon' => $pel['no_telepon'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['nama']       = trim($_POST['nama'] ?? '');
    $old['no_telepon'] = trim($_POST['no_telepon'] ?? '');

    if ($old['nama'] === '')       $errors[] = 'Nama pelanggan wajib diisi.';
    if ($old['no_telepon'] === '') $errors[] = 'Nomor telepon wajib diisi.';

    if (!$errors) {
        try {
            $upd = $pdo->prepare("UPDATE pelanggan SET nama = ?, no_telepon = ? WHERE id_pelanggan = ?");
            $upd->execute([$old['nama'], $old['no_telepon'], $id]);
            flash('Data pelanggan berhasil diperbarui.');
            header('Location: index.php');
            exit;
        } catch (PDOException $ex) {
            $errors[] = 'Gagal memperbarui pelanggan (pastikan nomor telepon belum dipakai pelanggan lain).';
        }
    }
}

$base  = '../';
$title = 'Edit Pelanggan - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<div class="top">
  <h1>Edit Data Pelanggan #<?= (int)$id ?></h1>
  <a class="btn btn-gray" href="index.php">&larr; Kembali</a>
</div>

<div class="card">
  <?php foreach ($errors as $er): ?>
    <div class="msg err"><?= e($er) ?></div>
  <?php endforeach; ?>

  <form method="post">
    <input type="hidden" name="id" value="<?= (int)$id ?>">

    <label for="nama">Nama Lengkap Pelanggan *</label>
    <input type="text" name="nama" id="nama" value="<?= e($old['nama']) ?>" required>

    <label for="no_telepon">Nomor Telepon / HP *</label>
    <input type="text" name="no_telepon" id="no_telepon" value="<?= e($old['no_telepon']) ?>" required>

    <div class="actions">
      <button class="btn btn-edit" type="submit">Simpan Perubahan</button>
      <a class="btn btn-gray" href="index.php">Batal</a>
    </div>
  </form>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
