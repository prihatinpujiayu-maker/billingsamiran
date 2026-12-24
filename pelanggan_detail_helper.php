<?php
/**
 * Helper profil pelanggan Billing.
 * Nama KTP, NIK, dan Foto Rumah dikelola Billing.
 * Data teknis PPPoE tidak ditulis dari Billing.
 */
function salamDetailPelangganTableReady(mysqli $koneksi): bool
{
    $result = $koneksi->query("SHOW TABLES LIKE 'pelanggan_detail_samiran'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function salamGetPelangganDetail(mysqli $koneksi, int $pelangganId): array
{
    $default = [
        'nama_ktp' => '',
        'nik' => '',
        'foto_rumah' => '',
        'koordinat_x' => '',
        'koordinat_y' => '',
        'pppoe_user' => '',
        'merek_router' => '',
        'keterangan_pelanggan' => '',
    ];

    if ($pelangganId <= 0 || !salamDetailPelangganTableReady($koneksi)) {
        return $default;
    }

    $stmt = $koneksi->prepare(
        'SELECT *
         FROM pelanggan_detail_samiran
         WHERE pelanggan_id = ?
         LIMIT 1'
    );

    if (!$stmt) {
        return $default;
    }

    $stmt->bind_param('i', $pelangganId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();

    return array_merge($default, $row);
}

function salamPilihanMerekRouter(): array
{
    return ['TP-Link', 'TOTOLINK', 'MERCUSYS', 'Lainnya'];
}

function salamValidasiCatatanPelanggan(array $input): array
{
    $merek = trim((string) ($input['merek_router'] ?? ''));
    $keterangan = trim((string) ($input['keterangan_pelanggan'] ?? ''));
    if ($merek !== '' && !in_array($merek, salamPilihanMerekRouter(), true)) {
        throw new InvalidArgumentException('Pilih merek router yang tersedia.');
    }
    if (!preg_match('/\A.{0,500}\z/su', $keterangan)) {
        throw new InvalidArgumentException('Keterangan pelanggan maksimal 500 karakter.');
    }
    return [$merek, $keterangan];
}

function salamSimpanCatatanPelanggan(mysqli $koneksi, int $id, string $merek, string $keterangan): void
{
    $stmt = $koneksi->prepare("UPDATE pelanggan_detail_samiran
        SET merek_router = NULLIF(?, ''), keterangan_pelanggan = NULLIF(?, '')
        WHERE pelanggan_id = ?");
    if (!$stmt || !$stmt->execute([$merek, $keterangan, $id])) {
        throw new RuntimeException('Merek router dan keterangan pelanggan gagal disimpan.');
    }
    $stmt->close();
}

function salamFotoRumahUpload(array $file, string $idPelanggan = 'pelanggan'): ?string
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException(match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Foto melebihi batas unggahan server (' . ini_get('upload_max_filesize') . '). Pilih foto lebih kecil.',
            UPLOAD_ERR_PARTIAL => 'Foto hanya terunggah sebagian. Pilih ulang foto dan coba lagi.',
            UPLOAD_ERR_NO_TMP_DIR => 'Folder sementara PHP tidak tersedia di server.',
            UPLOAD_ERR_CANT_WRITE => 'PHP gagal menulis file sementara. Periksa izin dan ruang disk server.',
            default => 'Unggah foto rumah gagal. Kode PHP: ' . $error,
        });
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        throw new RuntimeException('Ukuran foto rumah maksimal 5 MB.');
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('File foto rumah tidak valid.');
    }

    $mime = @getimagesize($tmp)['mime'] ?? '';
    if (class_exists('finfo') && (new finfo(FILEINFO_MIME_TYPE))->file($tmp) !== $mime) {
        throw new RuntimeException('Isi foto tidak sesuai dengan format gambar.');
    }

    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Foto rumah harus berformat JPG, PNG, atau WEBP.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    foreach (salamFolderFotoRumah() as $folder) {
        $dir = __DIR__ . '/' . $folder;
        if (is_link($dir)) continue;
        if (!is_dir($dir)) {
            if (!is_dir(dirname($dir)) && $folder !== 'uploads/foto_rumah') continue;
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) continue;
        }
        if (!is_writable($dir)) continue;
        $target = $dir . '/' . $filename;
        if (!@move_uploaded_file($tmp, $target)) {
            error_log('Gagal menyimpan foto rumah di ' . $folder);
            continue;
        }
        clearstatcache(true, $target);
        if (!is_readable($target) || filesize($target) !== $size) {
            @unlink($target);
            throw new RuntimeException('Foto tidak tersimpan lengkap. Periksa ruang disk server.');
        }
        return $folder . '/' . $filename;
    }
    throw new RuntimeException('Foto diterima PHP, tetapi tidak bisa disimpan. Periksa izin tulis folder uploads/foto_rumah dan ruang disk server.');
}

