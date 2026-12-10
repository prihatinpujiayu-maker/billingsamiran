<?php
/** Helper aplikasi Billing multiwilayah. Nama file lama dipertahankan agar fitur yang sudah berjalan tidak rusak. */

function salamDaftarWilayahResmi(): array
{
    return [];
}

function salamWilayahDikeluarkanDariSamiran(?string $value): bool
{
    $alamatKey = salamNormalisasiKunci($value);
    if ($alamatKey === '') {
        return false;
    }

    foreach ([
        'banyuwangi',
        'baran',
        'gunungmanuk',
        'ngasemayu',
        'salam',
        'trosari',
        'waduk',
    ] as $wilayahKey) {
        if ($alamatKey === $wilayahKey || str_starts_with($alamatKey, $wilayahKey)) {
            return true;
        }
    }

    return false;
}

function salamNormalisasiKunci(?string $value): string
{
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }

    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($converted !== false) {
            $value = $converted;
        }
    }

    $value = strtolower($value);
    return preg_replace('/[^a-z0-9]+/', '', $value) ?? '';
}

function salamWilayahResmiDariInput(?string $value, bool $gunakanKoreksiTypo = true): ?string
{
    $key = salamNormalisasiKunci($value);
    if ($key === '') {
        return null;
    }

    $wilayah = salamDaftarWilayahResmi();
    if (isset($wilayah[$key])) {
        return $wilayah[$key];
    }

    if (!$gunakanKoreksiTypo) {
        return null;
    }

    // Koreksi typo hanya diterapkan pada wilayah yang terdaftar.
    $bestKey = null;
    $bestDistance = PHP_INT_MAX;
    foreach (array_keys($wilayah) as $knownKey) {
        $distance = levenshtein($key, $knownKey);
        if ($distance < $bestDistance) {
            $bestDistance = $distance;
            $bestKey = $knownKey;
        }
    }

    $maxDistance = strlen($key) >= 9 ? 2 : 1;
    return ($bestKey !== null && $bestDistance <= $maxDistance) ? $wilayah[$bestKey] : null;
}

function salamNormalisasiAlamatInput(?string $value): string
{
    $value = preg_replace('/\s+/', ' ', trim((string) $value)) ?? '';
    if ($value === '') {
        return '';
    }

    $value = salamPisahkanAlamatDetail($value)['alamat'];

    $resmi = salamWilayahResmiDariInput($value, true);
    if ($resmi !== null) {
        return $resmi;
    }

    return function_exists('mb_strtoupper')
        ? mb_strtoupper($value, 'UTF-8')
        : strtoupper($value);
}

function salamKodeWilayah(?string $value): string
{
    $wilayah = salamNamaWilayahDariAlamat($value);
    $key = salamNormalisasiKunci($wilayah);
    $codes = [
        'baran' => 'BRN',
        'gunungmanuk' => 'GNM',
        'ngasemayu' => 'NGA',
        'salam' => 'SLM',
        'trosari' => 'TRS',
        'waduk' => 'WDK',
    ];
    if (isset($codes[$key])) {
        return $codes[$key];
    }

    $raw = strtoupper(preg_replace('/[^a-z0-9]/i', '', $wilayah) ?? '');
    return str_pad(substr($raw, 0, 3), 3, 'X');
}

function salamNamaWilayahTampilan(?string $value): string
{
    $value = salamPisahkanAlamatDetail($value)['alamat'];
    $parts = preg_split('/[,;\r\n]+/u', $value, 2);
    $value = trim((string) ($parts[0] ?? ''));
    if ($value === '') {
        return '-';
    }

    $resmi = salamWilayahResmiDariInput($value, false);
    if ($resmi !== null) {
        return $resmi;
    }

    $normal = salamNormalisasiAlamatInput($value);
    return $normal !== '' ? $normal : '-';
}

function salamNamaWilayahDariAlamat(?string $value): string
{
    $alamat = salamPisahkanAlamatDetail($value)['alamat'];
    $parts = preg_split('/[,;\r\n]+/u', $alamat, 2);
    $wilayah = trim((string) ($parts[0] ?? ''));

    return salamNamaWilayahTampilan($wilayah);
}

