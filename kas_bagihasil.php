<?php
session_start();
$periode = $_GET['periode'] ?? date('Y-m');
$params = [
    'tab' => 'keuangan',
];

if (!empty($_GET['periode']) && preg_match('/^(\d{4})-(\d{2})$/', $_GET['periode'], $matches)) {
    $params['tahun_awal'] = $matches[1];
    $params['bulan_awal'] = $matches[2];
    $params['tahun_akhir'] = $matches[1];
    $params['bulan_akhir'] = $matches[2];
}

header("Location: laporan_samiran.php?" . http_build_query($params));
exit;
