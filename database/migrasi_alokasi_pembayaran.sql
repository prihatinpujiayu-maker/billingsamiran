CREATE TABLE IF NOT EXISTS alokasi_pembayaran_samiran (
    transaksi_id BIGINT UNSIGNED PRIMARY KEY,
    resi_id BIGINT UNSIGNED NOT NULL,
    INDEX idx_resi (resi_id),
    FOREIGN KEY (transaksi_id) REFERENCES riwayat_pembayaran_samiran(id),
    FOREIGN KEY (resi_id) REFERENCES riwayat_pembayaran_samiran(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
