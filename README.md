# Aplikasi Web SIP-GOB (Selaras Ketentuan Fase 1 & Fase 2)

**Sistem Informasi Pemesanan Gedung Olahraga Badminton (`SIP-GOB`)**
Kelompok 3 — Paralel Praktikum 1 (IPB University)
1. Ahmad Fikri Rizqullah Alim (M0403251004)
2. Muhammad Rabani Wicaksono (M0403251046)
3. Muhammad Radly Rayyan (M0403251116)

---

## Keselarasan dengan Fase 1 & Fase 2
Aplikasi web dan skema SQL ini disusun **100% mengikuti rancangan konseptual Fase 1 dan rancangan logis 3NF Fase 2** (mengabaikan perbedaan jumlah lapangan/tarif pada draf Fase 3):
1. **9 Tabel Relasional 3NF:** `owner`, `karyawan`, `admin`, `petugas_lapangan`, `pelanggan`, `lapangan`, `pesanan`, `detail_pesanan`, dan `pembayaran`.
2. **Ukuran Awal Basis Data:** **1 lapangan utama** (`id_lapangan = 1`, tarif **Rp 40.000/jam**) dan **5 pelanggan terdaftar**.
3. **Satu Pesanan Banyak Detail Jadwal (`1..*`):** Satu transaksi `pesanan` dapat memuat satu atau lebih baris `detail_pesanan` dengan perhitungan `subtotal` otomatis oleh trigger.
4. **Bayar Langsung Lunas (Maks. 1 Pembayaran per Pesanan):** Constraint `UNIQUE` pada `pembayaran.id_pesanan` dengan metode `QRIS`, `Transfer Bank`, `E-Wallet`, atau `Tunai` serta status `Menunggu`, `Berhasil`, atau `Gagal`.
5. **Integritas Aturan Bisnis:** Mencegah bentrok jadwal pada tanggal & rentang jam yang sama, menolak penghapusan pelanggan yang memiliki pesanan (`ON DELETE RESTRICT`), dan melarang pembatalan pesanan yang sudah dibayar (`Berhasil`).

---

## Cara Instalasi & Menjalankan
1. Buka **DBeaver** dan pilih database PostgreSQL `sistem_pemesanan_gor`.
2. Buka file `db/sip_gob_fase1_fase2.sql`, seleksi seluruh isi skrip (`Ctrl+A`), lalu jalankan (`Alt+X`).
3. Salin folder `gor-app-fase1-fase2` ke `C:\xampp\htdocs\gor-app-fase1-fase2\`.
4. Sesuaikan kredensial database pada `config/db.php` (`$DB_NAME`, `$DB_USER`, `$DB_PASS`).
5. Jalankan **Apache** pada XAMPP Control Panel, lalu buka `http://localhost/gor-app-fase1-fase2/` di browser.
