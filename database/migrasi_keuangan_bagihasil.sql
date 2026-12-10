-- ==============================================================
-- Migrasi Database: Modul Rekapitulasi Keuangan dan Bagi Hasil Internal
-- Sistem Billing SAMIRAN / UKOOMED
-- ==============================================================

-- 1. Tabel Transaksi Keuangan (Arus Kas Masuk & Keluar Operasional)
CREATE TABLE IF NOT EXISTS `transaksi_keuangan_samiran` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tanggal` DATE NOT NULL,
  `jenis` ENUM('pemasukan', 'pengeluaran') NOT NULL,
  `kategori` VARCHAR(60) NOT NULL,
  `nominal` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `sumber_transaksi` VARCHAR(50) NOT NULL DEFAULT 'manual',
  `referensi_id` VARCHAR(100) DEFAULT NULL,
  `pihak_terkait` VARCHAR(150) DEFAULT NULL,
  `keterangan` TEXT DEFAULT NULL,
  `created_by` VARCHAR(60) DEFAULT 'admin',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tanggal` (`tanggal`),
  KEY `idx_jenis_kategori` (`jenis`, `kategori`),
  KEY `idx_sumber` (`sumber_transaksi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Konfigurasi Bagi Hasil Internal
CREATE TABLE IF NOT EXISTS `konfigurasi_bagi_hasil_samiran` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_pihak` VARCHAR(120) NOT NULL,
  `peran` VARCHAR(60) NOT NULL,
  `persentase` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `dasar_pendapatan` VARCHAR(60) NOT NULL DEFAULT 'internet_bersih',
  `potongan_operasional_persen` DECIMAL(5,2) NOT NULL DEFAULT 5.00,
  `status` ENUM('aktif', 'nonaktif') NOT NULL DEFAULT 'aktif',
  `tanggal_efektif` DATE DEFAULT NULL,
  `keterangan` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Snapshot Perhitungan Bagi Hasil per Periode
CREATE TABLE IF NOT EXISTS `bagi_hasil_periode_samiran` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `periode_awal` VARCHAR(10) NOT NULL,
  `periode_akhir` VARCHAR(10) NOT NULL,
  `konfigurasi_id` INT UNSIGNED DEFAULT NULL,
  `nama_penerima` VARCHAR(120) NOT NULL,
  `peran` VARCHAR(60) NOT NULL,
  `dasar_pendapatan_label` VARCHAR(100) NOT NULL,
  `nominal_pemasukan_kotor` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `persen_operasional` DECIMAL(5,2) NOT NULL DEFAULT 5.00,
  `nominal_alokasi_operasional` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `nominal_dasar_bersih` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `persentase_bagi_hasil` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  `nominal_bagi_hasil` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `nominal_dibayar` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `sisa_kewajiban` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `status_bayar` ENUM('Belum Dibayar', 'Dibayar Sebagian', 'Sudah Dibayar') NOT NULL DEFAULT 'Belum Dibayar',
  `status_persetujuan` ENUM('Draft', 'Disetujui', 'Terkunci') NOT NULL DEFAULT 'Disetujui',
  `catatan` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_periode` (`periode_awal`, `periode_akhir`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Riwayat Pembayaran Bagi Hasil
CREATE TABLE IF NOT EXISTS `pembayaran_bagi_hasil_samiran` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bagi_hasil_id` BIGINT UNSIGNED NOT NULL,
  `tanggal_bayar` DATE NOT NULL,
  `nominal_bayar` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `metode_bayar` VARCHAR(60) NOT NULL DEFAULT 'Kas Tunai',
  `referensi_bukti` VARCHAR(120) DEFAULT NULL,
  `bukti_pembayaran` VARCHAR(255) DEFAULT NULL,
  `catatan` TEXT DEFAULT NULL,
  `admin_nama` VARCHAR(60) DEFAULT 'admin',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bh_id` (`bagi_hasil_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seeding konfigurasi default (jika tabel masih kosong)
INSERT INTO `konfigurasi_bagi_hasil_samiran` (`nama_pihak`, `peran`, `persentase`, `dasar_pendapatan`, `potongan_operasional_persen`, `status`, `keterangan`)
SELECT 'Bagi Hasil Penarik / Kolektor', 'Penarik Lapangan', 20.00, 'internet_bersih', 5.00, 'aktif', 'Alokasi bagi hasil penarik setelah dipotong alokasi operasional 5%'
WHERE NOT EXISTS (SELECT 1 FROM `konfigurasi_bagi_hasil_samiran` WHERE `peran` = 'Penarik Lapangan');

INSERT INTO `konfigurasi_bagi_hasil_samiran` (`nama_pihak`, `peran`, `persentase`, `dasar_pendapatan`, `potongan_operasional_persen`, `status`, `keterangan`)
SELECT 'Kas Pengelola SAMIRAN / UKOOMED', 'Pengelola Inti', 80.00, 'internet_bersih', 5.00, 'aktif', 'Alokasi pengelola internal setelah dipotong operasional 5%'
WHERE NOT EXISTS (SELECT 1 FROM `konfigurasi_bagi_hasil_samiran` WHERE `peran` = 'Pengelola Inti');
