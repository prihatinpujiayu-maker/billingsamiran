-- Finalisasi struktur nama Samiran.
-- Aman dijalankan ulang: kolom hanya ditambahkan bila belum tersedia.
-- Jalankan melalui phpMyAdmin pada server yang memiliki database billingsamiran.

SET @samiran_column_exists := (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = 'billingsamiran'
      AND table_name = 'pelanggan_detail_samiran'
      AND column_name = 'merek_router'
);
SET @samiran_ddl := IF(
    @samiran_column_exists = 0,
    'ALTER TABLE `billingsamiran`.`pelanggan_detail_samiran` ADD COLUMN `merek_router` VARCHAR(20) NULL',
    'SELECT ''merek_router sudah tersedia'''
);
PREPARE samiran_stmt FROM @samiran_ddl;
EXECUTE samiran_stmt;
DEALLOCATE PREPARE samiran_stmt;

SET @samiran_column_exists := (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = 'billingsamiran'
      AND table_name = 'pelanggan_detail_samiran'
      AND column_name = 'keterangan_pelanggan'
);
SET @samiran_ddl := IF(
    @samiran_column_exists = 0,
    'ALTER TABLE `billingsamiran`.`pelanggan_detail_samiran` ADD COLUMN `keterangan_pelanggan` VARCHAR(500) NULL',
    'SELECT ''keterangan_pelanggan sudah tersedia'''
);
PREPARE samiran_stmt FROM @samiran_ddl;
EXECUTE samiran_stmt;
DEALLOCATE PREPARE samiran_stmt;

-- MySQL tidak menyediakan RENAME TRIGGER. Hapus kedua nama lama/baru,
-- lalu buat tepat satu trigger dengan isi dan SQL mode yang sama.
SET @samiran_previous_sql_mode := @@SESSION.sql_mode;
SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO';
DROP TRIGGER IF EXISTS `billingsamiran`.`trg_bi_pelanggan_salam`;
DROP TRIGGER IF EXISTS `billingsamiran`.`trg_bi_pelanggan_samiran`;

DELIMITER $$
CREATE TRIGGER `billingsamiran`.`trg_bi_pelanggan_samiran`
BEFORE INSERT ON `billingsamiran`.`pelanggan_samiran`
FOR EACH ROW
BEGIN
    SET NEW.tanggal_daftar = COALESCE(NEW.tanggal_daftar, CURDATE());
    SET NEW.waktu = DATE_FORMAT(CURDATE(), '%Y-%m-01');
    SET NEW.langganan_selesai = DATE_SUB(
        DATE_ADD(
            DATE_FORMAT(DATE_ADD(CURDATE(), INTERVAL 1 MONTH), '%Y-%m-01'),
            INTERVAL (
                LEAST(
                    DAY(NEW.tanggal_daftar),
                    DAY(LAST_DAY(DATE_ADD(CURDATE(), INTERVAL 1 MONTH)))
                ) - 1
            ) DAY
        ),
        INTERVAL 1 DAY
    );

    IF NEW.tarif_langganan IS NULL OR NEW.tarif_langganan = 0 THEN
        SET NEW.tarif_langganan = COALESCE(NEW.tagihan, 0);
    END IF;

    IF NEW.status_pelanggan = 'Aktif' THEN
        SET NEW.status_bayar = 'Belum Lunas';
        SET NEW.tagihan = NEW.tarif_langganan;
    ELSE
        SET NEW.tagihan = 0;
    END IF;

    SET NEW.tanggal_bayar = NULL;
    SET NEW.nominal_dibayar = NULL;
END$$
DELIMITER ;

SET SESSION sql_mode = @samiran_previous_sql_mode;
