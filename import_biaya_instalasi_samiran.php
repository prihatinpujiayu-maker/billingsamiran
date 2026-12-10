<?php
session_start();

require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/samiran_xlsx_import_helper.php';

header('Content-Type: application/json; charset=utf-8');
salamRequireSuperAdmin();

const BIAYA_IMPORT_MAX_BYTES = 5242880;
const BIAYA_IMPORT_MAX_ROWS = 1000;

function biayaImportResponse(
    bool $success,
    string $message,
    array $data = [],
    int $httpCode = 200
): void {
    http_response_code($httpCode);
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function biayaImportMapHeaders(array $headers): array
{
    $aliases = [
        'id_pelanggan' => ['ID Pelanggan', 'Kode Pelanggan'],
        'nama_pelanggan' => ['Pelanggan', 'Nama Pelanggan', 'Nama'],
        'nominal' => ['Nominal', 'Nominal Biaya', 'Nominal Biaya Rp', 'Biaya Instalasi'],
        'tanggal_instalasi' => ['Tanggal Instalasi'],
        'status_bayar' => ['Status', 'Status Bayar', 'Status Pembayaran'],
        'tanggal_bayar' => ['Tanggal Bayar', 'Tanggal Pembayaran'],
        'keterangan' => ['Keterangan'],
    ];

    $lookup = [];
    foreach ($aliases as $field => $names) {
        foreach ($names as $name) {
            $lookup[salamImportHeaderKey($name)] = $field;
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

function biayaImportValue(array $row, array $map, string $field): string
{
    if (!isset($map[$field])) {
        return '';
    }

    return trim((string) ($row[$map[$field]] ?? ''));
}

function biayaImportAnalyze(mysqli $koneksi, string $path): array
{
    $shared = salamImportSharedStrings($path);
    $sheets = salamImportWorkbookSheets($path);
    $rows = [];
    $headerIndex = null;
    $headerMap = [];

    foreach ($sheets as $entry) {
        $sheetRows = salamImportReadSheetRows(
            $path,
            $entry,
            $shared,
            BIAYA_IMPORT_MAX_ROWS + 20
        );

        foreach (array_slice($sheetRows, 0, 20, true) as $index => $candidate) {
            $candidateMap = biayaImportMapHeaders($candidate);
            if (isset($candidateMap['id_pelanggan'], $candidateMap['nominal'])) {
                $rows = $sheetRows;
                $headerIndex = $index;
                $headerMap = $candidateMap;
                break 2;
            }
        }
    }

    if ($headerIndex === null) {
        return [
            'success' => false,
            'message' => 'Header ID Pelanggan dan Nominal tidak ditemukan di file Excel.',
        ];
    }

    $dataRows = array_slice($rows, $headerIndex + 1);
    if (count($dataRows) > BIAYA_IMPORT_MAX_ROWS) {
        return [
            'success' => false,
            'message' => 'Maksimal 1.000 baris data per proses import.',
        ];
    }

    $records = [];
    $seenIds = [];
    $skippedNoNominal = 0;

    foreach ($dataRows as $offset => $row) {
        $excelRow = $headerIndex + $offset + 2;
        $nominalRaw = biayaImportValue($row, $headerMap, 'nominal');

        if ($nominalRaw === '') {
            $skippedNoNominal++;
            continue;
        }

        $idPelanggan = biayaImportValue($row, $headerMap, 'id_pelanggan');
        $record = [
            'row' => $excelRow,
            'id_pelanggan' => $idPelanggan,
            'nama_file' => biayaImportValue($row, $headerMap, 'nama_pelanggan'),
            'nominal' => salamImportNominal($nominalRaw),
            'tanggal_instalasi' => null,
            'status_bayar' => null,
            'tanggal_bayar' => null,
            'keterangan' => biayaImportValue($row, $headerMap, 'keterangan'),
            'errors' => [],
        ];

        if ($idPelanggan === '') {
            $record['errors'][] = 'ID Pelanggan wajib diisi.';
        }
        if (
            $record['nominal'] === null
            || $record['nominal'] <= 0
            || $record['nominal'] > 9999999999.99
        ) {
            $record['nominal'] = null;
            $record['errors'][] = 'Nominal harus berupa angka lebih dari 0.';
        }

        $tanggalInstalasiRaw = biayaImportValue($row, $headerMap, 'tanggal_instalasi');
        if ($tanggalInstalasiRaw !== '') {
            $record['tanggal_instalasi'] = salamImportNormalizeDate($tanggalInstalasiRaw);
            if ($record['tanggal_instalasi'] === null) {
                $record['errors'][] = 'Tanggal Instalasi tidak valid.';
            }
        }

        $statusRaw = biayaImportValue($row, $headerMap, 'status_bayar');
        $record['status_bayar'] = $statusRaw === ''
            ? 'Belum Lunas'
            : salamImportNormalizeStatus($statusRaw);
        if ($record['status_bayar'] === null) {
            $record['errors'][] = 'Status harus Lunas atau Belum Lunas.';
        }

        $tanggalBayarRaw = biayaImportValue($row, $headerMap, 'tanggal_bayar');
        if ($tanggalBayarRaw !== '') {
            $record['tanggal_bayar'] = salamImportNormalizeDate($tanggalBayarRaw);
            if ($record['tanggal_bayar'] === null) {
                $record['errors'][] = 'Tanggal Bayar tidak valid.';
            }
        }
        if ($record['status_bayar'] === 'Lunas' && $record['tanggal_bayar'] === null) {
            $record['errors'][] = 'Tanggal Bayar wajib diisi jika status Lunas.';
        }
        if ($record['status_bayar'] === 'Belum Lunas') {
            $record['tanggal_bayar'] = null;
        }

        $idKey = strtoupper($idPelanggan);
        if ($idKey !== '' && isset($seenIds[$idKey])) {
            $firstIndex = $seenIds[$idKey];
            $records[$firstIndex]['errors'][] =
                'ID Pelanggan duplikat di file; kedua baris tidak akan diimpor.';
            $record['errors'][] =
                'ID Pelanggan duplikat di file; kedua baris tidak akan diimpor.';
        } elseif ($idKey !== '') {
            $seenIds[$idKey] = count($records);
        }

        $records[] = $record;
    }

    $customers = [];
    $customerResult = $koneksi->query(
        "SELECT
            p.id,
            p.id_pelanggan,
            p.nama,
            b.id AS biaya_id
         FROM pelanggan_samiran p
         LEFT JOIN biaya_instalasi_samiran b ON b.pelanggan_id = p.id"
    );
    if (!$customerResult) {
        return [
            'success' => false,
            'message' => 'Gagal mencocokkan pelanggan: ' . $koneksi->error,
        ];
    }

    while ($customer = $customerResult->fetch_assoc()) {
        $key = strtoupper(trim((string) $customer['id_pelanggan']));
        if (array_key_exists($key, $customers)) {
            $customers[$key] = null;
        } else {
            $customers[$key] = $customer;
        }
    }
    $customerResult->free();

    $valid = [];
    $errors = [];
    $invalidRows = 0;
    $nameMismatches = 0;
    $newCount = 0;
    $updateCount = 0;

    foreach ($records as $record) {
        $idKey = strtoupper(trim($record['id_pelanggan']));
        if (!$record['errors']) {
            if (!isset($customers[$idKey]) || $customers[$idKey] === null) {
                $record['errors'][] = 'ID Pelanggan tidak ditemukan atau tidak unik di database.';
            } else {
                $customer = $customers[$idKey];
                $record['pelanggan_id'] = (int) $customer['id'];
                $record['nama_database'] = (string) $customer['nama'];
                $record['action'] = $customer['biaya_id'] === null ? 'Baru' : 'Perbarui';

                if ($record['action'] === 'Baru') {
                    $newCount++;
                } else {
                    $updateCount++;
                }

                if (
                    $record['nama_file'] !== ''
                    && salamImportHeaderKey($record['nama_file'])
                        !== salamImportHeaderKey($record['nama_database'])
                ) {
                    $record['nama_tidak_cocok'] = true;
                    $nameMismatches++;
                }

                $valid[] = $record;
            }
        }

        if ($record['errors']) {
            $invalidRows++;
            foreach ($record['errors'] as $error) {
                $errors[] = 'Baris ' . $record['row'] . ': ' . $error;
            }
        }
    }

    return [
        'success' => true,
        'message' => 'Pratinjau berhasil dibuat.',
        'summary' => [
            'total_rows' => count($dataRows),
            'ready' => count($valid),
            'new' => $newCount,
            'update' => $updateCount,
            'skipped_no_nominal' => $skippedNoNominal,
            'invalid' => $invalidRows,
            'name_mismatches' => $nameMismatches,
        ],
        'preview' => array_slice($valid, 0, 20),
        'errors' => array_slice($errors, 0, 40),
        'records' => $valid,
    ];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    biayaImportResponse(false, 'Metode tidak valid.', [], 405);
}

$action = (string) ($_POST['action'] ?? '');
if (!in_array($action, ['preview', 'import'], true)) {
    biayaImportResponse(false, 'Aksi import tidak valid.', [], 400);
}

if (!isset($_FILES['file_import']) || !is_array($_FILES['file_import'])) {
    biayaImportResponse(false, 'File Excel belum dipilih.', [], 400);
}

$file = $_FILES['file_import'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    biayaImportResponse(
        false,
        'Upload file gagal. Kode error: ' . (int) ($file['error'] ?? -1),
        [],
        400
    );
}

$fileSize = (int) ($file['size'] ?? 0);
if ($fileSize <= 0 || $fileSize > BIAYA_IMPORT_MAX_BYTES) {
    biayaImportResponse(false, 'Ukuran file maksimal 5 MB.', [], 400);
}

$extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
if ($extension !== 'xlsx') {
    biayaImportResponse(false, 'Format file harus Excel .xlsx.', [], 400);
}

$analysis = biayaImportAnalyze($koneksi, (string) $file['tmp_name']);
if (!$analysis['success']) {
    biayaImportResponse(false, $analysis['message'], [], 400);
}

if ($action === 'preview') {
    unset($analysis['records']);
    biayaImportResponse(true, $analysis['message'], $analysis);
}

if (!$analysis['records']) {
    biayaImportResponse(false, 'Tidak ada baris valid yang siap diimpor.', [
        'summary' => $analysis['summary'],
        'errors' => $analysis['errors'],
    ], 400);
}

if (!$koneksi->begin_transaction()) {
    biayaImportResponse(false, 'Gagal memulai transaksi import.', [], 500);
}

$statement = $koneksi->prepare(
    "INSERT INTO biaya_instalasi_samiran
        (pelanggan_id, nominal, status_bayar, tanggal_instalasi, tanggal_bayar, keterangan)
     VALUES (?, ?, ?, ?, ?, ?)
     ON DUPLICATE KEY UPDATE
        nominal = VALUES(nominal),
        status_bayar = VALUES(status_bayar),
        tanggal_instalasi = VALUES(tanggal_instalasi),
        tanggal_bayar = VALUES(tanggal_bayar),
        keterangan = VALUES(keterangan),
        deleted_at = NULL"
);

if (!$statement) {
    $koneksi->rollback();
    biayaImportResponse(false, 'Gagal menyiapkan penyimpanan import: ' . $koneksi->error, [], 500);
}

try {
    foreach ($analysis['records'] as $record) {
        $pelangganId = (int) $record['pelanggan_id'];
        $nominal = (float) $record['nominal'];
        $status = (string) $record['status_bayar'];
        $tanggalInstalasi = $record['tanggal_instalasi'];
        $tanggalBayar = $record['tanggal_bayar'];
        $keterangan = (string) $record['keterangan'];

        $statement->bind_param(
            'idssss',
            $pelangganId,
            $nominal,
            $status,
            $tanggalInstalasi,
            $tanggalBayar,
            $keterangan
        );

        if (!$statement->execute()) {
            throw new RuntimeException($statement->error);
        }
    }

    if (!$koneksi->commit()) {
        throw new RuntimeException($koneksi->error);
    }
} catch (Throwable $error) {
    $koneksi->rollback();
    $statement->close();
    biayaImportResponse(
        false,
        'Import dibatalkan; tidak ada perubahan yang disimpan. ' . $error->getMessage(),
        [],
        500
    );
}

$statement->close();
$summary = $analysis['summary'];
$summary['imported'] = $summary['new'] + $summary['update'];
$message = 'Import selesai. Baru: ' . $summary['new']
    . '; diperbarui: ' . $summary['update']
    . '; dilewati tanpa nominal: ' . $summary['skipped_no_nominal']
    . '; baris bermasalah: ' . $summary['invalid'] . '.';

biayaImportResponse(true, $message, [
    'summary' => $summary,
    'errors' => $analysis['errors'],
]);
