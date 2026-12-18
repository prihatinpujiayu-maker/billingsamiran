-- Jalankan di database aplikasi sebelum memperbarui kode.
CREATE TABLE IF NOT EXISTS riwayat_pembayaran_samiran (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 pelanggan_id INT UNSIGNED NOT NULL,
 periode CHAR(7) NOT NULL,
 -- Tahun 2025 dapat memiliki beberapa tagihan dalam satu bulan.
 arsip_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 token CHAR(64) NOT NULL UNIQUE,
 tanggal_bayar DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 petugas VARCHAR(150) NOT NULL,
 nominal DECIMAL(16,2) NOT NULL,
 tagihan DECIMAL(16,2) NOT NULL,
 sisa DECIMAL(16,2) NOT NULL,
 CHECK (nominal > 0 AND sisa >= 0 AND nominal + sisa <= tagihan),
 INDEX idx_tagihan(pelanggan_id,periode,arsip_id,id),
 INDEX idx_setoran(tanggal_bayar)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
