-- Jalankan setelah migrasi_pembayaran_parsial.sql.
CREATE TABLE IF NOT EXISTS pembatalan_pembayaran_samiran (
    transaksi_id BIGINT UNSIGNED PRIMARY KEY,
    dibatalkan_pada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    petugas VARCHAR(150) NOT NULL,
    FOREIGN KEY (transaksi_id) REFERENCES riwayat_pembayaran_samiran(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
