<?php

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
