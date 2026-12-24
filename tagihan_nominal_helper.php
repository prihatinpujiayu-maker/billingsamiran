<?php
require_once __DIR__ . '/diskon_helper.php';

/** Data lunas lama menyimpan nol pada tagihan dan nominal transaksi pada pembayaran. */
function salamSqlNominalTagihanBerjalan(string $alias = 'p'): string
{
    return "CASE WHEN {$alias}.status_bayar='Lunas' AND {$alias}.tagihan=0
        THEN COALESCE({$alias}.nominal_dibayar, 0) ELSE {$alias}.tagihan END";
}

/** Mengikuti sumber tagihan berjalan untuk periode yang juga muncul dalam arsip. */
function salamSqlRiwayatTanpaDuplikat(string $alias = 't'): string
{
    return "NOT EXISTS (
        SELECT 1 FROM pelanggan_samiran master
        WHERE master.id={$alias}.pelanggan_id
          AND DATE_FORMAT(master.waktu,'%Y-%m')=DATE_FORMAT({$alias}.periode,'%Y-%m')
          AND (YEAR({$alias}.periode) <> 2025 OR (
              {$alias}.nomor_invoice <> '' AND master.nomor_invoice={$alias}.nomor_invoice
          ))
    )";
}

// Kunci tagihan tetap sama setelah berpindah dari master ke arsip.
function salamKunciPembayaranSql(string $alias): string
{
    $aktif = "NOT EXISTS (SELECT 1 FROM pembatalan_pembayaran_samiran b WHERE b.transaksi_id=r.id)";
    return $alias === 'p'
        ? "r.pelanggan_id=p.id AND r.periode=DATE_FORMAT(p.waktu,'%Y-%m') AND r.arsip_id=0 AND $aktif"
        : "r.pelanggan_id=t.pelanggan_id AND r.periode=DATE_FORMAT(t.periode,'%Y-%m')
           AND r.arsip_id=IF(YEAR(t.periode)=2025,t.id,0) AND $aktif";
}

// Satu baris per tagihan untuk mode periode, satu per penerimaan untuk mode tanggal.
function salamSqlLaporanBilling(bool $tanggal, bool $diskonSiap = false): string
{
    $parts = [];
    foreach (['p','t'] as $a) {
        $master = $a === 'p';
        $date = $master ? 'p.waktu' : 't.periode';
        $nominalNormal = $master ? salamSqlNominalTagihanBerjalan() : 't.nominal_tagihan';
        $nominal = $diskonSiap
            ? salamSqlTagihanSetelahDiskon($nominalNormal, $master ? 'p.id' : 't.pelanggan_id', $date)
            : $nominalNormal;
        $fields = $master
            ? "p.id, p.id AS pelanggan_id, p.id_pelanggan, p.kode_pelanggan, p.nama,
               p.nomor_pelanggan, p.alamat, p.paket, p.tarif_langganan, p.langganan_selesai,
               'berjalan' AS sumber_data"
            : "t.id, t.pelanggan_id, t.id_pelanggan_snapshot, p.kode_pelanggan, t.nama_snapshot,
               p.nomor_pelanggan, t.alamat_snapshot, t.paket_snapshot, t.tarif_snapshot, t.tanggal_jatuh_tempo,
               'riwayat'";
        $from = $master ? 'pelanggan_samiran p' : 'tagihan_samiran t LEFT JOIN pelanggan_samiran p ON p.id=t.pelanggan_id';
        $paid = "COALESCE($a.nominal_dibayar,0)";
        $when = "$a.tanggal_bayar";
        $left = "GREATEST(0, $nominal - $paid)";
        $status = "CASE WHEN $left <= 0.0001 THEN 'Lunas' WHEN $paid > 0 THEN 'Kurang Bayar' ELSE 'Belum Bayar' END";
        $where = "DATE_FORMAT($date,'%Y-%m') BETWEEN ? AND ?";
        if ($tanggal) {
            $from .= ' LEFT JOIN riwayat_pembayaran_samiran r ON '.salamKunciPembayaranSql($a);
            $when = "COALESCE(r.tanggal_bayar,$when)";
            $paid = "COALESCE(r.nominal,$paid)";
            $left = "COALESCE(r.sisa,$left)";
            $status = "IF(r.id IS NULL,$status,IF(r.sisa=0,'Lunas','Kurang Bayar'))";
            $where = "$paid>0 AND $when >= ? AND $when < DATE_ADD(?,INTERVAL 1 DAY)";
        }
        if (!$master) $where .= ' AND '.salamSqlRiwayatTanpaDuplikat();
        $parts[] = "SELECT $fields, $nominal AS tagihan, $status AS status_bayar,
            COALESCE(p.status_pelanggan,'Aktif') AS status_pelanggan, $date AS waktu, p.tanggal_daftar,
            $when AS tanggal_bayar, $paid AS nominal_dibayar, $a.nomor_invoice, $left AS sisa
            FROM $from WHERE $where";
    }
    return implode(' UNION ALL ', $parts);
}
