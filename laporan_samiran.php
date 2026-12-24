<?php
session_start();
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/keuangan_bagihasil_helper.php';
salamRequireSuperAdmin();

date_default_timezone_set('Asia/Jakarta');

$bulanOptions = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
];

$activeTab = trim((string) ($_GET['tab'] ?? 'billing'));
if (!in_array($activeTab, ['billing', 'keuangan', 'bagihasil'], true)) {
    $activeTab = 'billing';
}

if (!function_exists('salamBindParams')) {
    function salamBindParams(mysqli_stmt $stmt, string $types, array &$params): void {
        $refs = [];
        foreach ($params as $key => &$value) {
            $refs[$key] = &$value;
        }
        array_unshift($refs, $types);
        call_user_func_array([$stmt, 'bind_param'], $refs);
    }
}

if (!function_exists('numberPlain')) {
    function numberPlain($value): string {
        return number_format((float) $value, 0, ',', '.');
    }
}

$filterSudahDiterapkan = isset($_GET['filter_diterapkan']) && (string) $_GET['filter_diterapkan'] === '1';
$filterMode = $activeTab === 'bagihasil' && !$filterSudahDiterapkan
    ? 'periode'
    : trim((string) ($_GET['filter_mode'] ?? 'periode'));
if (!in_array($filterMode, ['periode', 'tanggal_bayar'], true)) {
    $filterMode = 'periode';
}

$defaultPeriodeAkhir = date('Y-m');
$defaultPeriodeAwal = $activeTab === 'bagihasil'
    ? $defaultPeriodeAkhir
    : substr($defaultPeriodeAkhir, 0, 4) . '-01';

$gunakanFilterPeriodeRequest = $activeTab !== 'bagihasil' || $filterSudahDiterapkan;
$rawBulanAwal = trim(($gunakanFilterPeriodeRequest ? ($_GET['bulan_awal'] ?? null) : null) ?? substr($defaultPeriodeAwal, 5, 2));
$rawTahunAwal = trim(($gunakanFilterPeriodeRequest ? ($_GET['tahun_awal'] ?? null) : null) ?? substr($defaultPeriodeAwal, 0, 4));
$rawBulanAkhir = trim(($gunakanFilterPeriodeRequest ? ($_GET['bulan_akhir'] ?? null) : null) ?? substr($defaultPeriodeAkhir, 5, 2));
$rawTahunAkhir = trim(($gunakanFilterPeriodeRequest ? ($_GET['tahun_akhir'] ?? null) : null) ?? substr($defaultPeriodeAkhir, 0, 4));

if ($gunakanFilterPeriodeRequest && !array_key_exists('bulan_awal', $_GET) && !array_key_exists('tahun_awal', $_GET)
    && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', trim((string) ($_GET['periode_awal'] ?? '')), $periodeParts)) {
    $rawTahunAwal = $periodeParts[1];
    $rawBulanAwal = $periodeParts[2];
}
if ($gunakanFilterPeriodeRequest && !array_key_exists('bulan_akhir', $_GET) && !array_key_exists('tahun_akhir', $_GET)
    && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', trim((string) ($_GET['periode_akhir'] ?? '')), $periodeParts)) {
    $rawTahunAkhir = $periodeParts[1];
    $rawBulanAkhir = $periodeParts[2];
}

$selectedTahunAwal = (preg_match('/^\d{4}$/', $rawTahunAwal)) ? (int) $rawTahunAwal : (int) substr($defaultPeriodeAwal, 0, 4);
$selectedBulanAwal = (preg_match('/^(0?[1-9]|1[0-2])$/', $rawBulanAwal)) ? sprintf('%02d', (int) $rawBulanAwal) : substr($defaultPeriodeAwal, 5, 2);
$selectedTahunAkhir = (preg_match('/^\d{4}$/', $rawTahunAkhir)) ? (int) $rawTahunAkhir : (int) substr($defaultPeriodeAkhir, 0, 4);
$selectedBulanAkhir = (preg_match('/^(0?[1-9]|1[0-2])$/', $rawBulanAkhir)) ? sprintf('%02d', (int) $rawBulanAkhir) : substr($defaultPeriodeAkhir, 5, 2);

$periodeAwal = sprintf('%04d-%02d', $selectedTahunAwal, (int) $selectedBulanAwal);
$periodeAkhir = sprintf('%04d-%02d', $selectedTahunAkhir, (int) $selectedBulanAkhir);

$today = date('Y-m-d');
$rawTanggalAwal = trim((string) ($_GET['tanggal_awal'] ?? $today));
$rawTanggalAkhir = trim((string) ($_GET['tanggal_akhir'] ?? $today));
$validDate = static function (string $value): bool {
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date instanceof DateTime && $date->format('Y-m-d') === $value;
};
$tanggalAwal = $validDate($rawTanggalAwal) ? $rawTanggalAwal : $today;
$tanggalAkhir = $validDate($rawTanggalAkhir) ? $rawTanggalAkhir : $today;

// Validasi urutan rentang tanpa menukar posisi dropdown secara otomatis
$isRentangTidakValid = ($filterMode === 'tanggal_bayar')
    ? ($tanggalAwal > $tanggalAkhir)
    : (strcmp($periodeAwal, $periodeAkhir) > 0);

$statusBayar = $_GET['status_bayar'] ?? 'all';
$statusPelanggan = $_GET['status_pelanggan'] ?? 'all';
$alamatFilter = trim($_GET['alamat'] ?? 'all');
$search = trim($_GET['search'] ?? '');