function salamFolderFotoRumah(): array
{
    return ['uploads/foto_rumah', 'uploads/foto_rumah_billing', 'uploads/bukti_bagi_hasil/foto_rumah', 'uploads/qris/foto_rumah'];
}

function salamPathFotoRumah(string $relativePath): string
{
    $folder = dirname($relativePath);
    $name = basename($relativePath);
    if (!in_array($folder, salamFolderFotoRumah(), true)
        || $relativePath !== $folder . '/' . $name
        || !preg_match('/^[a-zA-Z0-9_-]+[.](?:jpe?g|png|webp)$/iD', $name)) return '';
    $path = __DIR__ . '/' . $relativePath;
    return !is_link(dirname($path)) && !is_link($path) && is_file($path) ? $path : '';
}

function salamHapusFotoRumah(?string $relativePath): void
{
    $path = salamPathFotoRumah(trim((string) $relativePath));
    if ($path !== '') @unlink($path);
}

function salamUpsertPelangganDetailBilling(
    mysqli $koneksi,
    int $pelangganId,
    ?string $namaKtp,
    ?string $nik,
    ?string $fotoRumah
): void {
    if (!salamDetailPelangganTableReady($koneksi)) {
        throw new RuntimeException(
            'Tabel pelanggan_detail_samiran belum tersedia. Import database_update_billing_pppoe_FINAL.sql terlebih dahulu.'
        );
    }

    $namaKtp = trim((string) $namaKtp);
    $nik = preg_replace('/\s+/', '', trim((string) $nik)) ?? '';
    $fotoRumah = trim((string) $fotoRumah);

    if ($nik !== '' && !preg_match('/^[0-9]{8,32}$/', $nik)) {
        throw new RuntimeException('NIK hanya boleh berisi 8-32 angka.');
    }

    $exists = $koneksi->prepare(
        'SELECT id FROM pelanggan_detail_samiran WHERE pelanggan_id = ? LIMIT 1'
    );
    if (!$exists) {
        throw new RuntimeException('Gagal mengecek profil pelanggan: ' . $koneksi->error);
    }

    $exists->bind_param('i', $pelangganId);
    $exists->execute();
    $hasRow = (bool) $exists->get_result()->fetch_assoc();
    $exists->close();

    if ($hasRow) {
        $stmt = $koneksi->prepare(
            "UPDATE pelanggan_detail_samiran
             SET nama_ktp = ?,
                 nik = ?,
                 foto_rumah = NULLIF(?, '')
             WHERE pelanggan_id = ?"
        );
        if (!$stmt) {
            throw new RuntimeException('Gagal menyiapkan profil pelanggan: ' . $koneksi->error);
        }
        $stmt->bind_param('sssi', $namaKtp, $nik, $fotoRumah, $pelangganId);
    } else {
        $stmt = $koneksi->prepare(
            "INSERT INTO pelanggan_detail_samiran
                (pelanggan_id, nama_ktp, nik, foto_rumah)
             VALUES (?, ?, ?, NULLIF(?, ''))"
        );
        if (!$stmt) {
            throw new RuntimeException('Gagal menyiapkan profil pelanggan: ' . $koneksi->error);
        }
        $stmt->bind_param('isss', $pelangganId, $namaKtp, $nik, $fotoRumah);
    }

    if (!$stmt->execute()) {
        $message = $stmt->error;
        $stmt->close();
        throw new RuntimeException('Gagal menyimpan profil pelanggan: ' . $message);
    }

    $stmt->close();
}

