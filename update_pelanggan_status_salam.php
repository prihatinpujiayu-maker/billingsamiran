<?php
session_start();
require_once __DIR__ . '/db_salam.php';
require_once __DIR__ . '/helpers_salam.php';
header('Content-Type: application/json; charset=utf-8');
salamRequireLogin();

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$id = (int) ($input['id'] ?? 0);
$status = (string) ($input['status_pelanggan'] ?? '');

if ($id <= 0 || !in_array($status, ['Aktif', 'Tidak Aktif'], true)) {
    echo json_encode(['success' => false, 'message' => 'Data status pelanggan tidak valid.']);
    exit;
}

try {
    $koneksi->begin_transaction();

    $scope = salamScopeCondition($koneksi, 'p.alamat');
    $stmt = $koneksi->prepare("SELECT p.* FROM pelanggan_salam p WHERE p.id=? AND {$scope} LIMIT 1 FOR UPDATE");
    if (!$stmt) {
        throw new RuntimeException($koneksi->error);
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $pelanggan = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    if (!$pelanggan) {
        $koneksi->rollback();
        echo json_encode(['success' => false, 'message' => 'Pelanggan tidak ditemukan atau bukan wilayah akun ini.']);
        exit;
    }

    if ($status === 'Tidak Aktif') {
        $stmt = $koneksi->prepare("UPDATE pelanggan_salam SET status_pelanggan='Tidak Aktif' WHERE id=?");
        if (!$stmt) {
            throw new RuntimeException($koneksi->error);
        }
        $stmt->bind_param('i', $id);
        if (!$stmt->execute()) {
            throw new RuntimeException($stmt->error);
        }
        $stmt->close();
        $koneksi->commit();
        echo json_encode(['success' => true, 'message' => 'Pelanggan dinonaktifkan. Tagihan bulan berikutnya tidak dibuat otomatis; periode jeda akan ditagihkan saat pelanggan diaktifkan kembali.']);
        exit;
    }

    $periodeBulanIni = date('Y-m-01');
    $periodeTerakhir = '';
    if (!empty($pelanggan['waktu'])) {
        $waktu = strtotime((string) $pelanggan['waktu']);
        if ($waktu !== false) {
            $periodeTerakhir = date('Y-m-01', $waktu);
        }
    }
    $jumlahTunggakanJeda = 0;
    $totalTunggakanJeda = 0.0;
    $tagihanBulanIniDibuat = false;

    if (($pelanggan['status_pelanggan'] ?? '') !== 'Aktif' && $periodeTerakhir !== '' && $periodeTerakhir < $periodeBulanIni) {
        // Simpan periode tagihan terakhir sebelum mengisi bulan-bulan jeda.
        $archive = $koneksi->prepare("INSERT IGNORE INTO tagihan_salam
            (pelanggan_id, periode, id_pelanggan_snapshot, nama_snapshot, alamat_snapshot,
             paket_snapshot, tarif_snapshot, nominal_tagihan, status_bayar,
             tanggal_jatuh_tempo, tanggal_bayar, nominal_dibayar, nomor_invoice)
            SELECT p.id, DATE_FORMAT(p.waktu, '%Y-%m-01'), COALESCE(p.id_pelanggan, ''),
                   p.nama, p.alamat, p.paket,
                   COALESCE(p.tarif_langganan, 0),
                   COALESCE(NULLIF(p.tarif_langganan, 0), p.tagihan, 0),
                   p.status_bayar, COALESCE(p.langganan_selesai, LAST_DAY(p.waktu)),
                   p.tanggal_bayar, p.nominal_dibayar, p.nomor_invoice
            FROM pelanggan_salam p
            WHERE p.id=? AND p.waktu IS NOT NULL AND DATE_FORMAT(p.waktu, '%Y-%m') < DATE_FORMAT(?, '%Y-%m')");
        if (!$archive) {
            throw new RuntimeException($koneksi->error);
        }
        $archive->bind_param('is', $id, $periodeBulanIni);
        if (!$archive->execute()) {
            throw new RuntimeException($archive->error);
        }
        $archive->close();

        $tarifBulan = (float) ($pelanggan['tarif_langganan'] ?? 0);
        if ($tarifBulan <= 0) {
            $tarifBulan = (float) ($pelanggan['tagihan'] ?? 0);
        }
        $bulanJeda = (new DateTimeImmutable($periodeTerakhir))->modify('first day of next month');
        $batasBulanJeda = new DateTimeImmutable($periodeBulanIni);
        $iterasi = 0;

        while ($bulanJeda < $batasBulanJeda) {
            if (++$iterasi > 120) {
                throw new RuntimeException('Periode berhenti sementara melebihi batas 120 bulan.');
            }

            $periode = $bulanJeda->format('Y-m-01');
            $kodeInvoice = salamKodeWilayah((string) ($pelanggan['alamat'] ?? ''))
                . '/INV/' . str_pad((string) $id, 5, '0', STR_PAD_LEFT)
                . '/' . $bulanJeda->format('m/Y');
            $insert = $koneksi->prepare("INSERT IGNORE INTO tagihan_salam
                (pelanggan_id, periode, id_pelanggan_snapshot, nama_snapshot, alamat_snapshot,
                 paket_snapshot, tarif_snapshot, nominal_tagihan, status_bayar,
                 tanggal_jatuh_tempo, nomor_invoice)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Belum Lunas', LAST_DAY(?), ?)");
            if (!$insert) {
                throw new RuntimeException($koneksi->error);
            }

            $idPelanggan = (string) ($pelanggan['id_pelanggan'] ?? '');
            $nama = (string) ($pelanggan['nama'] ?? '');
            $alamat = (string) ($pelanggan['alamat'] ?? '');
            $paket = (string) ($pelanggan['paket'] ?? '');
            $insert->bind_param('isssssddss', $id, $periode, $idPelanggan, $nama, $alamat, $paket, $tarifBulan, $tarifBulan, $periode, $kodeInvoice);
            if (!$insert->execute()) {
                throw new RuntimeException($insert->error);
            }
            $insert->close();
            $bulanJeda = $bulanJeda->modify('first day of next month');
        }

        $summary = $koneksi->prepare("SELECT COUNT(*) AS jumlah, COALESCE(SUM(nominal_tagihan), 0) AS total
            FROM tagihan_salam
            WHERE pelanggan_id=? AND periode>? AND periode<? AND status_bayar='Belum Lunas'");
        if (!$summary) {
            throw new RuntimeException($koneksi->error);
        }
        $summary->bind_param('iss', $id, $periodeTerakhir, $periodeBulanIni);
        if (!$summary->execute()) {
            throw new RuntimeException($summary->error);
        }
        $ringkasan = $summary->get_result()->fetch_assoc() ?: [];
        $summary->close();
        $jumlahTunggakanJeda = (int) ($ringkasan['jumlah'] ?? 0);
        $totalTunggakanJeda = (float) ($ringkasan['total'] ?? 0);
    }

    if ($periodeTerakhir === $periodeBulanIni) {
        // Reaktivasi pada bulan yang sama tidak boleh menghapus status pembayaran.
        $stmt = $koneksi->prepare("UPDATE pelanggan_salam SET status_pelanggan='Aktif' WHERE id=?");
    } else {
        $tarifAktif = (float) ($pelanggan['tarif_langganan'] ?? 0);
        if ($tarifAktif <= 0) {
            $tarifAktif = (float) ($pelanggan['tagihan'] ?? 0);
        }
        $kodeInvoice = salamKodeWilayah((string) ($pelanggan['alamat'] ?? ''))
            . '/INV/' . str_pad((string) $id, 5, '0', STR_PAD_LEFT)
            . '/' . date('m/Y');
        $stmt = $koneksi->prepare("UPDATE pelanggan_salam
            SET status_pelanggan='Aktif', waktu=?, langganan_selesai=LAST_DAY(?),
                status_bayar='Belum Lunas', tagihan=?, tanggal_bayar=NULL,
                nominal_dibayar=NULL, nomor_invoice=?
            WHERE id=?");
        if (!$stmt) {
            throw new RuntimeException($koneksi->error);
        }
        $stmt->bind_param('ssdsi', $periodeBulanIni, $periodeBulanIni, $tarifAktif, $kodeInvoice, $id);
        $tagihanBulanIniDibuat = true;
    }

    if (!$stmt) {
        throw new RuntimeException($koneksi->error);
    }
    if (!$stmt->execute()) {
        throw new RuntimeException($stmt->error);
    }
    $stmt->close();
    $koneksi->commit();

    $message = $tagihanBulanIniDibuat
        ? 'Pelanggan diaktifkan dan tagihan bulan berjalan dibuat.'
        : 'Pelanggan diaktifkan kembali. Status tagihan bulan berjalan tetap seperti sebelumnya.';
    if ($jumlahTunggakanJeda > 0) {
        $message = $jumlahTunggakanJeda . ' periode jeda dicatat sebagai tunggakan ('
            . salamRupiah($totalTunggakanJeda) . '). '
            . ($tagihanBulanIniDibuat ? 'Tagihan bulan berjalan juga dibuat.' : 'Status tagihan bulan berjalan tetap seperti sebelumnya.');
    }
    echo json_encode(['success' => true, 'message' => $message]);
} catch (Throwable $e) {
    try {
        $koneksi->rollback();
    } catch (Throwable $ignored) {
    }
    error_log('Pembaruan status pelanggan gagal: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Status pelanggan gagal diperbarui.']);
}

$koneksi->close();
?>
