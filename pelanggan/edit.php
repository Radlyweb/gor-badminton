<?php
require __DIR__ . '/../config/db.php';

$id = $_GET['id'] ?? ($_POST['id'] ?? '');
if (!ctype_digit((string)$id)) {
    flash('ID pelanggan tidak valid.', 'err');
    header('Location: index.php');
    exit;
}

$st = $pdo->prepare("SELECT * FROM pelanggan WHERE id_pelanggan = ?");
$st->execute([(int)$id]);
$pel = $st->fetch();
if (!$pel) {
    flash('Data pelanggan tidak ditemukan.', 'err');
    header('Location: index.php');
    exit;
}

$errors = [];
$old = [
    'nama_pelanggan' => $pel['nama_pelanggan'],
    'no_hp'          => $pel['no_hp'],
    'email'          => $pel['email'],
    'alamat'         => $pel['alamat'],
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
            $upd = $pdo->prepare("
                UPDATE pelanggan
                SET nama_pelanggan = ?, no_hp = ?, email = ?, alamat = ?
                WHERE id_pelanggan = ?
            ");
            $upd->execute([$old['nama_pelanggan'], $old['no_hp'], $old['email'], $old['alamat'], (int)$id]);
            flash('Data pelanggan berhasil diperbarui.');
            header('Location: index.php');
            exit;
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23505') {
                $errors[] = 'Email sudah digunakan oleh pelanggan lain.';
            } else {
                $errors[] = 'Gagal memperbarui data pelanggan: ' . $ex->getMessage();
            }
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

    <label for="nama_pelanggan">Nama Lengkap Pelanggan *</label>
    <input type="text" name="nama_pelanggan" id="nama_pelanggan" value="<?= e($old['nama_pelanggan']) ?>" required>

    <label for="no_hp">Nomor HP *</label>
    <input type="text" name="no_hp" id="no_hp" value="<?= e($old['no_hp']) ?>" required>

    <label for="email">Email (Unik) *</label>
    <input type="email" name="email" id="email" value="<?= e($old['email']) ?>" required>

    <label for="alamat">Alamat Lengkap *</label>
    <textarea name="alamat" id="alamat" rows="3" required><?= e($old['alamat']) ?></textarea>

    <div class="actions">
      <button class="btn btn-edit" type="submit">Simpan Perubahan</button>
      <a class="btn btn-gray" href="index.php">Batal</a>
    </div>
  </form>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
