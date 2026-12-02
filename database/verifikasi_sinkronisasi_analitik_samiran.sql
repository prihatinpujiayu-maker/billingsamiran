-- Jalankan pada database billing_samiran.
-- Bagian pemeriksaan bersifat read-only. Bagian terakhir menyalin periode
-- berjalan ke tagihan_salam dan aman dijalankan ulang karena ada unique key
-- (pelanggan_id, periode).

-- 1. Cek ID pelanggan internal, ID eksternal, dan keunikan periode tagihan.
SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'pelanggan_salam'
  AND COLUMN_NAME = 'id';

SELECT
    SUM(id IS NULL OR id <= 0) AS id_internal_tidak_valid,
    SUM(id_pelanggan IS NULL OR TRIM(id_pelanggan) = '' OR id_pelanggan = '-') AS id_pelanggan_kosong
FROM pelanggan_salam;

SELECT id, COUNT(*) AS jumlah
FROM pelanggan_salam
GROUP BY id
HAVING COUNT(*) > 1;

SELECT id_pelanggan, COUNT(*) AS jumlah, GROUP_CONCAT(id ORDER BY id) AS pelanggan_id_internal
FROM pelanggan_salam
GROUP BY id_pelanggan
HAVING COUNT(*) > 1 OR id_pelanggan IS NULL OR TRIM(id_pelanggan) = '' OR id_pelanggan = '-'
ORDER BY jumlah DESC, id_pelanggan;

SELECT pelanggan_id, periode, COUNT(*) AS jumlah
FROM tagihan_salam
GROUP BY pelanggan_id, periode
HAVING COUNT(*) > 1;

SELECT INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS kolom_index
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'tagihan_salam'
GROUP BY INDEX_NAME, NON_UNIQUE
ORDER BY INDEX_NAME;

-- 3. Cek data tagihan yang tidak terhubung dan nilai pembayaran tidak lengkap.
SELECT COUNT(*) AS tagihan_tanpa_pelanggan
FROM tagihan_salam t
LEFT JOIN pelanggan_salam p ON p.id = t.pelanggan_id
WHERE p.id IS NULL;

SELECT
    SUM(periode IS NULL) AS periode_kosong,
    SUM(nominal_tagihan IS NULL) AS nominal_tagihan_kosong,
    SUM(status_bayar IS NULL OR status_bayar NOT IN ('Lunas', 'Belum Lunas')) AS status_tidak_valid,
    SUM(tanggal_jatuh_tempo IS NULL) AS jatuh_tempo_kosong,
    SUM(nominal_tagihan < 0) AS nominal_tagihan_negatif,
    SUM(status_bayar = 'Lunas' AND tanggal_bayar IS NULL) AS lunas_tanpa_tanggal_bayar,
    SUM(status_bayar = 'Lunas' AND nominal_dibayar IS NULL) AS lunas_tanpa_nominal_bayar
FROM tagihan_salam;

SELECT
    (SELECT COUNT(*) FROM pelanggan_salam WHERE alamat IS NULL OR TRIM(alamat) = '') AS alamat_pelanggan_kosong,
    (SELECT COUNT(*) FROM tagihan_salam WHERE alamat_snapshot IS NULL OR TRIM(alamat_snapshot) = '') AS alamat_snapshot_kosong;

-- 4. Rekap per bulan dengan aturan yang sama seperti analitikLoadRecords():
--    periode berjalan dari pelanggan_salam; riwayat pada bulan yang sama
--    dikesampingkan agar tidak dihitung dua kali.
SELECT
    DATE_FORMAT(data_bulanan.periode, '%Y-%m') AS bulan,
    COUNT(*) AS jumlah_tagihan,
    SUM(data_bulanan.nominal_tagihan) AS total_tagihan,
    SUM(data_bulanan.nominal_dibayar) AS total_dibayar,
    ROUND(
        100 * SUM(data_bulanan.nominal_dibayar) / NULLIF(SUM(data_bulanan.nominal_tagihan), 0),
        1
    ) AS persen_nominal_terbayar,
    SUM(data_bulanan.status_bayar = 'Lunas') AS jumlah_lunas,
    SUM(data_bulanan.status_bayar = 'Belum Lunas') AS jumlah_belum_lunas
