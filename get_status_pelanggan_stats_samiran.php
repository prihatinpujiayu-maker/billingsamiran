<?php
session_start();
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/tagihan_periode_helper.php';
require_once __DIR__ . '/riwayat_status_pelanggan_helper.php';
header('Content-Type: application/json; charset=utf-8');
salamRequireLogin();
$wilayahFilter = trim((string) ($_GET['wilayah'] ?? 'all'));
$conditions = [salamScopeCondition($koneksi, 'alamat')];
if (salamCanAccessAllWilayah() && $wilayahFilter !== '' && strtolower($wilayahFilter) !== 'all') {
    $conditions[] = salamWilayahFilterCondition($koneksi, $wilayahFilter, 'alamat');
}
$scope = implode(' AND ', $conditions);
$range = salamPeriodeRange($_GET['periode'] ?? date('Y-m'));
$status = salamStatusPeriodeSql($koneksi, $range);
$terdaftar = salamTerdaftarPadaPeriodeSql($koneksi, $range);
$sql = "SELECT SUM(LOWER(TRIM(s)) IN ('aktif','aktif*')) pelanggan_aktif,
               SUM(LOWER(TRIM(s))='tidak aktif') pelanggan_tidak_aktif
        FROM (SELECT {$status} AS s FROM pelanggan_samiran p WHERE ({$scope}) AND {$terdaftar}) q";
$result = $koneksi->query($sql);
if (!$result) { http_response_code(500); echo json_encode(['success'=>false,'message'=>'Gagal mengambil statistik status pelanggan.']); exit; }
$row = $result->fetch_assoc();
echo json_encode(['success'=>true,'pelanggan_aktif'=>(int)($row['pelanggan_aktif']??0),'pelanggan_tidak_aktif'=>(int)($row['pelanggan_tidak_aktif']??0)]);
$koneksi->close();
?>
