-- =====================================================================
-- IMPLEMENTASI FISIK SQL (PostgreSQL) - SELALU MENGACU FASE 1 & FASE 2
-- SIP-GOB: Sistem Informasi Pemesanan Gedung Olahraga Badminton
-- Kelompok 3 - Paralel Praktikum 1 (IPB University)
--
-- Ketentuan Utama (Fase 1 & Fase 2):
--   1. Menggunakan 9 tabel relasional 3NF:
--      owner, karyawan, admin, petugas_lapangan, pelanggan,
--      lapangan, pesanan, detail_pesanan, pembayaran
--   2. Kapasitas awal: 1 Lapangan Utama (id_lapangan = 1) @ Rp 40.000/jam
--      dan 5 Pelanggan terdaftar.
--   3. Sistem bayar langsung lunas (tanpa DP/cicilan): 1 pesanan maksimal
--      1 catatan pembayaran (UNIQUE pada pembayaran.id_pesanan).
--   4. Satu pesanan dapat memiliki 1 atau lebih detail jadwal sewa.
--   5. Pesanan yang sudah dibayar ('Berhasil') tidak dapat dibatalkan.
-- =====================================================================

-- Bersihkan tabel & fungsi lama agar skrip aman dijalankan ulang di DBeaver
DROP TABLE IF EXISTS gaji_karyawan, pengeluaran_operasional, absensi_karyawan, jadwal_lapangan,
    pembayaran, detail_pesanan, pesanan, lapangan, pelanggan, petugas_lapangan, admin, karyawan, owner CASCADE;

DROP FUNCTION IF EXISTS fn_hitung_subtotal() CASCADE;
DROP FUNCTION IF EXISTS fn_cek_bentrok_jadwal() CASCADE;
DROP FUNCTION IF EXISTS fn_cek_reaktivasi_pesanan() CASCADE;
DROP FUNCTION IF EXISTS fn_cegah_batal_setelah_bayar() CASCADE;
DROP FUNCTION IF EXISTS fn_cek_subclass_karyawan() CASCADE;
DROP FUNCTION IF EXISTS fn_cek_petugas_lapangan() CASCADE;
DROP FUNCTION IF EXISTS cek_tanggal_pembayaran() CASCADE;
DROP FUNCTION IF EXISTS fn_cegah_bentrok_jadwal_fase3() CASCADE;

-- =====================================================================
-- 1. PEMBUATAN 9 TABEL 3NF (SESUAI FASE 1 & FASE 2)
-- =====================================================================

-- Tabel 1: OWNER
CREATE TABLE owner (
    id_owner SERIAL PRIMARY KEY
);

