-- =====================================================================
-- IMPLEMENTASI FISIK SQL (PostgreSQL) - SESUAI LAPORAN FASE 3 & FASE 4
-- SIP-GOB: Sistem Informasi Pemesanan Gedung Olahraga Badminton
-- Ketentuan:
--   - Menggunakan 9 tabel persis seperti skema relasional Fase 3:
--     1. pelanggan
--     2. lapangan (1 lapangan utama @ Rp 40.000/jam)
--     3. jadwal_lapangan (bergiliran per jam 10:00 - 22:00)
--     4. pemesanan
--     5. karyawan
--     6. pembayaran
--     7. absensi_karyawan
--     8. pengeluaran_operasional
--     9. gaji_karyawan
-- =====================================================================

DROP TABLE IF EXISTS gaji_karyawan, pengeluaran_operasional, absensi_karyawan,
    pembayaran, pemesanan, jadwal_lapangan, karyawan, lapangan, pelanggan CASCADE;
DROP FUNCTION IF EXISTS cek_tanggal_pembayaran() CASCADE;
DROP FUNCTION IF EXISTS fn_cegah_bentrok_jadwal_fase3() CASCADE;

-- 1. Tabel PELANGGAN
CREATE TABLE pelanggan (
    id_pelanggan SERIAL PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    no_telepon VARCHAR(15) NOT NULL UNIQUE
);

-- 2. Tabel LAPANGAN (1 Lapangan Utama @ Rp 40.000/jam)
CREATE TABLE lapangan (
    id_lapangan SERIAL PRIMARY KEY,
    nama_lapangan VARCHAR(50) NOT NULL UNIQUE,
    harga NUMERIC(10, 2) NOT NULL CHECK (harga >= 0)
);

-- 3. Tabel JADWAL_LAPANGAN
CREATE TABLE jadwal_lapangan (
    id_jadwal SERIAL PRIMARY KEY,
    id_lapangan INT NOT NULL,
    tanggal DATE NOT NULL,
    waktu_mulai TIME NOT NULL,
    waktu_selesai TIME NOT NULL,
    status_ketersediaan VARCHAR(20) NOT NULL DEFAULT 'Tersedia'
        CHECK (status_ketersediaan IN ('Tersedia', 'Tidak Tersedia')),
    CONSTRAINT fk_jadwal_lapangan FOREIGN KEY (id_lapangan)
        REFERENCES lapangan(id_lapangan) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_waktu_jadwal CHECK (waktu_selesai > waktu_mulai),
    CONSTRAINT uq_slot_jadwal UNIQUE (id_lapangan, tanggal, waktu_mulai, waktu_selesai)
);

