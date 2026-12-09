-- =====================================================================
-- Gudang Locator - Pencarian Lokasi Barang di Rak Gudang
-- Struktur database + data contoh (dipegang Lead)
--
-- Cara pakai (phpMyAdmin): Import file ini. Database gudang_locator
-- dibuat otomatis. Import ulang = semua tabel dibuat ulang dari awal.
--
-- Akun contoh (password bisa diganti lewat halaman Manajemen Pengguna):
--   admin  / admin123   (role admin)
--   staf   / staf123    (role staf)
--   atasan / atasan123  (role atasan)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS gudang_locator
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gudang_locator;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS transaksi;
DROP TABLE IF EXISTS penempatan;
DROP TABLE IF EXISTS rak;
DROP TABLE IF EXISTS barang;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- users: akun login. role menentukan halaman yang boleh dibuka.
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama          VARCHAR(100) NOT NULL,
  username      VARCHAR(50)  NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,             -- hasil password_hash() PHP
  role          ENUM('admin','staf','atasan') NOT NULL DEFAULT 'staf',
  aktif         TINYINT(1)   NOT NULL DEFAULT 1,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- barang: daftar barang. stok = total jumlah di semua rak.
-- ---------------------------------------------------------------------
CREATE TABLE barang (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode_barcode  VARCHAR(50)  NOT NULL UNIQUE,
  nama_barang   VARCHAR(150) NOT NULL,
  kategori      VARCHAR(50)  NULL,
  satuan        VARCHAR(20)  NOT NULL DEFAULT 'pcs',
  berat_standar DECIMAL(10,2) NULL,                -- kg per satuan, untuk isi otomatis berat
  foto          VARCHAR(255) NULL,                -- nama file di assets/uploads/barang/
  stok          INT          NOT NULL DEFAULT 0,
  stok_minimum  INT          NOT NULL DEFAULT 5,   -- di bawah ini = stok menipis
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_barang_nama (nama_barang)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- rak: lokasi fisik di gudang. Contoh kode A-01-1 = zona A, baris 01, level 1.
-- ---------------------------------------------------------------------
CREATE TABLE rak (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode_rak    VARCHAR(20)  NOT NULL UNIQUE,
  zona        VARCHAR(10)  NOT NULL,
  baris       VARCHAR(10)  NOT NULL,
  level       VARCHAR(10)  NOT NULL,
  keterangan  VARCHAR(255) NULL,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- penempatan: barang X ada di rak Y sebanyak N.
-- Satu barang boleh di beberapa rak; satu pasangan barang+rak hanya 1 baris.
-- ---------------------------------------------------------------------
CREATE TABLE penempatan (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  barang_id   INT UNSIGNED NOT NULL,
  rak_id      INT UNSIGNED NOT NULL,
  jumlah      INT          NOT NULL DEFAULT 0,
  updated_by  INT UNSIGNED NULL,                   -- siapa yang terakhir mengubah
  updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_barang_rak (barang_id, rak_id),
  CONSTRAINT fk_penempatan_barang FOREIGN KEY (barang_id) REFERENCES barang(id) ON DELETE CASCADE,
  CONSTRAINT fk_penempatan_rak    FOREIGN KEY (rak_id)    REFERENCES rak(id)    ON DELETE RESTRICT,
  CONSTRAINT fk_penempatan_user   FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- transaksi: riwayat barang masuk / keluar.
-- ---------------------------------------------------------------------
CREATE TABLE transaksi (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  barang_id   INT UNSIGNED NOT NULL,
  rak_id      INT UNSIGNED NULL,                   -- rak asal/tujuan
  tipe        ENUM('masuk','keluar') NOT NULL,
  jumlah      INT          NOT NULL,
  berat       DECIMAL(10,2) NULL,                  -- kg, opsional
  user_id     INT UNSIGNED NOT NULL,               -- petugas / pengambil
  keterangan  VARCHAR(255) NULL,
  waktu       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_transaksi_waktu (waktu),
  CONSTRAINT fk_transaksi_barang FOREIGN KEY (barang_id) REFERENCES barang(id) ON DELETE CASCADE,
  CONSTRAINT fk_transaksi_rak    FOREIGN KEY (rak_id)    REFERENCES rak(id)    ON DELETE SET NULL,
  CONSTRAINT fk_transaksi_user   FOREIGN KEY (user_id)   REFERENCES users(id)
) ENGINE=InnoDB;

-- =====================================================================
-- DATA CONTOH
-- =====================================================================

INSERT INTO users (id, nama, username, password_hash, role) VALUES
(1, 'Administrator', 'admin',  '$2y$10$xZ28xq6zMakMYcDzoG2Wd.VjUeKrRhsp9.N/F8v.kKfA3YpeCb/0C', 'admin'),
(2, 'Staf Gudang',   'staf',   '$2y$10$u/l3X9p91rT0mIYLgTofhucWczHU.jVnecyJkptsDgVPR7GsLZrMi', 'staf'),
(3, 'Atasan Gudang', 'atasan', '$2y$10$acH3UttDiGoJ3j12EUJbRe3/UNyTNq49A//jK2so22OlkRBjeXAy2', 'atasan');

INSERT INTO rak (id, kode_rak, zona, baris, level, keterangan) VALUES
(1, 'A-01-1', 'A', '01', '1', 'Sembako, dekat pintu masuk'),
(2, 'A-01-2', 'A', '01', '2', 'Sembako'),
(3, 'A-02-1', 'A', '02', '1', 'Minyak dan cairan'),
(4, 'B-01-1', 'B', '01', '1', 'Kebersihan'),
(5, 'B-01-2', 'B', '01', '2', 'Kebersihan'),
(6, 'B-02-1', 'B', '02', '1', 'Alat tulis'),
(7, 'C-01-1', 'C', '01', '1', 'Barang berat, lantai bawah'),
(8, 'C-01-2', 'C', '01', '2', 'Cadangan');

INSERT INTO barang (id, kode_barcode, nama_barang, kategori, satuan, berat_standar, stok, stok_minimum) VALUES
(1,  '8991001000011', 'Beras 25 kg',          'Sembako',    'karung',  25.00, 12, 5),
(2,  '8991001000028', 'Gula Pasir 1 kg',      'Sembako',    'pack',     1.00, 40, 10),
(3,  '8991001000035', 'Tepung Terigu 1 kg',   'Sembako',    'pack',     1.00, 25, 10),
(4,  '8991001000042', 'Minyak Goreng 2 L',    'Sembako',    'botol',    1.85, 30, 10),
(5,  '8991001000059', 'Sabun Cair 5 L',       'Kebersihan', 'galon',    5.00,  4, 5),
(6,  '8991001000066', 'Tisu Gulung',          'Kebersihan', 'pack',     0.80, 60, 20),
(7,  '8991001000073', 'Kertas HVS A4',        'Alat Tulis', 'rim',      2.50, 15, 5),
(8,  '8991001000080', 'Pulpen Hitam',         'Alat Tulis', 'box',      0.30,  8, 3),
(9,  '8991001000097', 'Semen 50 kg',          'Bangunan',   'sak',     50.00, 20, 5),
(10, '8991001000103', 'Cat Tembok Putih 5 kg','Bangunan',   'kaleng',   5.00,  2, 3);

-- Jumlah per rak dijumlahkan = stok di tabel barang
INSERT INTO penempatan (barang_id, rak_id, jumlah, updated_by) VALUES
(1, 1, 8, 1), (1, 7, 4, 1),      -- Beras di 2 rak
(2, 2, 40, 1),
(3, 2, 25, 1),
(4, 3, 30, 1),
(5, 4, 4, 1),
(6, 5, 60, 1),
(7, 6, 15, 1),
(8, 6, 8, 1),
(9, 7, 16, 1), (9, 8, 4, 1),     -- Semen di 2 rak
(10, 8, 2, 1);

INSERT INTO transaksi (barang_id, rak_id, tipe, jumlah, berat, user_id, keterangan, waktu) VALUES
(1, 1, 'masuk',  10, 250.00, 2, 'Surat jalan SJ-101', NOW() - INTERVAL 6 DAY),
(2, 2, 'masuk',  50,  50.00, 2, 'Surat jalan SJ-102', NOW() - INTERVAL 6 DAY),
(9, 7, 'masuk',  20, 1000.00, 2, 'Surat jalan SJ-103', NOW() - INTERVAL 5 DAY),
(2, 2, 'keluar', 10,  10.00, 2, 'Untuk produksi',     NOW() - INTERVAL 4 DAY),
(1, 1, 'keluar',  2,  50.00, 2, 'Kirim ke toko',      NOW() - INTERVAL 3 DAY),
(5, 4, 'keluar',  2,  10.00, 2, 'Kebersihan kantor',  NOW() - INTERVAL 2 DAY),
(4, 3, 'masuk',  30,  55.00, 2, 'Surat jalan SJ-104', NOW() - INTERVAL 1 DAY),
(10, 8, 'keluar', 1,   5.00, 2, 'Perbaikan dinding',  NOW());
