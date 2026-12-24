<?php
// Nama file saja disimpan di konfigurasi, termasuk untuk unggahan lama.
function salamDirektoriQris(): array
{
    $root = __DIR__ . '/uploads';
    return [
        $root . '/qris',
        $root . '/qris_billing',
        $root . '/foto_rumah/qris',
        $root . '/bukti_bagi_hasil/qris',
    ];
}

function salamPathFileQrCodePembayaran(array $config): string
{
    $nama = kelolaNamaFileQrisValid($config['qris_image'] ?? '');
    if ($nama === '') return '';
    foreach (salamDirektoriQris() as $dir) {
        $path = $dir . '/' . $nama;
        if (!is_link($path) && is_file($path) && is_readable($path)) return $path;
    }
    return '';
}

// Hanya terima kode yang menunjuk tepat satu gambar QRIS.
function salamNamaQrisDariKode(string $kode): string
{
    if (!preg_match('/\A[a-f0-9]{16}\z/i', $kode)) return '';
    $nama = '';
    foreach (salamDirektoriQris() as $dir) {
        foreach (glob($dir . '/' . $kode . '*') ?: [] as $path) {
            $file = kelolaNamaFileQrisValid(basename($path));
            if ($file === '' || is_link($path) || !is_file($path)) continue;
            if ($nama !== '' && $nama !== $file) return '';
            $nama = $file;
        }
    }
    return $nama;
}

function kelolaNamaFileQrisValid(?string $namaFile): string
{
    $namaFile = trim((string) $namaFile);
    return preg_match('/\A[a-f0-9]{32}\.(?:png|jpg|webp)\z/i', $namaFile) === 1
        ? $namaFile
        : '';
}

function kelolaSimpanUploadQris(array $upload): string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload gambar QRIS gagal. Silakan pilih ulang filenya.');
    }

    $tmpPath = (string) ($upload['tmp_name'] ?? '');
    $ukuran = (int) ($upload['size'] ?? 0);
    if ($tmpPath === '' || !is_uploaded_file($tmpPath) || $ukuran < 1 || $ukuran > 5 * 1024 * 1024) {
        throw new RuntimeException('Ukuran gambar QRIS harus maksimal 5 MB.');
    }

    $infoGambar = @getimagesize($tmpPath);
    $mime = is_array($infoGambar) ? (string) ($infoGambar['mime'] ?? '') : '';
    $ekstensi = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ][$mime] ?? '';
    if ($ekstensi === '') {
        throw new RuntimeException('Format gambar QRIS harus PNG, JPG, atau WebP.');
    }

    $namaFile = bin2hex(random_bytes(16)) . '.' . $ekstensi;
    foreach (salamDirektoriQris() as $dir) {
        // Jangan buat folder fitur lain bila fitur tersebut belum pernah dipakai.
        if (!is_dir($dir)) {
            $utama = dirname($dir) === __DIR__ . '/uploads';
            if (!$utama && !is_dir(dirname($dir))) continue;
            if (!@mkdir($dir, 0755, $utama) && !is_dir($dir)) continue;
        }
        if (!is_writable($dir)) continue;
        $target = $dir . '/' . $namaFile;
        if (!@move_uploaded_file($tmpPath, $target)) {
            error_log('Upload QRIS gagal di ' . $dir);
            continue;
        }
        clearstatcache(true, $target);
        if (is_readable($target) && filesize($target) === $ukuran) return $namaFile;
        @unlink($target);
        throw new RuntimeException('Gambar QRIS tidak tersimpan lengkap. Silakan unggah ulang.');
    }
    throw new RuntimeException('Tidak ada folder unggahan QRIS yang dapat digunakan. Periksa izin tulis PHP dan ruang penyimpanan server.');
}

// Hanya untuk membatalkan unggahan baru bila penyimpanan konfigurasi gagal.
function kelolaHapusFileQris(string $namaFile): void
{
    $path = salamPathFileQrCodePembayaran(['qris_image' => $namaFile]);
    if ($path !== '' && !@unlink($path)) error_log('Gagal membersihkan unggahan QRIS: ' . $namaFile);
}
