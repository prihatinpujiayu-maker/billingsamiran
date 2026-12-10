-- Jalankan satu kali pada database aplikasi sebelum memakai koreksi snapshot.
-- Migrasi ini menambah audit koreksi dan kunci idempotensi pembayaran.
-- Baris snapshot, pembayaran, dan transaksi kas yang sudah ada tidak dihapus/diubah.

CREATE TABLE IF NOT EXISTS `bagi_hasil_snapshot_riwayat_samiran` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `periode_awal` VARCHAR(10) NOT NULL,
  `periode_akhir` VARCHAR(10) NOT NULL,
  `aksi` ENUM('DIKUNCI', 'DIBUKA_KEMBALI', 'DIKUNCI_ULANG') NOT NULL,
  `admin_nama` VARCHAR(60) DEFAULT NULL,
  `detail_snapshot` JSON NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_riwayat_snapshot_periode` (`periode_awal`, `periode_akhir`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `pembayaran_bagi_hasil_samiran`
  ADD COLUMN `request_token` VARCHAR(80) DEFAULT NULL AFTER `admin_nama`,
  ADD UNIQUE KEY `uq_pembayaran_bagi_hasil_request_token` (`request_token`);