function salamAmbilDaftarWilayah(mysqli $koneksi): array
{
    $wilayah = [];
    $seen = [];
    $add = static function ($value) use (&$wilayah, &$seen): void {
        $nama = salamNamaWilayahDariAlamat((string) $value);
        if ($nama === '' || $nama === '-' || salamIsWilayahSemua($nama)
            || salamWilayahDikeluarkanDariSamiran($nama)) {
            return;
        }

        $key = salamNormalisasiKunci($nama);
        if ($key === '' || isset($seen[$key])) {
            return;
        }
        $seen[$key] = true;
        $wilayah[] = $nama;
    };

    foreach (salamDaftarWilayahResmi() as $nama) {
        $add($nama);
    }

    $result = $koneksi->query("
        SELECT alamat
        FROM (
            SELECT alamat
            FROM pelanggan_samiran
            WHERE alamat IS NOT NULL AND TRIM(alamat) <> ''

            UNION

            SELECT alamat_snapshot AS alamat
            FROM tagihan_samiran
            WHERE alamat_snapshot IS NOT NULL AND TRIM(alamat_snapshot) <> ''
        ) AS daftar_wilayah
        ORDER BY alamat ASC
        LIMIT 3000
    ");
    if ($result instanceof mysqli_result) {
        while ($row = $result->fetch_assoc()) {
            $add($row['alamat'] ?? '');
        }
    }

    sort($wilayah, SORT_NATURAL | SORT_FLAG_CASE);
    return $wilayah;
}

function salamDaftarWilayahAkses(mysqli $koneksi): array
{
    if (salamCanAccessAllWilayah()) {
        return salamAmbilDaftarWilayah($koneksi);
    }

    $wilayah = salamWilayahLogin();
    if ($wilayah === '' || $wilayah === '-' || salamWilayahDikeluarkanDariSamiran($wilayah)) {
        return [];
    }

    return [$wilayah];
}

function salamPisahkanAlamatDetail(?string $alamat, ?string $detailAlamat = null): array
{
    $alamat = trim((string) $alamat);
    $detailAlamat = trim((string) $detailAlamat);

    $posisiDetail = strlen($alamat);
    if (preg_match('/[,;\r\n]/u', $alamat, $match, PREG_OFFSET_CAPTURE) === 1) {
        $posisiDetail = min($posisiDetail, (int) $match[0][1]);
    }
    if (preg_match('/(?<![\pL\pN])(?:(?:RT|RW)(?!\pL)|\d{1,3}\s*\/\s*\d{1,3}(?!\d))/iu', $alamat, $match, PREG_OFFSET_CAPTURE) === 1) {
        $posisiDetail = min($posisiDetail, (int) $match[0][1]);
    }

    if ($posisiDetail < strlen($alamat)) {
        $wilayah = trim(substr($alamat, 0, $posisiDetail), " \t\n\r\0\x0B,;");
        $detailLama = trim(substr($alamat, $posisiDetail), " \t\n\r\0\x0B,;");
        if ($wilayah !== '') {
            $alamat = $wilayah;
            if ($detailAlamat === '') {
                $detailAlamat = $detailLama;
            }
        }
    }

    return [
        'alamat' => $alamat,
        'detail_alamat' => $detailAlamat,
    ];
}

function salamRequireLogin(): void
{
    if (!salamIsSuperAdmin()) {
        header('Location: login.php');
        exit;
    }
}

function salamIsSuperAdmin(): bool
{
    return !empty($_SESSION['login'])
        && strtolower((string) ($_SESSION['role'] ?? '')) === 'superadmin';
}

function salamIsWilayahSemua(?string $value): bool
{
    return in_array(salamNormalisasiKunci($value), ['semua', 'semuawilayah', 'all'], true);
}

function salamIsAdminSemuaWilayah(): bool
{
    return !empty($_SESSION['login'])
        && strtolower((string) ($_SESSION['role'] ?? '')) === 'admin'
        && salamIsWilayahSemua($_SESSION['wilayah'] ?? '');
}

function salamCanAccessAllWilayah(): bool
{
    return salamIsSuperAdmin() || salamIsAdminSemuaWilayah();
}

function salamRequireSuperAdmin(): void
{
    salamRequireLogin();
    if (!salamIsSuperAdmin()) {
        http_response_code(403);
        exit('Akses hanya untuk Super Admin.');
    }
}

function salamWilayahLogin(): string
{
    if (salamIsSuperAdmin()) {
        return 'SEMUA WILAYAH';
    }

    return salamNamaWilayahDariAlamat($_SESSION['wilayah'] ?? '');
}

function salamKunciWilayahLogin(): string
{
    return salamNormalisasiKunci(salamNamaWilayahDariAlamat($_SESSION['wilayah'] ?? ''));
}

function salamSqlNormalisasiAlamat(string $column = 'alamat'): string
{
    if (!preg_match('/^[a-zA-Z0-9_.]+$/', $column)) {
        throw new InvalidArgumentException('Nama kolom alamat tidak valid.');
    }

    $raw = "LOWER(TRIM(COALESCE({$column}, '')))";
    $area = "SUBSTRING_INDEX({$raw}, ',', 1)";
    $area = "SUBSTRING_INDEX({$area}, ' rt', 1)";
    $area = "SUBSTRING_INDEX({$area}, ' rw', 1)";

    return "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(TRIM({$area}), ' ', ''), '-', ''), '_', ''), '.', ''), '/', ''))";
}

function salamScopeCondition(mysqli $koneksi, string $column = 'alamat'): string
{
    if (salamCanAccessAllWilayah()) {
        return '1=1';
    }

    $key = $koneksi->real_escape_string(salamKunciWilayahLogin());
    return salamSqlNormalisasiAlamat($column) . " = '{$key}'";
}

function salamWilayahFilterCondition(mysqli $koneksi, ?string $filter, string $column = 'alamat'): string
{
    $filter = trim((string) $filter);
    if ($filter === '' || strtolower($filter) === 'all' || strtolower($filter) === 'semua') {
        return '1=1';
    }

    $key = $koneksi->real_escape_string(salamNormalisasiKunci(salamNamaWilayahDariAlamat($filter)));
    if ($key === '') {
        return '1=0';
    }

    return salamSqlNormalisasiAlamat($column) . " = '{$key}'";
}

function salamCanAccessAlamat(?string $alamat): bool
{
    return salamCanAccessAllWilayah()
        || salamNormalisasiKunci(salamNamaWilayahDariAlamat($alamat)) === salamKunciWilayahLogin();
}

function salamFindPelangganById(mysqli $koneksi, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }

    $scope = salamScopeCondition($koneksi, 'alamat');
    $stmt = $koneksi->prepare("SELECT * FROM pelanggan_samiran WHERE id = ? AND {$scope} LIMIT 1");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $row;
}

