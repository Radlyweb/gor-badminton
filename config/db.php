<?php
// =====================================================================
// Konfigurasi Koneksi Database PostgreSQL - SIP-GOB (Sesuai Fase 3 & 4)
// Pastikan $DB_NAME sama dengan nama database yang aktif di DBeaver
// =====================================================================
$DB_HOST = 'localhost';
$DB_PORT = '5432';
$DB_NAME = 'sistem_pemesanan_gor'; // Sesuaikan dengan nama database di DBeaver (misal: sistem_pemesanan_gor2)
$DB_USER = 'postgres';
$DB_PASS = 'thecure3105';                     // Isi password PostgreSQL Anda jika ada

try {
    $pdo = new PDO(
        "pgsql:host=$DB_HOST;port=$DB_PORT;dbname=$DB_NAME",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die('Koneksi database gagal: ' . htmlspecialchars($e->getMessage()));
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Escape output HTML untuk mencegah XSS
function e($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// Format angka ke mata uang Rupiah
function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

// Flash message (notifikasi sekali tampil)
function flash($msg = null, $type = 'ok') {
    if ($msg !== null) {
        $_SESSION['flash'] = [$msg, $type];
        return null;
    }
    if (isset($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

// Validasi format tanggal YYYY-MM-DD
function tanggal_valid($s) {
    $d = DateTime::createFromFormat('Y-m-d', (string)$s);
    return $d && $d->format('Y-m-d') === $s;
}