-- 4. Tabel PEMESANAN
CREATE TABLE pemesanan (
    id_pemesanan SERIAL PRIMARY KEY,
    id_pelanggan INT NOT NULL,
    id_jadwal INT NOT NULL UNIQUE,
    tanggal_pesan DATE NOT NULL DEFAULT CURRENT_DATE,
    CONSTRAINT fk_pemesanan_pelanggan FOREIGN KEY (id_pelanggan)
        REFERENCES pelanggan(id_pelanggan) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pemesanan_jadwal FOREIGN KEY (id_jadwal)
        REFERENCES jadwal_lapangan(id_jadwal) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- 5. Tabel KARYAWAN
CREATE TABLE karyawan (
    id_karyawan SERIAL PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    jabatan VARCHAR(30) NOT NULL
        CHECK (jabatan IN ('Admin', 'Petugas Kebersihan', 'Keamanan'))
);

-- 6. Tabel PEMBAYARAN
CREATE TABLE pembayaran (
    id_pembayaran SERIAL PRIMARY KEY,
    id_pemesanan INT NOT NULL,
    id_admin INT NOT NULL,
    jenis_pembayaran VARCHAR(25) NOT NULL
        CHECK (jenis_pembayaran IN ('DP', 'Pelunasan', 'Transaksi Tambahan')),
    jumlah_bayar NUMERIC(12, 2) NOT NULL CHECK (jumlah_bayar >= 0),
    tanggal_bayar DATE NOT NULL DEFAULT CURRENT_DATE,
    CONSTRAINT fk_pembayaran_pemesanan FOREIGN KEY (id_pemesanan)
        REFERENCES pemesanan(id_pemesanan) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_pembayaran_admin FOREIGN KEY (id_admin)
        REFERENCES karyawan(id_karyawan) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- 7. Tabel ABSENSI_KARYAWAN
CREATE TABLE absensi_karyawan (
    id_absensi SERIAL PRIMARY KEY,
    id_karyawan INT NOT NULL,
    tanggal_absen DATE NOT NULL,
    status_kehadiran VARCHAR(15) NOT NULL
        CHECK (status_kehadiran IN ('Hadir', 'Izin', 'Sakit', 'Alpa')),
    CONSTRAINT fk_absensi_karyawan FOREIGN KEY (id_karyawan)
        REFERENCES karyawan(id_karyawan) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT uq_absensi_harian UNIQUE (id_karyawan, tanggal_absen)
);

-- 8. Tabel PENGELUARAN_OPERASIONAL
CREATE TABLE pengeluaran_operasional (
    id_pengeluaran SERIAL PRIMARY KEY,
    id_admin INT NOT NULL,
    kategori_pengeluaran VARCHAR(30) NOT NULL,
    tanggal DATE NOT NULL DEFAULT CURRENT_DATE,
    deskripsi TEXT NOT NULL,
    total_biaya NUMERIC(12, 2) NOT NULL CHECK (total_biaya >= 0),
    CONSTRAINT fk_pengeluaran_admin FOREIGN KEY (id_admin)
        REFERENCES karyawan(id_karyawan) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- 9. Tabel GAJI_KARYAWAN (Subclass IS-A dari PENGELUARAN_OPERASIONAL)
CREATE TABLE gaji_karyawan (
    id_pengeluaran INT PRIMARY KEY,
    id_karyawan INT NOT NULL,
    id_absensi INT NOT NULL,
    periode_bulan CHAR(7) NOT NULL
        CHECK (periode_bulan ~ '^[0-9]{4}-(0[1-9]|1[0-2])$'),
    CONSTRAINT fk_gaji_pengeluaran FOREIGN KEY (id_pengeluaran)
        REFERENCES pengeluaran_operasional(id_pengeluaran) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_gaji_karyawan FOREIGN KEY (id_karyawan)
        REFERENCES karyawan(id_karyawan) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_gaji_absensi FOREIGN KEY (id_absensi)
        REFERENCES absensi_karyawan(id_absensi) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- =====================================================================
-- INDEX & TRIGGER (Sesuai Fase 3)
-- =====================================================================
CREATE INDEX idx_jadwal_tanggal_status ON jadwal_lapangan (tanggal, status_ketersediaan);
CREATE INDEX idx_pemesanan_pelanggan ON pemesanan (id_pelanggan);
CREATE INDEX idx_pembayaran_pemesanan ON pembayaran (id_pemesanan);
CREATE INDEX idx_pengeluaran_tanggal ON pengeluaran_operasional (tanggal);

-- Trigger 1: Validasi Tanggal Pembayaran >= Tanggal Pemesanan (dari Laporan Fase 3)
CREATE OR REPLACE FUNCTION cek_tanggal_pembayaran()
RETURNS TRIGGER AS $$
DECLARE
    tgl_pesan DATE;
BEGIN
    SELECT tanggal_pesan INTO tgl_pesan
    FROM pemesanan WHERE id_pemesanan = NEW.id_pemesanan;

    IF NEW.tanggal_bayar < tgl_pesan THEN
        RAISE EXCEPTION 'Tanggal bayar (%) tidak boleh lebih awal dari tanggal pemesanan (%)',
            NEW.tanggal_bayar, tgl_pesan;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_validasi_tanggal_bayar
BEFORE INSERT OR UPDATE ON pembayaran
FOR EACH ROW EXECUTE FUNCTION cek_tanggal_pembayaran();

-- Trigger 2: Mencegah slot jadwal tumpang tindih (overlap) pada lapangan dan tanggal yang sama
CREATE OR REPLACE FUNCTION fn_cegah_bentrok_jadwal_fase3()
RETURNS TRIGGER AS $$
DECLARE
    jumlah_bentrok INT;
BEGIN
    SELECT COUNT(*) INTO jumlah_bentrok
    FROM jadwal_lapangan
    WHERE id_lapangan = NEW.id_lapangan
      AND tanggal = NEW.tanggal
      AND id_jadwal <> COALESCE(NEW.id_jadwal, -1)
      AND (NEW.waktu_mulai < waktu_selesai AND NEW.waktu_selesai > waktu_mulai);

    IF jumlah_bentrok > 0 THEN
        RAISE EXCEPTION 'Jadwal bentrok pada tanggal % (% - %)',
            NEW.tanggal, NEW.waktu_mulai, NEW.waktu_selesai;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_cegah_bentrok_jadwal_fase3
BEFORE INSERT OR UPDATE ON jadwal_lapangan
FOR EACH ROW EXECUTE FUNCTION fn_cegah_bentrok_jadwal_fase3();

-- =====================================================================
-- DATA AWAL (1 Lapangan @ Rp 40.000/jam + Data Contoh Fase 3)
-- =====================================================================

-- 1. INSERT PELANGGAN (5 record)
INSERT INTO pelanggan (nama, no_telepon) VALUES
('Budi Santoso', '081234567801'),
('Siti Aminah', '081234567802'),
('Rizky Pratama', '081234567803'),
('Dewi Lestari', '081234567804'),
('Andi Wijaya', '081234567805');

-- 2. INSERT LAPANGAN (1 Lapangan Utama @ Rp 40.000/jam)
INSERT INTO lapangan (nama_lapangan, harga) VALUES
('Lapangan Badminton Utama', 40000.00);

-- 3. INSERT JADWAL_LAPANGAN (contoh jadwal bergiliran hari ini)
INSERT INTO jadwal_lapangan (id_lapangan, tanggal, waktu_mulai, waktu_selesai, status_ketersediaan) VALUES
(1, CURRENT_DATE, '18:00:00', '20:00:00', 'Tidak Tersedia'),
(1, CURRENT_DATE, '20:00:00', '22:00:00', 'Tidak Tersedia');

-- 4. INSERT PEMESANAN
INSERT INTO pemesanan (id_pelanggan, id_jadwal, tanggal_pesan) VALUES
(1, 1, CURRENT_DATE),
(2, 2, CURRENT_DATE);

-- 5. INSERT KARYAWAN (5 record sesuai Fase 3)
INSERT INTO karyawan (nama, jabatan) VALUES
('Ahmad Fikri', 'Admin'),
('Muhammad Rabani', 'Admin'),
('Pak Joko', 'Petugas Kebersihan'),
('Pak Slamet', 'Keamanan'),
('Mas Doni', 'Petugas Kebersihan');

-- 6. INSERT PEMBAYARAN (contoh Pelunasan & DP)
INSERT INTO pembayaran (id_pemesanan, id_admin, jenis_pembayaran, jumlah_bayar, tanggal_bayar) VALUES
(1, 1, 'Pelunasan', 80000.00, CURRENT_DATE),
(2, 2, 'DP', 40000.00, CURRENT_DATE);

-- 7. INSERT ABSENSI_KARYAWAN (5 record sesuai Fase 3)
INSERT INTO absensi_karyawan (id_karyawan, tanggal_absen, status_kehadiran) VALUES
(1, CURRENT_DATE, 'Hadir'),
(2, CURRENT_DATE, 'Hadir'),
(3, CURRENT_DATE, 'Hadir'),
(4, CURRENT_DATE, 'Izin'),
(5, CURRENT_DATE, 'Hadir');

-- 8. INSERT PENGELUARAN_OPERASIONAL (sesuai Fase 3)
INSERT INTO pengeluaran_operasional (id_admin, kategori_pengeluaran, tanggal, deskripsi, total_biaya) VALUES
(1, 'Gaji Karyawan', CURRENT_DATE, 'Gaji Bulanan - Ahmad Fikri', 3500000.00),
(1, 'Gaji Karyawan', CURRENT_DATE, 'Gaji Bulanan - Muhammad Rabani', 3500000.00),
(2, 'Gaji Karyawan', CURRENT_DATE, 'Gaji Bulanan - Pak Joko', 2200000.00),
(2, 'Gaji Karyawan', CURRENT_DATE, 'Gaji Bulanan - Pak Slamet', 2300000.00),
(1, 'Gaji Karyawan', CURRENT_DATE, 'Gaji Bulanan - Mas Doni', 2200000.00),
(1, 'Biaya Perawatan', CURRENT_DATE, 'Penggantian net badminton dan lampu LED', 450000.00);

-- 9. INSERT GAJI_KARYAWAN (5 record sesuai Fase 3)
INSERT INTO gaji_karyawan (id_pengeluaran, id_karyawan, id_absensi, periode_bulan) VALUES
(1, 1, 1, TO_CHAR(CURRENT_DATE, 'YYYY-MM')),
(2, 2, 2, TO_CHAR(CURRENT_DATE, 'YYYY-MM')),
(3, 3, 3, TO_CHAR(CURRENT_DATE, 'YYYY-MM')),
(4, 4, 4, TO_CHAR(CURRENT_DATE, 'YYYY-MM')),
(5, 5, 5, TO_CHAR(CURRENT_DATE, 'YYYY-MM'));
