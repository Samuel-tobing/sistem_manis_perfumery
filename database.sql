-- ============================================================
-- Manis Perfumery - POS & Inventaris (Admin + Kasir)
-- Import lewat phpMyAdmin: tab "Import" -> pilih file ini.
-- ============================================================
CREATE DATABASE IF NOT EXISTS sim_parfum CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sim_parfum;
SET time_zone = '+07:00';

CREATE TABLE cabang (
  id_cabang INT AUTO_INCREMENT PRIMARY KEY,
  kode_cabang VARCHAR(10) NOT NULL UNIQUE,
  nama_cabang VARCHAR(100) NOT NULL,
  alamat VARCHAR(255),
  telepon VARCHAR(20),
  status_aktif TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Satu tabel untuk semua akun. Hak akses ditentukan kolom `role`.
-- Admin boleh tanpa cabang (id_cabang NULL = melihat semua cabang),
-- kasir wajib terikat ke satu cabang (dicek di aplikasi).
CREATE TABLE users (
  id_user INT AUTO_INCREMENT PRIMARY KEY,
  id_cabang INT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  email VARCHAR(100) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  nama_lengkap VARCHAR(100) NOT NULL,
  role ENUM('admin','kasir') NOT NULL DEFAULT 'kasir',
  status_aktif TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (id_cabang) REFERENCES cabang(id_cabang)
);

CREATE TABLE produk (
  id_produk INT AUTO_INCREMENT PRIMARY KEY,
  kode_produk VARCHAR(20) NOT NULL UNIQUE,
  nama_produk VARCHAR(100) NOT NULL,
  jenis VARCHAR(50) NOT NULL,
  satuan VARCHAR(20) NOT NULL DEFAULT 'pcs',
  harga_jual INT NOT NULL,
  status_aktif TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE stok (
  id_stok INT AUTO_INCREMENT PRIMARY KEY,
  id_produk INT NOT NULL,
  id_cabang INT NOT NULL,
  jumlah INT NOT NULL DEFAULT 0,
  stok_minimum INT NOT NULL DEFAULT 5,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_produk_cabang (id_produk, id_cabang),
  FOREIGN KEY (id_produk) REFERENCES produk(id_produk),
  FOREIGN KEY (id_cabang) REFERENCES cabang(id_cabang),
  CONSTRAINT ck_stok_jumlah CHECK (jumlah >= 0)   -- stok tidak boleh minus
);

CREATE TABLE transaksi (
  id_transaksi INT AUTO_INCREMENT PRIMARY KEY,
  id_cabang INT NOT NULL,
  id_user INT NOT NULL,                -- kasir yang memproses transaksi
  no_transaksi VARCHAR(30) NOT NULL UNIQUE,
  tanggal_waktu DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  total_harga INT NOT NULL,
  metode_pembayaran ENUM('tunai','qris','ewallet','debit') NOT NULL DEFAULT 'tunai',
  bayar INT NOT NULL,
  status ENUM('selesai','batal') NOT NULL DEFAULT 'selesai',
  dibatalkan_oleh INT NULL,            -- admin yang membatalkan
  dibatalkan_at DATETIME NULL,
  alasan_batal VARCHAR(255) NULL,
  INDEX idx_tgl (tanggal_waktu),
  FOREIGN KEY (id_cabang) REFERENCES cabang(id_cabang),
  FOREIGN KEY (id_user) REFERENCES users(id_user),
  FOREIGN KEY (dibatalkan_oleh) REFERENCES users(id_user)
);

CREATE TABLE detail_transaksi (
  id_detail INT AUTO_INCREMENT PRIMARY KEY,
  id_transaksi INT NOT NULL,
  id_produk INT NOT NULL,
  harga_satuan INT NOT NULL,
  jumlah INT NOT NULL,
  FOREIGN KEY (id_transaksi) REFERENCES transaksi(id_transaksi),
  FOREIGN KEY (id_produk) REFERENCES produk(id_produk)
);
-- kembalian = bayar - total_harga ; subtotal = harga_satuan * jumlah (dihitung saat tampil).

-- Penghitung nomor urut transaksi per cabang per hari.
-- Dinaikkan secara atomik di dalam transaksi database, sehingga dua kasir
-- yang menyimpan bersamaan tidak pernah mendapat nomor yang sama.
CREATE TABLE nomor_urut (
  id_cabang INT NOT NULL,
  tanggal DATE NOT NULL,
  terakhir INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id_cabang, tanggal),
  FOREIGN KEY (id_cabang) REFERENCES cabang(id_cabang)
);

-- Riwayat mutasi stok: setiap perubahan jumlah stok meninggalkan jejak.
CREATE TABLE stok_log (
  id_log INT AUTO_INCREMENT PRIMARY KEY,
  id_produk INT NOT NULL,
  id_cabang INT NOT NULL,
  id_user INT NULL,                    -- pelaku (kasir/admin)
  id_transaksi INT NULL,               -- terisi untuk penjualan/pembatalan
  jenis ENUM('awal','masuk','penyesuaian','penjualan','pembatalan') NOT NULL,
  jumlah_sebelum INT NOT NULL,
  perubahan INT NOT NULL,              -- positif = bertambah, negatif = berkurang
  jumlah_sesudah INT NOT NULL,
  keterangan VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_log_waktu (created_at),
  INDEX idx_log_produk_cabang (id_produk, id_cabang),
  FOREIGN KEY (id_produk) REFERENCES produk(id_produk),
  FOREIGN KEY (id_cabang) REFERENCES cabang(id_cabang),
  FOREIGN KEY (id_user) REFERENCES users(id_user),
  FOREIGN KEY (id_transaksi) REFERENCES transaksi(id_transaksi)
);

-- Percobaan login yang gagal (pembatasan berbasis database, bukan sesi).
CREATE TABLE login_gagal (
  id_gagal BIGINT AUTO_INCREMENT PRIMARY KEY,
  identifier VARCHAR(100) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  waktu DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_gagal_ident (identifier, ip, waktu),
  INDEX idx_gagal_ip (ip, waktu)
);

INSERT INTO cabang (kode_cabang,nama_cabang,alamat,telepon) VALUES
('MDN01','Cabang Medan Kota','Jl. Contoh No. 1, Medan','061-0000001'),
('MDN02','Cabang Medan Sunggal','Jl. Contoh No. 2, Medan','061-0000002');

-- ------------------------------------------------------------
-- AKUN UJI COBA (hash dibuat dengan password_hash() PHP)
--   admin  / admin@manis.test  -> password: admin123
--   kasir1 / kasir1@manis.test -> password: kasir123  (Cabang Medan Kota)
--   kasir2 / kasir2@manis.test -> password: kasir123  (Cabang Medan Sunggal)
-- GANTI password ini sebelum dipakai di server sungguhan.
-- ------------------------------------------------------------
INSERT INTO users (id_cabang,username,email,password_hash,nama_lengkap,role) VALUES
(NULL,'admin','admin@manis.test','$2y$10$ySO.H91csLvBfSfRTRb1je2ICaKqEMfVu.Ta1z2pIUkQi7M.qDRX2','Administrator','admin'),
(1,'kasir1','kasir1@manis.test','$2y$10$55r8yM4x3fa7zzGy5nJ/X.oL/mfua3I7Rua3iEJB3QgqLCGnmLpqe','Kasir Medan Kota','kasir'),
(2,'kasir2','kasir2@manis.test','$2y$10$55r8yM4x3fa7zzGy5nJ/X.oL/mfua3I7Rua3iEJB3QgqLCGnmLpqe','Kasir Medan Sunggal','kasir');

INSERT INTO produk (kode_produk,nama_produk,jenis,satuan,harga_jual) VALUES
('PRF-001','Refill Ocean Breeze 30ml','Parfum Refill','botol',45000),
('PRF-002','Refill Vanilla Musk 30ml','Parfum Refill','botol',45000),
('PRF-003','Refill White Jasmine 30ml','Parfum Refill','botol',50000),
('PRF-004','Refill Black Oud 30ml','Parfum Refill','botol',65000),
('PRF-005','Refill Fresh Citrus 60ml','Parfum Refill','botol',80000),
('BBT-001','Bibit Sandalwood 10ml','Bibit Parfum','botol',35000),
('BBT-002','Bibit Rose Amber 10ml','Bibit Parfum','botol',40000),
('BTL-001','Botol Spray 30ml','Botol','pcs',8000),
('BTL-002','Botol Roll On 10ml','Botol','pcs',5000),
('BTL-003','Botol Kaca Premium 50ml','Botol','pcs',15000);

INSERT INTO stok (id_produk,id_cabang,jumlah,stok_minimum)
SELECT p.id_produk, c.id_cabang,
       CASE WHEN p.id_produk % 5 = 0 THEN 3 ELSE 20 + p.id_produk * 2 END, 5
FROM produk p CROSS JOIN cabang c;

-- ------------------------------------------------------------
-- Data contoh transaksi supaya laporan & dashboard admin tidak kosong.
-- Boleh dihapus (hapus detail_transaksi dulu, lalu transaksi).
-- ------------------------------------------------------------
INSERT INTO transaksi (id_transaksi,id_cabang,id_user,no_transaksi,tanggal_waktu,total_harga,metode_pembayaran,bayar) VALUES
(1,1,2,'DEMO-001',DATE_SUB(NOW(),INTERVAL 5 DAY),100000,'tunai',100000),
(2,1,2,'DEMO-002',DATE_SUB(NOW(),INTERVAL 4 DAY), 73000,'qris',73000),
(3,2,3,'DEMO-003',DATE_SUB(NOW(),INTERVAL 4 DAY), 90000,'tunai',100000),
(4,1,2,'DEMO-004',DATE_SUB(NOW(),INTERVAL 3 DAY),115000,'debit',115000),
(5,2,3,'DEMO-005',DATE_SUB(NOW(),INTERVAL 2 DAY),105000,'ewallet',105000),
(6,1,2,'DEMO-006',DATE_SUB(NOW(),INTERVAL 1 DAY), 95000,'tunai',100000),
(7,2,3,'DEMO-007',DATE_SUB(NOW(),INTERVAL 1 DAY),110000,'qris',110000),
(8,1,2,'DEMO-008',NOW(), 61000,'tunai',70000);

INSERT INTO detail_transaksi (id_transaksi,id_produk,harga_satuan,jumlah) VALUES
(1,1,45000,2),(1,9,5000,2),
(2,4,65000,1),(2,8,8000,1),
(3,3,50000,1),(3,7,40000,1),
(4,5,80000,1),(4,6,35000,1),
(5,2,45000,2),(5,10,15000,1),
(6,7,40000,2),(6,9,5000,3),
(7,4,65000,1),(7,1,45000,1),
(8,1,45000,1),(8,8,8000,2);

-- Catat stok awal pada riwayat mutasi stok.
INSERT INTO stok_log (id_produk,id_cabang,id_user,jenis,jumlah_sebelum,perubahan,jumlah_sesudah,keterangan)
SELECT id_produk,id_cabang,NULL,'awal',0,jumlah,jumlah,'Stok awal (data contoh)' FROM stok;
