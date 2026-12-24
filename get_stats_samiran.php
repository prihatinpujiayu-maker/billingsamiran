<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/tagihan_periode_helper.php';
require_once __DIR__ . '/riwayat_status_pelanggan_helper.php';
require_once __DIR__ . '/diskon_helper.php';
header('Content-Type: application/json; charset=utf-8');
salamRequireLogin();

$periodeRange = salamPeriodeRange($_GET['periode'] ?? date('Y-m'));
$periode = $periodeRange['value'];
$wilayahFilter = trim((string) ($_GET['wilayah'] ?? 'all'));

$conditions = [salamScopeCondition($koneksi, 'alamat')];
if (salamCanAccessAllWilayah() && $wilayahFilter !== '' && strtolower($wilayahFilter) !== 'all') {
    $conditions[] = salamWilayahFilterCondition($koneksi, $wilayahFilter, 'alamat');
}
$scope = implode(' AND ', $conditions);

$terdaftar = salamTerdaftarPadaPeriodeSql($koneksi, $periodeRange);
$total = (int) ($koneksi->query("SELECT COUNT(*) total FROM pelanggan_samiran p WHERE ({$scope}) AND {$terdaftar}")?->fetch_assoc()['total'] ?? 0);

$periodeEsc = $koneksi->real_escape_string($periode);
$periodeMulai = $koneksi->real_escape_string($periodeRange['start']);
$periodeSelesai = $koneksi->real_escape_string($periodeRange['end']);
$isYear2025 = (substr($periode, 0, 4) === '2025');
$isYearFilter = $isYear2025 || preg_match('/^\d{4}$/', $periode) === 1;
$periodeYear = (int) substr($periode, 0, 4);

$diskonTableReady = salamDiskonTableReady($koneksi);
$nominalTagihanBerjalanNormal = salamSqlNominalTagihanBerjalan('p');
$nominalTagihanBerjalan = $diskonTableReady
    ? salamSqlTagihanSetelahDiskon($nominalTagihanBerjalanNormal, 'p.id', 'p.waktu')
    : $nominalTagihanBerjalanNormal;
$nominalTagihanRiwayatNormal = 't.nominal_tagihan';
$nominalTagihanRiwayat = $diskonTableReady
    ? salamSqlTagihanSetelahDiskon($nominalTagihanRiwayatNormal, 't.pelanggan_id', 't.periode')
    : $nominalTagihanRiwayatNormal;
$sourceSql = "
    SELECT p.id AS pelanggan_id,
           CASE WHEN GREATEST(0, {$nominalTagihanBerjalan} - COALESCE(p.nominal_dibayar, 0)) <= 0.0001
                THEN 'Lunas' ELSE 'Belum Lunas' END AS status_bayar,
           {$nominalTagihanBerjalan} AS nominal_tagihan, p.nominal_dibayar, p.alamat
    FROM pelanggan_samiran p
    WHERE " . ($isYear2025 ? "1=0" : "p.waktu >= '{$periodeMulai}' AND p.waktu < '{$periodeSelesai}'") . "

    UNION ALL

    SELECT t.pelanggan_id,
           CASE WHEN GREATEST(0, {$nominalTagihanRiwayat} - COALESCE(t.nominal_dibayar, 0)) <= 0.0001
                THEN 'Lunas' ELSE 'Belum Lunas' END AS status_bayar,
           {$nominalTagihanRiwayat} AS nominal_tagihan, t.nominal_dibayar, t.alamat_snapshot AS alamat
    FROM tagihan_samiran t
    WHERE " . ($isYear2025 ? "YEAR(t.periode)=2025" : "t.periode >= '{$periodeMulai}' AND t.periode < '{$periodeSelesai}' AND NOT EXISTS (
          SELECT 1 FROM pelanggan_samiran p2
          WHERE p2.id=t.pelanggan_id
            AND DATE_FORMAT(p2.waktu,'%Y-%m')=DATE_FORMAT(t.periode,'%Y-%m')
      )") . "
";

$periodScopeConditions = [salamScopeCondition($koneksi, 'q.alamat')];
if (salamCanAccessAllWilayah() && $wilayahFilter !== '' && strtolower($wilayahFilter) !== 'all') {
    $periodScopeConditions[] = salamWilayahFilterCondition($koneksi, $wilayahFilter, 'q.alamat');
}
$periodScope = implode(' AND ', $periodScopeConditions);

$lunas = (int) ($koneksi->query("SELECT COUNT(*) total FROM ({$sourceSql}) q WHERE {$periodScope} AND q.status_bayar='Lunas'")?->fetch_assoc()['total'] ?? 0);
$belum = (int) ($koneksi->query("SELECT COUNT(*) total FROM ({$sourceSql}) q WHERE {$periodScope} AND q.status_bayar='Belum Lunas'")?->fetch_assoc()['total'] ?? 0);
$kurang = (int) ($koneksi->query("SELECT COUNT(*) total FROM ({$sourceSql}) q WHERE {$periodScope} AND q.status_bayar='Belum Lunas' AND COALESCE(q.nominal_dibayar,0)>0")?->fetch_assoc()['total'] ?? 0);

$diskonCount = 0;
if ($diskonTableReady) {
    $diskonCount = (int) ($koneksi->query("
        SELECT COUNT(DISTINCT dps.pelanggan_id) total
        FROM diskon_pelanggan_samiran dps
        INNER JOIN ({$sourceSql}) q ON q.pelanggan_id = dps.pelanggan_id
        WHERE {$periodScope} AND " . ($isYearFilter ? "dps.periode LIKE '{$periodeYear}%'" : "dps.periode = '{$periodeEsc}'") . "
    ")?->fetch_assoc()['total'] ?? 0);
}

$koneksi->close();
echo json_encode([
    'total_pelanggan' => $total,
    'lunas_bulan_ini' => $lunas,
    'belum_lunas_bulan_ini' => $belum - $kurang,
    'kurang_bayar' => $kurang,
    'total_diskon' => $diskonCount,
    'periode' => $periode,
]);
