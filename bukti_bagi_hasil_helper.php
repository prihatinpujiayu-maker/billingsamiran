<?php

declare(strict_types=1);

function salamSimpanBuktiPembayaranBagiHasil(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $message = match ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE)) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Ukuran bukti pembayaran melebihi batas upload server.',
            UPLOAD_ERR_PARTIAL => 'Bukti pembayaran hanya terunggah sebagian. Coba unggah ulang.',
            UPLOAD_ERR_NO_FILE => 'Bukti transfer wajib diunggah untuk metode Transfer Bank.',
            default => 'Bukti pembayaran gagal diunggah. Coba lagi.',
        };
        throw new RuntimeException($message);
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        throw new RuntimeException('File bukti pembayaran tidak valid.');
    }
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        throw new RuntimeException('Ukuran bukti pembayaran maksimal 5 MB.');
    }

    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpPath);
    } elseif (function_exists('mime_content_type')) {
        $mime = (string) mime_content_type($tmpPath);
    } else {
        throw new RuntimeException('Server tidak dapat memeriksa jenis file bukti pembayaran.');
    }

    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];
    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Bukti harus berupa JPG, PNG, WEBP, atau PDF.');
    }

    $uploadDir = __DIR__ . '/uploads/bukti_bagi_hasil';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        throw new RuntimeException('Folder penyimpanan bukti pembayaran tidak dapat dibuat.');
    }

    $filename = date('YmdHis') . '-' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($tmpPath, $uploadDir . '/' . $filename)) {
        throw new RuntimeException('Bukti pembayaran gagal disimpan ke server.');
    }

    return 'uploads/bukti_bagi_hasil/' . $filename;
}

function salamHapusBuktiPembayaranBagiHasil(?string $relativePath): void
{
    $relativePath = trim((string) $relativePath);
    if (!str_starts_with($relativePath, 'uploads/bukti_bagi_hasil/')) {
        return;
    }

    $fullPath = __DIR__ . '/uploads/bukti_bagi_hasil/' . basename($relativePath);
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}
