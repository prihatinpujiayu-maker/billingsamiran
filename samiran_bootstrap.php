<?php
/*
 * Bootstrap endpoint Billing multiwilayah.
 */
require_once __DIR__ . '/helpers_samiran.php';

function salamTableHasColumn(mysqli $koneksi, string $column): bool
{
    $column = $koneksi->real_escape_string($column);
    $result = $koneksi->query("SHOW COLUMNS FROM pelanggan_samiran LIKE '{$column}'");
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
    $stmt = $koneksi->prepare("UPDATE pelanggan_samiran SET detail_alamat = NULLIF(?, '') WHERE id = ?");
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
function salamValidasiProfilPelanggan(string $nama, string $paket, string $alamat, string $nik, string $nomor, ?string $nomorLama = null): string
{
    if ($nama === '' || $paket === '') {
        throw new InvalidArgumentException('Nama dan paket wajib diisi.');
    }
    if ($alamat === '') {
        throw new InvalidArgumentException('Alamat wajib diisi.');
    }
    if ($nik !== '' && !preg_match('/^[0-9]{8,32}$/D', $nik)) {
        throw new InvalidArgumentException('NIK harus berisi 8?32 angka.');
    }
    if ($nomor === '') {
        return '';
    }
    $normal = salamNormalisasiWhatsApp($nomor);
    if ($normal !== '' && preg_match('/^\+?[0-9\s().-]+$/D', $nomor)) {
        return $normal;
    }
    if ($nomor === $nomorLama) {
        return $nomor; // Pertahankan kontak lama yang sedang tidak diubah.
    }
    throw new InvalidArgumentException('Nomor WhatsApp tidak valid. Gunakan format 08..., 62..., atau +62....');
}

function salamKunciNomorPelanggan(mysqli $koneksi): void
{
    $hasil = $koneksi->query("SELECT GET_LOCK(CONCAT('salam_nomor_', SHA1(DATABASE())), 5)");
    if (!$hasil || (int) ($hasil->fetch_row()[0] ?? 0) !== 1) {
        throw new RuntimeException('Nomor pelanggan sedang diperiksa. Silakan coba lagi.');
    }
}

function salamLepasKunciNomorPelanggan(mysqli $koneksi): void
{
    $koneksi->query("SELECT RELEASE_LOCK(CONCAT('salam_nomor_', SHA1(DATABASE())))");
}

function salamPastikanNomorPelangganUnik(mysqli $koneksi, string $nomor, int $id = 0, ?string $nomorLama = null): void
{
    if ($nomor === $nomorLama) {
        return; // Data duplikat lama perlu diselesaikan oleh admin.
    }
    if ($nomor === '' || $nomor === '-') {
        throw new InvalidArgumentException('Isi nomor pelanggan yang valid.');
    }

    $stmt = $koneksi->prepare('SELECT id FROM pelanggan_samiran WHERE LOWER(TRIM(id_pelanggan)) = LOWER(?) AND id <> ? LIMIT 1');
    if (!$stmt || !$stmt->execute([$nomor, $id])) {
        throw new RuntimeException('Nomor pelanggan gagal diperiksa.');
    }
    $duplikat = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    if ($duplikat) {
        throw new InvalidArgumentException('Nomor pelanggan sudah dipakai. Gunakan nomor lain.');
    }
}
?>
