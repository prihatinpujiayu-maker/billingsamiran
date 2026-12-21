<?php
session_start();
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/tagihan_nominal_helper.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
salamRequireLogin();

$pelangganId = max(0, (int) ($_GET['pelanggan_id'] ?? 0));
if ($pelangganId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Pelanggan tidak valid.']);
    exit;
}

try {
    $scope = salamScopeCondition($koneksi, 'p.alamat');
    $stmt = $koneksi->prepare("SELECT p.id, p.id_pelanggan, p.nama, p.alamat,
            p.status_pelanggan, p.waktu, p.langganan_selesai
        FROM pelanggan_samiran p WHERE p.id=? AND {$scope} LIMIT 1");
    if (!$stmt) throw new RuntimeException($koneksi->error);
    $stmt->bind_param('i', $pelangganId);
    if (!$stmt->execute()) throw new RuntimeException($stmt->error);
    $pelanggan = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$pelanggan) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Data pelanggan tidak ditemukan.']);
        exit;
    }

    $riwayat = [];
    $statusTersedia = $koneksi->query("SELECT 1 FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_name = 'riwayat_status_pelanggan_samiran'")->num_rows > 0;
    if ($statusTersedia) {
        $stmt = $koneksi->prepare("SELECT status_lama, status_baru, periode_terakhir,
                masa_aktif_sampai, sumber, dicatat_oleh, catatan, created_at
            FROM riwayat_status_pelanggan_samiran
            WHERE pelanggan_id=? ORDER BY created_at DESC, id DESC LIMIT 50");
        if (!$stmt) throw new RuntimeException($koneksi->error);
        $stmt->bind_param('i', $pelangganId);
        if (!$stmt->execute()) throw new RuntimeException($stmt->error);
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) $riwayat[] = $row;
        $stmt->close();
        $riwayat = array_reverse($riwayat);
    }

    $scopeHistory = salamScopeCondition($koneksi, 't.alamat_snapshot');
    $scopeCurrent = salamScopeCondition($koneksi, 'p.alamat');
    $nominalTagihanBerjalan = salamSqlNominalTagihanBerjalan('p');
    $stmt = $koneksi->prepare("SELECT periode, tanggal_jatuh_tempo, status_bayar,
            nominal_tagihan, nominal_dibayar, tanggal_bayar
        FROM (
            SELECT t.periode, t.tanggal_jatuh_tempo, t.status_bayar,
                t.nominal_tagihan, COALESCE(t.nominal_dibayar, 0) AS nominal_dibayar,
                t.tanggal_bayar
            FROM tagihan_samiran t
            WHERE t.pelanggan_id=? AND {$scopeHistory}

            UNION ALL

            SELECT DATE_FORMAT(p.waktu, '%Y-%m-01') AS periode,
                p.langganan_selesai AS tanggal_jatuh_tempo, p.status_bayar,
                {$nominalTagihanBerjalan} AS nominal_tagihan,
                COALESCE(p.nominal_dibayar, 0) AS nominal_dibayar, p.tanggal_bayar
            FROM pelanggan_samiran p
            WHERE p.id=? AND {$scopeCurrent}
                AND NOT EXISTS (
                    SELECT 1 FROM tagihan_samiran t
                    WHERE t.pelanggan_id=p.id
                        AND DATE_FORMAT(t.periode, '%Y-%m')=DATE_FORMAT(p.waktu, '%Y-%m')
                )
        ) AS periode_riwayat
        ORDER BY periode DESC LIMIT 50");
    if (!$stmt) throw new RuntimeException($koneksi->error);
    $stmt->bind_param('ii', $pelangganId, $pelangganId);
    if (!$stmt->execute()) throw new RuntimeException($stmt->error);
    $result = $stmt->get_result();
    $periodeRiwayat = [];
    while ($row = $result->fetch_assoc()) $periodeRiwayat[] = $row;
    $stmt->close();

    // Data lama hanya menjadi acuan tampilan, tidak pernah disisipkan sebagai perubahan.
    $statusAwal = $statusTersedia && !$riwayat ? [
        'status' => $pelanggan['status_pelanggan'],
        'catatan' => 'Tanggal perubahan sebelumnya tidak tercatat.',
    ] : null;
    echo json_encode([
        'success' => true,
        'pelanggan' => [
            'id_pelanggan' => (string) ($pelanggan['id_pelanggan'] ?? ''),
            'nama' => (string) ($pelanggan['nama'] ?? ''),
            'status_pelanggan' => (string) ($pelanggan['status_pelanggan'] ?? 'Aktif'),
            'periode_terakhir' => !empty($pelanggan['waktu']) ? substr((string) $pelanggan['waktu'], 0, 7) . '-01' : null,
            'masa_aktif_sampai' => $pelanggan['langganan_selesai'] ?: null,
        ],
        'status_tersedia' => $statusTersedia,
        'status_awal' => $statusAwal,
        'riwayat' => $riwayat,
        'periode_riwayat' => $periodeRiwayat,
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Gagal mengambil riwayat status pelanggan: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Data riwayat pelanggan gagal dimuat.']);
}

$koneksi->close();
?>