function salamNamaPaketTersedia(?string $paket): bool
{
    return !in_array(strtolower(trim((string) $paket)), ['', '-', 'belum diisi'], true);
}

function salamNamaPaketTampilan(?string $paket, float $tarif): string
{
    if (salamNamaPaketTersedia($paket)) {
        return trim($paket);
    }
    foreach ([150, 100, 85, 70, 50] as $tingkat) {
        if ($tarif >= $tingkat * 1000) {
            return "Paket {$tingkat}K";
        }
    }
    return $tarif > 0 ? 'Paket Rp ' . number_format($tarif, 0, ',', '.') : '-';
}

function salamBulananIndonesia(?string $date, bool $withDay = true): string
{
    if (!$date) return '-';
    $time = strtotime($date);
    if ($time === false) return '-';
    $months = [1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
    $month = $months[(int) date('n', $time)] ?? date('F', $time);
    return $withDay ? date('j', $time) . ' ' . $month . ' ' . date('Y', $time) : $month . ' ' . date('Y', $time);
}

function salamTanggalWaktuIndonesia(?string $dateTime = null): string
{
    $time = $dateTime ? strtotime($dateTime) : time();
    if ($time === false) $time = time();
    return salamBulananIndonesia(date('Y-m-d', $time), true) . ', ' . date('H:i', $time);
}

function salamNormalisasiWhatsApp(?string $number): string
{
    $number = preg_replace('/\D+/', '', (string) $number);
    if (str_starts_with($number, '00')) $number = substr($number, 2);
    if (str_starts_with($number, '0')) $number = '62' . substr($number, 1);
    elseif (str_starts_with($number, '8')) $number = '62' . $number;
    return preg_match('/^62\d{8,14}$/', $number) ? $number : '';
}

function salamCariPelangganWhatsAppDuplikat(mysqli $koneksi, ?string $number, int $excludeId = 0): ?array
{
    $normalizedNumber = salamNormalisasiWhatsApp($number);
    if ($normalizedNumber === '') {
        return null;
    }

    $stmt = $koneksi->prepare(
        "SELECT id, id_pelanggan, nama, nomor_pelanggan
         FROM pelanggan_samiran
         WHERE nomor_pelanggan IS NOT NULL AND TRIM(nomor_pelanggan) <> ''"
    );
    if (!$stmt || !$stmt->execute()) {
        if ($stmt) $stmt->close();
        throw new RuntimeException('Gagal memeriksa nomor WhatsApp.');
    }

    $result = $stmt->get_result();
    while ($customer = $result->fetch_assoc()) {
        if ((int) $customer['id'] === $excludeId) {
            continue;
        }
        if (salamNormalisasiWhatsApp($customer['nomor_pelanggan'] ?? '') === $normalizedNumber) {
            $stmt->close();
            return $customer;
        }
    }

    $stmt->close();
    return null;
}

function salamRupiah($value): string
{
    return 'Rp' . number_format((float) $value, 0, ',', '.');
}
?>