-- Tabel 2: KARYAWAN (Superclass)
CREATE TABLE karyawan (
    id_karyawan   SERIAL PRIMARY KEY,
    id_owner      INT NOT NULL,
    nama_karyawan VARCHAR(100) NOT NULL,
    no_hp         VARCHAR(15) NOT NULL,
    CONSTRAINT fk_karyawan_owner FOREIGN KEY (id_owner)
        REFERENCES owner(id_owner) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- Tabel 3: ADMIN (Subclass IS-A dari KARYAWAN)
CREATE TABLE admin (
    id_karyawan INT PRIMARY KEY,
    username    VARCHAR(50) NOT NULL UNIQUE,
    password    VARCHAR(255) NOT NULL,
    level_akses VARCHAR(20) NOT NULL DEFAULT 'Admin'
        CHECK (level_akses IN ('Admin', 'Super Admin')),
    CONSTRAINT fk_admin_karyawan FOREIGN KEY (id_karyawan)
        REFERENCES karyawan(id_karyawan) ON DELETE CASCADE ON UPDATE CASCADE
);

-- Tabel 4: PETUGAS_LAPANGAN (Subclass IS-A dari KARYAWAN)
CREATE TABLE petugas_lapangan (
    id_karyawan INT PRIMARY KEY,
    shift_kerja VARCHAR(10) NOT NULL
        CHECK (shift_kerja IN ('Pagi', 'Siang', 'Malam')),
    CONSTRAINT fk_petugas_karyawan FOREIGN KEY (id_karyawan)
        REFERENCES karyawan(id_karyawan) ON DELETE CASCADE ON UPDATE CASCADE
);

-- Tabel 5: PELANGGAN
CREATE TABLE pelanggan (
    id_pelanggan   SERIAL PRIMARY KEY,
    nama_pelanggan VARCHAR(100) NOT NULL,
    no_hp          VARCHAR(15) NOT NULL,
    email          VARCHAR(100) NOT NULL UNIQUE,
    alamat         TEXT NOT NULL
);

-- Tabel 6: LAPANGAN (1 Lapangan Utama @ Rp 40.000/jam)
CREATE TABLE lapangan (
    id_lapangan     SERIAL PRIMARY KEY,
    id_karyawan     INT NOT NULL,
    tarif_per_jam   NUMERIC(10, 2) NOT NULL CHECK (tarif_per_jam > 0),
    status_lapangan VARCHAR(20) NOT NULL DEFAULT 'Tersedia'
        CHECK (status_lapangan IN ('Tersedia', 'Tidak Tersedia', 'Dalam Perawatan')),
    CONSTRAINT fk_lapangan_karyawan FOREIGN KEY (id_karyawan)
        REFERENCES karyawan(id_karyawan) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- Tabel 7: PESANAN
CREATE TABLE pesanan (
    id_pesanan        SERIAL PRIMARY KEY,
    id_pelanggan      INT NOT NULL,
    tanggal_pemesanan DATE NOT NULL DEFAULT CURRENT_DATE,
    status_pemesanan  VARCHAR(25) NOT NULL DEFAULT 'Menunggu Pembayaran'
        CHECK (status_pemesanan IN ('Menunggu Pembayaran', 'Dikonfirmasi', 'Selesai', 'Dibatalkan')),
    CONSTRAINT fk_pesanan_pelanggan FOREIGN KEY (id_pelanggan)
        REFERENCES pelanggan(id_pelanggan) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- Tabel 8: DETAIL_PESANAN (Entitas Lemah dari PESANAN)
CREATE TABLE detail_pesanan (
    id_pesanan    INT NOT NULL,
    id_lapangan   INT NOT NULL,
    id_karyawan   INT NOT NULL,
    tanggal_pakai DATE NOT NULL,
    jam_mulai     TIME NOT NULL,
    jam_selesai   TIME NOT NULL,
    subtotal      NUMERIC(12, 2) NOT NULL CHECK (subtotal >= 0),
    CONSTRAINT pk_detail_pesanan
        PRIMARY KEY (id_pesanan, id_lapangan, tanggal_pakai, jam_mulai),
    CONSTRAINT chk_jam_detail CHECK (jam_selesai > jam_mulai),
    CONSTRAINT fk_detail_pesanan FOREIGN KEY (id_pesanan)
        REFERENCES pesanan(id_pesanan) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_detail_lapangan FOREIGN KEY (id_lapangan)
        REFERENCES lapangan(id_lapangan) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_detail_karyawan FOREIGN KEY (id_karyawan)
        REFERENCES karyawan(id_karyawan) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- Tabel 9: PEMBAYARAN (Maksimal 1 pembayaran per pesanan)
CREATE TABLE pembayaran (
    id_pembayaran     SERIAL PRIMARY KEY,
    id_pesanan        INT NOT NULL UNIQUE,
    tanggal_bayar     DATE NOT NULL DEFAULT CURRENT_DATE,
    metode_pembayaran VARCHAR(20) NOT NULL
        CHECK (metode_pembayaran IN ('QRIS', 'Transfer Bank', 'E-Wallet', 'Tunai')),
    jumlah_bayar      NUMERIC(12, 2) NOT NULL CHECK (jumlah_bayar >= 0),
    status_pembayaran VARCHAR(10) NOT NULL DEFAULT 'Menunggu'
        CHECK (status_pembayaran IN ('Menunggu', 'Berhasil', 'Gagal')),
    CONSTRAINT fk_pembayaran_pesanan FOREIGN KEY (id_pesanan)
        REFERENCES pesanan(id_pesanan) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- =====================================================================
-- 2. INDEX PENCARIAN (SESUAI KEBUTUHAN PENCARIAN FASE 1)
-- =====================================================================
CREATE INDEX idx_karyawan_owner ON karyawan(id_owner);
CREATE INDEX idx_pesanan_pelanggan ON pesanan(id_pelanggan, tanggal_pemesanan DESC);
CREATE INDEX idx_detail_lapangan_tanggal ON detail_pesanan(id_lapangan, tanggal_pakai);
CREATE INDEX idx_pembayaran_tanggal ON pembayaran(tanggal_bayar, status_pembayaran);

-- =====================================================================
-- 3. TRIGGER ATURAN BISNIS (FASE 1 & FASE 2)
-- =====================================================================

-- Trigger 1: Hitung subtotal otomatis & pastikan lapangan berstatus Tersedia
CREATE OR REPLACE FUNCTION fn_hitung_subtotal()
RETURNS TRIGGER AS $$
DECLARE
    v_tarif  NUMERIC(10, 2);
    v_status VARCHAR(20);
BEGIN
    SELECT tarif_per_jam, status_lapangan INTO v_tarif, v_status
    FROM lapangan WHERE id_lapangan = NEW.id_lapangan;

    IF TG_OP = 'INSERT' AND v_status <> 'Tersedia' THEN
        RAISE EXCEPTION 'Lapangan % tidak dapat dipesan karena berstatus %',
            NEW.id_lapangan, v_status;
    END IF;

    NEW.subtotal := v_tarif * EXTRACT(EPOCH FROM (NEW.jam_selesai - NEW.jam_mulai)) / 3600;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_hitung_subtotal
BEFORE INSERT OR UPDATE ON detail_pesanan
FOR EACH ROW EXECUTE FUNCTION fn_hitung_subtotal();

-- Trigger 2: Cegah bentrok jadwal pada lapangan & tanggal yang sama
CREATE OR REPLACE FUNCTION fn_cek_bentrok_jadwal()
RETURNS TRIGGER AS $$
DECLARE
    v_status_baru VARCHAR(25);
    v_bentrok     BOOLEAN;
BEGIN
    SELECT status_pemesanan INTO v_status_baru
    FROM pesanan WHERE id_pesanan = NEW.id_pesanan;

    IF v_status_baru = 'Dibatalkan' THEN
        RETURN NEW;
    END IF;

    SELECT EXISTS (
        SELECT 1
        FROM detail_pesanan d
        JOIN pesanan p ON p.id_pesanan = d.id_pesanan
        WHERE d.id_lapangan = NEW.id_lapangan
          AND d.tanggal_pakai = NEW.tanggal_pakai
          AND d.jam_mulai < NEW.jam_selesai
          AND d.jam_selesai > NEW.jam_mulai
          AND p.status_pemesanan <> 'Dibatalkan'
          AND (d.id_pesanan, d.id_lapangan, d.tanggal_pakai, d.jam_mulai)
              IS DISTINCT FROM (NEW.id_pesanan, NEW.id_lapangan, NEW.tanggal_pakai, NEW.jam_mulai)
    ) INTO v_bentrok;

    IF v_bentrok THEN
        RAISE EXCEPTION 'Jadwal bentrok: lapangan % pada % pukul %-% sudah dipesan',
            NEW.id_lapangan, NEW.tanggal_pakai, NEW.jam_mulai, NEW.jam_selesai;
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_cek_bentrok_jadwal
BEFORE INSERT OR UPDATE ON detail_pesanan
FOR EACH ROW EXECUTE FUNCTION fn_cek_bentrok_jadwal();

-- Trigger 2b: Cegah reaktivasi pesanan 'Dibatalkan' jika slotnya sudah diisi pesanan lain
CREATE OR REPLACE FUNCTION fn_cek_reaktivasi_pesanan()
RETURNS TRIGGER AS $$
BEGIN
    IF OLD.status_pemesanan = 'Dibatalkan' AND NEW.status_pemesanan <> 'Dibatalkan' THEN
        IF EXISTS (
            SELECT 1
            FROM detail_pesanan d1
            JOIN detail_pesanan d2
              ON d1.id_lapangan = d2.id_lapangan
             AND d1.tanggal_pakai = d2.tanggal_pakai
             AND d1.jam_mulai < d2.jam_selesai
             AND d1.jam_selesai > d2.jam_mulai
            JOIN pesanan p2 ON p2.id_pesanan = d2.id_pesanan
            WHERE d1.id_pesanan = NEW.id_pesanan
              AND d2.id_pesanan <> NEW.id_pesanan
              AND p2.status_pemesanan <> 'Dibatalkan'
        ) THEN
            RAISE EXCEPTION 'Pesanan % tidak dapat diaktifkan kembali karena slot jadwalnya sudah terisi pesanan lain',
                NEW.id_pesanan;
        END IF;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_cek_reaktivasi_pesanan
BEFORE UPDATE OF status_pemesanan ON pesanan
FOR EACH ROW EXECUTE FUNCTION fn_cek_reaktivasi_pesanan();

-- Trigger 3: Pesanan yang sudah dibayar ('Berhasil') tidak dapat dibatalkan
CREATE OR REPLACE FUNCTION fn_cegah_batal_setelah_bayar()
RETURNS TRIGGER AS $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM pembayaran
        WHERE id_pesanan = NEW.id_pesanan
          AND status_pembayaran = 'Berhasil'
    ) THEN
        RAISE EXCEPTION 'Pesanan % sudah dibayar dan tidak dapat dibatalkan',
            NEW.id_pesanan;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_cegah_batal_setelah_bayar
BEFORE UPDATE OF status_pemesanan ON pesanan
FOR EACH ROW
WHEN (NEW.status_pemesanan = 'Dibatalkan' AND OLD.status_pemesanan <> 'Dibatalkan')
EXECUTE FUNCTION fn_cegah_batal_setelah_bayar();

-- Trigger 4: Subclass KARYAWAN bersifat disjoint (Admin atau Petugas Lapangan)
CREATE OR REPLACE FUNCTION fn_cek_subclass_karyawan()
RETURNS TRIGGER AS $$
BEGIN
    IF TG_TABLE_NAME = 'admin' AND EXISTS
       (SELECT 1 FROM petugas_lapangan WHERE id_karyawan = NEW.id_karyawan) THEN
        RAISE EXCEPTION 'Karyawan % sudah terdaftar sebagai Petugas Lapangan',
            NEW.id_karyawan;
    ELSIF TG_TABLE_NAME = 'petugas_lapangan' AND EXISTS
       (SELECT 1 FROM admin WHERE id_karyawan = NEW.id_karyawan) THEN
        RAISE EXCEPTION 'Karyawan % sudah terdaftar sebagai Admin',
            NEW.id_karyawan;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_admin_disjoint
BEFORE INSERT OR UPDATE ON admin
FOR EACH ROW EXECUTE FUNCTION fn_cek_subclass_karyawan();

CREATE TRIGGER trg_petugas_disjoint
BEFORE INSERT OR UPDATE ON petugas_lapangan
FOR EACH ROW EXECUTE FUNCTION fn_cek_subclass_karyawan();

-- Trigger 5: Pastikan karyawan penanggung jawab lapangan terdaftar di PETUGAS_LAPANGAN
CREATE OR REPLACE FUNCTION fn_cek_petugas_lapangan()
RETURNS TRIGGER AS $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM petugas_lapangan WHERE id_karyawan = NEW.id_karyawan) THEN
        RAISE EXCEPTION 'Karyawan % bukan Petugas Lapangan yang terdaftar', NEW.id_karyawan;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_lapangan_petugas
BEFORE INSERT OR UPDATE OF id_karyawan ON lapangan
FOR EACH ROW EXECUTE FUNCTION fn_cek_petugas_lapangan();

-- =====================================================================
-- 4. DATA AWAL (1 LAPANGAN @ Rp 40.000/JAM & 5 PELANGGAN)
-- =====================================================================

-- 1. OWNER (1 pemilik GOR)
INSERT INTO owner DEFAULT VALUES;

-- 2. KARYAWAN (2 Admin + 2 Petugas Lapangan)
INSERT INTO karyawan (id_owner, nama_karyawan, no_hp) VALUES
(1, 'Budi Hartono',   '081211110001'),
(1, 'Sari Wulandari', '081211110002'),
(1, 'Bagus Pratama',  '081211110003'),
(1, 'Joko Santoso',   '081211110004');

-- 3. ADMIN (Subclass dari KARYAWAN: ID 1 & 2)
INSERT INTO admin (id_karyawan, username, password, level_akses) VALUES
(1, 'budi_adm', encode(sha256('budi123'::bytea), 'hex'), 'Super Admin'),
(2, 'sari_adm', encode(sha256('sari123'::bytea), 'hex'), 'Admin');

-- 4. PETUGAS_LAPANGAN (Subclass dari KARYAWAN: ID 3 & 4)
INSERT INTO petugas_lapangan (id_karyawan, shift_kerja) VALUES
(3, 'Pagi'),
(4, 'Malam');

-- 5. PELANGGAN (5 pelanggan awal sesuai ukuran awal basis data Fase 1)
INSERT INTO pelanggan (nama_pelanggan, no_hp, email, alamat) VALUES
('Andi Wijaya',    '081234567801', 'andi@mail.com',  'Jl. Merdeka No. 10, Bogor'),
('Rina Lestari',   '081234567802', 'rina@mail.com',  'Jl. Sudirman No. 25, Bogor'),
('Kiki Pratama',   '081234567803', 'kiki@mail.com',  'Jl. Dramaga Raya No. 7, Bogor'),
('Dewi Anggraini', '081234567804', 'dewi@mail.com',  'Jl. Pajajaran No. 18, Bogor'),
('Fajar Nugroho',  '081234567805', 'fajar@mail.com', 'Jl. Raya Tajur No. 3, Bogor');

-- 6. LAPANGAN (1 lapangan utama @ Rp 40.000/jam sesuai Fase 1 & Fase 2)
INSERT INTO lapangan (id_karyawan, tarif_per_jam, status_lapangan) VALUES
(3, 40000.00, 'Tersedia');

-- 7. PESANAN (6 contoh pesanan mencakup seluruh status siklus Fase 1)
INSERT INTO pesanan (id_pelanggan, tanggal_pemesanan, status_pemesanan) VALUES
(1, CURRENT_DATE - 3, 'Selesai'),
(2, CURRENT_DATE,     'Dikonfirmasi'),
(3, CURRENT_DATE,     'Dikonfirmasi'),
(4, CURRENT_DATE,     'Menunggu Pembayaran'),
(5, CURRENT_DATE,     'Menunggu Pembayaran'),
(1, CURRENT_DATE,     'Dibatalkan');

-- 8. DETAIL_PESANAN (semua pada id_lapangan = 1; Pesanan #2 memiliki 2 detail jadwal)
INSERT INTO detail_pesanan (id_pesanan, id_lapangan, id_karyawan, tanggal_pakai, jam_mulai, jam_selesai) VALUES
(1, 1, 1, CURRENT_DATE - 3, '18:00', '20:00'),
(2, 1, 1, CURRENT_DATE,     '16:00', '17:00'),
(2, 1, 1, CURRENT_DATE,     '17:00', '18:00'),
(3, 1, 2, CURRENT_DATE,     '19:00', '21:00'),
(4, 1, 2, CURRENT_DATE + 1, '09:00', '11:00'),
(5, 1, 1, CURRENT_DATE + 1, '19:00', '20:00'),
(6, 1, 1, CURRENT_DATE,     '14:00', '15:00');

-- 9. PEMBAYARAN (maksimal 1 pembayaran per pesanan; Pesanan #5 & #6 belum membayar)
INSERT INTO pembayaran (id_pesanan, tanggal_bayar, metode_pembayaran, jumlah_bayar, status_pembayaran) VALUES
(1, CURRENT_DATE - 3, 'QRIS',          80000.00, 'Berhasil'),
(2, CURRENT_DATE,     'Transfer Bank', 80000.00, 'Berhasil'),
(3, CURRENT_DATE,     'E-Wallet',      80000.00, 'Berhasil'),
(4, CURRENT_DATE,     'QRIS',          80000.00, 'Menunggu');
