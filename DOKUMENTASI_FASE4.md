# Dokumentasi Aplikasi Web CRUD — SIP-GOB (Tugas Proyek Fase 4)

**Kelompok 3 — Paralel Praktikum 1 (IPB University)**
1. Ahmad Fikri Rizqullah Alim (M0403251004)
2. Muhammad Rabani Wicaksono (M0403251046)
3. Muhammad Radly Rayyan (M0403251116)

---

## 1. Nama Proses Bisnis Utama
**Pemesanan Lapangan Badminton & Pengelolaan Pembayaran (`SIP-GOB`)**
* GOR mengoperasikan **1 lapangan utama** (*Lapangan Badminton Utama*) dengan tarif **Rp 40.000/jam** yang disewakan secara bergiliran per jam pada pukul **10:00 – 22:00**.
* Entitas utama dari skema fisik Fase 3 yang terlibat langsung dalam alur aplikasi web meliputi: `pelanggan`, `lapangan`, `jadwal_lapangan`, `pemesanan`, `pembayaran`, dan `karyawan` (Admin verifikator).

---

## 2. Fitur CRUD yang Diimplementasikan
1. **Create (Tambah Data):**
   * Menambahkan data pelanggan baru pada tabel `pelanggan` (`pelanggan/index.php`).
   * Membuat transaksi pemesanan baru pada tabel `jadwal_lapangan`, `pemesanan`, dan `pembayaran` (`pemesanan/create.php`) dengan pengecekan otomatis bentrok jam sewa.
   * Menambahkan transaksi pembayaran bertahap (`DP`, `Pelunasan`, `Transaksi Tambahan`) pada halaman detail pesanan (`pemesanan/detail.php`).
2. **Read (Tampilkan Data):**
   * Menampilkan ringkasan statistik dan ketersediaan slot jam lapangan hari ini pada halaman utama (`index.php`).
   * Menampilkan ketersediaan slot jadwal per tanggal (`lapangan/index.php`).
   * Menampilkan daftar pelanggan (`pelanggan/index.php`), daftar seluruh pemesanan beserta status pembayaran (`pemesanan/index.php`), serta rincian riwayat pembayaran per pesanan (`pemesanan/detail.php`).
3. **Update (Ubah Data):**
   * Mengedit **Status Pembayaran** (`Belum Bayar`, `Baru DP (Belum Lunas)`, `Lunas`), **Jenis Pembayaran** (`DP`, `Pelunasan`, `Transaksi Tambahan`), nominal bayar, serta jadwal sewa (`pemesanan/edit.php`).
   * Mengedit nama dan nomor telepon pelanggan (`pelanggan/edit.php`).
   * Mengedit nama dan tarif sewa per jam lapangan (`lapangan/index.php`).
4. **Delete (Hapus / Batalkan Data):**
   * Membatalkan dan menghapus pemesanan yang belum berstatus `Lunas` (`pemesanan/delete.php`) dengan konfirmasi popup JavaScript dan otomatis mengembalikan ketersediaan slot jadwal.
   * Menghapus data pelanggan yang belum memiliki transaksi (`pelanggan/delete.php`).

---

## 3. Cara Menjalankan Aplikasi (Setup Database & Konfigurasi)
1. Buka **DBeaver** dan pilih/buat database PostgreSQL (misalnya `sistem_pemesanan_gor`).
2. Buka file `db/sistem_pemesanan_gor_fase3.sql`, pilih seluruh isi skrip (`Ctrl+A`), lalu jalankan (`Alt+X`) untuk membuat 9 tabel Fase 3 beserta *constraint*, *index*, *trigger*, dan data contoh.
3. Salin folder proyek ini ke direktori `C:\xampp\htdocs\gor-app-fase3-fase4\`.
4. Buka file `config/db.php` dan sesuaikan nilai `$DB_NAME` serta `$DB_PASS` dengan konfigurasi PostgreSQL Anda.
5. Jalankan modul **Apache** di XAMPP Control Panel, lalu akses `http://localhost/gor-app-fase3-fase4/` melalui browser.
