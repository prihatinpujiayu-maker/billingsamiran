-- Hanya untuk database integrasi billing_samiran_snapshot_test.
CREATE TABLE IF NOT EXISTS `pelanggan_samiran` (
  `id` INT NOT NULL,
  `id_pelanggan` VARCHAR(60) NOT NULL DEFAULT '',
  `nama` VARCHAR(120) NOT NULL DEFAULT '',
  `alamat` VARCHAR(255) NOT NULL DEFAULT '',
  `paket` VARCHAR(120) NOT NULL DEFAULT '',
  `tarif_langganan` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `tagihan` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `nominal_dibayar` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `tanggal_bayar` DATE DEFAULT NULL,
  `waktu` DATETIME NOT NULL,
  `langganan_selesai` DATE DEFAULT NULL,
  `status_pelanggan` VARCHAR(30) NOT NULL DEFAULT 'Tidak Aktif',
  `status_bayar` VARCHAR(30) NOT NULL DEFAULT 'Belum Lunas',
  `nomor_invoice` VARCHAR(100) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tagihan_samiran` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `pelanggan_id` INT NOT NULL,
  `nominal_dibayar` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `tanggal_bayar` DATE DEFAULT NULL,
  `periode` DATE NOT NULL,
  `id_pelanggan_snapshot` VARCHAR(60) NOT NULL DEFAULT '',
  `nama_snapshot` VARCHAR(120) NOT NULL DEFAULT '',
  `alamat_snapshot` VARCHAR(255) DEFAULT NULL,
  `paket_snapshot` VARCHAR(180) NOT NULL DEFAULT '',
  `tarif_snapshot` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `nominal_tagihan` DECIMAL(14,2) NOT NULL DEFAULT 0,
  `tanggal_jatuh_tempo` DATE DEFAULT NULL,
  `status_bayar` VARCHAR(30) NOT NULL DEFAULT 'Belum Lunas',
  `nomor_invoice` VARCHAR(100) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_test_pelanggan_periode` (`pelanggan_id`, `periode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
