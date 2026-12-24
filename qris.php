<?php
// Tautan publik pada tagihan WhatsApp. Tidak membuka koneksi Billing.
require_once __DIR__ . '/qris_storage.php';

header('X-Content-Type-Options: nosniff');
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}

$nama = $_GET['file'] ?? '';
if (isset($_GET['q'])) {
    $nama = is_string($_GET['q']) ? salamNamaQrisDariKode($_GET['q']) : '';
}
$path = is_string($nama) ? salamPathFileQrCodePembayaran(['qris_image' => $nama]) : '';
$tipe = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
$mime = $tipe[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? '';
if ($path === '' || $mime === '' || (@getimagesize($path)['mime'] ?? '') !== $mime) {
    http_response_code(404);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . basename($path) . '"');
header('Content-Length: ' . filesize($path));
if ($_SERVER['REQUEST_METHOD'] === 'GET') readfile($path);
