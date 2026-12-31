-- UNIDA Transport & Travel: skema + data contoh khusus Shared Hosting / InfinityFree
-- (Tanpa CREATE DATABASE & USE karena di InfinityFree database dibuat terlebih dahulu lewat Control Panel)
-- Cara pakai: Buka phpMyAdmin dari Control Panel InfinityFree -> klik database Anda -> tab Import -> pilih file ini -> Go.

SET NAMES utf8mb4;
SET time_zone = '+07:00';

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  telepon VARCHAR(20) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','pelanggan') NOT NULL DEFAULT 'pelanggan',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kendaraan (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  jenis VARCHAR(50) NOT NULL,
  kapasitas TINYINT UNSIGNED NOT NULL,
  fasilitas TEXT,
  tarif_per_hari INT UNSIGNED NOT NULL,
  info_durasi VARCHAR(150) NULL,
  foto VARCHAR(255) NULL,
  status ENUM('tersedia','tidak_tersedia') NOT NULL DEFAULT 'tersedia',
  is_aktif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rute_travel (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  titik_berangkat VARCHAR(150) NOT NULL,
  tujuan VARCHAR(150) NOT NULL,
  tarif INT UNSIGNED NOT NULL,
  kapasitas TINYINT UNSIGNED NOT NULL,
  keterangan TEXT,
  is_aktif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jadwal_travel (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rute_id INT UNSIGNED NOT NULL,
  jam_berangkat TIME NOT NULL,
  is_aktif TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_rute_jam (rute_id, jam_berangkat),
  FOREIGN KEY (rute_id) REFERENCES rute_travel(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pemesanan (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(20) NULL UNIQUE,
  user_id INT UNSIGNED NOT NULL,
  jenis ENUM('travel','rental') NOT NULL,
  nama_pemesan VARCHAR(100) NOT NULL,
  telepon VARCHAR(20) NOT NULL,
  jadwal_id INT UNSIGNED NULL,
  kendaraan_id INT UNSIGNED NULL,
  tgl_mulai DATE NOT NULL,
  tgl_selesai DATE NOT NULL,
  jumlah_penumpang TINYINT UNSIGNED NULL,
  keperluan VARCHAR(255) NULL,
  catatan TEXT NULL,
  tarif_satuan INT UNSIGNED NOT NULL,
  jumlah_satuan INT UNSIGNED NOT NULL,
  total_biaya INT UNSIGNED NOT NULL,
  status_pemesanan ENUM('menunggu_konfirmasi','dikonfirmasi','selesai','dibatalkan')
    NOT NULL DEFAULT 'menunggu_konfirmasi',
  status_pembayaran ENUM('belum_dibayar','menunggu_verifikasi','terverifikasi','ditolak')
    NOT NULL DEFAULT 'belum_dibayar',
  tgl_konfirmasi DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CHECK (tgl_selesai >= tgl_mulai),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (jadwal_id) REFERENCES jadwal_travel(id),
  FOREIGN KEY (kendaraan_id) REFERENCES kendaraan(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pembayaran (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pemesanan_id INT UNSIGNED NOT NULL,
  metode ENUM('transfer','tunai') NOT NULL,
  nama_pengirim VARCHAR(100) NOT NULL,
  jumlah INT UNSIGNED NOT NULL,
  tgl_bayar DATE NOT NULL,
  catatan VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (pemesanan_id) REFERENCES pemesanan(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== DATA CONTOH =====
-- PENTING: Segera ganti kata sandi akun demo ini setelah aplikasi online!
-- admin@unida.test / admin123        pelanggan@unida.test / pelanggan123
INSERT INTO users (nama, email, telepon, password_hash, role) VALUES
('Admin Transport', 'admin@unida.test', '080000000001', '$2y$10$ad.ZiwV2IEr5BoidRIepBeWrTEVfZFeEjiHJjCNUqiM4.Pa2mRuCa', 'admin'),
('Pelanggan Contoh', 'pelanggan@unida.test', '080000000002', '$2y$10$532N7WT.EPyzLMoahjWTUOcXcyaJ9WTKkfe1mD1BObnuM5dhrn3Ly', 'pelanggan');

INSERT INTO kendaraan (nama, jenis, kapasitas, fasilitas, tarif_per_hari) VALUES
('Toyota HiAce Commuter', 'Minibus', 14, 'AC, reclining seat, audio', 850000),
('Toyota Kijang Innova Reborn', 'MPV', 7, 'AC double blower', 600000),
('Toyota Avanza Veloz', 'MPV', 7, 'AC, bagasi fleksibel', 400000),
('Isuzu Elf Long NLR 55', 'Microbus', 19, 'AC, kotak P3K', 1100000);

INSERT INTO rute_travel (nama, titik_berangkat, tujuan, tarif, kapasitas) VALUES
('Siman - Mantingan', 'Kampus Siman', 'Kampus Mantingan', 45000, 16),
('Siman - Stasiun Madiun', 'Kampus Siman', 'Stasiun Madiun', 50000, 14),
('Siman - PM Gontor', 'Kampus Siman', 'Pondok Modern Darussalam Gontor', 20000, 12),
('Siman - Bandara Solo', 'Kampus Siman', 'Bandara Adi Soemarmo', 95000, 11);

INSERT INTO jadwal_travel (rute_id, jam_berangkat) VALUES
(1,'07:30'),(1,'13:00'),(1,'16:30'),
(2,'06:00'),(2,'11:00'),(2,'15:00'),
(3,'08:00'),(3,'10:30'),(3,'14:00'),
(4,'05:00'),(4,'12:00');

INSERT INTO pemesanan
(kode, user_id, jenis, nama_pemesan, telepon, jadwal_id, kendaraan_id, tgl_mulai, tgl_selesai,
 jumlah_penumpang, keperluan, tarif_satuan, jumlah_satuan, total_biaya,
 status_pemesanan, status_pembayaran, tgl_konfirmasi) VALUES
('TRV-CONTOH-0001', 2, 'travel', 'Pelanggan Contoh', '080000000002', 1, NULL,
 CURDATE() + INTERVAL 3 DAY, CURDATE() + INTERVAL 3 DAY, 2, NULL,
 45000, 2, 90000, 'menunggu_konfirmasi', 'belum_dibayar', NULL),
('RNT-CONTOH-0002', 2, 'rental', 'Pelanggan Contoh', '080000000002', NULL, 2,
 CURDATE() + INTERVAL 5 DAY, CURDATE() + INTERVAL 6 DAY, NULL, 'Kegiatan fakultas',
 600000, 2, 1200000, 'dikonfirmasi', 'menunggu_verifikasi', NOW()),
('TRV-CONTOH-0003', 2, 'travel', 'Pelanggan Contoh', '080000000002', 4, NULL,
 CURDATE() + INTERVAL 2 DAY, CURDATE() + INTERVAL 2 DAY, 1, NULL,
 50000, 1, 50000, 'dikonfirmasi', 'terverifikasi', NOW());

INSERT INTO pembayaran (pemesanan_id, metode, nama_pengirim, jumlah, tgl_bayar) VALUES
(2, 'transfer', 'Pelanggan Contoh', 1200000, CURDATE()),
(3, 'tunai', 'Pelanggan Contoh', 50000, CURDATE());
