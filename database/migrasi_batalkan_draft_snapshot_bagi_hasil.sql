-- Migrasi tambahan untuk pembatalan Draft Snapshot.
-- Jalankan setelah tabel bagi_hasil_periode_samiran tersedia.
-- Migrasi ini mempertahankan seluruh baris dan hanya memperluas nilai ENUM.

CREATE TABLE IF NOT EXISTS `bagi_hasil_snapshot_riwayat_samiran` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `periode_awal` VARCHAR(10) NOT NULL,
  `periode_akhir` VARCHAR(10) NOT NULL,
  `aksi` ENUM('DIKUNCI', 'DIBUKA_KEMBALI', 'DIKUNCI_ULANG', 'DRAFT_DIBATALKAN') NOT NULL,
  `admin_nama` VARCHAR(60) DEFAULT NULL,
  `detail_snapshot` JSON NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_riwayat_snapshot_periode` (`periode_awal`, `periode_akhir`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `bagi_hasil_periode_samiran`
  MODIFY `status_persetujuan` ENUM('Draft', 'Disetujui', 'Terkunci', 'Dibatalkan')
    NOT NULL DEFAULT 'Disetujui';

ALTER TABLE `bagi_hasil_snapshot_riwayat_samiran`
  MODIFY `aksi` ENUM('DIKUNCI', 'DIBUKA_KEMBALI', 'DIKUNCI_ULANG', 'DRAFT_DIBATALKAN') NOT NULL;