$alamatDefaultOptions = array_values(salamDaftarWilayahResmi());
$alamatOptions = [];
$alamatSeen = [];
$addAlamatOption = function ($value) use (&$alamatOptions, &$alamatSeen) {
    $value = salamNamaWilayahDariAlamat($value);
    if ($value === '' || $value === '-') {
        return;
    }
    $key = salamNormalisasiKunci($value);
    if (isset($alamatSeen[$key])) {
        return;
    }
    $alamatSeen[$key] = true;
    $alamatOptions[] = $value;
};
foreach ($alamatDefaultOptions as $alamatDefaultOption) {
    $addAlamatOption($alamatDefaultOption);
}
$alamatResult = $koneksi->query("
    SELECT alamat
    FROM (
        SELECT alamat
        FROM pelanggan_samiran
        WHERE alamat IS NOT NULL AND TRIM(alamat) <> ''

        UNION

        SELECT alamat_snapshot AS alamat
        FROM tagihan_samiran
        WHERE alamat_snapshot IS NOT NULL AND TRIM(alamat_snapshot) <> ''
    ) AS daftar_alamat
    ORDER BY alamat ASC
");
if ($alamatResult instanceof mysqli_result) {
    while ($alamatRow = $alamatResult->fetch_assoc()) {
        $addAlamatOption($alamatRow['alamat']);
    }
}

if (!function_exists('salamNormalizeText')) {
    function salamNormalizeText(string $value): string {
        $value = strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/i', ' ', $value);
        return trim(preg_replace('/\s+/', ' ', $value));
    }
}

if (!function_exists('salamTextFuzzyMatch')) {
    function salamTextFuzzyMatch(string $needle, string $haystack): bool {
        $needle = salamNormalizeText($needle);
        $haystack = salamNormalizeText($haystack);
        if ($needle === '') return true;
        if ($haystack === '') return false;
        if (strpos($haystack, $needle) !== false) return true;

        $needleWords = array_filter(explode(' ', $needle));
        $haystackWords = array_filter(explode(' ', $haystack));
        foreach ($needleWords as $needleWord) {
            if (strlen($needleWord) < 4) continue;
            foreach ($haystackWords as $haystackWord) {
                if (abs(strlen($needleWord) - strlen($haystackWord)) > 2) continue;
                if (levenshtein($needleWord, $haystackWord) <= 2) return true;
                similar_text($needleWord, $haystackWord, $percent);
                if ($percent >= 78) return true;
            }
        }
        return false;
    }
}

if (!function_exists('salamRowMatchesSearch')) {
    function salamRowMatchesSearch(array $row, string $search): bool {
        if ($search === '') return true;
        $fields = [
            $row['nama'] ?? '',
            $row['id_pelanggan'] ?? '',
            $row['kode_pelanggan'] ?? '',
            $row['nomor_pelanggan'] ?? '',
            $row['paket'] ?? '',
            $row['alamat'] ?? '',
        ];
        foreach ($fields as $field) {
            if (salamTextFuzzyMatch($search, (string) $field)) return true;
        }
        return false;
    }
}

$baseLaporanSql = salamSqlLaporanBilling($filterMode === 'tanggal_bayar');

$conditions = ['1 = 1'];
$types = 'ssss';
$params = $filterMode === 'tanggal_bayar'
    ? [$tanggalAwal, $tanggalAkhir, $tanggalAwal, $tanggalAkhir]
    : [$periodeAwal, $periodeAkhir, $periodeAwal, $periodeAkhir];

if (in_array($statusBayar, ['Lunas', 'Belum Bayar', 'Kurang Bayar'], true)) {
    $conditions[] = 'status_bayar = ?';
    $types .= 's';
    $params[] = $statusBayar;
} else {
    $statusBayar = 'all';
}

if (in_array($statusPelanggan, ['Aktif', 'Tidak Aktif'], true)) {
    $conditions[] = 'status_pelanggan = ?';
    $types .= 's';
    $params[] = $statusPelanggan;
} else {
    $statusPelanggan = 'all';
}

if ($alamatFilter !== 'all' && $alamatFilter !== '') {
    $alamatFilter = salamNamaWilayahDariAlamat($alamatFilter);
    $conditions[] = salamSqlNormalisasiAlamat('alamat') . ' = ?';
    $types .= 's';
    $params[] = salamNormalisasiKunci($alamatFilter);
} else {
    $alamatFilter = 'all';
}

$where = 'WHERE ' . implode(' AND ', $conditions);
$sql = "SELECT * FROM ({$baseLaporanSql}) AS laporan {$where} ORDER BY waktu ASC, alamat ASC, nama ASC, pelanggan_id ASC, id ASC";
$rows = [];

if (!$isRentangTidakValid) {
    $stmt = $koneksi->prepare($sql);
    if (!$stmt) {
        die('Query laporan multiwilayah gagal disiapkan: ' . $koneksi->error);
    }
    salamBindParams($stmt, $types, $params);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
}

if ($search !== '') {
    $rows = array_values(array_filter($rows, function ($row) use ($search) {
        return salamRowMatchesSearch($row, $search);
    }));
}

$totalPelanggan = count($rows);
$totalAktif = 0;
$totalTidakAktif = 0;
$totalLunas = 0;
$totalBelumLunas = 0;
$totalTagihan = 0.0;
$totalTarif = 0.0;
$totalDibayar = 0.0;

foreach ($rows as $row) {
    if (($row['status_pelanggan'] ?? '') === 'Aktif') $totalAktif++;
    if (($row['status_pelanggan'] ?? '') === 'Tidak Aktif') $totalTidakAktif++;
    if (($row['status_bayar'] ?? '') === 'Lunas') $totalLunas++;
    if ($row['status_bayar'] === 'Belum Bayar') $totalBelumLunas++;
    $totalTagihan += (float) ($row['tagihan'] ?? 0);
    $totalTarif += (float) ($row['tarif_langganan'] ?? 0);
    $totalDibayar += (float) ($row['nominal_dibayar'] ?? 0);
}


if ($filterMode === 'tanggal_bayar') {
    $tanggalAwalLabel = salamBulananIndonesia($tanggalAwal, true);
    $tanggalAkhirLabel = salamBulananIndonesia($tanggalAkhir, true);
    $periodeLabel = $tanggalAwal === $tanggalAkhir
        ? 'Tanggal Bayar ' . $tanggalAwalLabel
        : 'Tanggal Bayar ' . $tanggalAwalLabel . ' - ' . $tanggalAkhirLabel;
} elseif ($periodeAwal === $periodeAkhir) {
    $periodeLabel = salamBulananIndonesia($periodeAwal . '-01', false);
} else {
    $periodeLabel = salamBulananIndonesia($periodeAwal . '-01', false)
        . ' - ' . salamBulananIndonesia($periodeAkhir . '-01', false);
}

$allowedPerPages = [10, 25, 50, 100];
$perPageRaw = $_GET['per_page'] ?? '10';
if ($perPageRaw === 'all') {
    $perPage = 'all';
} else {
    $perPage = (int) $perPageRaw;
    if (!in_array($perPage, $allowedPerPages, true)) {
        $perPage = 10;
    }
}
$currentPage = max(1, (int) ($_GET['page'] ?? 1));
$totalRows = count($rows);

if ($perPage === 'all') {
    $totalPages = 1;
    $currentPage = 1;
    $pagedRows = $rows;
    $startNo = 1;
    $showingFrom = $totalRows > 0 ? 1 : 0;
    $showingTo = $totalRows;
} else {
    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($currentPage > $totalPages) {
        $currentPage = $totalPages;
    }
    $offset = ($currentPage - 1) * $perPage;
    $pagedRows = array_slice($rows, $offset, $perPage);
    $startNo = $offset + 1;
    $showingFrom = $totalRows > 0 ? $offset + 1 : 0;
    $showingTo = min($offset + $perPage, $totalRows);
}

$filterParams = [
    'tab' => $activeTab,
    'filter_mode' => $filterMode,
    'bulan_awal' => $selectedBulanAwal,
    'tahun_awal' => $selectedTahunAwal,
    'bulan_akhir' => $selectedBulanAkhir,
    'tahun_akhir' => $selectedTahunAkhir,
    'tanggal_awal' => $tanggalAwal,
    'tanggal_akhir' => $tanggalAkhir,
    'status_bayar' => $statusBayar,
    'status_pelanggan' => $statusPelanggan,
    'alamat' => $alamatFilter,
    'search' => $search,
    'per_page' => $perPage,
];
if ($activeTab === 'bagihasil' && $filterSudahDiterapkan) {
    $filterParams['filter_diterapkan'] = '1';
}
$pageUrl = function (int $page) use ($filterParams): string {
    return 'laporan_samiran.php?' . http_build_query(array_merge($filterParams, ['page' => $page]));
};

$tabUrl = function (string $tabName) use ($filterParams, $activeTab): string {
    $params = array_merge($filterParams, ['tab' => $tabName, 'page' => 1]);
    if ($tabName === 'bagihasil' && $activeTab !== 'bagihasil') {
        $periodeBerjalan = date('Y-m');
        $bulanBerjalan = substr($periodeBerjalan, 5, 2);
        $tahunBerjalan = substr($periodeBerjalan, 0, 4);
        $params['filter_mode'] = 'periode';
        $params['bulan_awal'] = $bulanBerjalan;
        $params['tahun_awal'] = $tahunBerjalan;
        $params['bulan_akhir'] = $bulanBerjalan;
        $params['tahun_akhir'] = $tahunBerjalan;
    }
    return 'laporan_samiran.php?' . http_build_query($params);
};

// Data Rekapitulasi Keuangan & Bagi Hasil Internal
$tglAwalFilter = $filterMode === 'tanggal_bayar' ? $tanggalAwal : null;
$tglAkhirFilter = $filterMode === 'tanggal_bayar' ? $tanggalAkhir : null;

$daftarBagiHasilConfig = salamGetKonfigurasiBagiHasil($koneksi);
$persenAlokasiOperasional = salamGetAlokasiOperasionalPersen($daftarBagiHasilConfig);
$riwayatPembayaranBagiHasil = salamGetRiwayatPembayaranBagiHasil($koneksi);
$riwayatSnapshotBagiHasil = $filterMode === 'periode'
    ? salamGetRiwayatSnapshotBagiHasil($koneksi, substr($periodeAwal, 0, 7), substr($periodeAkhir, 0, 7))
    : [];

if ($isRentangTidakValid) {
    $ringkasanKeuangan = [
        'pemasukan' => [
            'internet' => 0.0,
            'instalasi' => 0.0,
            'instalasi_pelanggan_tercatat' => 0.0,
            'setoran_instalasi_kas' => 0.0,
            'wifi_koin' => 0.0,
            'lainnya' => 0.0,
            'total_aktual' => 0.0,
        ],
        'pengeluaran' => [
            'operasional' => 0.0,
            'freelance' => 0.0,
            'bagi_hasil' => 0.0,
            'lainnya' => 0.0,
            'total_aktual' => 0.0,
        ],
        'saldo_kas' => 0.0,
        'total_penyetoran_excel' => 0.0,
        'bagi_hasil' => [
            'alokasi_operasional_persen' => $persenAlokasiOperasional,
            'alokasi_operasional_nominal' => 0.0,
            'dasar_pendapatan_bersih' => 0.0,
            'total_alokasi' => 0.0,
            'total_dibayar' => 0.0,
            'total_belum_dibayar' => 0.0,
            'snapshot_tersimpan' => false,
        ],
    ];
    $hitungBagiHasil = [
        'periode_awal' => $periodeAwal,
        'periode_akhir' => $periodeAkhir,
        'pemasukan_kotor' => 0.0,
        'persen_operasional' => $persenAlokasiOperasional,
        'alokasi_operasional' => 0.0,
        'dasar_bersih' => 0.0,
        'items' => [],
        'snapshot_tersimpan' => false,
    ];
    $transaksiKasList = [];
} else {
    $ringkasanKeuangan = salamGetRingkasanKeuanganLengkap($koneksi, $periodeAwal, $periodeAkhir, $filterMode, $tglAwalFilter, $tglAkhirFilter);
    $hitungBagiHasil = salamHitungBagiHasilPeriode($koneksi, $periodeAwal, $periodeAkhir, $filterMode, $tglAwalFilter, $tglAkhirFilter);
    $transaksiKasList = salamGetDaftarTransaksiKas($koneksi, [
        'periode_awal' => $periodeAwal,
        'periode_akhir' => $periodeAkhir,
        'tanggal_awal' => $tglAwalFilter,
        'tanggal_akhir' => $tglAkhirFilter,
        'limit' => 100,
    ]);
}

$exportQuery = http_build_query([
    'filter_mode' => $filterMode,
    'bulan_awal' => $selectedBulanAwal,
    'tahun_awal' => $selectedTahunAwal,
    'bulan_akhir' => $selectedBulanAkhir,
    'tahun_akhir' => $selectedTahunAkhir,
    'tanggal_awal' => $tanggalAwal,
    'tanggal_akhir' => $tanggalAkhir,
    'status_bayar' => $statusBayar,
    'status_pelanggan' => $statusPelanggan,
    'alamat' => $alamatFilter,
    'search' => $search,
]);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Billing SAMIRAN</title>
    <link rel="icon" href="logo_cleon.png" type="image/png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <style>
        :root {
            --primary:#3498db;
            --primary-dark:#2980b9;
            --secondary:#2c3e50;
            --dark:#1f2937;
            --success:#27ae60;
            --danger:#e74c3c;
            --warning:#f39c12;
            --purple:#8e44ad;
            --light:#f5f7f9;
            --light-gray:#e8edf3;
            --gray:#718096;
            --text:#2d3748;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--light);
            color: var(--text);
        }
        .header {
            background: linear-gradient(135deg, var(--secondary) 0%, #1a2530 100%);
            color: #fff;
            padding: 15px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 4px 12px rgba(0,0,0,.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        .header h1 {
            margin: 0;
            font-size: 23px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .header-actions { display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
        .nav-btn {
            border: 0;
            text-decoration: none;
            color: #fff;
            padding: 9px 14px;
            border-radius: 7px;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-weight: 600;
            font-size: 14px;
        }
        .btn-dashboard { background: var(--primary); }
        .btn-analitik { background: #d68910; }
        .btn-logout { background: var(--danger); }
        .container {
            padding: 26px 30px 34px;
            max-width: none;
            width: 100%;
            margin: 0 auto;
        }
        .page-title {
            margin-bottom: 14px;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
        }
        .page-title h2 {
            margin: 0;
            color: var(--secondary);
            font-size: 24px;
            line-height: 1.25;
        }
        .page-title p {
            margin: 5px 0 0;
            color: var(--gray);
            font-weight: 500;
            font-size: 13px;
        }

        /* Filter laporan dibuat compact seperti dashboard, bukan kotak besar */
        .filter-panel {
            margin: 0 0 18px;
            padding: 0;
            background: transparent;
            border: 0;
            border-radius: 0;
            box-shadow: none;
        }
        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr));
            gap: 11px;
            align-items: end;
        }
        .period-selects {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 5.75rem;
            gap: 8px;
        }
        .filter-field-hidden { display: none !important; }
        label {
            display: block;
            margin-bottom: 6px;
            color: #516274;
            font-size: 12px;
            font-weight: 700;
        }
        input,
        select {
            width: 100%;
            border: 1px solid var(--light-gray);
            border-radius: 9px;
            padding: 10px 12px;
            background: #fff;
            font-size: 13px;
            outline: none;
            min-height: 40px;
            box-shadow: none;
        }
        input:focus,
        select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(52,152,219,.12);
        }
        .filter-actions {
            display: flex;
            gap: 8px;
            align-items: center;
            white-space: nowrap;
        }
        .btn,
        button.btn {
            border: 0;
            border-radius: 7px;
            padding: 10px 14px;
            cursor: pointer;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            font-size: 13px;
            min-height: 40px;
        }
        .btn-primary { background: var(--primary); color: #fff; }
        .btn-muted { background: #edf2f7; color: #334155; }
        .btn-excel { background: var(--success); color: #fff; }
        .btn-pdf { background: var(--purple); color: #fff; }

        /* Ringkasan dibuat satu baris seperti dashboard, compact dan bersih */
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 24px;
        }
        .stat-card {
            background: white;
            padding: 18px 18px;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0,0,0,.05);
            display: flex;
            align-items: center;
            gap: 14px;
            min-height: 90px;
        }
        .stat-card .icon {
            width: 52px;
            height: 52px;
            font-size: 23px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            flex: 0 0 52px;
        }
        .icon.bg-primary { background: var(--primary); }
        .icon.bg-success { background: var(--success); }
        .icon.bg-danger { background: var(--danger); }
        .icon.bg-warning { background: var(--warning); }
        .icon.bg-purple { background: var(--purple); }
        .stat-card h3 {
            font-size: 22px;
            margin: 0;
            color: var(--secondary);
            line-height: 1.2;
            white-space: normal;
            word-break: break-word;
        }
        .stat-card p {
            color: var(--gray);
            font-weight: 500;
            margin: 3px 0 0;
            font-size: 13px;
        }
        @media (min-width: 1101px) {
            .billing-summary-cards {
                grid-template-columns: repeat(6, minmax(0, 1fr));
                gap: 12px;
            }
            .billing-summary-cards .stat-card {
                min-width: 0;
                min-height: 78px;
                padding: 10px;
                gap: 8px;
            }
            .billing-summary-cards .stat-card .icon {
                width: clamp(34px, 2.5vw, 48px);
                height: clamp(34px, 2.5vw, 48px);
                flex-basis: clamp(34px, 2.5vw, 48px);
                font-size: clamp(15px, 1.2vw, 22px);
            }
            .billing-summary-cards .stat-card h3 {
                min-width: 0;
                font-size: clamp(12px, 1.05vw, 19px);
                white-space: nowrap;
                word-break: normal;
            }
            .billing-summary-cards .stat-card p {
                font-size: clamp(10px, .7vw, 12px);
                line-height: 1.2;
            }
        }

        .table-section {
            background: transparent;
            border-radius: 0;
            overflow: visible;
            box-shadow: none;
            margin-bottom: 30px;
        }
        .table-header {
            padding: 0 0 14px;
            border-bottom: 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 14px;
        }
        .table-header h2 {
            margin: 0;
            font-size: 20px;
            color: var(--secondary);
        }
        .table-header .muted {
            margin: 5px 0 0;
            color: var(--gray);
            font-size: 13px;
        }
        .table-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }
        .rows-control {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .rows-control label {
            margin: 0;
            white-space: nowrap;
        }
        .rows-control select {
            border-radius: 7px;
            min-height: 40px;
            width: auto;
            min-width: 86px;
            padding: 9px 12px;
        }
        .table-wrap {
            width: 100%;
            overflow-x: hidden;
            background: transparent;
            border-radius: 0;
            box-shadow: none;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .modern-table {
            width: 100%;
            min-width: 0 !important;
        }

        /*
           Perbaikan khusus tabel laporan:
           - tidak ada scroll kanan/bawah;
           - header tidak saling tabrakan;
           - nominal tidak turun ke bawah;
           - kolom tetap mengikuti gaya Dashboard Salam.
        */
        .modern-table thead th {
            background: var(--primary);
            color: white;
            font-weight: 800;
            padding: 10px 6px;
            text-align: left;
            text-transform: uppercase;
            font-size: 9.6px;
            line-height: 1.15;
            letter-spacing: 0;
            border-right: 1px solid rgba(255,255,255,.30);
            border-bottom: 2px solid var(--primary-dark);
            white-space: normal;
            word-break: normal;
            overflow-wrap: normal;
            vertical-align: middle;
        }
        .modern-table thead th:first-child { border-top-left-radius: 7px; text-align:center; }
        .modern-table thead th:last-child { border-right: 0; border-top-right-radius: 7px; }

        .modern-table col.col-no { width: 2.6%; }
        .modern-table col.col-id { width: 7.2%; }
        .modern-table col.col-kode { width: 6.5%; }
        .modern-table col.col-nama { width: 10.4%; }
        .modern-table col.col-alamat { width: 8%; }
        .modern-table col.col-wa { width: 8.6%; }
        .modern-table col.col-paket { width: 7%; }
        .modern-table col.col-periode { width: 5.7%; }
        .modern-table col.col-masa { width: 6.8%; }
        .modern-table col.col-tarif { width: 7.7%; }
        .modern-table col.col-status-bayar { width: 7.2%; }
        .modern-table col.col-status-pelanggan { width: 7.7%; }
        .modern-table col.col-tanggal { width: 6.6%; }
        .modern-table col.col-dibayar { width: 8%; }

        .modern-table td {
            padding: 12px 6px;
            border-bottom: 1px solid var(--light-gray);
            vertical-align: middle;
            color: #333;
            font-size: 10.8px;
            line-height: 1.25;
            word-break: normal;
            overflow-wrap: normal;
        }

        .modern-table td:nth-child(1) { text-align:center; }
        .modern-table td:nth-child(2),
        .modern-table td:nth-child(6),
        .modern-table td:nth-child(10),
        .modern-table td:nth-child(14) {
            white-space: nowrap;
        }

        .modern-table td:nth-child(10),
        .modern-table td:nth-child(14) {
            text-align: right;
            font-size: 11.2px;
        }

        .modern-table td:nth-child(11),
        .modern-table td:nth-child(12) {
            text-align: left;
        }

        .modern-table tbody tr:nth-child(even) td { background: #fbfdff; }
        .modern-table tbody tr:hover td { background: #f3f8fe; }

        .snapshot-history-details { max-width: 340px; font-size: 11px; }
        .snapshot-history-details summary { cursor: pointer; color: var(--primary); font-weight: 700; }
        .snapshot-detail-section { margin-top: 8px; }
        .snapshot-detail-section + .snapshot-detail-section { padding-top: 7px; border-top: 1px solid var(--light-gray); }
        .snapshot-detail-section-title { margin-bottom: 5px; color: var(--gray); font-size: 10px; font-weight: 700; }
        .snapshot-detail-list { display: grid; gap: 5px; }
        .snapshot-detail-row { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 2px 10px; }
        .snapshot-detail-person { display: flex; flex: 1 1 140px; min-width: 0; justify-content: space-between; gap: 8px; }
        .snapshot-detail-name { min-width: 0; overflow-wrap: anywhere; }
        .snapshot-detail-share { flex: 0 0 auto; color: var(--gray); white-space: nowrap; }
        .snapshot-detail-amount { flex: 0 0 auto; color: var(--dark); text-align: right; white-space: nowrap; }

        .id-pill {
            display: inline-block;
            padding: 5px 7px;
            background: var(--light-gray);
            border-radius: 15px;
            color: var(--secondary);
            font-weight: 700;
            font-size: 10px;
            white-space: nowrap;
        }

        .proof-action-cell { display:flex; flex-direction:column; align-items:flex-start; gap:6px; min-width:0; }
        .proof-reference { display:block; max-width:100%; overflow-wrap:anywhere; color:#64748b; font-size:10px; line-height:1.25; }
        .proof-view-btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; min-height:30px; padding:5px 10px; border:1px solid #b9dcf4; border-radius:7px; background:#eef7ff; color:#1873aa; font-size:11px; font-weight:800; line-height:1; text-decoration:none; white-space:nowrap; transition:background .15s ease,border-color .15s ease,color .15s ease,transform .15s ease; }
        .proof-view-btn:hover,.proof-view-btn:focus-visible { background:#dcefff; border-color:#80bee8; color:#125b89; outline:none; }
        .proof-view-btn:active { transform:translateY(1px); }
        .proof-unavailable { display:inline-flex; align-items:center; gap:5px; padding:5px 8px; border:1px solid #e2e8f0; border-radius:999px; background:#f8fafc; color:#718096; font-size:10px; font-weight:700; white-space:nowrap; }

        .name-cell { font-weight: 700; color: var(--dark); }
        .money {
            display: inline-block;
            font-weight: 800;
            white-space: nowrap !important;
            word-break: keep-all !important;
            overflow-wrap: normal !important;
            min-width: max-content;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 5px 8px;
            border-radius: 15px;
            font-size: 9.5px;
            line-height: 1.1;
            font-weight: 700;
            color: white;
            white-space: nowrap;
            text-align: center;
            min-width: 0;
            max-width: 100%;
        }
        .badge-success { background: var(--success); }
        .badge-danger { background: var(--danger); }
        .badge-partial, .icon.bg-partial { background:#1d4ed8; color:#fff; }
        .badge-muted { background: #7f8c8d; }
        .empty-state {
            text-align: center;
            padding: 34px 20px !important;
            color: var(--gray);
            font-weight: 600;
        }

        /* Tampilan HP laporan dibuat seperti dashboard: clean, rapi, dan mudah dibaca */
        .mobile-report-list { display: none; }
        .report-card {
            position: relative;
            background: #ffffff;
            border: 1px solid #e4e9f0;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 6px 18px rgba(31, 51, 74, .07);
            transition: transform .16s ease, box-shadow .16s ease;
        }
        .report-card::before { display: none; }
        .report-card:active {
            transform: scale(.992);
            box-shadow: 0 5px 14px rgba(44, 62, 80, .10);
        }
        .report-card + .report-card { margin-top: 13px; }
        .report-card-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            padding: 16px 16px 12px;
            background: #ffffff;
            border-bottom: 1px solid #edf1f5;
        }
        .report-card-name {
            font-size: 15.5px;
            font-weight: 650;
            color: #223247;
            line-height: 1.28;
            letter-spacing: -.05px;
        }
        .report-card-id {
            display: inline-flex;
            align-items: center;
            margin-top: 7px;
            color: #596b7e;
            background: #f1f4f7;
            border: 1px solid #e0e6ed;
            border-radius: 999px;
            padding: 5px 9px;
            font-size: 11.5px;
            font-weight: 600;
            line-height: 1.2;
        }
        .report-card-status {
            display: flex;
            flex-direction: column;
            gap: 7px;
            align-items: flex-end;
            flex: 0 0 auto;
        }
        .report-card-body {
            padding: 0;
            background: #ffffff;
        }
        .report-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding: 13px 16px;
            border-bottom: 1px solid #eef1f4;
        }
        .report-row:last-child { border-bottom: 0; }
        .report-row:nth-child(even) { background: #ffffff; }
        .report-row.money-row {
            background: #ffffff;
        }
        .report-info-label {
            color: #314258;
            font-size: 12.5px;
            font-weight: 600;
            text-transform: none;
            letter-spacing: 0;
            line-height: 1.35;
            flex: 0 0 44%;
        }
        .report-info-value {
            color: #263241;
            font-size: 13.2px;
            font-weight: 400;
            line-height: 1.35;
            text-align: right;
            max-width: 56%;
            word-break: break-word;
        }
        .report-info-value.money {
            color: #1f2937;
            font-size: 13.6px;
            font-weight: 700;
            white-space: nowrap !important;
        }

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 10px;
            margin-top: 24px;
            margin-bottom: 40px;
            flex-wrap: wrap;
        }
        .pagination a,
        .pagination span {
            min-width: 42px;
            height: 42px;
            padding: 0 13px;
            background-color: white;
            color: var(--dark);
            border: 1px solid var(--light-gray);
            border-radius: 6px;
            cursor: pointer;
            transition: all .2s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            font-weight: 700;
        }
        .pagination a:hover {
            background-color: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        .pagination .active {
            background-color: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        .pagination .disabled {
            opacity: .55;
            cursor: not-allowed;
        }
        @media (max-width: 1280px) {
            .container { padding-left: 18px; padding-right: 18px; }
            .modern-table thead th { font-size: 8.5px; padding: 9px 3px; }
            .modern-table td { font-size: 9.8px; padding: 10px 3px; }
            .modern-table td:nth-child(10),
            .modern-table td:nth-child(14) { font-size: 9.8px; }
            .badge { font-size: 8.2px; padding: 4px 5px; }
            .id-pill { font-size: 9px; padding: 4px 5px; }
        }
        @media (max-width: 1100px) {
            .filter-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .filter-actions { align-self: stretch; }
            .filter-actions .btn { flex: 1; }
            .stats-cards { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        }
        @media (max-width: 900px) {
            .modern-table thead th { font-size: 8px; padding: 8px 2px; }
            .modern-table td { font-size: 9px; padding: 9px 2px; }
            .modern-table td:nth-child(10),
            .modern-table td:nth-child(14) { font-size: 9px; }
            .badge { font-size: 7.8px; padding: 4px 4px; }
            .id-pill { font-size: 8.4px; padding: 4px 4px; }
        }
        @media (max-width: 700px) {
            .header { padding: 13px 14px; flex-wrap: wrap; }
            .header h1 { font-size: 17px; }
            .header-actions { width: 100%; justify-content: flex-end; }
            .container { padding: 16px 12px; }
            .page-title h2 { font-size: 21px; }
            .filter-grid { grid-template-columns: 1fr; gap: 10px; }
            .period-selects { grid-template-columns: 1fr 1fr; }
            input, select { min-height: 44px; border-radius: 12px; }
            .filter-actions { width: 100%; }
            .filter-actions .btn { flex: 1; }
            .stats-cards { grid-template-columns: 1fr; gap: 10px; margin-bottom: 20px; }
            .stat-card { min-height: 74px; padding: 14px; }
            .stat-card .icon { width: 46px; height: 46px; flex-basis: 46px; font-size: 20px; }
            .stat-card h3 { font-size: 20px; }
            .table-header { align-items: stretch; gap: 12px; }
            .table-header h2 { font-size: 18px; }
            .table-actions { justify-content: stretch; width: 100%; gap: 8px; }
            .table-actions .btn { flex: 1 1 calc(50% - 8px); padding-left: 9px; padding-right: 9px; }
            .rows-control { flex: 1 1 100%; display: grid; grid-template-columns: auto 1fr; align-items: center; }
            .rows-control select { width: 100%; }
            .table-wrap { display: none; }
            .mobile-report-list { display: block; }
            .page-title p { font-size: 12.5px; line-height: 1.45; }
            label { color: #31485f; font-size: 12.5px; }
            input, select {
                border-color: #d8e5f1;
                background-color: #fff;
                color: #1f2937;
                font-weight: 650;
                box-shadow: 0 4px 12px rgba(44,62,80,.05);
            }
            input::placeholder { color: #9aa8b6; font-weight: 500; }
            .filter-actions .btn,
            .table-actions .btn {
                border-radius: 12px;
                min-height: 46px;
                font-size: 13.2px;
                box-shadow: 0 6px 15px rgba(44,62,80,.08);
            }
            .stat-card {
                border: 1px solid #e4edf7;
                box-shadow: 0 8px 20px rgba(44,62,80,.07);
            }
            .stat-card p { color: #63748a; }
            .badge {
                font-size: 10px;
                padding: 5px 8px;
                box-shadow: 0 2px 8px rgba(0,0,0,.08);
            }
            .pagination { gap: 7px; margin-top: 18px; }
            .pagination a, .pagination span { min-width: 38px; height: 38px; }
        }

        @media (max-width: 700px) {
            .report-card { border-radius: 14px; box-shadow: 0 5px 14px rgba(31, 51, 74, .07); }
            .report-card-name { font-weight: 650; }
            .report-card-head .badge { font-weight: 600; }
            .report-info-label { font-weight: 600; color: #314258; }
            .report-info-value { font-weight: 400; color: #263241; }
            .report-info-value.money { font-weight: 700; }
        }

        @media (max-width: 380px) {
            .report-card { border-radius: 14px; }
            .report-card-head { padding: 16px 14px 12px; }
            .report-row { padding: 11px 14px; gap: 10px; }
            .report-info-label { flex-basis: 43%; font-size: 11px; }
            .report-info-value { max-width: 57%; font-size: 13px; }
            .period-selects { grid-template-columns: 1fr; }
        }

        /* TAB NAVIGATION */
        .report-nav-tabs {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 22px;
            border-bottom: 2px solid #e2e8f0;
            padding-bottom: 2px;
            flex-wrap: wrap;
        }
        .report-nav-tab {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 11px 20px;
            background: #ffffff;
            color: #4a5568;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            border-radius: 9px 9px 0 0;
            border: 1px solid #e2e8f0;
            border-bottom: none;
            transition: all .2s ease;
            position: relative;
            bottom: -2px;
        }
        .report-nav-tab:hover {
            color: var(--primary);
            background: #f8fafc;
        }
        .report-nav-tab.active {
            color: #ffffff;
            background: var(--primary);
            border-color: var(--primary);
            box-shadow: 0 4px 12px rgba(52, 152, 219, .25);
        }

        /* Ringkasan kas: tiga angka utama agar fokus dan seimbang */
        .stats-cards-3 {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 24px;
        }
        .stat-card-sm {
            background: #ffffff;
            padding: 16px 14px;
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0,0,0,.05);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            border-left: 4px solid var(--primary);
            transition: transform .15s ease, box-shadow .15s ease;
            min-height: 86px;
        }
        .stat-card-sm:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(0,0,0,.08);
        }
        .stat-card-sm.border-primary { border-left-color: var(--primary); }
        .stat-card-sm.border-success { border-left-color: var(--success); }
        .stat-card-sm.border-danger { border-left-color: var(--danger); }
        .stat-card-sm.border-purple { border-left-color: var(--purple); }
        .stat-card-sm.border-warning { border-left-color: var(--warning); }
        .stat-card-sm h4 {
            margin: 0;
            font-size: 18px;
            font-weight: 800;
            color: var(--secondary);
            line-height: 1.25;
            text-align: center;
            word-break: break-word;
        }
        .stat-card-sm p {
            margin: 6px 0 0;
            font-size: 11.5px;
            font-weight: 600;
            color: var(--gray);
            line-height: 1.25;
            text-align: center;
        }
        @media (max-width: 900px) {
            .stats-cards-3 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 560px) {
            .stats-cards-3 { grid-template-columns: 1fr; }
        }

        /* BREAKDOWN CARDS */
        .breakdown-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
            margin-bottom: 26px;
        }
        .breakdown-card {
            background: #ffffff;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px rgba(0,0,0,.05);
            border: 1px solid #edf2f7;
        }
        .breakdown-card-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-bottom: 12px;
            border-bottom: 1px solid #edf2f7;
            margin-bottom: 14px;
        }
        .breakdown-card-head h3 {
            margin: 0;
            font-size: 16px;
            color: var(--secondary);
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .breakdown-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .breakdown-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 13px;
        }
        .breakdown-item:last-child {
            border-bottom: none;
        }
        .breakdown-label {
            color: #475569;
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 500;
        }
        .breakdown-val {
            font-weight: 700;
            color: var(--dark);
        }
        .breakdown-total {
            margin-top: 14px;
            padding: 12px 14px;
            background: #f8fafc;
            border-radius: 8px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 800;
            font-size: 14.5px;
            color: var(--secondary);
            border: 1px dashed #cbd5e1;
        }

        /* BAGI HASIL FLOW STEP BAR */
        .flow-steps {
            background: #ffffff;
            border-radius: 12px;
            padding: 20px 24px;
            box-shadow: 0 4px 12px rgba(0,0,0,.05);
            border: 1px solid #edf2f7;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 24px;
            flex-wrap: wrap;
        }
        .flow-step-box {
            flex: 1;
            min-width: 190px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 9px;
            padding: 14px 16px;
            text-align: center;
        }
        .flow-step-box.highlight {
            background: #f0fdf4;
            border-color: #86efac;
        }
        .flow-step-title {
            font-size: 12px;
            font-weight: 700;
            color: var(--gray);
            text-transform: uppercase;
            letter-spacing: .5px;
            margin-bottom: 6px;
        }
        .flow-step-val {
            font-size: 19px;
            font-weight: 800;
            color: var(--secondary);
        }
        .flow-step-box.highlight .flow-step-val {
            color: #15803d;
        }
        .flow-arrow {
            font-size: 20px;
            color: #94a3b8;
            flex-shrink: 0;
        }

        /* SECTION BAR & BUTTONS */
        .section-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
            flex-wrap: wrap;
            gap: 10px;
        }
        .section-bar h2 {
            margin: 0;
            font-size: 19px;
            color: var(--secondary);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .section-bar-actions {
            display: flex;
            gap: 8px;
            align-items: center;
            flex-wrap: wrap;
        }

        /* CUSTOM MODAL */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(15, 23, 42, .6);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            padding: 16px;
            backdrop-filter: blur(2px);
        }
        .modal-overlay.open {
            display: flex;
        }
        .modal-card {
            background: #ffffff;
            border-radius: 14px;
            width: 100%;
            max-width: 580px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 40px rgba(0,0,0,.25);
            animation: modalFadeIn .2s ease-out;
        }
        .proof-modal-card {
            width: min(100%, 1000px);
            height: min(88vh, 820px);
            max-width: 1000px;
            max-height: 88vh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }
        .proof-modal-body {
            padding: 0;
            flex: 1;
            min-height: 0;
            background: #f1f5f9;
        }
        .proof-modal-body iframe {
            display: block;
            width: 100%;
            height: 100%;
            border: 0;
            background: #fff;
        }
        @keyframes modalFadeIn {
            from { opacity: 0; transform: scale(.95); }
            to { opacity: 1; transform: scale(1); }
        }
        .modal-card-head {
            padding: 16px 22px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: #f8fafc;
            border-radius: 14px 14px 0 0;
        }
        .modal-card-head h3 {
            margin: 0;
            font-size: 17px;
            color: var(--secondary);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .modal-card-close {
            background: transparent;
            border: 0;
            font-size: 20px;
            color: var(--gray);
            cursor: pointer;
            padding: 4px;
            line-height: 1;
        }
        .modal-card-close:hover {
            color: var(--danger);
        }
        .modal-card-body {
            padding: 20px 22px;
        }
        .modal-card-foot {
            padding: 14px 22px;
            border-top: 1px solid #e2e8f0;
            background: #f8fafc;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            border-radius: 0 0 14px 14px;
        }
        .form-row {
            margin-bottom: 14px;
        }
        .form-row label {
            display: block;
            margin-bottom: 6px;
            font-weight: 700;
            font-size: 12.5px;
            color: #334155;
        }
        .form-row input,
        .form-row select,
        .form-row textarea {
            width: 100%;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 9px 12px;
            font-size: 13.5px;
            color: var(--dark);
        }
        .form-row textarea {
            min-height: 70px;
            resize: vertical;
        }
        .form-row-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        @media (max-width: 900px) {
            .breakdown-grid { grid-template-columns: 1fr; }
            .flow-steps { flex-direction: column; align-items: stretch; }
            .flow-arrow { transform: rotate(90deg); margin: 6px auto; }
        }
        #filterForm .filter-grid > div,
        #filterForm :is(input, select) { min-width: 0; max-width: 100%; }
        #filterForm .filter-actions { flex-wrap: wrap; white-space: normal; }
        @media (max-width: 800px) {
            #filterForm .filter-grid {
                grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr));
                gap: 10px 8px;
            }
            #filterForm .filter-grid > :first-child,
            #filterForm .customer-search,
            #filterForm .filter-actions { grid-column: 1 / -1; }
            #filterForm .period-selects { grid-template-columns: minmax(0, 1fr); gap: 5px; }
            #filterForm .filter-actions .btn { flex: 1 1 8rem; }
        }
        @media (min-width: 490px) and (max-width: 800px) {
            #filterForm .filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            #filterForm .period-selects { grid-template-columns: minmax(0, 1fr) 5.75rem; }
        }
        @media (max-width: 700px) {
            .header { padding: 9px 12px; gap: 8px; }
            .header h1 { font-size: 16px; }
            .header-actions { gap: 8px; }
            .header-actions .nav-btn { flex: 1; justify-content: center; min-height: 40px; }
            .container { padding: 12px; }
            .container > .page-title { display: none; }
            .report-nav-tabs {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                align-items: stretch;
                gap: 5px;
                margin-bottom: 14px;
                border: 0;
                padding: 0;
            }
            .report-nav-tab {
                bottom: 0;
                flex-direction: column;
                justify-content: center;
                gap: 5px;
                padding: 8px 3px;
                border-radius: 9px;
                border-bottom: 1px solid #e2e8f0;
                font-size: 12px;
                line-height: 1.25;
                text-align: center;
                text-wrap: balance;
                overflow-wrap: anywhere;
            }
            .report-nav-tab i { font-size: 15px; }
            #filterForm :is(input, select) {
                min-width: 0;
                min-height: 42px;
                padding: 8px;
                font-size: 13px;
                border-radius: 9px;
            }
            #filterForm label { margin-bottom: 4px; }
            #filterForm .filter-actions { display: flex; gap: 8px; }
        }
        .stats-cards.profit-summary {
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 17rem), 1fr));
        }
        @media (max-width: 900px) {
            .flow-steps { padding: 8px; gap: 5px; margin-bottom: 12px; }
            .flow-arrow { display: none; }
            .flow-step-box {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 4px 8px;
                min-width: 0;
                padding: 8px;
                text-align: left;
            }
            .flow-step-title {
                flex: 1 1 115px;
                margin: 0;
                text-transform: none;
                letter-spacing: normal;
            }
            .flow-step-val { margin-left: auto; font-size: 15px; }
            .stats-cards, .stats-cards-3 { gap: 8px; margin-bottom: 14px; }
            .stat-card, .stat-card-sm { min-width: 0; padding: 10px; min-height: 0; gap: 8px; }
            .stat-card .icon { width: 32px; height: 32px; flex-basis: 32px; font-size: 15px; }
            .stat-card h3, .stat-card-sm h4 {
                font-size: 16px;
                word-break: normal;
                font-variant-numeric: tabular-nums;
            }
            .stat-card p { font-size: 12px; line-height: 1.25; }
            .stats-cards:not(.profit-summary) { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .section-bar-actions {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                width: 100%;
                align-items: stretch;
            }
            .section-bar-actions .btn, .table-actions .btn {
                white-space: normal;
                text-align: center;
                padding: 7px 5px;
                min-height: 42px;
                font-size: 12px;
                gap: 5px;
                overflow-wrap: anywhere;
            }
            .section-bar-actions .btn:last-child:nth-child(odd) { grid-column: 1 / -1; }
        }
        @media (max-width: 600px) {
            .stats-cards.profit-summary { grid-template-columns: minmax(0, 1fr); }
            .stats-cards:not(.profit-summary) .stat-card:nth-child(n+5) { grid-column: 1 / -1; }
            .stat-card > div:last-child { min-width: 0; }
            .stat-card h3 { font-size: clamp(14px, 4.5vw, 17px); }
            .stat-card-sm h4 { margin: 0; }
            .section-bar h2 { font-size: 16px; }
            .table-actions .btn { flex: 1 1 calc(50% - 5px); min-width: 0; }
        }
        @media (max-width: 340px) {
            .stat-card { gap: 5px; padding: 8px; }
            .stat-card .icon { width: 26px; height: 26px; flex-basis: 26px; font-size: 13px; }
            .stat-card p { font-size: 11px; }
        }
        @media (max-width: 900px) {
            .profit-report .flow-step-val,
            .profit-report .profit-summary h3 {
                font-size: 15px;
                font-weight: 700;
                line-height: 1.3;
                font-variant-numeric: tabular-nums;
            }
            .profit-report .flow-step-title,
            .profit-report .profit-summary p,
            .profit-report .table-header .muted {
                font-size: 12px;
                font-weight: 500;
                line-height: 1.4;
            }
            .profit-report .section-bar h2,
            .profit-report .table-header h2 {
                font-size: 16px;
                font-weight: 700;
                line-height: 1.35;
            }
        }
    </style>
</head>
<body class="<?= $activeTab === 'bagihasil' ? 'profit-report' : ''; ?>">
    <div class="header">
        <h1><i class="fas fa-file-invoice-dollar"></i> Laporan Billing SAMIRAN</h1>
        <div class="header-actions">
            <a href="dashboard_billing_samiran.php" class="nav-btn btn-dashboard"><i class="fas fa-arrow-left"></i> Dashboard</a>
            <a href="logout.php" class="nav-btn btn-logout"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </div>
    </div>

    <div class="container">
        <div class="page-title">
            <div>
                <h2>Laporan Billing SAMIRAN</h2>
            </div>
        </div>

        <!-- NAVIGASI TAB UTAMA -->
        <div class="report-nav-tabs">
            <a href="<?= htmlspecialchars($tabUrl('billing')); ?>" class="report-nav-tab <?= $activeTab === 'billing' ? 'active' : ''; ?>">
                <i class="fas fa-file-invoice-dollar"></i> Laporan Billing
            </a>
            <a href="<?= htmlspecialchars($tabUrl('keuangan')); ?>" class="report-nav-tab <?= $activeTab === 'keuangan' ? 'active' : ''; ?>">
                <i class="fas fa-wallet"></i> Rekapitulasi Keuangan
            </a>
            <a href="<?= htmlspecialchars($tabUrl('bagihasil')); ?>" class="report-nav-tab <?= $activeTab === 'bagihasil' ? 'active' : ''; ?>">
                <i class="fas fa-hand-holding-usd"></i> Bagi Hasil Internal
            </a>
        </div>

        <div class="filter-panel">
            <form method="get" id="filterForm">
                <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab); ?>">
                <input type="hidden" name="page" value="1">
                <?php if ($activeTab === 'bagihasil'): ?>
                    <input type="hidden" name="filter_diterapkan" value="1">
                <?php endif; ?>
                <div class="filter-grid">
                    <div>
                        <label for="filter_mode">Filter Berdasarkan</label>
                        <select id="filter_mode" name="filter_mode">
                            <option value="periode" <?= $filterMode === 'periode' ? 'selected' : ''; ?>>Periode Bulan</option>
                            <option value="tanggal_bayar" <?= $filterMode === 'tanggal_bayar' ? 'selected' : ''; ?>>Tanggal Bayar</option>
                        </select>
                    </div>
                    <div data-filter-group="periode" class="<?= $filterMode === 'periode' ? '' : 'filter-field-hidden'; ?>">
                        <label for="bulan_awal">Dari Periode</label>
                        <div class="period-selects">
                            <select id="bulan_awal" name="bulan_awal" aria-label="Pilih bulan awal">
                                <?php foreach ($bulanOptions as $bulanValue => $bulanName): ?>
                                    <option value="<?= sprintf('%02d', (int) $bulanValue); ?>" <?= (int) $selectedBulanAwal === (int) $bulanValue ? 'selected' : ''; ?>><?= htmlspecialchars($bulanName); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="number" id="tahun_awal" name="tahun_awal" aria-label="Pilih tahun awal" min="1000" max="9998" step="1" value="<?= (int) $selectedTahunAwal; ?>">
                        </div>
                    </div>
                    <div data-filter-group="periode" class="<?= $filterMode === 'periode' ? '' : 'filter-field-hidden'; ?>">
                        <label for="bulan_akhir">Sampai Periode</label>
                        <div class="period-selects">
                            <select id="bulan_akhir" name="bulan_akhir" aria-label="Pilih bulan akhir">
                                <?php foreach ($bulanOptions as $bulanValue => $bulanName): ?>
                                    <option value="<?= sprintf('%02d', (int) $bulanValue); ?>" <?= (int) $selectedBulanAkhir === (int) $bulanValue ? 'selected' : ''; ?>><?= htmlspecialchars($bulanName); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <input type="number" id="tahun_akhir" name="tahun_akhir" aria-label="Pilih tahun akhir" min="1000" max="9998" step="1" value="<?= (int) $selectedTahunAkhir; ?>">
                        </div>
                    </div>
                    <div data-filter-group="tanggal_bayar" class="<?= $filterMode === 'tanggal_bayar' ? '' : 'filter-field-hidden'; ?>">
                        <label for="tanggal_awal">Dari Tanggal Bayar</label>
                        <input type="date" id="tanggal_awal" name="tanggal_awal" value="<?= htmlspecialchars($tanggalAwal); ?>">
                    </div>
                    <div data-filter-group="tanggal_bayar" class="<?= $filterMode === 'tanggal_bayar' ? '' : 'filter-field-hidden'; ?>">
                        <label for="tanggal_akhir">Sampai Tanggal Bayar</label>
                        <input type="date" id="tanggal_akhir" name="tanggal_akhir" value="<?= htmlspecialchars($tanggalAkhir); ?>">
                    </div>

                    <?php if ($activeTab === 'billing'): ?>
                        <div>
                            <label for="status_bayar">Status Bayar</label>
                            <select id="status_bayar" name="status_bayar">
                                <option value="all" <?= $statusBayar === 'all' ? 'selected' : ''; ?>>Semua</option>
                                <option value="Lunas" <?= $statusBayar === 'Lunas' ? 'selected' : ''; ?>>Lunas</option>
                                <option value="Belum Bayar" <?= $statusBayar === 'Belum Bayar' ? 'selected' : ''; ?>>Belum Bayar</option>
                                <option value="Kurang Bayar" <?= $statusBayar === 'Kurang Bayar' ? 'selected' : ''; ?>>Kurang Bayar</option>
                            </select>
                        </div>
                        <div>
                            <label for="status_pelanggan">Status Pelanggan</label>
                            <select id="status_pelanggan" name="status_pelanggan">
                                <option value="all" <?= $statusPelanggan === 'all' ? 'selected' : ''; ?>>Semua</option>
                                <option value="Aktif" <?= $statusPelanggan === 'Aktif' ? 'selected' : ''; ?>>Aktif</option>
                                <option value="Tidak Aktif" <?= $statusPelanggan === 'Tidak Aktif' ? 'selected' : ''; ?>>Tidak Aktif</option>
                            </select>
                        </div>

                        <div class="customer-search">
                            <label for="search">Cari Pelanggan</label>
                            <input type="text" id="search" name="search" value="<?= htmlspecialchars($search); ?>" placeholder="Nama / ID / alamat / paket">
                        </div>
                    <?php endif; ?>

                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Tampilkan</button>
                        <a class="btn btn-muted" href="laporan_samiran.php?tab=<?= htmlspecialchars($activeTab); ?>"><i class="fas fa-sync-alt"></i> Reset</a>
                    </div>
                </div>
            </form>
        </div>

        <?php if ($activeTab === 'bagihasil' && $filterMode === 'tanggal_bayar'): ?>
            <div class="muted" style="margin:-8px 0 16px; font-size:12px; line-height:1.5;">
                Filter Tanggal Bayar hanya menampilkan simulasi penerimaan pada tanggal tersebut. Untuk menyimpan snapshot atau mencatat pembayaran bagi hasil, pilih <strong>Periode Bulan</strong>.
            </div>
        <?php endif; ?>

        <?php if ($isRentangTidakValid): ?>
            <div style="background:#fff3cd; color:#856404; border:1px solid #ffeeba; border-left:4px solid #f39c12; padding:14px 18px; border-radius:8px; margin-bottom:20px; display:flex; align-items:center; gap:12px; font-size:14px;">
                <i class="fas fa-exclamation-triangle" style="font-size:22px; color:#d97706; flex-shrink:0;"></i>
                <div>
                    <strong>Rentang Periode Tidak Valid:</strong>
                    Periode awal (<strong><?= htmlspecialchars($filterMode === 'tanggal_bayar' ? $tanggalAwalLabel : salamBulananIndonesia($periodeAwal . '-01', false)); ?></strong>) lebih besar dari periode akhir (<strong><?= htmlspecialchars($filterMode === 'tanggal_bayar' ? $tanggalAkhirLabel : salamBulananIndonesia($periodeAkhir . '-01', false)); ?></strong>). Data tidak ditemukan. Silakan sesuaikan kembali pilihan Dari Periode dan Sampai Periode.
                </div>
            </div>
        <?php endif; ?>

        <?php if ($activeTab === 'billing'): ?>
            <div class="stats-cards billing-summary-cards">
                <div class="stat-card"><div class="icon bg-primary"><i class="fas fa-users"></i></div><div><h3><?= $totalPelanggan; ?></h3><p>Total data</p></div></div>
                <div class="stat-card"><div class="icon bg-success"><i class="fas fa-check-circle"></i></div><div><h3><?= $totalLunas; ?></h3><p>Lunas</p></div></div>
                <div class="stat-card"><div class="icon bg-danger"><i class="fas fa-clock"></i></div><div><h3><?= $totalBelumLunas; ?></h3><p>Belum Bayar</p></div></div>
                <div class="stat-card"><div class="icon bg-partial"><i class="fas fa-coins"></i></div><div><h3><?= count(array_filter($rows, fn($r)=>$r['status_bayar']==='Kurang Bayar')) ?></h3><p>Kurang Bayar</p></div></div>
                <div class="stat-card"><div class="icon bg-purple"><i class="fas fa-money-bill-wave"></i></div><div><h3><?= $filterMode === 'tanggal_bayar' ? count($rows) : salamRupiah($totalTagihan); ?></h3><p><?= $filterMode === 'tanggal_bayar' ? 'Jumlah transaksi diterima' : 'Total tagihan periode' ?></p></div></div>
                <div class="stat-card"><div class="icon bg-warning"><i class="fas fa-receipt"></i></div><div><h3><?= salamRupiah($totalDibayar); ?></h3><p><?= $filterMode === 'tanggal_bayar' ? 'Total uang diterima pada tanggal terpilih' : 'Total dibayar untuk tagihan periode terpilih' ?></p></div></div>
            </div>

            <div class="table-section">
                <div class="table-header">
                    <div>
                        <h2><i class="fas fa-list-ul"></i> Detail Laporan <?= htmlspecialchars($periodeLabel); ?></h2>
                    </div>
                    <div class="table-actions">
                        <form method="get" class="rows-control">
                            <input type="hidden" name="tab" value="billing">
                            <input type="hidden" name="filter_mode" value="<?= htmlspecialchars($filterMode); ?>">
                            <input type="hidden" name="bulan_awal" value="<?= htmlspecialchars($selectedBulanAwal); ?>">
                            <input type="hidden" name="tahun_awal" value="<?= htmlspecialchars((string) $selectedTahunAwal); ?>">
                            <input type="hidden" name="bulan_akhir" value="<?= htmlspecialchars($selectedBulanAkhir); ?>">
                            <input type="hidden" name="tahun_akhir" value="<?= htmlspecialchars((string) $selectedTahunAkhir); ?>">
                            <input type="hidden" name="tanggal_awal" value="<?= htmlspecialchars($tanggalAwal); ?>">
                            <input type="hidden" name="tanggal_akhir" value="<?= htmlspecialchars($tanggalAkhir); ?>">
                            <input type="hidden" name="status_bayar" value="<?= htmlspecialchars($statusBayar); ?>">
                            <input type="hidden" name="status_pelanggan" value="<?= htmlspecialchars($statusPelanggan); ?>">
                            <input type="hidden" name="alamat" value="<?= htmlspecialchars($alamatFilter); ?>">
                            <input type="hidden" name="search" value="<?= htmlspecialchars($search); ?>">
                            <input type="hidden" name="page" value="1">
                            <label for="per_page">Tampilkan</label>
                            <select id="per_page" name="per_page" onchange="this.form.submit()">
                                <option value="10" <?= $perPage === 10 ? 'selected' : ''; ?>>10</option>
                                <option value="25" <?= $perPage === 25 ? 'selected' : ''; ?>>25</option>
                                <option value="50" <?= $perPage === 50 ? 'selected' : ''; ?>>50</option>
                                <option value="100" <?= $perPage === 100 ? 'selected' : ''; ?>>100</option>
                                <option value="all" <?= $perPage === 'all' ? 'selected' : ''; ?>>Semua</option>
                            </select>
                        </form>
                        <a class="btn btn-excel" href="export_laporan_samiran.php?format=excel&<?= htmlspecialchars($exportQuery); ?>"><i class="fas fa-file-excel"></i> Excel Keuangan</a>
                        <a class="btn btn-pdf" target="_blank" href="export_laporan_samiran.php?format=pdf&<?= htmlspecialchars($exportQuery); ?>"><i class="fas fa-file-pdf"></i> PDF Keuangan</a>
                        <a class="btn btn-excel" href="export_data_pelanggan_samiran.php?format=excel&<?= htmlspecialchars($exportQuery); ?>"><i class="fas fa-address-book"></i> Excel Data Lengkap</a>
                        <a class="btn btn-pdf" target="_blank" href="export_data_pelanggan_samiran.php?format=pdf&<?= htmlspecialchars($exportQuery); ?>"><i class="fas fa-file-pdf"></i> PDF Data Lengkap</a>
                    </div>
                </div>

                <div class="table-wrap">
                    <table class="modern-table">
                        <colgroup>
                            <col class="col-no">
                            <col class="col-id">
                            <col class="col-kode">
                            <col class="col-nama">
                            <col class="col-alamat">
                            <col class="col-wa">
                            <col class="col-paket">
                            <col class="col-periode">
                            <col class="col-masa">
                            <col class="col-tarif">
                            <col class="col-status-bayar">
                            <col class="col-status-pelanggan">
                            <col class="col-tanggal">
                            <col class="col-dibayar">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>ID<br>Pelanggan</th>
                                <th>Kode</th>
                                <th>Nama</th>
                                <th>Wilayah</th>
                                <th>No.<br>WhatsApp</th>
                                <th>Paket</th>
                                <th>Periode</th>
                                <th>Masa<br>Aktif</th>
                                <th>Tarif</th>
                                <th>Status<br>Bayar</th>
                                <th>Status<br>Pelanggan</th>
                                <th>Tanggal<br>Bayar</th>
                                <th>Nominal<br>Dibayar</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$pagedRows): ?>
                                <tr>
                                    <td colspan="14" class="empty-state">
                                        <i class="fas fa-search" style="font-size:28px; margin-bottom:10px; display:block; color:#cbd5e1;"></i>
                                        <div style="font-size:15px; font-weight:700; color:var(--dark);">Data Tidak Ditemukan</div>
                                        <div style="font-size:13px; color:var(--gray); margin-top:4px;">
                                            <?= $isRentangTidakValid ? 'Rentang periode tidak valid. Silakan sesuaikan Dari Periode dan Sampai Periode.' : 'Tidak ada data billing pelanggan untuk periode ' . htmlspecialchars($periodeLabel) . '.'; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php $no = $startNo; foreach ($pagedRows as $row): ?>
                                    <tr>
                                        <td><?= $no++; ?></td>
                                        <td><span class="id-pill"><?= htmlspecialchars($row['id_pelanggan'] ?: '-'); ?></span></td>
                                        <td><?= htmlspecialchars($row['kode_pelanggan'] ?: '-'); ?></td>
                                        <td><span class="name-cell"><?= htmlspecialchars($row['nama']); ?></span></td>
                                        <td><?= htmlspecialchars(salamNamaWilayahDariAlamat($row['alamat'] ?? '')); ?></td>
                                        <td><?= htmlspecialchars($row['nomor_pelanggan'] ?: '-'); ?></td>
                                        <td><?= htmlspecialchars($row['paket']); ?></td>
                                        <td><?= htmlspecialchars(salamBulananIndonesia($row['waktu'] ?? null, false)); ?></td>
                                        <td><?= htmlspecialchars(salamBulananIndonesia($row['langganan_selesai'] ?? null, true)); ?></td>
                                        <td><span class="money"><?= htmlspecialchars(salamRupiah($row['tarif_langganan'] ?? 0)); ?></span></td>
                                        <td><span class="badge <?= ($row['status_bayar'] ?? '') === 'Lunas' ? 'badge-success' : ($row['status_bayar'] === 'Kurang Bayar' ? 'badge-partial' : 'badge-danger'); ?>"><?= htmlspecialchars($row['status_bayar'] ?? '-'); ?></span><?php if ($row['status_bayar']==='Kurang Bayar'): ?><small> Sisa <?= salamRupiah($row['sisa']) ?></small><?php endif; ?></td>
                                        <td><span class="badge <?= ($row['status_pelanggan'] ?? '') === 'Aktif' ? 'badge-success' : 'badge-muted'; ?>"><?= htmlspecialchars($row['status_pelanggan'] ?? '-'); ?></span></td>
                                        <td><?= htmlspecialchars(salamBulananIndonesia($row['tanggal_bayar'] ?? null, true)); ?></td>
                                        <td><span class="money"><?= htmlspecialchars(salamRupiah($row['nominal_dibayar'] ?? 0)); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="mobile-report-list">
                    <?php if (!$pagedRows): ?>
                        <div class="report-card empty-state">
                            <i class="fas fa-search" style="font-size:24px; margin-bottom:8px; display:block; color:#cbd5e1;"></i>
                            <div style="font-size:14px; font-weight:700; color:var(--dark);">Data Tidak Ditemukan</div>
                            <div style="font-size:12px; color:var(--gray); margin-top:4px;">
                                <?= $isRentangTidakValid ? 'Rentang periode tidak valid.' : 'Tidak ada data billing pelanggan untuk periode ' . htmlspecialchars($periodeLabel) . '.'; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <?php $mobileNo = $startNo; foreach ($pagedRows as $row): ?>
                            <div class="report-card">
                                <div class="report-card-head">
                                    <div>
                                        <div class="report-card-name"><?= $mobileNo++; ?>. <?= htmlspecialchars($row['nama']); ?></div>
                                        <span class="report-card-id"><?= htmlspecialchars($row['id_pelanggan'] ?: '-'); ?> / <?= htmlspecialchars($row['kode_pelanggan'] ?: '-'); ?></span>
                                    </div>
                                    <div class="report-card-status">
                                        <span class="badge <?= ($row['status_bayar'] ?? '') === 'Lunas' ? 'badge-success' : ($row['status_bayar'] === 'Kurang Bayar' ? 'badge-partial' : 'badge-danger'); ?>"><?= htmlspecialchars($row['status_bayar'] ?? '-'); ?></span><?php if ($row['status_bayar']==='Kurang Bayar'): ?><small> Sisa <?= salamRupiah($row['sisa']) ?></small><?php endif; ?>
                                        <span class="badge <?= ($row['status_pelanggan'] ?? '') === 'Aktif' ? 'badge-success' : 'badge-muted'; ?>"><?= htmlspecialchars($row['status_pelanggan'] ?? '-'); ?></span>
                                    </div>
                                </div>
                                <div class="report-card-body">
                                    <div class="report-row"><span class="report-info-label">Wilayah</span><span class="report-info-value"><?= htmlspecialchars(salamNamaWilayahDariAlamat($row['alamat'] ?? '')); ?></span></div>
                                    <div class="report-row"><span class="report-info-label">No. WhatsApp</span><span class="report-info-value"><?= htmlspecialchars($row['nomor_pelanggan'] ?: '-'); ?></span></div>
                                    <div class="report-row"><span class="report-info-label">Paket</span><span class="report-info-value"><?= htmlspecialchars($row['paket']); ?></span></div>
                                    <div class="report-row"><span class="report-info-label">Periode</span><span class="report-info-value"><?= htmlspecialchars(salamBulananIndonesia($row['waktu'] ?? null, false)); ?></span></div>
                                    <div class="report-row"><span class="report-info-label">Masa Aktif</span><span class="report-info-value"><?= htmlspecialchars(salamBulananIndonesia($row['langganan_selesai'] ?? null, true)); ?></span></div>
                                    <div class="report-row"><span class="report-info-label">Tanggal Bayar</span><span class="report-info-value"><?= htmlspecialchars(salamBulananIndonesia($row['tanggal_bayar'] ?? null, true)); ?></span></div>
                                    <div class="report-row money-row"><span class="report-info-label">Tarif</span><span class="report-info-value money"><?= htmlspecialchars(salamRupiah($row['tarif_langganan'] ?? 0)); ?></span></div>
                                    <div class="report-row money-row"><span class="report-info-label">Nominal Dibayar</span><span class="report-info-value money"><?= htmlspecialchars(salamRupiah($row['nominal_dibayar'] ?? 0)); ?></span></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <?php if ($perPage !== 'all' && $totalPages > 1): ?>
                    <div class="pagination">
                        <?php if ($currentPage > 1): ?>
                            <a href="<?= htmlspecialchars($pageUrl($currentPage - 1)); ?>"><i class="fas fa-chevron-left"></i></a>
                        <?php else: ?>
                            <span class="disabled"><i class="fas fa-chevron-left"></i></span>
                        <?php endif; ?>

                        <?php
                            $startPage = max(1, $currentPage - 2);
                            $endPage = min($totalPages, $currentPage + 2);
                            if ($startPage > 1) {
                                echo '<a href="' . htmlspecialchars($pageUrl(1)) . '">1</a>';
                                if ($startPage > 2) echo '<span class="disabled">...</span>';
                            }
                            for ($i = $startPage; $i <= $endPage; $i++) {
                                if ($i === $currentPage) {
                                    echo '<span class="active">' . $i . '</span>';
                                } else {
                                    echo '<a href="' . htmlspecialchars($pageUrl($i)) . '">' . $i . '</a>';
                                }
                            }
                            if ($endPage < $totalPages) {
                                if ($endPage < $totalPages - 1) echo '<span class="disabled">...</span>';
                                echo '<a href="' . htmlspecialchars($pageUrl($totalPages)) . '">' . $totalPages . '</a>';
                            }
                        ?>

                        <?php if ($currentPage < $totalPages): ?>
                            <a href="<?= htmlspecialchars($pageUrl($currentPage + 1)); ?>"><i class="fas fa-chevron-right"></i></a>
                        <?php else: ?>
                            <span class="disabled"><i class="fas fa-chevron-right"></i></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

        <?php elseif ($activeTab === 'keuangan'): ?>
            <!-- TAB 2: REKAPITULASI KEUANGAN -->
            <div class="section-bar">
                <div>
                    <h2><i class="fas fa-wallet" style="color:var(--primary);"></i> Rekapitulasi Keuangan & Arus Kas</h2>
                    <p style="margin:4px 0 0; color:var(--gray); font-size:13px;">
                        Ringkasan kas riil, pengelompokan sumber pemasukan, biaya operasional, dan saldo berjalan periode: <strong><?= htmlspecialchars($periodeLabel); ?></strong>
                    </p>
                </div>
                <div class="section-bar-actions">
                    <a class="btn btn-excel" href="export_laporan_samiran.php?format=excel&type=keuangan&<?= htmlspecialchars($exportQuery); ?>">
                        <i class="fas fa-file-excel"></i> Excel Rekap Keuangan
                    </a>
                    <a class="btn btn-pdf" target="_blank" href="export_laporan_samiran.php?format=pdf&type=keuangan&<?= htmlspecialchars($exportQuery); ?>">
                        <i class="fas fa-file-pdf"></i> PDF Rekap Keuangan
                    </a>
                </div>
            </div>

            <!-- 3 RINGKASAN KAS -->
            <div class="stats-cards-3">
                <div class="stat-card-sm border-success">
                    <h4><?= salamRupiah($ringkasanKeuangan['pemasukan']['total_aktual']); ?></h4>
                    <p>Total Pemasukan</p>
                </div>
                <div class="stat-card-sm border-danger">
                    <h4><?= salamRupiah($ringkasanKeuangan['pengeluaran']['total_aktual']); ?></h4>
                    <p>Total Pengeluaran</p>
                </div>
                <div class="stat-card-sm border-primary">
                    <h4><?= salamRupiah($ringkasanKeuangan['saldo_kas']); ?></h4>
                    <p>Saldo Kas Aktual</p>
                </div>
            </div>
            <div class="muted" style="margin:8px 2px 14px; font-size:12px;">
                <strong>Total Penyetoran menurut rumus Excel:</strong>
                <?= salamRupiah($ringkasanKeuangan['total_penyetoran_excel'] ?? 0); ?>
                <span>(Pendapatan Internet + Setoran Instalasi + WiFi Koin - Bagi Hasil Penarik - Operasional - Freelance; berbeda dari Saldo Kas Aktual.)</span>
            </div>
            <?php if (($ringkasanKeuangan['pemasukan']['instalasi_pelanggan_tercatat'] ?? 0) > 0
                && ($ringkasanKeuangan['pemasukan']['setoran_instalasi_kas'] ?? 0) > 0): ?>
                <div style="margin:0 0 14px; padding:10px 12px; border:1px solid #fcd34d; border-radius:8px; background:#fffbeb; color:#92400e; font-size:12px;">
                    Pembayaran instalasi pelanggan dan setoran instalasi di jurnal kas belum memiliki tautan transaksi yang memastikan keduanya berbeda atau merupakan setoran yang sama. Keduanya tetap ditampilkan; cocokkan sebelum memakai total ini sebagai saldo final.
                </div>
            <?php endif; ?>

            <!-- BREAKDOWN GRID -->
            <div class="breakdown-grid">
                <div class="breakdown-card">
                    <div class="breakdown-card-head">
                        <h3><i class="fas fa-arrow-circle-down" style="color:var(--success);"></i> Rincian Sumber Pemasukan Kas Riil</h3>
                        <span class="badge badge-success">Kas Masuk</span>
                    </div>
                    <ul class="breakdown-list">
                        <li class="breakdown-item">
                            <span class="breakdown-label"><i class="fas fa-wifi" style="color:var(--primary);"></i> Pembayaran Internet (termasuk cicilan)</span>
                            <span class="breakdown-val"><?= salamRupiah($ringkasanKeuangan['pemasukan']['internet']); ?></span>
                        </li>
                        <li class="breakdown-item">
                            <span class="breakdown-label"><i class="fas fa-tools" style="color:var(--warning);"></i> Pembayaran + Setoran Biaya Instalasi (gabungan)</span>
                            <span class="breakdown-val"><?= salamRupiah($ringkasanKeuangan['pemasukan']['instalasi']); ?></span>
                        </li>
                        <li class="breakdown-item">
                            <span class="breakdown-label"><i class="fas fa-coins" style="color:#d97706;"></i> Penyetoran WiFi Koin</span>
                            <span class="breakdown-val"><?= salamRupiah($ringkasanKeuangan['pemasukan']['wifi_koin']); ?></span>
                        </li>
                        <li class="breakdown-item">
                            <span class="breakdown-label"><i class="fas fa-plus-square" style="color:var(--success);"></i> Pemasukan Operasional Lainnya</span>
                            <span class="breakdown-val"><?= salamRupiah($ringkasanKeuangan['pemasukan']['lainnya']); ?></span>
                        </li>
                    </ul>
                    <div class="breakdown-total">
                        <span>Total Pemasukan Kas Aktual:</span>
                        <span style="color:var(--success);"><?= salamRupiah($ringkasanKeuangan['pemasukan']['total_aktual']); ?></span>
                    </div>
                </div>

                <div class="breakdown-card">
                    <div class="breakdown-card-head">
                        <h3><i class="fas fa-arrow-circle-up" style="color:var(--danger);"></i> Rincian Pengeluaran Kas Riil</h3>
                        <span class="badge badge-danger">Kas Keluar</span>
                    </div>
                    <ul class="breakdown-list">
                        <li class="breakdown-item">
                            <span class="breakdown-label"><i class="fas fa-cogs" style="color:var(--purple);"></i> Biaya Operasional Tercatat</span>
                            <span class="breakdown-val"><?= salamRupiah($ringkasanKeuangan['pengeluaran']['operasional']); ?></span>
                        </li>
                        <li class="breakdown-item">
                            <span class="breakdown-label"><i class="fas fa-handshake" style="color:var(--warning);"></i> Pembayaran Bagi Hasil (Penarik + Internal)</span>
                            <span class="breakdown-val"><?= salamRupiah($ringkasanKeuangan['pengeluaran']['bagi_hasil']); ?></span>
                        </li>
                        <li class="breakdown-item">
                            <span class="breakdown-label"><i class="fas fa-user-ninja" style="color:var(--primary);"></i> Upah Tenaga Freelance / Teknisi</span>
                            <span class="breakdown-val"><?= salamRupiah($ringkasanKeuangan['pengeluaran']['freelance']); ?></span>
                        </li>
                        <li class="breakdown-item">
                            <span class="breakdown-label"><i class="fas fa-minus-square" style="color:var(--danger);"></i> Pengeluaran Operasional Lainnya</span>
                            <span class="breakdown-val"><?= salamRupiah($ringkasanKeuangan['pengeluaran']['lainnya']); ?></span>
                        </li>
                    </ul>
                    <div class="breakdown-total">
                        <span>Total Pengeluaran Kas Aktual:</span>
                        <span style="color:var(--danger);"><?= salamRupiah($ringkasanKeuangan['pengeluaran']['total_aktual']); ?></span>
                    </div>
                </div>
            </div>

            <!-- JURNAL BUKU KAS -->
            <div class="table-section">
                <div class="table-header">
                    <div>
                        <h2><i class="fas fa-book"></i> Jurnal Transaksi Kas Operasional (<?= htmlspecialchars($periodeLabel); ?>)</h2>
                        <p class="muted">Catatan kas masuk dan keluar manual untuk periode yang dipilih.</p>
                    </div>
                    <div class="table-actions">
                        <button type="button" class="btn btn-primary" onclick="bukaModalCatatKas()">
                            <i class="fas fa-plus"></i> Tambah Transaksi Kas
                        </button>
                    </div>
                </div>

                <div class="table-wrap">
                    <table class="modern-table">
                        <thead>
                            <tr>
                                <th style="width:40px; text-align:center;">No</th>
                                <th style="width:105px;">Tanggal</th>
                                <th style="width:95px;">Jenis</th>
                                <th style="width:130px;">Kategori</th>
                                <th>Keterangan</th>
                                <th style="width:140px;">Sumber / Ref</th>
                                <th style="width:140px;">Pihak Terkait</th>
                                <th style="width:120px; text-align:right;">Nominal (Rp)</th>
                                <th style="width:70px; text-align:center;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($transaksiKasList)): ?>
                                <tr>
                                    <td colspan="9" class="empty-state">
                                        <i class="fas fa-inbox" style="font-size:28px; margin-bottom:8px; display:block; color:#cbd5e1;"></i>
                                        <div style="font-size:15px; font-weight:700; color:var(--dark);">Data Tidak Ditemukan</div>
                                        <div style="font-size:13px; color:var(--gray); margin-top:4px;">
                                            <?= $isRentangTidakValid ? 'Rentang periode tidak valid. Silakan sesuaikan Dari Periode dan Sampai Periode.' : 'Belum ada pencatatan kas manual untuk periode ' . htmlspecialchars($periodeLabel) . '. Klik <strong>Tambah Transaksi Kas</strong> untuk menambahkan.'; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php $kNo = 1; foreach ($transaksiKasList as $tx): ?>
                                    <tr>
                                        <td style="text-align:center;"><?= $kNo++; ?></td>
                                        <td><?= htmlspecialchars(salamBulananIndonesia($tx['tanggal_transaksi'], true)); ?></td>
                                        <td>
                                            <span class="badge <?= $tx['jenis_transaksi'] === 'pemasukan' ? 'badge-success' : 'badge-danger'; ?>">
                                                <?= $tx['jenis_transaksi'] === 'pemasukan' ? 'Pemasukan' : 'Pengeluaran'; ?>
                                            </span>
                                        </td>
                                        <td><strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', $tx['kategori']))); ?></strong></td>
                                        <td><?= htmlspecialchars($tx['keterangan'] ?: '-'); ?></td>
                                        <td><span class="id-pill"><?= htmlspecialchars($tx['sumber_transaksi'] ?: '-'); ?></span></td>
                                        <td><?= htmlspecialchars($tx['penerima_pembayar'] ?: '-'); ?></td>
                                        <td style="text-align:right; font-weight:800; color:<?= $tx['jenis_transaksi'] === 'pemasukan' ? 'var(--success)' : 'var(--danger)'; ?>;">
                                            <?= ($tx['jenis_transaksi'] === 'pemasukan' ? '+ ' : '- ') . salamRupiah($tx['nominal']); ?>
                                        </td>
                                        <td style="text-align:center;">
                                            <button type="button" class="btn btn-muted" style="padding:4px 8px; min-height:auto; color:var(--danger);" title="Hapus Transaksi" onclick="hapusTransaksiKas(<?= (int)$tx['id']; ?>)">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($activeTab === 'bagihasil'): ?>
            <!-- TAB 3: BAGI HASIL INTERNAL -->
            <div class="section-bar">
                <div>
                    <h2><i class="fas fa-hand-holding-usd" style="color:var(--warning);"></i> Perhitungan & Pembagian Hasil Internal</h2>
                </div>
                <div class="section-bar-actions">
                    <button type="button" class="btn btn-muted" onclick="bukaModalKonfigurasiBagiHasil()">
                        <i class="fas fa-cog"></i> Pengaturan Persentase
                    </button>
                    <?php if (!empty($hitungBagiHasil['snapshot_tersimpan'])): ?>
                        <?php if (!empty($hitungBagiHasil['snapshot_has_payment'])): ?>
                            <button type="button" class="btn btn-muted" disabled title="Snapshot tidak dapat dibuka karena sudah ada transaksi pembayaran.">
                                <i class="fas fa-lock"></i> Snapshot Terkunci (Sudah Dibayar)
                            </button>
                        <?php else: ?>
                            <button type="button" class="btn btn-primary" style="background:#d97706;color:#fff;" onclick="bukaKembaliSnapshotBagiHasil()" <?= $filterMode !== 'periode' ? 'disabled title="Pilih filter Periode Bulan untuk membuka snapshot."' : ''; ?>>
                                <i class="fas fa-lock-open"></i> Buka Kembali Snapshot
                            </button>
                        <?php endif; ?>
                    <?php else: ?>
                        <button type="button" class="btn btn-primary" onclick="simpanSnapshotBagiHasil()" <?= ($filterMode !== 'periode' || !empty($hitungBagiHasil['snapshot_conflict'])) ? 'disabled title="Pilih Periode Bulan tanpa rentang snapshot yang beririsan."' : ''; ?>>
                            <i class="fas fa-lock"></i> <?= !empty($hitungBagiHasil['snapshot_draft']) ? 'Simpan Ulang Perhitungan' : 'Simpan Perhitungan Bulanan'; ?>
                        </button>
                    <?php endif; ?>
                    <a class="btn btn-excel" href="export_laporan_samiran.php?format=excel&type=bagihasil&<?= htmlspecialchars($exportQuery); ?>">
                        <i class="fas fa-file-excel"></i> Excel Bagi Hasil
                    </a>
                    <a class="btn btn-pdf" target="_blank" href="export_laporan_samiran.php?format=pdf&type=bagihasil&<?= htmlspecialchars($exportQuery); ?>">
                        <i class="fas fa-file-pdf"></i> PDF Bagi Hasil
                    </a>
                    <?php if (empty($hitungBagiHasil['snapshot_tersimpan']) && !empty($hitungBagiHasil['snapshot_draft']) && empty($hitungBagiHasil['snapshot_has_payment'])): ?>
                        <button type="button" class="btn btn-muted" style="color:#b42318;border:1px solid #fecaca;" onclick="batalkanDraftSnapshotBagiHasil()" <?= $filterMode !== 'periode' ? 'disabled title="Pilih Periode Bulan untuk membatalkan Draft."' : ''; ?>>
                            <i class="fas fa-ban"></i> Batalkan Draft
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- STEP FLOW BANNER -->
            <div class="flow-steps">
                <div class="flow-step-box">
                    <div class="flow-step-title">1. Penerimaan Internet (termasuk cicilan)</div>
                    <div class="flow-step-val"><?= salamRupiah($hitungBagiHasil['pemasukan_kotor']); ?></div>
                </div>
                <div class="flow-arrow"><i class="fas fa-minus"></i></div>
                <div class="flow-step-box">
                    <div class="flow-step-title">2. Alokasi Biaya Operasional (<?= rtrim(rtrim(number_format((float)$hitungBagiHasil['persen_operasional'], 2, ',', '.'), '0'), ','); ?>%)</div>
                    <div class="flow-step-val" style="color:var(--purple);">- <?= salamRupiah($hitungBagiHasil['alokasi_operasional']); ?></div>
                </div>
                <div class="flow-arrow"><i class="fas fa-equals"></i></div>
                <div class="flow-step-box highlight">
                    <div class="flow-step-title">3. Dasar Bersih Bagi Hasil</div>
                    <div class="flow-step-val"><?= salamRupiah($hitungBagiHasil['dasar_bersih']); ?></div>
                </div>
            </div>
            <?php if (!empty($hitungBagiHasil['snapshot_tersimpan'])): ?>
                <div class="muted" style="margin:-8px 0 18px; font-size:12px;">
                    Snapshot tersimpan: periode ini memakai konfigurasi operasional <?= rtrim(rtrim(number_format((float)$hitungBagiHasil['persen_operasional'], 2, ',', '.'), '0'), ','); ?>%. Perubahan terbaru berlaku untuk periode yang belum disimpan.
                </div>
            <?php endif; ?>
            <?php if (!empty($hitungBagiHasil['snapshot_draft'])): ?>
                <div style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;padding:10px 14px;border-radius:8px;margin:0 0 18px;font-size:12px;">
                    Snapshot dibuka kembali. Perhitungan di bawah mengikuti konfigurasi terbaru dan belum dikunci; simpan ulang setelah koreksi selesai.
                </div>
            <?php endif; ?>
            <?php if (!empty($hitungBagiHasil['snapshot_conflict'])): ?>
                <div style="background:#fff7ed;border:1px solid #fed7aa;color:#9a3412;padding:10px 14px;border-radius:8px;margin:0 0 18px;font-size:12px;">
                    Rentang ini beririsan dengan snapshot <?= htmlspecialchars($hitungBagiHasil['snapshot_conflict_period']['periode_awal']); ?> sampai <?= htmlspecialchars($hitungBagiHasil['snapshot_conflict_period']['periode_akhir']); ?>. Simpan snapshot atau catat pembayaran pada rentang ini tidak tersedia agar kewajiban yang sama tidak tercatat dua kali.
                </div>
            <?php endif; ?>

            <!-- 3 SUMMARY STAT CARDS -->
            <div class="stats-cards profit-summary">
                <div class="stat-card">
                    <div class="icon bg-warning"><i class="fas fa-coins"></i></div>
                    <div>
                        <h3><?= salamRupiah($ringkasanKeuangan['bagi_hasil']['total_alokasi']); ?></h3>
                        <p>Total Hak Bagi Hasil Bersih</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="icon bg-success"><i class="fas fa-check-circle"></i></div>
                    <div>
                        <h3><?= salamRupiah($ringkasanKeuangan['bagi_hasil']['total_dibayar']); ?></h3>
                        <p>Sudah Dibayarkan (Cair)</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="icon bg-danger"><i class="fas fa-hourglass-half"></i></div>
                    <div>
                        <h3><?= salamRupiah($ringkasanKeuangan['bagi_hasil']['total_belum_dibayar']); ?></h3>
                        <p>Sisa Kewajiban Belum Dibayar</p>
                    </div>
                </div>
            </div>

            <!-- TABEL RINCIAN PENERIMA BAGI HASIL -->
            <div class="table-section">
                <div class="table-header">
                    <div>
                        <h2><i class="fas fa-users-cog"></i> Rincian Hak Penerima Bagi Hasil Periode <?= htmlspecialchars($periodeLabel); ?></h2>
                        <p class="muted">Perhitungan pembagian sesuai konfigurasi aktif. Klik <strong>Bayar</strong> untuk merekam pencairan ke penerima.</p>
                    </div>
                </div>

                <div class="table-wrap">
                    <table class="modern-table">
                        <thead>
                            <tr>
                                <th style="width:40px; text-align:center;">No</th>
                                <th>Penerima / Pihak</th>
                                <th style="width:140px;">Peran</th>
                                <th style="width:130px; text-align:right;">Dasar Bersih</th>
                                <th style="width:80px; text-align:center;">Porsi (%)</th>
                                <th style="width:130px; text-align:right;">Hak Bagi Hasil</th>
                                <th style="width:130px; text-align:right;">Sudah Dibayar</th>
                                <th style="width:130px; text-align:right;">Sisa Kewajiban</th>
                                <th style="width:120px; text-align:center;">Status</th>
                                <th style="width:90px; text-align:center;">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $hasActiveBagiHasil = !empty($hitungBagiHasil['items']) 
                                && ($hitungBagiHasil['pemasukan_kotor'] > 0 || !empty(array_filter($hitungBagiHasil['items'], fn($it) => !empty($it['is_saved']))));
                            ?>
                            <?php if (!$hasActiveBagiHasil): ?>
                                <tr>
                                    <td colspan="10" class="empty-state">
                                        <i class="fas fa-hand-holding-usd" style="font-size:28px; margin-bottom:8px; display:block; color:#cbd5e1;"></i>
                                        <div style="font-size:15px; font-weight:700; color:var(--dark);">Data Tidak Ditemukan</div>
                                        <div style="font-size:13px; color:var(--gray); margin-top:4px;">
                                            <?= $isRentangTidakValid ? 'Rentang periode tidak valid. Silakan sesuaikan Dari Periode dan Sampai Periode.' : 'Tidak ada penerimaan internet pada periode ' . htmlspecialchars($periodeLabel) . ' sebagai dasar bagi hasil.'; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php $bNo = 1; foreach ($hitungBagiHasil['items'] as $item): ?>
                                    <tr>
                                        <td style="text-align:center;"><?= $bNo++; ?></td>
                                        <td><strong><?= htmlspecialchars($item['nama_penerima']); ?></strong></td>
                                        <td><span class="id-pill"><?= htmlspecialchars($item['peran']); ?></span></td>
                                        <td style="text-align:right; font-weight:600;"><?= salamRupiah($item['dasar_bersih']); ?></td>
                                        <td style="text-align:center;"><span class="badge" style="background:#0284c7;"><?= (float)$item['persentase']; ?>%</span></td>
                                        <td style="text-align:right; font-weight:800; color:var(--secondary);"><?= salamRupiah($item['nominal_bagi_hasil']); ?></td>
                                        <td style="text-align:right; font-weight:700; color:var(--success);"><?= salamRupiah($item['nominal_dibayar']); ?></td>
                                        <td style="text-align:right; font-weight:800; color:<?= $item['sisa_kewajiban'] > 0 ? 'var(--danger)' : 'var(--success)'; ?>;">
                                            <?= salamRupiah($item['sisa_kewajiban']); ?>
                                        </td>
                                        <td style="text-align:center;">
                                            <?php if ($item['status_bayar'] === 'Sudah Dibayar'): ?>
                                                <span class="badge badge-success">Sudah Dibayar</span>
                                            <?php elseif ($item['status_bayar'] === 'Dibayar Sebagian'): ?>
                                                <span class="badge" style="background:#eab308;">Dibayar Sebagian</span>
                                            <?php else: ?>
                                                <span class="badge badge-danger">Belum Dibayar</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align:center;">
                                            <?php if ($item['sisa_kewajiban'] > 0 && $filterMode === 'periode' && empty($hitungBagiHasil['snapshot_conflict'])): ?>
                                                <button type="button" class="btn btn-primary" style="padding:5px 10px; font-size:12px; min-height:auto;" onclick="bukaModalBayarBagiHasil(<?= (int)$item['id']; ?>, <?= (int)$item['konfigurasi_id']; ?>, '<?= htmlspecialchars(addslashes($item['nama_penerima'])); ?>', <?= (float)$item['nominal_bagi_hasil']; ?>, <?= (float)$item['sisa_kewajiban']; ?>)">
                                                    <i class="fas fa-money-bill-wave"></i> Bayar
                                                </button>
                                            <?php elseif ($item['sisa_kewajiban'] > 0): ?>
                                                <span class="muted" title="Pilih Periode Bulan tanpa rentang snapshot yang beririsan.">Pilih Periode</span>
                                            <?php else: ?>
                                                <span style="color:var(--success); font-weight:700; font-size:12px;"><i class="fas fa-check"></i> Lunas</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php if (!empty($riwayatSnapshotBagiHasil)): ?>
                <div class="table-section">
                    <div class="table-header">
                        <div>
                            <h2><i class="fas fa-history"></i> Riwayat Perubahan Snapshot</h2>
                                    <p class="muted">Catatan penguncian, pembukaan kembali, pembatalan Draft, dan penyimpanan ulang untuk periode ini.</p>
                        </div>
                    </div>
                    <div class="table-wrap">
                        <table class="modern-table">
                            <thead>
                                <tr>
                                    <th>Waktu</th>
                                    <th>Perubahan</th>
                                    <th>Konfigurasi</th>
                                    <th>Total Hak</th>
                                    <th>Rincian</th>
                                    <th>Admin</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($riwayatSnapshotBagiHasil as $event): ?>
                                    <?php
                                    $detailSnapshot = $event['detail_snapshot'] ?? [];
                                    $barisVersi = $detailSnapshot['snapshot_baru']
                                        ?? $detailSnapshot['snapshot_sebelum_dibuka']
                                        ?? $detailSnapshot['snapshot_sebelum_dibatalkan']
                                        ?? $detailSnapshot['snapshot_sebelumnya_draft']
                                        ?? [];
                                    $barisVersiLama = $detailSnapshot['snapshot_sebelumnya_draft'] ?? [];
                                    $persenVersi = $barisVersi ? (float) ($barisVersi[0]['persen_operasional'] ?? 0) : 0;
                                    $totalHakVersi = array_sum(array_map(static function (array $row): float {
                                        return (float) ($row['nominal_bagi_hasil'] ?? 0);
                                    }, $barisVersi));
                                    $labelAksiSnapshot = [
                                        'DIKUNCI' => 'Snapshot dikunci',
                                        'DIBUKA_KEMBALI' => 'Snapshot dibuka kembali',
                                        'DIKUNCI_ULANG' => 'Snapshot dikunci ulang',
                                        'DRAFT_DIBATALKAN' => 'Draft Snapshot dibatalkan',
                                    ][$event['aksi']] ?? $event['aksi'];
                                    ?>
                                    <tr>
                                        <td><?= htmlspecialchars((string) $event['created_at']); ?></td>
                                        <td><strong><?= htmlspecialchars($labelAksiSnapshot); ?></strong></td>
                                        <td><?= number_format($persenVersi, 2, ',', '.'); ?>% operasional · <?= count($barisVersi); ?> penerima</td>
                                        <td style="text-align:right;"><?= salamRupiah($totalHakVersi); ?></td>
                                        <td>
                                            <details class="snapshot-history-details">
                                                <summary>Detail</summary>
                                                <?php if ($barisVersiLama): ?>
                                                    <div class="snapshot-detail-section">
                                                        <div class="snapshot-detail-section-title">Sebelum simpan ulang</div>
                                                        <div class="snapshot-detail-list">
                                                            <?php foreach ($barisVersiLama as $barisLama): ?>
                                                                <div class="snapshot-detail-row">
                                                                    <span class="snapshot-detail-person">
                                                                        <span class="snapshot-detail-name"><?= htmlspecialchars((string) ($barisLama['nama_penerima'] ?? '-')); ?></span>
                                                                        <span class="snapshot-detail-share"><?= (float) ($barisLama['persentase_bagi_hasil'] ?? 0); ?>%</span>
                                                                    </span>
                                                                    <strong class="snapshot-detail-amount"><?= salamRupiah((float) ($barisLama['nominal_bagi_hasil'] ?? 0)); ?></strong>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </div>
                                                    <div class="snapshot-detail-section">
                                                        <div class="snapshot-detail-section-title">Setelah simpan ulang</div>
                                                        <div class="snapshot-detail-list">
                                                <?php endif; ?>
                                                <?php foreach ($barisVersi as $barisPenerima): ?>
                                                    <div class="snapshot-detail-row">
                                                        <span class="snapshot-detail-person">
                                                            <span class="snapshot-detail-name"><?= htmlspecialchars((string) ($barisPenerima['nama_penerima'] ?? '-')); ?></span>
                                                            <span class="snapshot-detail-share"><?= (float) ($barisPenerima['persentase_bagi_hasil'] ?? 0); ?>%</span>
                                                        </span>
                                                        <strong class="snapshot-detail-amount"><?= salamRupiah((float) ($barisPenerima['nominal_bagi_hasil'] ?? 0)); ?></strong>
                                                    </div>
                                                <?php endforeach; ?>
                                                <?php if ($barisVersiLama): ?>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                            </details>
                                        </td>
                                        <td><?= htmlspecialchars((string) ($event['admin_nama'] ?: '-')); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

            <!-- TABEL RIWAYAT PEMBAYARAN BAGI HASIL -->
            <div class="table-section">
                <div class="table-header">
                    <div>
                        <h2><i class="fas fa-history"></i> Riwayat Pembayaran / Pencairan Bagi Hasil (Audit Trail)</h2>
                        <p class="muted">Arsip semua periode. Catatan pembayaran tetap tersimpan saat filter periode di atas berubah, termasuk tautan bukti transfer.</p>
                    </div>
                </div>

                <div class="table-wrap">
                    <table class="modern-table">
                        <thead>
                            <tr>
                                <th style="width:40px; text-align:center;">No</th>
                                <th style="width:110px;">Tanggal Bayar</th>
                                <th>Penerima</th>
                                <th style="width:150px;">Periode Bagi Hasil</th>
                                <th style="width:130px; text-align:right;">Nominal (Rp)</th>
                                <th style="width:120px;">Metode</th>
                                <th style="width:160px;">Kode Transaksi / Bukti Bayar</th>
                                <th style="width:130px;">Dicatat Oleh</th>
                                <th>Catatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($riwayatPembayaranBagiHasil)): ?>
                                <tr>
                                    <td colspan="9" class="empty-state">
                                        <i class="fas fa-receipt" style="font-size:28px; margin-bottom:8px; display:block; color:#cbd5e1;"></i>
                                        <div style="font-size:15px; font-weight:700; color:var(--dark);">Data Tidak Ditemukan</div>
                                        <div style="font-size:13px; color:var(--gray); margin-top:4px;">
                                            Belum ada pembayaran bagi hasil yang tercatat.
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php $rNo = 1; foreach ($riwayatPembayaranBagiHasil as $rw): ?>
                                    <tr>
                                        <td style="text-align:center;"><?= $rNo++; ?></td>
                                        <td><?= htmlspecialchars(salamBulananIndonesia($rw['tanggal_bayar'], true)); ?></td>
                                        <td><strong><?= htmlspecialchars($rw['nama_penerima'] ?? '-'); ?></strong></td>
                                        <td>
                                            <?php if (!empty($rw['periode_awal']) && !empty($rw['periode_akhir'])): ?>
                                                <?= htmlspecialchars(salamBulananIndonesia($rw['periode_awal'] . '-01', false)); ?> – <?= htmlspecialchars(salamBulananIndonesia($rw['periode_akhir'] . '-01', false)); ?>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <td style="text-align:right; font-weight:800; color:var(--success);"><?= salamRupiah($rw['nominal_bayar']); ?></td>
                                        <td><span class="id-pill"><?= htmlspecialchars($rw['metode_pembayaran']); ?></span></td>
                                        <td>
                                            <div class="proof-action-cell">
                                                <code class="proof-reference"><?= htmlspecialchars($rw['referensi_bukti'] ?: '-'); ?></code>
                                            <?php if (!empty($rw['bukti_pembayaran'])): ?>
                                                <a class="proof-view-btn" href="lihat_bukti_bagi_hasil.php?id=<?= (int) $rw['id']; ?>" onclick="bukaBuktiPembayaran(this.href); return false;" aria-label="Lihat bukti pembayaran bagi hasil untuk <?= htmlspecialchars($rw['nama_penerima'] ?? 'penerima'); ?>">
                                                    <i class="fas fa-eye" aria-hidden="true"></i><span>Lihat bukti</span>
                                                </a>
                                            <?php elseif (($rw['metode_pembayaran'] ?? '') === 'Transfer Bank'): ?>
                                                <span class="proof-unavailable"><i class="fas fa-file-circle-xmark" aria-hidden="true"></i>Bukti tidak tersedia</span>
                                            <?php endif; ?>
                                            </div>
                                        </td>
                                        <td><?= htmlspecialchars($rw['dicatat_oleh'] ?: '-'); ?></td>
                                        <td><?= htmlspecialchars($rw['catatan'] ?: '-'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

    </div> <!-- /container -->

    <!-- MODAL 1: CATAT TRANSAKSI KAS -->
    <div id="modalCatatKas" class="modal-overlay">
        <div class="modal-card">
            <div class="modal-card-head">
                <h3><i class="fas fa-coins" style="color:var(--primary);"></i> Catat Transaksi Kas Operasional</h3>
                <button type="button" class="modal-card-close" onclick="tutupModal('modalCatatKas')">&times;</button>
            </div>
            <form id="formCatatKas" onsubmit="submitCatatKas(event)">
                <div class="modal-card-body">
                    <div class="form-row-grid">
                        <div class="form-row">
                            <label for="kas_tanggal">Tanggal Transaksi</label>
                            <input type="date" id="kas_tanggal" name="tanggal_transaksi" value="<?= date('Y-m-d'); ?>" required>
                        </div>
                        <div class="form-row">
                            <label for="kas_jenis">Jenis Transaksi</label>
                            <select id="kas_jenis" name="jenis_transaksi" onchange="sesuaikanKategoriKas()" required>
                                <option value="pemasukan">Kas Masuk (Pemasukan)</option>
                                <option value="pengeluaran">Kas Keluar (Pengeluaran)</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row-grid">
                        <div class="form-row">
                            <label for="kas_kategori">Kategori</label>
                            <select id="kas_kategori" name="kategori" required>
                                <!-- Diisi dinamis oleh JS -->
                            </select>
                        </div>
                        <div class="form-row">
                            <label for="kas_nominal">Nominal (Rp)</label>
                            <input type="number" id="kas_nominal" name="nominal" min="1" step="1" placeholder="Contoh: 500000" required>
                        </div>
                    </div>

                    <div class="form-row-grid">
                        <div class="form-row">
                            <label for="kas_sumber">Sumber / Bukti Transaksi</label>
                            <input type="text" id="kas_sumber" name="sumber_transaksi" placeholder="Contoh: Kotak Koin Dusun Ngaglik / Nota Toko">
                        </div>
                        <div class="form-row">
                            <label for="kas_pihak">Pihak Terkait / Penerima / PJ</label>
                            <input type="text" id="kas_pihak" name="penerima_pembayar" placeholder="Contoh: Budi (Teknisi) / Toko Listrik">
                        </div>
                    </div>

                    <div class="form-row">
                        <label for="kas_keterangan">Keterangan / Rincian</label>
                        <textarea id="kas_keterangan" name="keterangan" placeholder="Keterangan transaksi..."></textarea>
                    </div>
                    <div style="padding:9px 11px; border:1px solid #bfdbfe; border-radius:8px; background:#eff6ff; color:#1e40af; font-size:12px;">
                        Pembayaran bagi hasil yang dicatat lewat tombol <strong>Bayar</strong> sudah otomatis masuk ke jurnal kas. Jangan catat pembayaran yang sama sekali lagi di sini.
                    </div>
                </div>
                <div class="modal-card-foot">
                    <button type="button" class="btn btn-muted" onclick="tutupModal('modalCatatKas')">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSimpanKas"><i class="fas fa-save"></i> Simpan Transaksi</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 2: BAYAR BAGI HASIL -->
    <div id="modalBayarBagiHasil" class="modal-overlay">
        <div class="modal-card">
            <div class="modal-card-head">
                <h3><i class="fas fa-money-check-alt" style="color:var(--success);"></i> Pencatatan Pembayaran Bagi Hasil</h3>
                <button type="button" class="modal-card-close" onclick="tutupModal('modalBayarBagiHasil')">&times;</button>
            </div>
            <form id="formBayarBagiHasil" enctype="multipart/form-data" onsubmit="submitBayarBagiHasil(event)">
                <input type="hidden" id="bayar_bagi_hasil_id" name="bagi_hasil_id" value="">
                <input type="hidden" id="bayar_konfig_id" name="konfigurasi_id" value="">
                <input type="hidden" name="periode_awal" value="<?= htmlspecialchars($periodeAwal); ?>">
                <input type="hidden" name="periode_akhir" value="<?= htmlspecialchars($periodeAkhir); ?>">
                <input type="hidden" name="filter_mode" value="<?= htmlspecialchars($filterMode); ?>">
                <div class="modal-card-body">
                    <div class="form-row">
                        <label>Nama Penerima</label>
                        <input type="text" id="bayar_penerima_nama" readonly style="background:#f1f5f9; font-weight:700;">
                    </div>

                    <div class="form-row-grid">
                        <div class="form-row">
                            <label>Total Hak Bagi Hasil</label>
                            <input type="text" id="bayar_hak_nominal" readonly style="background:#f1f5f9; font-weight:700;">
                        </div>
                        <div class="form-row">
                            <label>Sisa Belum Dibayar</label>
                            <input type="text" id="bayar_sisa_nominal" readonly style="background:#fef2f2; color:var(--danger); font-weight:800;">
                        </div>
                    </div>

                    <div class="form-row-grid">
                        <div class="form-row">
                            <label for="bayar_tanggal">Tanggal Pembayaran</label>
                            <input type="date" id="bayar_tanggal" name="tanggal_bayar" value="<?= date('Y-m-d'); ?>" required>
                        </div>
                        <div class="form-row">
                            <label for="bayar_nominal">Nominal Pembayaran (Rp)</label>
                            <input type="number" id="bayar_nominal" name="nominal_bayar" min="1" step="1" required>
                        </div>
                    </div>

                    <div class="form-row-grid">
                        <div class="form-row">
                            <label for="bayar_metode">Metode Pembayaran</label>
                            <select id="bayar_metode" name="metode_pembayaran" onchange="sesuaikanBuktiPembayaran()" required>
                                <option value="Transfer Bank">Transfer Bank</option>
                                <option value="Tunai / Kas">Tunai / Kas</option>
                            </select>
                        </div>
                        <div class="form-row">
                            <label for="bayar_referensi">Kode Transaksi Bank <span style="color:var(--gray); font-weight:400;">(khusus transfer)</span></label>
                            <input type="text" id="bayar_referensi" name="referensi_bukti" maxlength="120" placeholder="Contoh: TRF-BCA-8921">
                            <small style="display:block; margin-top:5px; color:var(--gray);">Salin kode yang tertulis di bukti transfer atau mutasi bank.</small>
                        </div>
                    </div>

                    <div class="form-row" id="bayar_bukti_wrap">
                        <label for="bayar_bukti_file">Bukti Transfer <span style="color:var(--danger);">(wajib untuk Transfer Bank)</span></label>
                        <input type="file" id="bayar_bukti_file" name="bukti_pembayaran" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" required>
                        <small style="display:block; margin-top:5px; color:var(--gray);">Format JPG, PNG, WEBP, atau PDF; maksimal 5 MB.</small>
                    </div>

                    <div class="form-row">
                        <label for="bayar_catatan">Catatan Tambahan</label>
                        <textarea id="bayar_catatan" name="catatan" placeholder="Catatan pembayaran bagi hasil..."></textarea>
                    </div>

                    <div style="background:#f0fdf4; border:1px solid #bbf7d0; padding:10px 14px; border-radius:8px; font-size:12px; color:#166534;">
                        <i class="fas fa-info-circle"></i> Setelah disimpan, pencairan ini akan otomatis dicatat sebagai pengeluaran kas riil pada Tab Rekapitulasi Keuangan.
                    </div>
                </div>
                <div class="modal-card-foot">
                    <button type="button" class="btn btn-muted" onclick="tutupModal('modalBayarBagiHasil')">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btnSimpanBayar"><i class="fas fa-check-circle"></i> Catat Pembayaran</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 3: PENGATURAN KONFIGURASI BAGI HASIL -->
    <div id="modalKonfigurasiBagiHasil" class="modal-overlay">
        <div class="modal-card">
            <div class="modal-card-head">
                <h3><i class="fas fa-cog" style="color:var(--primary);"></i> Pengaturan Persentase Bagi Hasil</h3>
                <button type="button" class="modal-card-close" onclick="tutupModal('modalKonfigurasiBagiHasil')">&times;</button>
            </div>
            <form id="formKonfigurasiBagiHasil" onsubmit="submitKonfigurasiBagiHasil(event)">
                <div class="modal-card-body">
                    <div style="background:#eff6ff; border:1px solid #bfdbfe; padding:10px 14px; border-radius:8px; font-size:12px; color:#1e40af; margin-bottom:16px;">
                        <i class="fas fa-info-circle"></i> Aturan: Alokasi Biaya Operasional (<?= rtrim(rtrim(number_format($persenAlokasiOperasional, 2, ',', '.'), '0'), ','); ?>%) dipotong terlebih dahulu dari penerimaan kotor internet. Sisa pendapatan bersih kemudian dibagi kepada pihak-pihak di bawah ini (total persentase penerima harus tepat 100%).
                    </div>

                    <div class="form-row">
                        <label for="cfg_operasional">Alokasi Biaya Operasional (%)</label>
                        <input type="number" id="cfg_operasional" name="alokasi_operasional_persen" value="<?= number_format($persenAlokasiOperasional, 2, '.', ''); ?>" min="0" max="100" step="0.1" required>
                    </div>

                    <div style="font-weight:700; font-size:13px; color:#334155; margin:16px 0 8px;">Daftar Pihak Penerima Bagi Hasil:</div>

                    <?php foreach ($daftarBagiHasilConfig as $idx => $cfg): ?>
                        <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:12px; margin-bottom:10px;">
                            <input type="hidden" name="konfigurasi[<?= $idx; ?>][id]" value="<?= (int)$cfg['id']; ?>">
                            <div class="form-row" style="margin-bottom:8px;">
                                <label style="font-size:12px;">Nama Penerima</label>
                                <input type="text" name="konfigurasi[<?= $idx; ?>][nama_penerima]" value="<?= htmlspecialchars($cfg['nama_pihak']); ?>" required>
                            </div>
                            <div class="form-row-grid" style="margin-bottom:0;">
                                <div class="form-row" style="margin-bottom:0;">
                                    <label style="font-size:12px;">Peran</label>
                                    <input type="text" name="konfigurasi[<?= $idx; ?>][peran]" value="<?= htmlspecialchars($cfg['peran']); ?>" required>
                                </div>
                                <div class="form-row" style="margin-bottom:0;">
                                    <label style="font-size:12px;">Persentase (%)</label>
                                    <input type="number" class="input-cfg-persen" name="konfigurasi[<?= $idx; ?>][persentase]" value="<?= (float)$cfg['persentase']; ?>" min="0" max="100" step="0.1" required>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="modal-card-foot">
                    <button type="button" class="btn btn-muted" onclick="tutupModal('modalKonfigurasiBagiHasil')">Tutup</button>
                    <button type="submit" class="btn btn-primary" id="btnSimpanCfg"><i class="fas fa-save"></i> Simpan Konfigurasi</button>
                </div>
            </form>
        </div>
    </div>

    <div id="modalBuktiPembayaran" class="modal-overlay" role="dialog" aria-modal="true" aria-labelledby="judulModalBuktiPembayaran">
        <div class="modal-card proof-modal-card">
            <div class="modal-card-head">
                <h3 id="judulModalBuktiPembayaran"><i class="fas fa-receipt" style="color:var(--primary);"></i> Bukti Pembayaran Bagi Hasil</h3>
                <button type="button" class="modal-card-close" onclick="tutupModal('modalBuktiPembayaran')" aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-card-body proof-modal-body">
                <iframe id="frameBuktiPembayaran" title="Pratinjau bukti pembayaran"></iframe>
            </div>
        </div>
    </div>

    <script>
        function formatRupiahJS(val) {
            val = Number(val) || 0;
            return 'Rp ' + val.toLocaleString('id-ID');
        }

        function tutupModal(id) {
            const el = document.getElementById(id);
            if (el) el.classList.remove('open');
            if (id === 'modalBuktiPembayaran') {
                const frame = document.getElementById('frameBuktiPembayaran');
                if (frame) frame.src = 'about:blank';
            }
        }

        function bukaBuktiPembayaran(url) {
            const modal = document.getElementById('modalBuktiPembayaran');
            const frame = document.getElementById('frameBuktiPembayaran');
            if (!modal || !frame) return;
            frame.src = url;
            modal.classList.add('open');
        }

        const kategoriPemasukan = [
            { val: 'wifi_koin', text: 'Pendapatan WiFi Koin' },
            { val: 'pemasukan_lain', text: 'Pemasukan Operasional Lainnya' },
            { val: 'setoran_instalasi', text: 'Setoran Biaya Instalasi Manual' }
        ];

        const kategoriPengeluaran = [
            { val: 'biaya_operasional', text: 'Biaya Operasional (Perangkat / Listrik / dll)' },
            { val: 'tenaga_freelance', text: 'Upah Tenaga Freelance / Teknisi' },
            { val: 'bagi_hasil_penarik', text: 'Pembayaran Bagi Hasil Penarik / Kolektor' },
            { val: 'bagi_hasil_internal', text: 'Pembayaran Bagi Hasil Internal' },
            { val: 'pengeluaran_lain', text: 'Pengeluaran Operasional Lainnya' }
        ];

        function sesuaikanKategoriKas() {
            const jenisEl = document.getElementById('kas_jenis');
            const katEl = document.getElementById('kas_kategori');
            if (!jenisEl || !katEl) return;

            const list = jenisEl.value === 'pemasukan' ? kategoriPemasukan : kategoriPengeluaran;
            katEl.innerHTML = '';
            list.forEach(item => {
                const opt = document.createElement('option');
                opt.value = item.val;
                opt.textContent = item.text;
                katEl.appendChild(opt);
            });
        }

        function bukaModalCatatKas() {
            sesuaikanKategoriKas();
            const modal = document.getElementById('modalCatatKas');
            if (modal) modal.classList.add('open');
        }

        async function submitCatatKas(e) {
            e.preventDefault();
            const form = document.getElementById('formCatatKas');
            const formData = new FormData(form);

            Swal.fire({
                title: 'Menyimpan transaksi...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            try {
                const res = await fetch('api_keuangan_bagihasil.php?action=tambah_transaksi', {
                    method: 'POST',
                    body: formData
                });
                const data = await res.json();
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil',
                        text: data.message || 'Transaksi kas berhasil dicatat!',
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => location.reload());
                } else {
                    Swal.fire('Gagal', data.message || 'Terjadi kesalahan saat menyimpan.', 'error');
                }
            } catch (err) {
                Swal.fire('Error', 'Gagal menghubungi server.', 'error');
            }
        }

        async function hapusTransaksiKas(id) {
            const conf = await Swal.fire({
                title: 'Hapus Transaksi Kas?',
                text: 'Catatan transaksi akan dihapus dan saldo kas akan otomatis disesuaikan kembali.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#e74c3c',
                cancelButtonColor: '#718096',
                confirmButtonText: 'Ya, Hapus',
                cancelButtonText: 'Batal'
            });

            if (!conf.isConfirmed) return;

            Swal.fire({
                title: 'Menghapus transaksi...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            try {
                const res = await fetch('api_keuangan_bagihasil.php?action=hapus_transaksi', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({ id })
                });
                const data = await res.json();
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Dihapus',
                        text: data.message || 'Transaksi berhasil dihapus!',
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => location.reload());
                } else {
                    Swal.fire('Gagal', data.message || 'Tidak dapat menghapus transaksi.', 'error');
                }
            } catch (err) {
                Swal.fire('Error', 'Gagal menghubungi server.', 'error');
            }
        }

        function bukaModalBayarBagiHasil(snapshotId, konfigId, namaPenerima, hak, sisa) {
            const formBayar = document.getElementById('formBayarBagiHasil');
            if (formBayar) {
                formBayar.dataset.requestToken = window.crypto && typeof window.crypto.randomUUID === 'function'
                    ? window.crypto.randomUUID()
                    : 'pay-' + Date.now() + '-' + Math.random().toString(36).slice(2, 18);
                delete formBayar.dataset.submitting;
            }
            document.getElementById('bayar_bagi_hasil_id').value = snapshotId;
            document.getElementById('bayar_konfig_id').value = konfigId;
            document.getElementById('bayar_penerima_nama').value = namaPenerima;
            document.getElementById('bayar_hak_nominal').value = formatRupiahJS(hak);
            document.getElementById('bayar_sisa_nominal').value = formatRupiahJS(sisa);

            const inputNominal = document.getElementById('bayar_nominal');
            inputNominal.value = sisa;
            inputNominal.max = sisa;

            document.getElementById('bayar_metode').value = 'Transfer Bank';
            document.getElementById('bayar_referensi').value = '';
            document.getElementById('bayar_bukti_file').value = '';
            document.getElementById('bayar_catatan').value = '';
            sesuaikanBuktiPembayaran();

            const modal = document.getElementById('modalBayarBagiHasil');
            if (modal) modal.classList.add('open');
        }

        function sesuaikanBuktiPembayaran() {
            const metode = document.getElementById('bayar_metode');
            const inputReferensi = document.getElementById('bayar_referensi');
            const pembungkusBukti = document.getElementById('bayar_bukti_wrap');
            const inputBukti = document.getElementById('bayar_bukti_file');
            if (!metode || !inputReferensi || !pembungkusBukti || !inputBukti) return;

            const transferBank = metode.value === 'Transfer Bank';
            pembungkusBukti.style.display = transferBank ? '' : 'none';
            inputBukti.disabled = !transferBank;
            inputBukti.required = transferBank;
            inputReferensi.required = transferBank;
            inputReferensi.placeholder = transferBank ? 'Contoh: TRF-BCA-8921' : 'Opsional';
            if (!transferBank) inputBukti.value = '';
        }

        sesuaikanBuktiPembayaran();

        const inputBuktiPembayaran = document.getElementById('bayar_bukti_file');
        if (inputBuktiPembayaran) {
            inputBuktiPembayaran.addEventListener('change', function () {
                const file = this.files && this.files[0];
                if (file && file.size > 5 * 1024 * 1024) {
                    this.value = '';
                    Swal.fire('Ukuran terlalu besar', 'Bukti pembayaran maksimal 5 MB.', 'warning');
                }
            });
        }

        async function submitBayarBagiHasil(e) {
            e.preventDefault();
            const form = document.getElementById('formBayarBagiHasil');
            if (form.dataset.submitting === '1') return;
            form.dataset.submitting = '1';
            const formData = new FormData(form);
            const requestToken = form.dataset.requestToken || ('pay-' + Date.now() + '-' + Math.random().toString(36).slice(2, 18));
            form.dataset.requestToken = requestToken;
            formData.set('request_token', requestToken);
            const tombolSubmit = form.querySelector('button[type="submit"]');
            if (tombolSubmit) tombolSubmit.disabled = true;

            Swal.fire({
                title: 'Mencatat pembayaran...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            try {
                const res = await fetch('api_keuangan_bagihasil.php?action=bayar_bagihasil', {
                    method: 'POST',
                    body: formData
                });
                const data = await res.json();
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Pembayaran Tercatat',
                        text: 'Pembayaran bagi hasil sukses dicatat dan otomatis dibukukan ke pengeluaran kas riil.',
                        timer: 1700,
                        showConfirmButton: false
                    }).then(() => location.reload());
                } else {
                    Swal.fire('Gagal', data.message || 'Terjadi kesalahan.', 'error');
                }
            } catch (err) {
                Swal.fire('Error', 'Gagal menghubungi server.', 'error');
            } finally {
                delete form.dataset.submitting;
                if (tombolSubmit) tombolSubmit.disabled = false;
            }
        }

        function bukaModalKonfigurasiBagiHasil() {
            const modal = document.getElementById('modalKonfigurasiBagiHasil');
            if (modal) modal.classList.add('open');
        }

        async function submitKonfigurasiBagiHasil(e) {
            e.preventDefault();
            const inputs = document.querySelectorAll('.input-cfg-persen');
            let totalPersen = 0;
            inputs.forEach(inp => totalPersen += Number(inp.value) || 0);

            if (Math.abs(totalPersen - 100) > 0.01) {
                Swal.fire('Validasi Persentase', 'Total persentase penerima bagi hasil harus tepat 100% (saat ini: ' + totalPersen + '%).', 'warning');
                return;
            }

            const form = document.getElementById('formKonfigurasiBagiHasil');
            const formData = new FormData(form);

            Swal.fire({
                title: 'Menyimpan konfigurasi...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            try {
                const res = await fetch('api_keuangan_bagihasil.php?action=simpan_konfigurasi', {
                    method: 'POST',
                    body: formData
                });
                const data = await res.json();
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Konfigurasi Tersimpan',
                        text: 'Ketentuan bagi hasil berhasil diperbarui.',
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => location.reload());
                } else {
                    Swal.fire('Gagal', data.message || 'Gagal menyimpan konfigurasi.', 'error');
                }
            } catch (err) {
                Swal.fire('Error', 'Gagal menghubungi server.', 'error');
            }
        }

        async function simpanSnapshotBagiHasil() {
            if ('<?= htmlspecialchars($filterMode, ENT_QUOTES); ?>' !== 'periode') {
                Swal.fire('Pilih Periode Bulan', 'Snapshot disimpan berdasarkan periode tagihan, bukan tanggal pembayaran.', 'info');
                return;
            }
            const conf = await Swal.fire({
                title: <?= !empty($hitungBagiHasil['snapshot_draft']) ? "'Simpan Ulang Snapshot?'" : "'Konfirmasi Snapshot'"; ?>,
                text: <?= json_encode(
                    'Periode: ' . $periodeLabel . "\n"
                    . 'Pendapatan internet lunas: ' . salamRupiah((float) $hitungBagiHasil['pemasukan_kotor']) . "\n"
                    . 'Operasional (' . rtrim(rtrim(number_format((float) $hitungBagiHasil['persen_operasional'], 2, ',', '.'), '0'), ',') . '%): ' . salamRupiah((float) $hitungBagiHasil['alokasi_operasional']) . "\n"
                    . 'Dasar bersih bagi hasil: ' . salamRupiah((float) $hitungBagiHasil['dasar_bersih']) . "\n"
                    . 'Rincian hak penerima:' . "\n"
                    . implode("\n", array_map(static function (array $item): string {
                        return '- ' . $item['nama_penerima'] . ' (' . $item['persentase'] . '%): ' . salamRupiah((float) $item['nominal_bagi_hasil']);
                    }, $hitungBagiHasil['items'])),
                    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
                ); ?>,
                icon: 'info',
                showCancelButton: true,
                confirmButtonColor: '#3498db',
                cancelButtonColor: '#718096',
                confirmButtonText: 'Kunci Snapshot',
                cancelButtonText: 'Batal'
            });

            if (!conf.isConfirmed) return;

            Swal.fire({
                title: 'Menyimpan perhitungan...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });

            try {
                const res = await fetch('api_keuangan_bagihasil.php?action=simpan_perhitungan', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        periode_awal: '<?= htmlspecialchars($periodeAwal); ?>',
                        periode_akhir: '<?= htmlspecialchars($periodeAkhir); ?>',
                        filter_mode: '<?= htmlspecialchars($filterMode); ?>'
                    })
                });
                const data = await res.json();
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Snapshot Tersimpan',
                        text: 'Perhitungan periode ini berhasil dikunci. Perubahan konfigurasi tidak mengubah snapshot ini.',
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => location.reload());
                } else {
                    Swal.fire('Gagal', data.message || 'Gagal menyimpan snapshot.', 'error');
                }
            } catch (err) {
                Swal.fire('Error', 'Gagal menghubungi server.', 'error');
            }
        }

        async function bukaKembaliSnapshotBagiHasil() {
            if ('<?= htmlspecialchars($filterMode, ENT_QUOTES); ?>' !== 'periode') {
                Swal.fire('Pilih Periode Bulan', 'Snapshot hanya dapat dibuka kembali melalui filter Periode Bulan.', 'info');
                return;
            }
            const conf = await Swal.fire({
                title: 'Buka kembali snapshot?',
                text: 'Periode <?= htmlspecialchars($periodeLabel, ENT_QUOTES); ?> akan menjadi Draft dan dihitung ulang memakai konfigurasi terbaru. Tindakan ini hanya tersedia jika belum ada pembayaran bagi hasil.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d97706',
                cancelButtonColor: '#718096',
                confirmButtonText: 'Buka Kembali',
                cancelButtonText: 'Batal'
            });
            if (!conf.isConfirmed) return;

            Swal.fire({
                title: 'Memeriksa pembayaran...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });
            try {
                const res = await fetch('api_keuangan_bagihasil.php?action=buka_kembali_snapshot', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        periode_awal: '<?= htmlspecialchars($periodeAwal); ?>',
                        periode_akhir: '<?= htmlspecialchars($periodeAkhir); ?>',
                        filter_mode: '<?= htmlspecialchars($filterMode); ?>'
                    })
                });
                const data = await res.json();
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Snapshot Dibuka Kembali',
                        text: data.message,
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => location.reload());
                } else {
                    Swal.fire('Tidak dapat dibuka', data.message || 'Snapshot tidak dapat dibuka kembali.', 'warning');
                }
            } catch (err) {
                Swal.fire('Error', 'Gagal menghubungi server.', 'error');
            }
        }

        async function batalkanDraftSnapshotBagiHasil() {
            if ('<?= htmlspecialchars($filterMode, ENT_QUOTES); ?>' !== 'periode') {
                Swal.fire('Pilih Periode Bulan', 'Draft Snapshot hanya dapat dibatalkan melalui filter Periode Bulan.', 'info');
                return;
            }
            const conf = await Swal.fire({
                title: 'Batalkan Draft Snapshot?',
                text: 'Draft periode <?= htmlspecialchars($periodeLabel, ENT_QUOTES); ?> akan dikeluarkan dari daftar Snapshot aktif. Detail Draft tetap tersimpan di riwayat, dan rentangnya bisa dipakai untuk Snapshot baru.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#b42318',
                cancelButtonColor: '#718096',
                confirmButtonText: 'Ya, Batalkan Draft',
                cancelButtonText: 'Kembali'
            });
            if (!conf.isConfirmed) return;

            Swal.fire({
                title: 'Membatalkan Draft...',
                allowOutsideClick: false,
                didOpen: () => Swal.showLoading()
            });
            try {
                const res = await fetch('api_keuangan_bagihasil.php?action=batalkan_draft_snapshot', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({
                        periode_awal: '<?= htmlspecialchars($periodeAwal); ?>',
                        periode_akhir: '<?= htmlspecialchars($periodeAkhir); ?>',
                        filter_mode: '<?= htmlspecialchars($filterMode); ?>'
                    })
                });
                const data = await res.json();
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Draft Dibatalkan',
                        text: data.message,
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => location.reload());
                } else {
                    Swal.fire('Tidak dapat dibatalkan', data.message || 'Draft Snapshot tidak dapat dibatalkan.', 'warning');
                }
            } catch (err) {
                Swal.fire('Error', 'Gagal menghubungi server.', 'error');
            }
        }

        (function () {
            const mode = document.getElementById('filter_mode');
            const statusBayar = document.getElementById('status_bayar');
            const periodFields = document.querySelectorAll('[data-filter-group="periode"]');
            const dateFields = document.querySelectorAll('[data-filter-group="tanggal_bayar"]');

            function updateFilterMode() {
                const byDate = mode && mode.value === 'tanggal_bayar';
                periodFields.forEach(function (element) {
                    element.classList.toggle('filter-field-hidden', byDate);
                });
                dateFields.forEach(function (element) {
                    element.classList.toggle('filter-field-hidden', !byDate);
                });

                if (statusBayar) statusBayar.disabled = false;
            }

            if (mode) {
                mode.addEventListener('change', updateFilterMode);
                updateFilterMode();
            }

            // Close modal when clicking on backdrop
            window.addEventListener('click', function(e) {
                if (e.target.classList.contains('modal-overlay')) {
                    tutupModal(e.target.id);
                }
            });
        })();
    </script>

</body>
</html>
