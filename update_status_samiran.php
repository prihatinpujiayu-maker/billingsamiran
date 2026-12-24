<?php
session_start();
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/config_samiran.php';
require_once __DIR__ . '/tagihan_periode_helper.php';
header('Content-Type: application/json; charset=utf-8');
salamRequireLogin();

$input = json_decode(file_get_contents('php://input'), true) ?: [];
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    if (!in_array($input['aksi'] ?? '', ['detail','bayar','batal','resi'], true)
        || empty($_SESSION['csrf_bayar']) || !hash_equals($_SESSION['csrf_bayar'], $input['csrf'] ?? '')) {
        throw new DomainException('Muat ulang dashboard sebelum melanjutkan.');
    }
    if (($input['aksi'] ?? '') === 'resi') {
        $id = (int) ($input['id'] ?? 0);
        $periode = (string) ($input['periode'] ?? '');
        $history = max(0, (int) ($input['history_id'] ?? 0));
        $transaksiId = (int) ($input['transaksi'] ?? 0);
        $pilihan = $input['alokasi_pilihan'] ?? null;
        if ($id < 1 || $transaksiId < 1 || !is_array($pilihan) || !$pilihan
            || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $periode)) {
            throw new DomainException('Pilih satu atau lebih periode pada resi.');
        }
        $data = salamFindTagihanPeriode($koneksi, $id, $periode, $history);
        if (!$data) throw new DomainException('Tagihan tidak ditemukan. Muat ulang dashboard.');
        $arsip = substr($periode, 0, 4) === '2025' ? (int) ($data['tagihan_riwayat_id'] ?? 0) : 0;
        if (substr($periode, 0, 4) === '2025' && $history !== $arsip) {
            throw new DomainException('Data tagihan arsip berubah. Muat ulang dashboard.');
        }
        $item = null;
        foreach (salamRiwayatBayar($koneksi, $id, $periode, $arsip) as $payment) {
            if ((int) $payment['id'] === $transaksiId) {
                $item = $payment;
                break;
            }
        }
        if (!$item) throw new DomainException('Resi tidak ditemukan atau sudah dibatalkan.');
        $alokasi = salamAlokasiResi($koneksi, $id, $transaksiId);
        if (!$alokasi) {
            $alokasi = [[
                'resi_id' => $transaksiId,
                'id' => $transaksiId,
                'periode' => $periode,
                'arsip_id' => $arsip,
                'nominal' => (float) $item['nominal'],
                'sisa' => (float) $item['sisa'],
                'tanggal_bayar' => $item['tanggal_bayar'],
            ]];
        }
        $available = [];
        foreach ($alokasi as $part) {
            $key = salamPeriodeYm((string) $part['periode']) . '/' . (int) ($part['arsip_id'] ?? 0);
            $available[$key] = $part;
        }
        $selected = [];
        foreach ($pilihan as $key) {
            if (!is_string($key) || !isset($available[$key])) {
                throw new DomainException('Pilihan periode tidak cocok dengan resi. Muat ulang lalu pilih kembali.');
            }
            $selected[$key] = $available[$key];
        }
        $alokasiDipilih = array_values($selected);
        $item['alokasi'] = $alokasi;
        $pesan = salamPesanResi($data, $item, salamConfigPembayaranBilling(), $alokasiDipilih);
        echo json_encode([
            'success' => true,
            'pesan' => $pesan,
            'alokasi' => $alokasiDipilih,
            'total' => array_sum(array_column($alokasiDipilih, 'nominal')),
        ], JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
    $data = salamPembayaran($koneksi, $input, $_SESSION['username'] ?? '');
    $config = salamConfigPembayaranBilling();
    foreach ($data['riwayat'] as &$item) {
        $item['pesan'] = salamPesanResi($data,$item,$config);
    }
    unset($item);
    if (!empty($data['resi_baru'])) {
        $data['resi_baru']['pesan'] = salamPesanResi($data, $data['resi_baru'], $config);
    }
    echo json_encode(['success'=>true]+$data, JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    if (!$e instanceof DomainException) error_log($e->getMessage());
    echo json_encode(['success'=>false,'message'=>$e instanceof DomainException ? $e->getMessage()
        : 'Pembayaran gagal atau sudah tercatat. Periksa riwayat sebelum mencoba lagi.']);
}
