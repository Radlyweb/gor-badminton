<?php
$base  = $base ?? '';
$title = $title ?? 'SIP-GOB | Sistem Informasi Pemesanan Gedung Olahraga Badminton';
$f = flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<style>
  *{box-sizing:border-box}
  body{font-family:Segoe UI,Arial,sans-serif;margin:0;background:#f3f5f9;color:#1f2937}
  nav{background:#0f766e;padding:14px 24px;display:flex;flex-wrap:wrap;gap:18px;align-items:center}
  nav .brand{color:#fff;font-weight:700;font-size:18px;margin-right:10px}
  nav a{color:#d1fae5;text-decoration:none;font-size:14px;font-weight:500}
  nav a:hover{color:#fff}
  main{max-width:1180px;margin:24px auto;padding:0 16px}
  h1{margin:0 0 16px;font-size:22px}
  h2{margin:0 0 12px;font-size:18px}
  .card{background:#fff;border-radius:10px;padding:20px;box-shadow:0 1px 3px rgba(0,0,0,.1);margin-bottom:20px}
  table{width:100%;border-collapse:collapse;font-size:14px}
  th,td{padding:10px 8px;border-bottom:1px solid #e5e7eb;text-align:left;vertical-align:top}
  th{background:#f9fafb;font-weight:600}
  .btn{display:inline-block;padding:7px 14px;border-radius:6px;border:0;color:#fff;text-decoration:none;font-size:13px;cursor:pointer;font-weight:500}
  .btn-add{background:#0f766e}.btn-add:hover{background:#115e59}
  .btn-edit{background:#d97706}.btn-edit:hover{background:#b45309}
  .btn-del{background:#dc2626}.btn-del:hover{background:#b91c1c}
  .btn-info{background:#0284c7}.btn-info:hover{background:#0369a1}
  .btn-gray{background:#6b7280}.btn-gray:hover{background:#4b5563}
  .badge{display:inline-block;padding:3px 9px;border-radius:12px;font-size:12px;color:#fff;font-weight:500}
  .b-ok{background:#16a34a}
  .b-warn{background:#d97706}
  .b-err{background:#dc2626}
  .b-info{background:#0284c7}
  .b-gray{background:#6b7280}
  .msg{padding:11px 14px;border-radius:6px;margin-bottom:16px;font-size:14px}
  .msg.ok{background:#dcfce7;color:#166534;border:1px solid #bbf7d0}
  .msg.err{background:#fee2e2;color:#991b1b;border:1px solid #fecaca}
  form label{display:block;margin:13px 0 4px;font-weight:600;font-size:14px}
  form select,form input[type=date],form input[type=text],form input[type=email],form input[type=number],form textarea{
    width:100%;max-width:540px;padding:9px;border:1px solid #cbd5e1;border-radius:6px;font-size:14px;font-family:inherit
  }
  .actions{margin-top:18px;display:flex;flex-wrap:wrap;gap:8px}
  .top{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px}
  .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:16px;margin-bottom:20px}
  .stat{background:#fff;border-radius:10px;padding:18px;box-shadow:0 1px 3px rgba(0,0,0,.1)}
  .stat b{display:block;font-size:23px;color:#0f766e;margin-bottom:4px}
  form.inline{display:inline}
  .rules-list{margin:8px 0 16px;padding-left:20px;line-height:1.65;font-size:14px}
  .slot-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:8px;margin-top:10px}
  .slot{padding:9px 8px;border-radius:6px;text-align:center;font-size:13px;font-weight:600;border:1px solid transparent}
  .slot.free{background:#dcfce7;color:#166534;border-color:#86efac}
  .slot.busy{background:#fee2e2;color:#991b1b;border-color:#fca5a5}
  .slot.closed{background:#fef3c7;color:#92400e;border-color:#fde68a}
  .info-box{padding:12px 14px;background:#f0fdfa;border:1px solid #99f6e4;border-radius:6px;font-size:14px;color:#115e59}
  small.hint{display:block;color:#6b7280;font-size:12px;margin-top:3px}
</style>
</head>
<body>
<nav>
  <span class="brand">SIP-GOB Badminton</span>
  <a href="<?= $base ?>index.php">Beranda</a>
  <a href="<?= $base ?>lapangan/index.php">Jadwal &amp; Lapangan</a>
  <a href="<?= $base ?>pelanggan/index.php">Data Pelanggan</a>
  <a href="<?= $base ?>pemesanan/index.php">Data Pemesanan</a>
  <a href="<?= $base ?>karyawan/index.php">Karyawan &amp; Operasional</a>
  <a href="<?= $base ?>laporan/index.php">Laporan Pendapatan</a>
</nav>
<main>
<?php if ($f): ?>
  <div class="msg <?= e($f[1]) ?>"><?= e($f[0]) ?></div>
<?php endif; ?>
