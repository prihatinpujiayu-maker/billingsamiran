<?php
/*
 * Bootstrap endpoint Billing multiwilayah.
 */
require_once __DIR__ . '/helpers_salam.php';

function salamTableHasColumn(mysqli $koneksi, string $column): bool
{
    $column = $koneksi->real_escape_string($column);
    $result = $koneksi->query("SHOW COLUMNS FROM pelanggan_salam LIKE '{$column}'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function salamDateIsValid(string $value): bool
{
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

function salamSimpanDetailAlamat(mysqli $koneksi, int $pelangganId, mixed $input): void
{
    if ($input === null) {
        return;
    }
    if (!is_string($input) || preg_match('/\A.{0,255}\z/us', $input) !== 1) {
        throw new InvalidArgumentException('Detail alamat maksimal 255 karakter.');
    }
    if (!salamTableHasColumn($koneksi, 'detail_alamat')) {
        throw new RuntimeException('Pasang pembaruan database detail alamat terlebih dahulu.');
    }

    $detailAlamat = trim($input);
    $stmt = $koneksi->prepare("UPDATE pelanggan_salam SET detail_alamat = NULLIF(?, '') WHERE id = ?");
    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan penyimpanan detail alamat.');
    }
    $stmt->bind_param('si', $detailAlamat, $pelangganId);
    $saved = $stmt->execute();
    $stmt->close();
    if (!$saved) {
        throw new RuntimeException('Gagal menyimpan detail alamat.');
    }
}
?>
