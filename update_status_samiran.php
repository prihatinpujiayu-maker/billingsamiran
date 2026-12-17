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
    if (!in_array($input['aksi'] ?? '', ['detail','bayar','batal'], true)
        || empty($_SESSION['csrf_bayar']) || !hash_equals($_SESSION['csrf_bayar'], $input['csrf'] ?? '')) {
        throw new DomainException('Muat ulang dashboard sebelum melanjutkan.');
    }
    $data = salamPembayaran($koneksi, $input, $_SESSION['username'] ?? '');
    $config = salamConfigPembayaranBilling();
    foreach ($data['riwayat'] as &$item) {
        $item['pesan'] = salamPesanResi($data,$item,$config);
    }
    unset($item);
    echo json_encode(['success'=>true]+$data, JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    if (!$e instanceof DomainException) error_log($e->getMessage());
    echo json_encode(['success'=>false,'message'=>$e instanceof DomainException ? $e->getMessage()
        : 'Pembayaran gagal atau sudah tercatat. Periksa riwayat sebelum mencoba lagi.']);
}
