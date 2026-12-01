<?php
require __DIR__ . '/../config/db.php';

$karyawanList = $pdo->query("
    SELECT
        k.id_karyawan,
        k.id_owner,
        k.nama_karyawan,
        k.no_hp,
        CASE
            WHEN a.id_karyawan IS NOT NULL THEN 'Admin'
            WHEN pt.id_karyawan IS NOT NULL THEN 'Petugas Lapangan'
            ELSE '-'
        END AS jabatan,
        a.username,
        a.level_akses,
        pt.shift_kerja
    FROM karyawan k
    LEFT JOIN admin a ON k.id_karyawan = a.id_karyawan
    LEFT JOIN petugas_lapangan pt ON k.id_karyawan = pt.id_karyawan
    ORDER BY k.id_karyawan ASC
")->fetchAll();

// Jadwal operasional lapangan aktif untuk dipantau Petugas Lapangan (Objective 7 Fase 1)
$jadwalOperasional = $pdo->query("
    SELECT
        d.tanggal_pakai,
        d.jam_mulai,
        d.jam_selesai,
        l.id_lapangan,
        l.status_lapangan,
        pl.nama_pelanggan,
        pl.no_hp AS hp_pelanggan,
        p.id_pesanan,
        p.status_pemesanan,
        kp.nama_karyawan AS petugas_lapangan,
        pt.shift_kerja
    FROM detail_pesanan d
    JOIN pesanan p ON d.id_pesanan = p.id_pesanan
    JOIN pelanggan pl ON p.id_pelanggan = pl.id_pelanggan
    JOIN lapangan l ON d.id_lapangan = l.id_lapangan
    JOIN karyawan kp ON l.id_karyawan = kp.id_karyawan
    LEFT JOIN petugas_lapangan pt ON kp.id_karyawan = pt.id_karyawan
    WHERE p.status_pemesanan <> 'Dibatalkan'
    ORDER BY d.tanggal_pakai DESC, d.jam_mulai ASC
")->fetchAll();

$base  = '../';
$title = 'Karyawan & Operasional Lapangan - SIP-GOB';
require __DIR__ . '/../layout/header.php';
?>
<h1>Struktur Karyawan &amp; Operasional Lapangan</h1>

<div class="card">
  <h2>Hierarki Owner &amp; Karyawan (Superclass – Subclass Disjoint)</h2>
  <p style="font-size:14px;color:#4b5563;margin-top:0">
    Sesuai model konseptual Fase 1 &amp; logis Fase 2, <code>karyawan</code> merupakan superclass yang digaji oleh <code>owner</code> dan terbagi menjadi dua subclass disjoint: <code>admin</code> dan <code>petugas_lapangan</code>.
  </p>
  <table>
    <thead>
      <tr>
        <th>ID Karyawan</th>
        <th>ID Owner</th>
        <th>Nama Karyawan</th>
        <th>No. HP</th>
        <th>Subclass / Jabatan</th>
        <th>Atribut Khusus Subclass</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($karyawanList as $k): ?>
        <tr>
          <td>#<?= (int)$k['id_karyawan'] ?></td>
          <td>Owner #<?= (int)$k['id_owner'] ?></td>
          <td><strong><?= e($k['nama_karyawan']) ?></strong></td>
          <td><?= e($k['no_hp']) ?></td>
          <td>
            <span class="badge <?= $k['jabatan'] === 'Admin' ? 'b-info' : 'b-ok' ?>">
              <?= e($k['jabatan']) ?>
            </span>
          </td>
          <td>
            <?php if ($k['jabatan'] === 'Admin'): ?>
              Username: <code><?= e($k['username']) ?></code> &bull; Level: <strong><?= e($k['level_akses']) ?></strong>
            <?php else: ?>
              Shift Kerja: <strong><?= e($k['shift_kerja']) ?></strong>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="card">
  <h2>Jadwal Penggunaan Lapangan (Tampilan Petugas Lapangan)</h2>
  <table>
    <thead>
      <tr>
        <th>Tanggal Pakai</th>
        <th>Jam Sewa</th>
        <th>Pelanggan</th>
        <th>Status Pesanan</th>
        <th>Status Lapangan</th>
        <th>Petugas Penanggung Jawab</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$jadwalOperasional): ?>
        <tr><td colspan="6">Belum ada jadwal penggunaan lapangan aktif.</td></tr>
      <?php endif; ?>
      <?php foreach ($jadwalOperasional as $j): ?>
        <tr>
          <td><strong><?= e($j['tanggal_pakai']) ?></strong></td>
          <td><?= e(substr($j['jam_mulai'], 0, 5)) ?> - <?= e(substr($j['jam_selesai'], 0, 5)) ?></td>
          <td><?= e($j['nama_pelanggan']) ?> (<?= e($j['hp_pelanggan']) ?>)</td>
          <td><?= e($j['status_pemesanan']) ?></td>
          <td><?= e($j['status_lapangan']) ?></td>
          <td><?= e($j['petugas_lapangan']) ?> (Shift <?= e($j['shift_kerja']) ?>)</td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
