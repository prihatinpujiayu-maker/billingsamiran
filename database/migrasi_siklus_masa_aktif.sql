-- Terapkan siklus tagihan bulanan berdasarkan tanggal pendaftaran.
-- Data pada tagihan_samiran sengaja tidak disentuh.

-- Hapus nama lama dan baru agar migrasi dapat dijalankan tanpa objek ganda.
DROP EVENT IF EXISTS evt_reset_tagihan_salam;
DROP EVENT IF EXISTS evt_reset_tagihan_samiran;
DROP PROCEDURE IF EXISTS sp_reset_tagihan_bulanan_salam;
DROP PROCEDURE IF EXISTS sp_reset_tagihan_bulanan_samiran;

-- Sesuaikan masa aktif pada tagihan master yang sedang berjalan.
-- DATE daftar menjadi tanggal acuan; jika kosong, tanggal periode dipakai.
UPDATE pelanggan_samiran p
SET langganan_selesai = DATE_SUB(
    DATE_ADD(
        DATE_FORMAT(DATE_ADD(p.waktu, INTERVAL 1 MONTH), '%Y-%m-01'),
        INTERVAL (
            LEAST(
                DAY(COALESCE(p.tanggal_daftar, p.waktu)),
                DAY(LAST_DAY(DATE_ADD(p.waktu, INTERVAL 1 MONTH)))
            ) - 1
        ) DAY
    ),
    INTERVAL 1 DAY
)
WHERE p.waktu IS NOT NULL;

DROP TRIGGER IF EXISTS trg_bi_pelanggan_salam;
DROP TRIGGER IF EXISTS trg_bi_pelanggan_samiran;

DELIMITER $$
CREATE TRIGGER trg_bi_pelanggan_samiran
BEFORE INSERT ON pelanggan_samiran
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
