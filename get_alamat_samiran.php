<?php
session_start();
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
header('Content-Type: application/json; charset=utf-8');
salamRequireLogin();

if (!salamCanAccessAllWilayah()) {
    $wilayahLogin = salamNamaWilayahDariAlamat($_SESSION['wilayah'] ?? '');
    echo json_encode([
        'alamat' => salamWilayahDikeluarkanDariSamiran($wilayahLogin) ? [] : [$wilayahLogin],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$alamat = [];
$seen = [];
$addAlamat = function ($value) use (&$alamat, &$seen) {
    $value = salamNamaWilayahDariAlamat($value);
    if ($value === '' || $value === '-' || salamWilayahDikeluarkanDariSamiran($value)) return;
    $key = salamNormalisasiKunci($value);
    if ($key === '') return;
    if (isset($seen[$key])) return;
    $seen[$key] = true;
    $alamat[] = $value;
};

foreach (salamAmbilDaftarWilayah($koneksi) as $item) {
    $addAlamat($item);
}

sort($alamat, SORT_NATURAL | SORT_FLAG_CASE);
echo json_encode(['alamat' => $alamat], JSON_UNESCAPED_UNICODE);
?>
