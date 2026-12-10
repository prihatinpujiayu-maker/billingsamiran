<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
salamRequireSuperAdmin();

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(404);
    exit('Bukti pembayaran tidak ditemukan.');
}

$stmt = $koneksi->prepare('SELECT bukti_pembayaran FROM pembayaran_bagi_hasil_samiran WHERE id = ? LIMIT 1');
if (!$stmt) {
    http_response_code(500);
    exit('Bukti pembayaran tidak dapat dibuka.');
}
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$relativePath = (string) ($row['bukti_pembayaran'] ?? '');
if (!str_starts_with($relativePath, 'uploads/bukti_bagi_hasil/')) {
    http_response_code(404);
    exit('Bukti pembayaran tidak ditemukan.');
}

$filename = basename($relativePath);
if (!preg_match('/^\d{14}-[a-f0-9]{24}\.(jpg|png|webp|pdf)$/i', $filename)) {
    http_response_code(404);
    exit('Bukti pembayaran tidak ditemukan.');
}

$uploadDir = realpath(__DIR__ . '/uploads/bukti_bagi_hasil');
$filePath = $uploadDir ? realpath($uploadDir . DIRECTORY_SEPARATOR . $filename) : false;
if (!$uploadDir || !$filePath || !str_starts_with(strtolower($filePath), strtolower($uploadDir . DIRECTORY_SEPARATOR)) || !is_file($filePath)) {
    http_response_code(404);
    exit('Bukti pembayaran tidak ditemukan.');
}

if (class_exists('finfo')) {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($filePath);
} elseif (function_exists('mime_content_type')) {
    $mime = (string) mime_content_type($filePath);
} else {
    http_response_code(500);
    exit('Server tidak dapat memeriksa jenis file bukti pembayaran.');
}
$allowedMimeTypes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
if (!in_array($mime, $allowedMimeTypes, true)) {
    http_response_code(415);
    exit('Jenis file bukti pembayaran tidak didukung.');
}

$extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
if (str_starts_with($mime, 'image/')) {
    $contents = file_get_contents($filePath);
    if ($contents === false) {
        http_response_code(500);
        exit('Bukti pembayaran tidak dapat dibuka.');
    }

    $imageData = 'data:' . $mime . ';base64,' . base64_encode($contents);
    $html = '<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bukti Pembayaran</title>
    <style>
        * { box-sizing: border-box; }
        html, body { width: 100%; height: 100%; margin: 0; }
        body { display: grid; place-items: center; padding: 10px; overflow: hidden; background: #f1f5f9; }
        img { display: block; max-width: 100%; max-height: 100%; width: auto; height: auto; object-fit: contain; }
    </style>
</head>
<body><img src="' . $imageData . '" alt="Bukti pembayaran"></body>
</html>';

    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Length: ' . (string) strlen($html));
    header("Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'");
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    echo $html;
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($filePath));
header('Content-Disposition: inline; filename="bukti-pembayaran-' . $id . '.' . $extension . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($filePath);
exit;
