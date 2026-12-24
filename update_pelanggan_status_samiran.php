<?php
session_start();
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/masa_aktif_helper.php';
require_once __DIR__ . '/riwayat_status_pelanggan_helper.php';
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
    $stmt = $koneksi->prepare("SELECT p.* FROM pelanggan_samiran p WHERE p.id=? AND {$scope} LIMIT 1 FOR UPDATE");
    if (!$stmt) throw new RuntimeException($koneksi->error);
    $stmt->bind_param('i', $id);
    if (!$stmt->execute()) throw new RuntimeException($stmt->error);
    $pelanggan = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();

    if (!$pelanggan) {
        $koneksi->rollback();
        echo json_encode(['success' => false, 'message' => 'Pelanggan tidak ditemukan atau bukan wilayah akun ini.']);
        exit;
    }

    if ($pelanggan['status_pelanggan'] === $status) {
        $koneksi->commit();
        echo json_encode(['success' => true, 'message' => 'Status pelanggan tidak berubah.']);
        exit;
    }

    if (($pelanggan['status_bayar'] ?? '') === 'Lunas') {
        throw new DomainException('Tagihan periode berjalan sudah lunas. Status Aktif/Tidak Aktif tidak dapat diubah dari dashboard untuk periode ini.');
    }

    if ($status === 'Tidak Aktif') {
        $stmt = $koneksi->prepare("UPDATE pelanggan_samiran SET status_pelanggan='Tidak Aktif' WHERE id=?");
        if (!$stmt) throw new RuntimeException($koneksi->error);
        $stmt->bind_param('i', $id);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $stmt->close();
        $message = 'Pelanggan dinonaktifkan. Tagihan periode berikutnya tidak dibuat sampai pelanggan diaktifkan kembali.';
    } else {
        $today = date('Y-m-d');
        $periodeBulanIni = date('Y-m-01');
        $periodeTerakhir = !empty($pelanggan['waktu'])
            ? salamBillingPeriodMonth((string) $pelanggan['waktu'])->format('Y-m-d')
            : '';
        $jumlahTunggakanJeda = 0;
        $totalTunggakanJeda = 0.0;
        $tagihanSiklusDibuat = false;
        $masaAktifLama = (string) ($pelanggan['langganan_selesai'] ?? '');

        if ($periodeTerakhir === '' || $masaAktifLama >= $today) {
            // Siklus lama masih berlaku; pulihkan status tanpa mengubah pembayaran.
            $stmt = $koneksi->prepare("UPDATE pelanggan_samiran SET status_pelanggan='Aktif' WHERE id=?");
            if (!$stmt) throw new RuntimeException($koneksi->error);
            $stmt->bind_param('i', $id);
            if (!$stmt->execute()) throw new RuntimeException($stmt->error);
            $stmt->close();
        } else {
            // Simpan siklus terakhir; INSERT IGNORE tidak menimpa riwayat yang sudah ada.
            salamArsipkanTagihanSaatIni($koneksi, $id);

            $tarifAktif = (float) ($pelanggan['tarif_langganan'] ?? 0);
            if ($tarifAktif <= 0) $tarifAktif = (float) ($pelanggan['tagihan'] ?? 0);
            $anchor = salamBillingAnchorDate($pelanggan);
            $bulanSiklus = salamBillingPeriodMonth($periodeTerakhir)->modify('first day of next month');
            $tanggalAktifKembali = null;
            $iterasi = 0;
            while (++$iterasi <= 120) {
                $mulai = salamBillingAnniversary($anchor, $bulanSiklus)->format('Y-m-d');
                if ($mulai >= $today || $bulanSiklus->format('Y-m') === date('Y-m')) {
                    $tanggalAktifKembali = $bulanSiklus;
                    break;
                }
                $bulanSiklus = $bulanSiklus->modify('first day of next month');
            }
            if (!$tanggalAktifKembali) {
                throw new RuntimeException('Periode aktivasi kembali tidak dapat ditentukan.');
            }

            $periode = $tanggalAktifKembali->format('Y-m-01');
            $akhirMasaAktif = salamBillingEndDate($pelanggan, $periode);
            $kodeInvoice = salamBillingInvoiceCode($pelanggan, $periode);
            $stmt = $koneksi->prepare("UPDATE pelanggan_samiran
                SET status_pelanggan='Aktif', waktu=?, langganan_selesai=?,
                    status_bayar='Belum Lunas', tagihan=?, tanggal_bayar=NULL,
                    nominal_dibayar=NULL, nomor_invoice=?
                WHERE id=?");
            if (!$stmt) throw new RuntimeException($koneksi->error);
            $stmt->bind_param('ssdsi', $periode, $akhirMasaAktif, $tarifAktif, $kodeInvoice, $id);
            if (!$stmt->execute()) throw new RuntimeException($stmt->error);
            $stmt->close();
            salamTerapkanUangMuka($koneksi, $id, $periode);
            $tagihanSiklusDibuat = true;

            $summary = $koneksi->prepare("SELECT COUNT(*) AS jumlah, COALESCE(SUM(GREATEST(0,nominal_tagihan-COALESCE(nominal_dibayar,0))), 0) AS total
                FROM tagihan_samiran
                WHERE pelanggan_id=? AND periode>? AND periode<? AND status_bayar='Belum Lunas'");
            if (!$summary) throw new RuntimeException($koneksi->error);
            $summary->bind_param('iss', $id, $periodeTerakhir, $periodeBulanIni);
            if (!$summary->execute()) throw new RuntimeException($summary->error);
            $ringkasan = $summary->get_result()->fetch_assoc() ?: [];
            $summary->close();
            $jumlahTunggakanJeda = (int) ($ringkasan['jumlah'] ?? 0);
            $totalTunggakanJeda = (float) ($ringkasan['total'] ?? 0);
        }
        $message = $tagihanSiklusDibuat
            ? 'Pelanggan diaktifkan dan tagihan periode aktif dibuat sesuai tanggal pendaftarannya.'
            : 'Pelanggan diaktifkan kembali. Tagihan yang masih berlaku tetap dipertahankan.';
        if ($jumlahTunggakanJeda > 0) {
            $message = $jumlahTunggakanJeda . ' tunggakan dari periode sebelum nonaktif tetap tersimpan ('
                . salamRupiah($totalTunggakanJeda) . '). Periode nonaktif tidak ditagihkan.';
        }
    }

    salamCatatRiwayatStatusPelanggan(
        $koneksi, $pelanggan, $status, 'admin', (string) ($_SESSION['username'] ?? ''),
        'Perubahan melalui dashboard.'
    );
    $koneksi->commit();
    echo json_encode(['success' => true, 'message' => $message]);
} catch (Throwable $e) {
    try {
        $koneksi->rollback();
    } catch (Throwable $ignored) {
    }
    error_log('Pembaruan status pelanggan gagal: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e instanceof DomainException
        ? $e->getMessage()
        : 'Status pelanggan gagal diperbarui.']);
}

$koneksi->close();
?>