FROM (
    SELECT
        p.id AS pelanggan_id,
        p.waktu AS periode,
        p.status_bayar,
        CASE
            WHEN p.status_bayar = 'Lunas'
                THEN COALESCE(NULLIF(p.nominal_dibayar, 0), NULLIF(p.tarif_langganan, 0), 0)
            ELSE COALESCE(NULLIF(p.tagihan, 0), NULLIF(p.tarif_langganan, 0), 0)
        END AS nominal_tagihan,
        CASE
            WHEN p.status_bayar = 'Lunas'
                THEN COALESCE(NULLIF(p.nominal_dibayar, 0), NULLIF(p.tarif_langganan, 0), 0)
            ELSE COALESCE(p.nominal_dibayar, 0)
        END AS nominal_dibayar
    FROM pelanggan_salam p

    UNION ALL

    SELECT
        t.pelanggan_id,
        t.periode,
        t.status_bayar,
        COALESCE(t.nominal_tagihan, 0) AS nominal_tagihan,
        CASE
            WHEN t.status_bayar = 'Lunas' AND COALESCE(t.nominal_dibayar, 0) <= 0
                THEN COALESCE(t.nominal_tagihan, 0)
            ELSE COALESCE(t.nominal_dibayar, 0)
        END AS nominal_dibayar
    FROM tagihan_salam t
    WHERE NOT EXISTS (
        SELECT 1
        FROM pelanggan_salam p
        WHERE p.id = t.pelanggan_id
          AND DATE_FORMAT(p.waktu, '%Y-%m') = DATE_FORMAT(t.periode, '%Y-%m')
    )
) AS data_bulanan
GROUP BY DATE_FORMAT(data_bulanan.periode, '%Y-%m')
ORDER BY bulan;

-- 5. Preview jumlah baris periode berjalan yang akan disalin ke riwayat.
SELECT
    DATE_FORMAT(CURDATE(), '%Y-%m') AS periode_berjalan,
    COUNT(*) AS baris_master,
    SUM(p.status_bayar = 'Lunas') AS jumlah_lunas,
    SUM(p.status_bayar = 'Belum Lunas') AS jumlah_belum_lunas,
    SUM(p.status_bayar = 'Lunas' AND (p.tanggal_bayar IS NULL OR p.nominal_dibayar IS NULL))
        AS lunas_dengan_data_pembayaran_tidak_lengkap
FROM pelanggan_salam p
WHERE p.waktu >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
  AND p.waktu < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH);

-- 6. Sinkronisasi idempoten periode berjalan ke tagihan_salam.
--    Nilai nominal dan tanggal pembayaran disalin apa adanya; skrip tidak
--    membuat tanggal/nominal pembayaran untuk baris yang tidak memilikinya.
START TRANSACTION;

INSERT INTO tagihan_salam
    (pelanggan_id, periode, id_pelanggan_snapshot, nama_snapshot, alamat_snapshot,
     paket_snapshot, tarif_snapshot, nominal_tagihan, status_bayar,
     tanggal_jatuh_tempo, tanggal_bayar, nominal_dibayar, nomor_invoice)
SELECT
    p.id,
    DATE_FORMAT(p.waktu, '%Y-%m-01'),
    COALESCE(p.id_pelanggan, ''),
    p.nama,
    p.alamat,
    p.paket,
    COALESCE(p.tarif_langganan, 0),
    COALESCE(NULLIF(p.tarif_langganan, 0), p.tagihan, 0),
    p.status_bayar,
    COALESCE(p.langganan_selesai, LAST_DAY(p.waktu)),
    p.tanggal_bayar,
    p.nominal_dibayar,
    p.nomor_invoice
FROM pelanggan_salam p
WHERE p.waktu >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
  AND p.waktu < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)
ON DUPLICATE KEY UPDATE
    id_pelanggan_snapshot = VALUES(id_pelanggan_snapshot),
    nama_snapshot = VALUES(nama_snapshot),
    alamat_snapshot = VALUES(alamat_snapshot),
    paket_snapshot = VALUES(paket_snapshot),
    tarif_snapshot = VALUES(tarif_snapshot),
    nominal_tagihan = VALUES(nominal_tagihan),
    status_bayar = VALUES(status_bayar),
    tanggal_jatuh_tempo = VALUES(tanggal_jatuh_tempo),
    tanggal_bayar = VALUES(tanggal_bayar),
    nominal_dibayar = VALUES(nominal_dibayar),
    nomor_invoice = VALUES(nomor_invoice);

COMMIT;

-- 7. Verifikasi hasil periode berjalan.
SELECT
    DATE_FORMAT(t.periode, '%Y-%m') AS bulan,
    COUNT(*) AS baris_riwayat,
    SUM(t.status_bayar = 'Lunas') AS jumlah_lunas,
    SUM(t.status_bayar = 'Belum Lunas') AS jumlah_belum_lunas,
    SUM(COALESCE(t.nominal_tagihan, 0)) AS total_tagihan,
    SUM(COALESCE(t.nominal_dibayar, 0)) AS total_dibayar
FROM tagihan_salam t
WHERE t.periode = DATE_FORMAT(CURDATE(), '%Y-%m-01')
GROUP BY DATE_FORMAT(t.periode, '%Y-%m');
