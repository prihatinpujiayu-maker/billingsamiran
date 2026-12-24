<?php
session_start();
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/pelanggan_detail_helper.php';
salamRequireLogin();
session_write_close();

$file = $_GET['file'] ?? '';
$path = is_string($file) ? salamPathFotoRumah($file) : '';
$mime = $path !== '' ? (@getimagesize($path)['mime'] ?? '') : '';
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Type: ' . $mime);
readfile($path);
