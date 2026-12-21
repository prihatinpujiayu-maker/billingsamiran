<?php
/**
 * Membuat tagihan baru saat siklus pelanggan berakhir.
 * Dipanggil setiap kali aplikasi membuka koneksi database.
 */
require_once __DIR__ . '/masa_aktif_helper.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/tagihan_nominal_helper.php';
require_once __DIR__ . '/diskon_helper.php';
require_once __DIR__ . '/riwayat_status_pelanggan_helper.php';

// Salin saldo yang sudah diterima tanpa mencatat pemasukan baru.
function salamTerapkanUangMuka(mysqli $db, int $id, string $periode): void
{
    $stmt = $db->prepare("UPDATE pelanggan_samiran p JOIN tagihan_samiran t
        ON t.pelanggan_id=p.id AND t.periode=p.waktu
        SET p.tagihan=t.nominal_tagihan,p.nominal_dibayar=t.nominal_dibayar,
            p.status_bayar=t.status_bayar,p.tanggal_bayar=t.tanggal_bayar,p.nomor_invoice=t.nomor_invoice
        WHERE p.id=? AND p.waktu=? AND t.nomor_invoice LIKE 'ADV-%' AND t.nominal_dibayar>0");
    $stmt->execute([$id,$periode]);
}

function salamArsipkanTagihanSaatIni(mysqli $koneksi, int $pelangganId): void
{
    $nominalTagihan = salamSqlNominalTagihanBerjalan();
    $stmt = $koneksi->prepare("INSERT IGNORE INTO tagihan_samiran
        (pelanggan_id, periode, id_pelanggan_snapshot, nama_snapshot,
         alamat_snapshot, paket_snapshot, tarif_snapshot, nominal_tagihan,
         status_bayar, tanggal_jatuh_tempo, tanggal_bayar,
         nominal_dibayar, nomor_invoice)
        SELECT p.id, DATE_FORMAT(p.waktu, '%Y-%m-01'), COALESCE(p.id_pelanggan, ''),
               p.nama, p.alamat, p.paket, COALESCE(p.tarif_langganan, 0),
               {$nominalTagihan},
               p.status_bayar, p.langganan_selesai, p.tanggal_bayar,
               p.nominal_dibayar, p.nomor_invoice
        FROM pelanggan_samiran p
        WHERE p.id=?");
    if (!$stmt) throw new RuntimeException($koneksi->error);
    $stmt->bind_param('i', $pelangganId);
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException($error);
    }
    $stmt->close();
}

function salamPastikanTagihanBulanBerjalan(mysqli $koneksi, ?string $today = null): void
{
    $today ??= date('Y-m-d');
    $lockResult = $koneksi->query("SELECT GET_LOCK('salam_tagihan_bulanan_v3', 10) AS locked");
    $lockRow = $lockResult instanceof mysqli_result ? $lockResult->fetch_assoc() : null;
    if ((int) ($lockRow['locked'] ?? 0) !== 1) return;

    try {
        $diskonReady = salamDiskonTableReady($koneksi);
        $koneksi->begin_transaction();
        $stmt = $koneksi->prepare("SELECT p.*
            FROM pelanggan_samiran p
            WHERE p.langganan_selesai < ?
              AND (p.status_pelanggan='Aktif' OR NOT EXISTS (
                    SELECT 1 FROM tagihan_samiran t
                    WHERE t.pelanggan_id=p.id
                      AND DATE_FORMAT(t.periode,'%Y-%m')=DATE_FORMAT(p.waktu,'%Y-%m')
              ))
            ORDER BY p.id
            FOR UPDATE");
        if (!$stmt) throw new RuntimeException($koneksi->error);
        $stmt->bind_param('s', $today);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException($error);
        }
        $result = $stmt->get_result();
        $pending = [];
        while ($row = $result->fetch_assoc()) $pending[] = $row;
        $stmt->close();

        $maximumCycles = 120;
        foreach ($pending as $pelanggan) {
            $id = (int) $pelanggan['id'];
            $active = ($pelanggan['status_pelanggan'] ?? '') === 'Aktif';
            $anchor = salamBillingAnchorDate($pelanggan);
            $periode = (string) $pelanggan['waktu'];
            $jatuhTempo = (string) $pelanggan['langganan_selesai'];

            for ($cycle = 0; $cycle < $maximumCycles && $jatuhTempo < $today; $cycle++) {
                salamArsipkanTagihanSaatIni($koneksi, $id);

                // Pelanggan nonaktif tetap menyimpan tagihan terakhir sebagai histori,
                // tetapi siklus berikutnya baru dibuat ketika diaktifkan kembali.
                if (!$active) break;

                $nextPeriod = salamBillingPeriodMonth($periode)
                    ->modify('first day of next month')
                    ->format('Y-m-d');
                $nextEnd = salamBillingEndDate($pelanggan, $nextPeriod);
                $tarif = (float) ($pelanggan['tarif_langganan'] ?? 0);
                try {
                    $tagihanBaru = $diskonReady
                        ? salamTeruskanDiskonTagihan($koneksi, $pelanggan, $periode, $nextPeriod, $tarif)
                        : $tarif;
                } catch (DomainException $error) {
                    error_log($error->getMessage());
                    break;
                }
                $invoice = salamBillingInvoiceCode($pelanggan, $nextPeriod);

                $advance = $koneksi->prepare("UPDATE pelanggan_samiran
                    SET waktu=?, langganan_selesai=?, status_bayar='Belum Lunas',
                        tagihan=?, tanggal_bayar=NULL, nominal_dibayar=NULL,
                        nomor_invoice=?
                    WHERE id=? AND status_pelanggan='Aktif'");
                if (!$advance) throw new RuntimeException($koneksi->error);
                $advance->bind_param('ssdsi', $nextPeriod, $nextEnd, $tagihanBaru, $invoice, $id);
                if (!$advance->execute()) {
                    $error = $advance->error;
                    $advance->close();
                    throw new RuntimeException($error);
                }
                $advance->close();
                salamTerapkanUangMuka($koneksi,$id,$nextPeriod);

                $periode = $nextPeriod;
                $jatuhTempo = $nextEnd;
                $pelanggan['waktu'] = $nextPeriod;
                $pelanggan['langganan_selesai'] = $nextEnd;
                $pelanggan['tagihan'] = $tagihanBaru;
                $pelanggan['nomor_invoice'] = $invoice;

                if ($cycle === $maximumCycles - 1 && $jatuhTempo < $today) {
                    throw new RuntimeException('Siklus pelanggan tertinggal lebih dari 120 bulan.');
                }
            }
        }

        $koneksi->commit();
    } catch (Throwable $e) {
        try {
            $koneksi->rollback();
        } catch (Throwable $ignored) {
        }
        error_log('Pembuatan tagihan siklus pelanggan gagal: ' . $e->getMessage());
    } finally {
        $koneksi->query("SELECT RELEASE_LOCK('salam_tagihan_bulanan_v3')");
    }

    salamNonaktifkanPelangganTigaPeriodeTertunggak($koneksi);
}

/** Nonaktifkan setelah tiga tagihan histori yang sudah melewati masa aktif belum lunas. */
function salamNonaktifkanPelangganTigaPeriodeTertunggak(mysqli $koneksi): void
{
    try {
        $koneksi->begin_transaction();
        $stmt = $koneksi->prepare("SELECT p.* FROM pelanggan_samiran p
            WHERE p.status_pelanggan='Aktif'
              AND (SELECT COUNT(*)
                   FROM tagihan_samiran t
                   WHERE t.pelanggan_id=p.id
                     AND t.status_bayar='Belum Lunas'
                     AND COALESCE(t.tanggal_jatuh_tempo, LAST_DAY(t.periode)) < CURDATE()) >= 3
            ORDER BY p.id FOR UPDATE");
        if (!$stmt) throw new RuntimeException($koneksi->error);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException($error);
        }
        $result = $stmt->get_result();
        $pelangganTerlambat = [];
        while ($row = $result->fetch_assoc()) $pelangganTerlambat[] = $row;
        $stmt->close();

        foreach ($pelangganTerlambat as $pelanggan) {
            $update = $koneksi->prepare("UPDATE pelanggan_samiran SET status_pelanggan='Tidak Aktif'
                WHERE id=? AND status_pelanggan='Aktif'");
            if (!$update) throw new RuntimeException($koneksi->error);
            $pelangganId = (int) $pelanggan['id'];
            $update->bind_param('i', $pelangganId);
            if (!$update->execute()) {
                $error = $update->error;
                $update->close();
                throw new RuntimeException($error);
            }
            $berubah = $update->affected_rows === 1;
            $update->close();
            if (!$berubah) continue;
            salamCatatRiwayatStatusPelanggan(
                $koneksi,
                $pelanggan,
                'Tidak Aktif',
                'sistem',
                'Sistem',
                'Dinonaktifkan otomatis karena memiliki tiga periode lewat masa aktif yang belum lunas.'
            );
        }
        $koneksi->commit();
    } catch (Throwable $e) {
        try {
            $koneksi->rollback();
        } catch (Throwable $ignored) {
        }
        error_log('Pemeriksaan batas tunggakan gagal: ' . $e->getMessage());
    }
}
?>