function salamUpdatePelangganKoordinatBilling(
    mysqli $koneksi,
    int $pelangganId,
    ?float $koordinatX,
    ?float $koordinatY
): void {
    if (($koordinatX === null) !== ($koordinatY === null)) {
        throw new RuntimeException('Koordinat X / Longitude dan Koordinat Y / Latitude harus diisi berpasangan.');
    }
    if ($koordinatX !== null && ($koordinatX < -180 || $koordinatX > 180)) {
        throw new RuntimeException('Koordinat X / Longitude harus berada antara -180 sampai 180.');
    }
    if ($koordinatY !== null && ($koordinatY < -90 || $koordinatY > 90)) {
        throw new RuntimeException('Koordinat Y / Latitude harus berada antara -90 sampai 90.');
    }

    $stmt = $koneksi->prepare(
        'UPDATE pelanggan_detail_samiran SET koordinat_x = ?, koordinat_y = ? WHERE pelanggan_id = ?'
    );
    if (!$stmt) {
        throw new RuntimeException('Gagal menyiapkan koordinat pelanggan: ' . $koneksi->error);
    }
    $stmt->bind_param('ddi', $koordinatX, $koordinatY, $pelangganId);
    if (!$stmt->execute()) {
        $message = $stmt->error;
        $stmt->close();
        throw new RuntimeException('Gagal menyimpan koordinat pelanggan: ' . $message);
    }
    $stmt->close();
}

function salamParseKoordinatBilling(mixed $koordinatXRaw, mixed $koordinatYRaw): array
{
    $xRaw = str_replace(',', '.', trim((string) $koordinatXRaw));
    $yRaw = str_replace(',', '.', trim((string) $koordinatYRaw));

    if ($xRaw === '' && $yRaw === '') {
        return [null, null];
    }
    if ($xRaw === '' || $yRaw === '') {
        throw new RuntimeException('Koordinat X / Longitude dan Koordinat Y / Latitude harus diisi berpasangan.');
    }
    if (!is_numeric($xRaw)) {
        throw new RuntimeException('Koordinat X / Longitude harus berupa angka.');
    }
    if (!is_numeric($yRaw)) {
        throw new RuntimeException('Koordinat Y / Latitude harus berupa angka.');
    }

    $x = (float) $xRaw;
    $y = (float) $yRaw;
    if ($x < -180 || $x > 180) {
        throw new RuntimeException('Koordinat X / Longitude harus berada antara -180 sampai 180.');
    }
    if ($y < -90 || $y > 90) {
        throw new RuntimeException('Koordinat Y / Latitude harus berada antara -90 sampai 90.');
    }
    return [$x, $y];
}

// Kompatibilitas pemanggil lama: koordinat disimpan di Billing; username PPPoE tetap tidak ditulis.
function salamUpsertPelangganDetail(
    mysqli $koneksi,
    int $pelangganId,
    ?string $namaKtp,
    ?string $nik,
    ?float $koordinatX = null,
    ?float $koordinatY = null,
    ?string $fotoRumah = null,
    ?string $pppoeUser = null
): void {
    salamUpsertPelangganDetailBilling(
        $koneksi,
        $pelangganId,
        $namaKtp,
        $nik,
        $fotoRumah
    );
    salamUpdatePelangganKoordinatBilling($koneksi, $pelangganId, $koordinatX, $koordinatY);
}
?>
