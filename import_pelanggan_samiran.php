<?php
session_start();

require_once __DIR__ . '/samiran_bootstrap.php';
require_once __DIR__ . '/tagihan_periode_helper.php';
require_once __DIR__ . '/pelanggan_detail_helper.php';
require_once __DIR__ . '/samiran_xlsx_import_helper.php';

header('Content-Type: application/json; charset=utf-8');

salamRequireSuperAdmin();

const SALAM_IMPORT_EXCEL_MAX_BYTES = 5242880; // 5 MB
const SALAM_IMPORT_CUSTOMER_MAX_ROWS = 1000;
const SALAM_IMPORT_HISTORY_MAX_ROWS = 10000;

function salamImportExcelResponse(
    bool $success,
    string $message,
    int $imported = 0,
    int $skipped = 0,
    array $errors = [],
    int $historyImported = 0,
    int $historySkipped = 0,
    int $httpCode = 200,
    int $failed = 0,
    int $historyFailed = 0
): void {
    http_response_code($httpCode);
    echo json_encode([
        'success' => $success,
        'message' => $message,
        // Tetap mempertahankan field lama agar dashboard lama tidak rusak.
        'imported' => $imported,
        'skipped' => $skipped,
        'history_imported' => $historyImported,
        'history_skipped' => $historySkipped,
        'failed' => $failed,
        'history_failed' => $historyFailed,
        'errors' => array_slice(array_values($errors), 0, 40),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function salamImportMapHeaders(array $headers, array $aliases): array
{
    $lookup = [];
    foreach ($aliases as $field => $items) {
        foreach ($items as $item) {
            $lookup[salamImportHeaderKey($item)] = $field;
        }
    }

    $map = [];
    foreach ($headers as $index => $header) {
        $key = salamImportHeaderKey($header);
        if ($key !== '' && isset($lookup[$key]) && !isset($map[$lookup[$key]])) {
            $map[$lookup[$key]] = (int) $index;
        }
    }

    return $map;
}

function salamImportRowValue(array $row, array $map, string $field): string
{
    if (!isset($map[$field])) {
        return '';
    }

    return trim((string) ($row[$map[$field]] ?? ''));
}

function salamImportColumnLetter(int $zeroBasedIndex): string
{
    $number = $zeroBasedIndex + 1;
    $letters = '';

    while ($number > 0) {
        $number--;
        $letters = chr(65 + ($number % 26)) . $letters;
        $number = intdiv($number, 26);
    }

    return $letters;
}

function salamImportCellLabel(array $map, string $field, string $fieldLabel): string
{
    if (!isset($map[$field])) {
        return $fieldLabel;
    }

    return salamImportColumnLetter((int) $map[$field]) . ' (' . $fieldLabel . ')';
}

function salamImportNormalizePeriod($value): ?string
{
    $raw = trim((string) $value);
    if ($raw === '') {
        return null;
    }

    // Excel serial date.
    if (is_numeric($raw) && (float) $raw > 20000) {
        $timestamp = (int) round(((float) $raw - 25569) * 86400);
        return gmdate('Y-m-01', $timestamp);
    }

    if (preg_match('/^(\d{4})[-\/]([01]?\d)$/', $raw, $m)) {
        $year = (int) $m[1];
        $month = (int) $m[2];
        if ($month >= 1 && $month <= 12) {
            return sprintf('%04d-%02d-01', $year, $month);
        }
    }

    if (preg_match('/^([01]?\d)[-\/](\d{4})$/', $raw, $m)) {
        $month = (int) $m[1];
        $year = (int) $m[2];
        if ($month >= 1 && $month <= 12) {
            return sprintf('%04d-%02d-01', $year, $month);
        }
    }

    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
        $year = (int) $m[1];
        $month = (int) $m[2];
        $day = (int) $m[3];
        if (checkdate($month, $day, $year)) {
            return sprintf('%04d-%02d-01', $year, $month);
        }
    }

    return null;
}

function salamImportNormalizeCustomerStatus(string $value): ?string
{
    $key = salamImportHeaderKey($value);
    if ($key === 'aktif' || $key === 'active') {
        return 'Aktif';
    }
    if (in_array($key, ['tidakaktif', 'nonaktif', 'inactive'], true)) {
        return 'Tidak Aktif';
    }
    return null;
}

function salamImportGenerateCustomerCode(string $alamat, string $nama): string
{
    $wilayah = salamKodeWilayah($alamat);
    $nama = trim($nama);

    if (function_exists('iconv')) {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nama);
        if ($ascii !== false) {
            $nama = $ascii;
        }
    }

    $nama = preg_replace('/[^A-Za-z0-9]+/', '', $nama) ?? '';
    if ($nama === '') {
        return '';
    }

    return strtoupper($wilayah) . '-' . $nama;
}

function salamImportCustomerKey(string $nomor): string
{
    return strtolower(trim($nomor));
}

function salamImportIdentifierNeedsText(string $value, string $type): bool
{
    if ($value === '') {
        return false;
    }
    return $type === 'formula' || (in_array($type, ['', 'n'], true)
        && preg_match('/^(?:\d{16,}|\d+(?:\.\d+)?e[+-]?\d+)$/iD', $value) === 1);
}

function salamImportQuery(mysqli $db, string $sql, array $params): mysqli_stmt
{
    $stmt = $db->prepare($sql);
    if (!$stmt || !$stmt->execute($params)) {
        throw new RuntimeException('Data gagal disimpan atau diperiksa.');
    }
    return $stmt;
}

function salamImportFindCustomers(mysqli $db, string $nomor): array
{
    $stmt = salamImportQuery($db, 'SELECT * FROM pelanggan_samiran WHERE LOWER(TRIM(id_pelanggan)) = LOWER(?) LIMIT 2', [$nomor]);
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function salamImportSameCustomer(array $pelanggan, string $nama, string $alamat): bool
{
    return salamImportCustomerKey((string) $pelanggan['nama']) === salamImportCustomerKey($nama)
        && salamNormalisasiKunci($pelanggan['alamat']) === salamNormalisasiKunci($alamat);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    salamImportExcelResponse(false, 'Metode tidak valid.', 0, 0, [], 0, 0, 405);
}

if (!isset($_FILES['file_import']) || !is_array($_FILES['file_import'])) {
    salamImportExcelResponse(false, 'File Excel belum dipilih.', 0, 0, [], 0, 0, 400);
}

$file = $_FILES['file_import'];

if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    salamImportExcelResponse(
        false,
        'Upload file gagal. Kode error: ' . (int) ($file['error'] ?? -1),
        0,
        0,
        [],
        0,
        0,
        400
    );
}

$fileSize = (int) ($file['size'] ?? 0);
if ($fileSize <= 0 || $fileSize > SALAM_IMPORT_EXCEL_MAX_BYTES) {
    salamImportExcelResponse(false, 'Ukuran file maksimal 5 MB.', 0, 0, [], 0, 0, 400);
}

$extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
if ($extension !== 'xlsx') {
    salamImportExcelResponse(false, 'Format file harus Excel .xlsx.', 0, 0, [], 0, 0, 400);
}

$path = (string) $file['tmp_name'];
$shared = salamImportSharedStrings($path);
$sheets = salamImportWorkbookSheets($path);

$customerEntry = salamImportFindSheetEntry($sheets, ['Data Pelanggan', 'Import Pelanggan']);
$historyEntry = salamImportFindSheetEntry($sheets, ['Riwayat Tagihan', 'Riwayat Pembayaran']);

if ($customerEntry === null) {
    // Untuk kompatibilitas file lama, gunakan sheet pertama sebagai Data Pelanggan.
    $customerEntry = reset($sheets) ?: null;
}

if ($customerEntry === null) {
    salamImportExcelResponse(false, 'Sheet Data Pelanggan tidak ditemukan.', 0, 0, [], 0, 0, 400);
}

$customerCellTypes = [];
$historyCellTypes = [];
$customerRows = salamImportReadSheetRows(
    $path,
    $customerEntry,
    $shared,
    SALAM_IMPORT_CUSTOMER_MAX_ROWS,
    $customerCellTypes
);

$historyRows = $historyEntry !== null
    ? salamImportReadSheetRows($path, $historyEntry, $shared, SALAM_IMPORT_HISTORY_MAX_ROWS, $historyCellTypes)
    : [];

if (count($customerRows) > SALAM_IMPORT_CUSTOMER_MAX_ROWS + 1) {
    salamImportExcelResponse(false, 'Maksimal 1.000 pelanggan per import.', 0, 0, [], 0, 0, 400);
}

if (count($historyRows) > SALAM_IMPORT_HISTORY_MAX_ROWS + 1) {
    salamImportExcelResponse(false, 'Maksimal 10.000 baris riwayat tagihan per import.', 0, 0, [], 0, 0, 400);
}

$errors = [];
$imported = 0;
$skipped = 0;
$historyImported = 0;
$historySkipped = 0;

// ============================================================
// PEMETAAN HEADER DAN VALIDASI AWAL (ALL-OR-NOTHING)
// ============================================================
$customerMap = [];
if ($customerRows) {
    $customerHeaders = array_shift($customerRows);
    array_shift($customerCellTypes);
    $customerMap = salamImportMapHeaders($customerHeaders, [
        'id_pelanggan' => ['ID Pelanggan', 'IDPel', 'Customer ID'],
        'nama' => ['Nama Pelanggan', 'Nama Lengkap', 'Nama', 'Customer Name'],
        'nama_ktp' => ['Nama KTP', 'Nama Sesuai KTP', 'Nama Identitas'],
        'nik' => ['NIK', 'Nomor NIK', 'No KTP'],
        'nomor_pelanggan' => ['Nomor WhatsApp', 'No WhatsApp', 'WhatsApp', 'Nomor HP', 'No HP', 'Telepon'],
        'kode_pelanggan' => ['Kode Pelanggan', 'Kode', 'Customer Code'],
        'alamat' => ['Alamat', 'Wilayah', 'Address'],
        'detail_alamat' => ['Detail Alamat', 'Detail Alamat (Opsional)', 'Rincian Alamat'],
        'paket' => ['Paket', 'Paket Layanan', 'Package'],
        'tagihan' => ['Tarif Langganan', 'Tarif', 'Tagihan', 'Harga', 'Nominal'],
        'status_pelanggan' => ['Status Pelanggan', 'Status Customer', 'Status Aktif'],
        'koordinat_x' => ['Koordinat X / Longitude', 'Koordinat X', 'Longitude'],
        'koordinat_y' => ['Koordinat Y / Latitude', 'Koordinat Y', 'Latitude'],
        'tanggal_daftar' => ['Tanggal Mulai Berlangganan', 'Tanggal Daftar'],
        'detail_alamat' => ['Detail Alamat', 'Alamat Lengkap'],
        'username_pppoe' => ['Username PPPoE', 'User PPPoE'],
        'merek_router' => ['Merek Router', 'Merk Router'],
        'keterangan_pelanggan' => ['Keterangan Pelanggan', 'Catatan Pelanggan'],
    ]);

    $required = ['nama', 'nomor_pelanggan', 'alamat', 'paket', 'tagihan', 'status_pelanggan'];
    $missing = [];
    foreach ($required as $field) {
        if (!isset($customerMap[$field])) {
            $missing[] = $field;
        }
    }

    if ($missing) {
        $labels = [
            'nama' => 'B (Nama Pelanggan)',
            'nomor_pelanggan' => 'E (Nomor WhatsApp)',
            'alamat' => 'G (Alamat)',
            'paket' => 'H (Paket)',
            'tagihan' => 'I (Tarif Langganan)',
            'status_pelanggan' => 'J (Status Pelanggan)',
        ];
        $missingLabels = array_map(
            static fn(string $field): string => $labels[$field] ?? $field,
            $missing
        );
        salamImportExcelResponse(
            false,
            'Kolom wajib pada sheet Data Pelanggan tidak ditemukan: ' . implode(', ', $missingLabels) . '.',
            0,
            0,
            [],
            0,
            0,
            400
        );
    }
}

$historyMap = [];
if ($historyRows) {
    $historyHeaders = array_shift($historyRows);
    array_shift($historyCellTypes);
    $historyMap = salamImportMapHeaders($historyHeaders, [
        'id_pelanggan' => ['ID Pelanggan', 'IDPel', 'Customer ID'],
        'periode' => ['Periode', 'Bulan', 'Periode Tagihan'],
        'masa_aktif_sampai' => ['Masa Aktif Sampai', 'Jatuh Tempo', 'Tanggal Jatuh Tempo'],
        'status_bayar' => ['Status Bayar', 'Status Pembayaran', 'Status'],
        'nominal_tagihan' => ['Nominal Tagihan', 'Tagihan', 'Nominal', 'Tarif'],
        'tanggal_bayar' => ['Tanggal Bayar', 'Tgl Bayar', 'Paid Date'],
        'nominal_dibayar' => ['Nominal Dibayar', 'Jumlah Dibayar', 'Pembayaran'],
    ]);

    $historyRequiredHeaders = [
        'id_pelanggan' => 'A (ID Pelanggan)',
        'periode' => 'B (Periode)',
        'masa_aktif_sampai' => 'C (Masa Aktif Sampai)',
        'status_bayar' => 'D (Status Bayar)',
        'nominal_tagihan' => 'E (Nominal Tagihan)',
        'tanggal_bayar' => 'F (Tanggal Bayar)',
        'nominal_dibayar' => 'G (Nominal Dibayar)',
    ];
    $historyMissing = [];
    foreach ($historyRequiredHeaders as $field => $label) {
        if (!isset($historyMap[$field])) {
            $historyMissing[] = $label;
        }
    }
    if ($historyMissing) {
        salamImportExcelResponse(
            false,
            'Kolom pada sheet Riwayat Tagihan tidak lengkap: ' . implode(', ', $historyMissing) . '.',
            0,
            0,
            [],
            0,
            0,
            400
        );
    }
}

$validationErrors = [];
$customerIdsInFile = [];
$customerRowsUsed = 0;
$historyRowsUsed = 0;

foreach ($customerRows as $index => $row) {
    $excelRow = $index + 2;
    $nonEmpty = array_filter($row, static fn($value): bool => trim((string) $value) !== '');
    if (!$nonEmpty) {
        continue;
    }

    $customerRowsUsed++;

    $requiredValues = [
        'nama' => 'Nama Pelanggan',
        'nomor_pelanggan' => 'Nomor WhatsApp',
        'alamat' => 'Alamat',
        'paket' => 'Paket',
        'tagihan' => 'Tarif Langganan',
        'status_pelanggan' => 'Status Pelanggan',
    ];
    foreach ($requiredValues as $field => $label) {
        if (salamImportRowValue($row, $customerMap, $field) === '') {
            $validationErrors[] = 'Sheet Data Pelanggan, baris ' . $excelRow
                . ', kolom ' . salamImportCellLabel($customerMap, $field, $label)
                . ': wajib diisi.';
        }
    }

    $tarifRaw = salamImportRowValue($row, $customerMap, 'tagihan');
    $tarif = salamImportNominal($tarifRaw);
    if ($tarifRaw !== '' && ($tarif === null || $tarif < 0)) {
        $validationErrors[] = 'Sheet Data Pelanggan, baris ' . $excelRow
            . ', kolom ' . salamImportCellLabel($customerMap, 'tagihan', 'Tarif Langganan')
            . ': harus berupa angka nol atau lebih.';
    }

    $statusRaw = salamImportRowValue($row, $customerMap, 'status_pelanggan');
    if ($statusRaw !== '' && salamImportNormalizeCustomerStatus($statusRaw) === null) {
        $validationErrors[] = 'Sheet Data Pelanggan, baris ' . $excelRow
            . ', kolom ' . salamImportCellLabel($customerMap, 'status_pelanggan', 'Status Pelanggan')
            . ': hanya boleh Aktif atau Tidak Aktif.';
    }

    $nomorRaw = salamImportRowValue($row, $customerMap, 'nomor_pelanggan');
    if ($nomorRaw !== '' && (salamNormalisasiWhatsApp($nomorRaw) === '' || !preg_match('/^\+?[0-9\s().-]+$/D', $nomorRaw))) {
        $validationErrors[] = "Data Pelanggan baris {$excelRow}: nomor WhatsApp tidak valid. Gunakan format 08..., 62..., atau +62....";
    }
    $tanggalRaw = salamImportRowValue($row, $customerMap, 'tanggal_daftar');
    if ($tanggalRaw !== '' && salamImportNormalizeDate($tanggalRaw) === null) {
        $validationErrors[] = "Data Pelanggan baris {$excelRow}: tanggal mulai harus berupa tanggal yang valid.";
    }
    try {
        salamParseKoordinatBilling(
            salamImportRowValue($row, $customerMap, 'koordinat_x'),
            salamImportRowValue($row, $customerMap, 'koordinat_y')
        );
    } catch (RuntimeException $error) {
        $validationErrors[] = "Data Pelanggan baris {$excelRow}: " . $error->getMessage();
    }
    foreach (['detail_alamat' => 255, 'username_pppoe' => 255] as $field => $maxLength) {
        $value = salamImportRowValue($row, $customerMap, $field);
        $label = $field === 'detail_alamat' ? 'Detail Alamat' : 'Username PPPoE';
        if (!preg_match('/\A.{0,' . $maxLength . '}\z/us', $value)
            || ($field === 'username_pppoe' && preg_match('/[\x00-\x20\x7f]/', $value))) {
            $validationErrors[] = "Data Pelanggan baris {$excelRow}: {$label} tidak valid.";
        }
    }
    try {
        salamValidasiCatatanPelanggan([
            'merek_router' => salamImportRowValue($row, $customerMap, 'merek_router'),
            'keterangan_pelanggan' => salamImportRowValue($row, $customerMap, 'keterangan_pelanggan'),
        ]);
    } catch (InvalidArgumentException $error) {
        $validationErrors[] = "Data Pelanggan baris {$excelRow}: " . $error->getMessage();
    }

    $nik = preg_replace('/\s+/', '', salamImportRowValue($row, $customerMap, 'nik')) ?? '';
    if ($nik !== '' && !preg_match('/^[0-9]{8,32}$/', $nik)) {
        $validationErrors[] = 'Sheet Data Pelanggan, baris ' . $excelRow
            . ', kolom ' . salamImportCellLabel($customerMap, 'nik', 'NIK')
            . ': jika diisi harus berupa 8-32 angka.';
    }

    $idPelanggan = salamImportRowValue($row, $customerMap, 'id_pelanggan');
    if ($idPelanggan === '-') {
        $validationErrors[] = "Data Pelanggan baris {$excelRow}: isi ID Pelanggan sebagai teks, atau kosongkan untuk nomor otomatis.";
    }
    foreach (['id_pelanggan' => 'ID Pelanggan', 'nik' => 'NIK', 'nomor_pelanggan' => 'Nomor WhatsApp', 'username_pppoe' => 'Username PPPoE'] as $field => $label) {
        if (isset($customerMap[$field]) && salamImportIdentifierNeedsText(
            salamImportRowValue($row, $customerMap, $field),
            $customerCellTypes[$index][$customerMap[$field]] ?? ''
        )) {
            $validationErrors[] = "Data Pelanggan baris {$excelRow}: masukkan {$label} asli sebagai teks.";
        }
    }
    if ($idPelanggan !== '') {
        $idKey = salamImportCustomerKey($idPelanggan);
        if (isset($customerIdsInFile[$idKey])) {
            $validationErrors[] = 'Sheet Data Pelanggan, baris ' . $excelRow
                . ', kolom ' . salamImportCellLabel($customerMap, 'id_pelanggan', 'ID Pelanggan')
                . ': ID ' . $idPelanggan . ' duplikat dengan baris ' . $customerIdsInFile[$idKey] . '.';
        } else {
            $customerIdsInFile[$idKey] = $excelRow;
        }
    }
}

$historyKeysInFile = [];
$history2025InFile = [];
foreach ($historyRows as $index => $row) {
    $excelRow = $index + 2;
    $nonEmpty = array_filter($row, static fn($value): bool => trim((string) $value) !== '');
    if (!$nonEmpty) {
        continue;
    }

    $historyRowsUsed++;

    foreach ([
        'id_pelanggan' => 'ID Pelanggan',
        'periode' => 'Periode',
        'status_bayar' => 'Status Bayar',
        'nominal_tagihan' => 'Nominal Tagihan',
    ] as $field => $label) {
        if (salamImportRowValue($row, $historyMap, $field) === '') {
            $validationErrors[] = 'Sheet Riwayat Tagihan, baris ' . $excelRow
                . ', kolom ' . salamImportCellLabel($historyMap, $field, $label)
                . ': wajib diisi.';
        }
    }

    $idPelanggan = salamImportRowValue($row, $historyMap, 'id_pelanggan');
    if ($idPelanggan === '-' || salamImportIdentifierNeedsText($idPelanggan, $historyCellTypes[$index][$historyMap['id_pelanggan']] ?? '')) {
        $validationErrors[] = "Riwayat Tagihan baris {$excelRow}: gunakan ID Pelanggan yang valid dalam format teks.";
    }
    $periodeRaw = salamImportRowValue($row, $historyMap, 'periode');
    $periode = salamImportNormalizePeriod($periodeRaw);
    if ($periodeRaw !== '' && $periode === null) {
        $validationErrors[] = 'Sheet Riwayat Tagihan, baris ' . $excelRow
            . ', kolom ' . salamImportCellLabel($historyMap, 'periode', 'Periode')
            . ': gunakan format YYYY-MM.';
    }

    $masaAktifRaw = salamImportRowValue($row, $historyMap, 'masa_aktif_sampai');
    if ($masaAktifRaw !== '' && salamImportNormalizeDate($masaAktifRaw) === null) {
        $validationErrors[] = 'Sheet Riwayat Tagihan, baris ' . $excelRow
            . ', kolom ' . salamImportCellLabel($historyMap, 'masa_aktif_sampai', 'Masa Aktif Sampai')
            . ': gunakan format YYYY-MM-DD.';
    }

    $statusRaw = salamImportRowValue($row, $historyMap, 'status_bayar');
    $statusBayar = salamImportNormalizeStatus($statusRaw);
    if ($statusRaw !== '' && $statusBayar === null) {
        $validationErrors[] = 'Sheet Riwayat Tagihan, baris ' . $excelRow
            . ', kolom ' . salamImportCellLabel($historyMap, 'status_bayar', 'Status Bayar')
            . ': hanya boleh Lunas atau Belum Lunas.';
    }

    $nominalRaw = salamImportRowValue($row, $historyMap, 'nominal_tagihan');
    $nominal = salamImportNominal($nominalRaw);
    if ($nominalRaw !== '' && ($nominal === null || $nominal < 0)) {
        $validationErrors[] = 'Sheet Riwayat Tagihan, baris ' . $excelRow
            . ', kolom ' . salamImportCellLabel($historyMap, 'nominal_tagihan', 'Nominal Tagihan')
            . ': harus berupa angka nol atau lebih.';
    }

    $tanggalBayarRaw = salamImportRowValue($row, $historyMap, 'tanggal_bayar');
    $nominalDibayarRaw = salamImportRowValue($row, $historyMap, 'nominal_dibayar');
    $nominalDibayar = $nominalDibayarRaw !== '' ? salamImportNominal($nominalDibayarRaw) : null;

    if ($statusBayar === 'Lunas') {
        if ($tanggalBayarRaw === '') {
            $validationErrors[] = 'Sheet Riwayat Tagihan, baris ' . $excelRow
                . ', kolom ' . salamImportCellLabel($historyMap, 'tanggal_bayar', 'Tanggal Bayar')
                . ': wajib diisi ketika status Lunas.';
        } elseif (salamImportNormalizeDate($tanggalBayarRaw) === null) {
            $validationErrors[] = 'Sheet Riwayat Tagihan, baris ' . $excelRow
                . ', kolom ' . salamImportCellLabel($historyMap, 'tanggal_bayar', 'Tanggal Bayar')
                . ': gunakan format YYYY-MM-DD.';
        }
        if ($nominalDibayarRaw === '') {
            $validationErrors[] = 'Sheet Riwayat Tagihan, baris ' . $excelRow
                . ', kolom ' . salamImportCellLabel($historyMap, 'nominal_dibayar', 'Nominal Dibayar')
                . ': wajib diisi ketika status Lunas.';
        } elseif ($nominalDibayar === null || $nominalDibayar < 0) {
            $validationErrors[] = 'Sheet Riwayat Tagihan, baris ' . $excelRow
                . ', kolom ' . salamImportCellLabel($historyMap, 'nominal_dibayar', 'Nominal Dibayar')
                . ': harus berupa angka nol atau lebih.';
        }
    } elseif ($statusBayar === 'Belum Lunas') {
        if ($tanggalBayarRaw !== '') {
            $validationErrors[] = 'Sheet Riwayat Tagihan, baris ' . $excelRow
                . ', kolom ' . salamImportCellLabel($historyMap, 'tanggal_bayar', 'Tanggal Bayar')
                . ': harus dikosongkan ketika status Belum Lunas.';
        }
        if ($nominalDibayarRaw !== '' && ($nominalDibayar === null || $nominalDibayar != 0.0)) {
            $validationErrors[] = 'Sheet Riwayat Tagihan, baris ' . $excelRow
                . ', kolom ' . salamImportCellLabel($historyMap, 'nominal_dibayar', 'Nominal Dibayar')
                . ': untuk Belum Lunas harus kosong atau 0.';
        }
    }

    if ($idPelanggan !== '' && $periode !== null) {
        $customerKey = salamImportCustomerKey($idPelanggan);
        $historyKey = $customerKey . '|' . $periode;
        if (str_starts_with($periode, '2025-')) {
            if (isset($history2025InFile[$customerKey]) && $history2025InFile[$customerKey] !== $periode) {
                $validationErrors[] = "Riwayat Tagihan baris {$excelRow}: ada beberapa periode 2025 untuk {$idPelanggan}. Periksa saldo 2025 sebelum impor.";
            }
            $history2025InFile[$customerKey] = $periode;
        }
        if (isset($historyKeysInFile[$historyKey])) {
            $validationErrors[] = 'Sheet Riwayat Tagihan, baris ' . $excelRow
                . ': ID ' . $idPelanggan . ' dan periode ' . date('m/Y', strtotime($periode))
                . ' duplikat dengan baris ' . $historyKeysInFile[$historyKey] . '.';
        } else {
            $historyKeysInFile[$historyKey] = $excelRow;
        }
    }
}

if ($validationErrors) {
    salamImportExcelResponse(
        false,
        'Import dibatalkan. Perbaiki seluruh kolom yang ditandai; belum ada data yang disimpan.',
        0,
        0,
        $validationErrors,
        0,
        0,
        400,
        $customerRowsUsed,
        $historyRowsUsed
    );
}

if ($customerRowsUsed + $historyRowsUsed === 0) {
    salamImportExcelResponse(false, 'File belum berisi data pelanggan atau riwayat tagihan.', 0, 0, [], 0, 0, 400);
}

require_once __DIR__ . '/db_samiran.php';
if (!salamDetailPelangganTableReady($koneksi)) {
    salamImportExcelResponse(false, 'Penyimpanan profil pelanggan belum tersedia.', 0, 0, [], 0, 0, 500);
}

$failed = 0;
$historyFailed = 0;
$nomorDikunci = false;
$pelangganBaru = [];
$identitasDitolak = [];

try {
    salamKunciNomorPelanggan($koneksi);
    $nomorDikunci = true;

    // Periksa referensi sebelum membuat pelanggan baru. ID kosong di sheet
    // pelanggan tetap dapat dibuat otomatis, tetapi tidak dapat dirujuk histori.
    foreach ($historyRows as $index => $row) {
        $idPelanggan = salamImportRowValue($row, $historyMap, 'id_pelanggan');
        if ($idPelanggan === '') {
            continue;
        }
        $key = salamImportCustomerKey($idPelanggan);
        if (isset($customerIdsInFile[$key]) || isset($identitasDitolak[$key])) {
            continue;
        }
        $matches = salamImportFindCustomers($koneksi, $idPelanggan);
        if (count($matches) !== 1) {
            $identitasDitolak[$key] = $matches
                ? "ID Pelanggan {$idPelanggan} memiliki lebih dari satu data lama. Periksa di Dashboard."
                : "ID Pelanggan {$idPelanggan} tidak ditemukan di database atau sheet Data Pelanggan.";
        }
    }

    foreach ($customerRows as $index => $row) {
        if (!array_filter($row, static fn($value): bool => trim((string) $value) !== '')) {
            continue;
        }
        $excelRow = $index + 2;
        $idPelanggan = salamImportRowValue($row, $customerMap, 'id_pelanggan');
        $key = salamImportCustomerKey($idPelanggan);
        $nama = salamImportRowValue($row, $customerMap, 'nama');
        $alamat = salamNormalisasiAlamatInput(salamImportRowValue($row, $customerMap, 'alamat'));
        $kode = salamImportRowValue($row, $customerMap, 'kode_pelanggan');
        $kode = $kode !== '' ? $kode : salamImportGenerateCustomerCode($alamat, $nama);
        $transaction = false;

        try {
            $matches = $idPelanggan === '' ? [] : salamImportFindCustomers($koneksi, $idPelanggan);
            if (count($matches) > 1) {
                throw new DomainException("ID Pelanggan {$idPelanggan} memiliki lebih dari satu data lama. Periksa di Dashboard.");
            }
            if ($matches) {
                if (!salamImportSameCustomer($matches[0], $nama, $alamat)) {
                    throw new DomainException("Nama atau alamat berbeda dari pelanggan {$idPelanggan} yang tersimpan.");
                }
                $skipped++;
                $errors[] = "Data Pelanggan baris {$excelRow}: {$idPelanggan} sudah ada. Data tersimpan dipertahankan.";
                continue;
            }

            if ($kode !== '') {
                $stmt = salamImportQuery($koneksi, 'SELECT nama, alamat FROM pelanggan_samiran WHERE kode_pelanggan = ? AND alamat = ? LIMIT 2', [$kode, $alamat]);
                $matches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();
                if ($matches) {
                    if ($idPelanggan === '' && count($matches) === 1 && salamImportSameCustomer($matches[0], $nama, $alamat)) {
                        $skipped++;
                        $errors[] = "Data Pelanggan baris {$excelRow}: pelanggan dengan kode {$kode} sudah ada.";
                        continue;
                    }
                    throw new DomainException("Kode pelanggan {$kode} sudah dipakai di alamat tersebut. Periksa ID pelanggan.");
                }
            } elseif ($idPelanggan === '') {
                throw new DomainException('Isi ID atau Kode Pelanggan agar unggahan ulang dapat dikenali.');
            }

            $tarif = salamImportNominal(salamImportRowValue($row, $customerMap, 'tagihan'));
            $status = salamImportNormalizeCustomerStatus(salamImportRowValue($row, $customerMap, 'status_pelanggan'));
            $paket = salamImportRowValue($row, $customerMap, 'paket');
            // Simpan representasi kontak dari workbook. Pengiriman WA tetap memakai normalisasi Billing.
            $nomor = salamImportRowValue($row, $customerMap, 'nomor_pelanggan');
            $namaKtp = salamImportRowValue($row, $customerMap, 'nama_ktp') ?: $nama;
            $nik = preg_replace('/\s+/', '', salamImportRowValue($row, $customerMap, 'nik')) ?? '';
            $tanggalMulai = salamImportNormalizeDate(salamImportRowValue($row, $customerMap, 'tanggal_daftar'));
            $detailAlamat = salamImportRowValue($row, $customerMap, 'detail_alamat');
            $usernamePppoe = salamImportRowValue($row, $customerMap, 'username_pppoe');
            [$merek, $keterangan] = salamValidasiCatatanPelanggan([
                'merek_router' => salamImportRowValue($row, $customerMap, 'merek_router'),
                'keterangan_pelanggan' => salamImportRowValue($row, $customerMap, 'keterangan_pelanggan'),
            ]);
            [$x, $y] = salamParseKoordinatBilling(
                salamImportRowValue($row, $customerMap, 'koordinat_x'),
                salamImportRowValue($row, $customerMap, 'koordinat_y')
            );

            if (!$koneksi->begin_transaction()) {
                throw new RuntimeException('Penyimpanan pelanggan belum dapat dimulai.');
            }
            $transaction = true;
            if ($idPelanggan !== '') {
                salamPastikanNomorPelangganUnik($koneksi, $idPelanggan);
            }
            $stmt = salamImportQuery($koneksi, 'INSERT INTO pelanggan_samiran
                (id_pelanggan, kode_pelanggan, nama, nomor_pelanggan, alamat, paket, tarif_langganan, tagihan, status_pelanggan, tanggal_daftar, tanggal_pasang)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                $idPelanggan, $kode, $nama, $nomor, $alamat, $paket, $tarif, $tarif, $status, $tanggalMulai, '-',
            ]);
            $id = $stmt->insert_id;
            $stmt->close();
            $kodeWilayah = salamKodeWilayah($alamat);
            $idPad = str_pad((string) $id, 5, '0', STR_PAD_LEFT);
            $nomorBaru = $idPelanggan !== '' ? $idPelanggan : $kodeWilayah . '-' . $idPad;
            if ($idPelanggan === '') {
                salamPastikanNomorPelangganUnik($koneksi, $nomorBaru, $id);
            }
            salamImportQuery($koneksi, 'UPDATE pelanggan_samiran SET id_pelanggan = ?, nomor_invoice = ? WHERE id = ?',
                [$nomorBaru, $kodeWilayah . '/INV/' . $idPad . '/' . date('m/Y'), $id])->close();
            if ($detailAlamat !== '') {
                salamSimpanDetailAlamat($koneksi, $id, $detailAlamat);
            }
            salamUpsertPelangganDetailBilling($koneksi, $id, $namaKtp, $nik, '');
            if ($merek !== '' || $keterangan !== '') {
                salamSimpanCatatanPelanggan($koneksi, $id, $merek, $keterangan);
            }
            if ($usernamePppoe !== '') {
                salamImportQuery($koneksi, 'UPDATE pelanggan_detail_samiran SET username_pppoe_referensi = ? WHERE pelanggan_id = ?',
                    [$usernamePppoe, $id])->close();
            }
            if ($x !== null && $y !== null) {
                salamUpdatePelangganKoordinatBilling($koneksi, $id, $x, $y);
            }
            if (!$koneksi->commit()) {
                throw new RuntimeException('Pelanggan gagal disimpan.');
            }
            $transaction = false;
            $pelangganBaru[$id] = true;
            $imported++;
        } catch (Throwable $error) {
            if ($transaction) {
                $koneksi->rollback();
            }
            $failed++;
            $message = $error instanceof DomainException || $error instanceof InvalidArgumentException
                ? $error->getMessage() : 'Pelanggan gagal disimpan. Periksa data dan pembaruan database.';
            $errors[] = "Data Pelanggan baris {$excelRow}: {$message}";
            if ($key !== '') {
                $identitasDitolak[$key] = 'Identitas pelanggan pada sheet Data Pelanggan perlu diperiksa.';
            }
        }
    }

    foreach ($historyRows as $index => $row) {
        if (!array_filter($row, static fn($value): bool => trim((string) $value) !== '')) {
            continue;
        }
        $excelRow = $index + 2;
        $idPelanggan = salamImportRowValue($row, $historyMap, 'id_pelanggan');
        $key = salamImportCustomerKey($idPelanggan);
        $periode = salamImportNormalizePeriod(salamImportRowValue($row, $historyMap, 'periode'));
        $periodeYm = substr($periode, 0, 7);
        $transaction = false;

        try {
            if (isset($identitasDitolak[$key])) {
                throw new DomainException($identitasDitolak[$key]);
            }
            $matches = salamImportFindCustomers($koneksi, $idPelanggan);
            if (count($matches) !== 1) {
                throw new DomainException("ID Pelanggan {$idPelanggan} tidak dapat ditautkan ke satu pelanggan.");
            }
            $id = (int) $matches[0]['id'];
            $status = salamImportNormalizeStatus(salamImportRowValue($row, $historyMap, 'status_bayar'));
            $nominal = salamImportNominal(salamImportRowValue($row, $historyMap, 'nominal_tagihan'));
            $jatuhTempo = salamImportNormalizeDate(salamImportRowValue($row, $historyMap, 'masa_aktif_sampai'))
                ?? date('Y-m-t', strtotime($periode));
            $tanggalBayar = $status === 'Lunas' ? salamImportNormalizeDate(salamImportRowValue($row, $historyMap, 'tanggal_bayar')) : null;
            $dibayar = $status === 'Lunas' ? salamImportNominal(salamImportRowValue($row, $historyMap, 'nominal_dibayar')) : null;

            if (!$koneksi->begin_transaction()) {
                throw new RuntimeException('Penyimpanan riwayat belum dapat dimulai.');
            }
            $transaction = true;
            $stmt = salamImportQuery($koneksi, 'SELECT * FROM pelanggan_samiran WHERE id = ? FOR UPDATE', [$id]);
            $customer = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$customer || salamImportCustomerKey((string) $customer['id_pelanggan']) !== $key) {
                throw new DomainException('Data pelanggan berubah. Periksa kembali ID pelanggan.');
            }
            $stmt = salamImportQuery($koneksi, "SELECT * FROM tagihan_samiran WHERE pelanggan_id = ?
                AND DATE_FORMAT(periode, '%Y-%m') = ? LIMIT 2 FOR UPDATE", [$id, $periodeYm]);
            $records = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            if (str_starts_with($periodeYm, '2025-')) {
                $stmt = salamImportQuery($koneksi, "SELECT id FROM tagihan_samiran WHERE pelanggan_id = ?
                    AND periode >= '2025-01-01' AND periode < '2026-01-01'
                    AND DATE_FORMAT(periode, '%Y-%m') <> ? LIMIT 1 FOR UPDATE", [$id, $periodeYm]);
                $periode2025Lain = $stmt->get_result()->num_rows > 0;
                $stmt->close();
                if ($periode2025Lain) {
                    throw new DomainException('Sudah ada saldo 2025 pada periode lain. Periksa data lama sebelum menambah riwayat.');
                }
            }
            $masterPeriode = substr((string) $customer['waktu'], 0, 7) === $periodeYm;
            if (count($records) > 1 || ($records && $masterPeriode)) {
                throw new DomainException('Ada lebih dari satu catatan tagihan pada periode ini. Periksa data yang sudah tersimpan.');
            }
            $existing = $records[0] ?? ($masterPeriode && !isset($pelangganBaru[$id]) ? $customer : null);
            if ($existing) {
                $existingJatuhTempo = $existing['tanggal_jatuh_tempo'] ?? $existing['langganan_selesai'] ?? '';
                $existingNominal = $existing['nominal_tagihan'] ?? $existing['tagihan'];
                // Tagihan master yang lunas menyimpan saldo Rp0. Nominal bayarnya tetap dapat dibandingkan.
                $nominalCocok = ($masterPeriode && $status === 'Lunas') || (float) $existingNominal === $nominal;
                if ($existing['status_bayar'] !== $status || !$nominalCocok
                    || substr((string) $existingJatuhTempo, 0, 10) !== $jatuhTempo
                    || ($status === 'Lunas' && ((float) $existing['nominal_dibayar'] !== $dibayar
                        || substr((string) $existing['tanggal_bayar'], 0, 10) !== $tanggalBayar))) {
                    throw new DomainException('Tagihan periode ini sudah ada dengan rincian berbeda. Data lama dipertahankan.');
                }
                $koneksi->rollback();
                $transaction = false;
                $historySkipped++;
                $errors[] = "Riwayat Tagihan baris {$excelRow}: periode {$periodeYm} sudah tersimpan.";
                continue;
            }

            $invoice = salamKodeWilayah((string) $customer['alamat']) . '/INV/'
                . str_pad((string) $id, 5, '0', STR_PAD_LEFT) . '/' . date('m/Y', strtotime($periode));
            if ($masterPeriode) {
                // Pelanggan baru sudah mendapat baris berjalan dari trigger. Isi hanya master untuk periode yang sama.
                salamImportQuery($koneksi, 'UPDATE pelanggan_samiran SET langganan_selesai = ?, status_bayar = ?,
                    tagihan = ?, tanggal_bayar = ?, nominal_dibayar = ?, nomor_invoice = ? WHERE id = ?', [
                    $jatuhTempo, $status, $nominal, $tanggalBayar, $dibayar, $invoice, $id,
                ])->close();
            } else {
                salamImportQuery($koneksi, 'INSERT INTO tagihan_samiran
                    (pelanggan_id, periode, id_pelanggan_snapshot, nama_snapshot, alamat_snapshot, paket_snapshot, tarif_snapshot,
                     nominal_tagihan, status_bayar, tanggal_jatuh_tempo, tanggal_bayar, nominal_dibayar, nomor_invoice)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                    $id, $periode, $customer['id_pelanggan'], $customer['nama'], $customer['alamat'], $customer['paket'],
                    $customer['tarif_langganan'], $nominal, $status, $jatuhTempo, $tanggalBayar, $dibayar, $invoice,
                ])->close();
            }

            if (!$koneksi->commit()) {
                throw new RuntimeException('Riwayat gagal disimpan.');
            }
            $transaction = false;
            $historyImported++;
        } catch (Throwable $error) {
            if ($transaction) {
                $koneksi->rollback();
            }
            $historyFailed++;
            $message = $error instanceof DomainException ? $error->getMessage() : 'Riwayat gagal disimpan. Periksa data dan pembaruan database.';
            $errors[] = "Riwayat Tagihan baris {$excelRow}: {$message}";
        }
    }
} catch (Throwable $error) {
    $failed = max($failed, $customerRowsUsed - $imported - $skipped);
    $historyFailed = max($historyFailed, $historyRowsUsed - $historyImported - $historySkipped);
    $errors[] = 'Impor belum dapat dilanjutkan. Silakan coba lagi.';
} finally {
    if ($nomorDikunci) {
        salamLepasKunciNomorPelanggan($koneksi);
    }
}

$success = $imported + $historyImported + $skipped + $historySkipped > 0;
salamImportExcelResponse(
    $success,
    $success ? 'Impor Excel selesai diproses.' : 'Impor gagal. Periksa catatan di bawah.',
    $imported,
    $skipped,
    $errors,
    $historyImported,
    $historySkipped,
    $success ? 200 : 400,
    $failed,
    $historyFailed
);
