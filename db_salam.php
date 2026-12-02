<?php
date_default_timezone_set('Asia/Jakarta');
/**
 * Koneksi aplikasi Billing multiwilayah.
 * Nilai dapat dioverride melalui environment variable tanpa mengubah source code.
 */
$host = getenv('DB_HOST') ?: 'localhost';  
$username = getenv('DB_USER') ?: 'root';  
$password = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';       
$dbname = getenv('DB_NAME') ?: 'billing_samiran';

// Daftar kandidat database yang dicoba secara berurutan
$candidates = array_unique([$dbname, 'billing_samiran', 'billingpppoe', ]);
$koneksi = null;
$lastError = '';

mysqli_report(MYSQLI_REPORT_OFF);

foreach ($candidates as $candidateDb) {
    try {
        $conn = new mysqli($host, $username, $password, $candidateDb);
        if (!$conn->connect_error) {
            $koneksi = $conn;
            $dbname = $candidateDb;
            break;
        }
        $lastError = $conn->connect_error;
    } catch (\Throwable $e) {
        $lastError = $e->getMessage();
    }
}

if (!$koneksi) {
    die('Koneksi database Billing gagal: ' . $lastError);
}

$koneksi->set_charset('utf8mb4');
$koneksi->query("SET time_zone = '+07:00'");

// Pastikan tagihan bulan berjalan tersedia pada akses pertama tanggal 1,
// walaupun MySQL Event Scheduler sedang mati.
require_once __DIR__ . '/tagihan_bulanan_otomatis.php';
salamPastikanTagihanBulanBerjalan($koneksi);
?>
