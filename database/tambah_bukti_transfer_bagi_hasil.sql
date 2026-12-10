-- Jalankan sekali pada database aplikasi yang sedang digunakan.
-- Menambahkan nomor referensi dan lokasi file bukti ke riwayat pembayaran.

SET @kolom_referensi_ada = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'pembayaran_bagi_hasil_samiran'
      AND COLUMN_NAME = 'referensi_bukti'
);
SET @sql_tambah_referensi = IF(
    @kolom_referensi_ada = 0,
    'ALTER TABLE `pembayaran_bagi_hasil_samiran` ADD COLUMN `referensi_bukti` VARCHAR(120) DEFAULT NULL AFTER `metode_bayar`',
    'SELECT 1'
);
PREPARE stmt_tambah_referensi FROM @sql_tambah_referensi;
EXECUTE stmt_tambah_referensi;
DEALLOCATE PREPARE stmt_tambah_referensi;

SET @kolom_bukti_ada = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'pembayaran_bagi_hasil_samiran'
      AND COLUMN_NAME = 'bukti_pembayaran'
);
SET @sql_tambah_bukti = IF(
    @kolom_bukti_ada = 0,
    'ALTER TABLE `pembayaran_bagi_hasil_samiran` ADD COLUMN `bukti_pembayaran` VARCHAR(255) DEFAULT NULL AFTER `referensi_bukti`',
    'SELECT 1'
);
PREPARE stmt_tambah_bukti FROM @sql_tambah_bukti;
EXECUTE stmt_tambah_bukti;
DEALLOCATE PREPARE stmt_tambah_bukti;
