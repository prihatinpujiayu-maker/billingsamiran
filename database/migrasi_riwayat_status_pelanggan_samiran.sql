-- Tambahkan tabel audit perubahan status pelanggan.
-- Aman dijalankan ulang: tidak mengubah atau menghapus data yang sudah ada.
CREATE TABLE IF NOT EXISTS `riwayat_status_pelanggan_samiran` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `pelanggan_id` int(10) UNSIGNED NOT NULL,
  `id_pelanggan` varchar(60) NOT NULL DEFAULT '',
  `nama_pelanggan` varchar(120) NOT NULL DEFAULT '',
  `status_lama` enum('Aktif','Tidak Aktif') NOT NULL,
  `status_baru` enum('Aktif','Tidak Aktif') NOT NULL,
  `periode_terakhir` date DEFAULT NULL,
  `masa_aktif_sampai` date DEFAULT NULL,
  `sumber` enum('admin','sistem') NOT NULL DEFAULT 'admin',
  `dicatat_oleh` varchar(100) NOT NULL DEFAULT '',
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_riwayat_status_pelanggan_waktu` (`pelanggan_id`, `created_at`),
  KEY `idx_riwayat_status_periode` (`periode_terakhir`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
