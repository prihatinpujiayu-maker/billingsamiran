-- Jalankan pada salinan database untuk peninjauan. Seluruh perintah bersifat baca saja.
SELECT p.id AS pelanggan_id, t.id AS riwayat_id, t.periode, t.nomor_invoice,
       p.status_bayar AS status_master, t.status_bayar AS status_riwayat,
       p.nominal_dibayar AS dibayar_master, t.nominal_dibayar AS dibayar_riwayat,
       p.tanggal_bayar AS tanggal_master, t.tanggal_bayar AS tanggal_riwayat,
       p.tagihan AS tagihan_master, t.nominal_tagihan AS tagihan_riwayat
FROM pelanggan_samiran p
JOIN tagihan_samiran t ON t.pelanggan_id=p.id
    AND DATE_FORMAT(t.periode,'%Y-%m')=DATE_FORMAT(p.waktu,'%Y-%m')
WHERE NOT (p.status_bayar <=> t.status_bayar)
   OR NOT (p.nominal_dibayar <=> t.nominal_dibayar)
   OR NOT (p.tanggal_bayar <=> t.tanggal_bayar)
   OR NOT ((CASE WHEN p.status_bayar='Lunas' AND p.tagihan=0
                THEN COALESCE(p.nominal_dibayar,0) ELSE p.tagihan END) <=> t.nominal_tagihan)
ORDER BY p.id, t.periode, t.id;

-- Beberapa baris pada bulan yang sama memerlukan pemilihan ID histori.
SELECT pelanggan_id, DATE_FORMAT(periode,'%Y-%m') AS bulan,
       COUNT(*) AS jumlah_baris, GROUP_CONCAT(id ORDER BY id) AS id_riwayat
FROM tagihan_samiran
GROUP BY pelanggan_id, DATE_FORMAT(periode,'%Y-%m')
HAVING COUNT(*) > 1;

SELECT pelanggan_id, periode, COUNT(*) AS jumlah_baris,
       GROUP_CONCAT(id ORDER BY id) AS id_diskon
FROM diskon_pelanggan_samiran
GROUP BY pelanggan_id, periode
HAVING COUNT(*) > 1;
