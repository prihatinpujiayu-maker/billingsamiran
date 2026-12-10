<?php
/**
 * API Diskon Pelanggan
 * Billing Samiran Multiwilayah
 */

session_start();
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/diskon_helper.php';

header('Content-Type: application/json; charset=utf-8');
salamRequireLogin();

function kirimJsonDiskon(bool $success, string $message = '', array $data = []): void
{
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data,
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    kirimJsonDiskon(false, 'Metode HTTP tidak didukung.');
}

$input = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}
$pelangganId = (int) ($input['pelanggan_id'] ?? 0);
$pelanggan = salamFindPelangganById($koneksi, $pelangganId);
if (!$pelanggan || !salamDiskonTableReady($koneksi)) {
    kirimJsonDiskon(false, 'Pelanggan atau penyimpanan diskon tidak ditemukan.');
}

$hapus = ($input['action'] ?? '') === 'delete';
try {
    $koneksi->begin_transaction();
    $stmt = $koneksi->prepare('SELECT * FROM pelanggan_samiran WHERE id=? FOR UPDATE');
    $stmt->execute([$pelangganId]);
    $current = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $periode = substr($current['waktu'] ?? '', 0, 7);
    if (!$current || $current['status_bayar'] !== 'Belum Lunas'
        || (float) ($current['nominal_dibayar'] ?? 0) > 0
        || (!$hapus && ($input['periode'] ?? $periode) !== $periode)) {
        throw new DomainException('Diskon dapat diubah pada tagihan berjalan yang belum menerima pembayaran.');
    }

    $stmt = $koneksi->prepare('SELECT * FROM diskon_pelanggan_samiran WHERE pelanggan_id=? AND periode=? FOR UPDATE');
    $stmt->execute([$pelangganId, $periode]);
    $result = $stmt->get_result();
    $existing = $result->fetch_assoc();
    $stmt->close();
    if ($result->num_rows > 1 || ($hapus && (!$existing || (int) $existing['id'] !== (int) ($input['id'] ?? 0)))) {
        throw new DomainException('Catatan diskon periode berjalan perlu ditinjau terlebih dahulu.');
    }

    $tarif = (float) $current['tarif_langganan'];
    $diskon = $hapus ? 0.0 : filter_var($input['nominal_diskon'] ?? 0, FILTER_VALIDATE_FLOAT);
    if ($diskon === false || $diskon < 0) {
        throw new DomainException('Nominal diskon harus nol atau lebih.');
    }
    if ($hapus && (float) $existing['tarif_setelah_diskon'] !== (float) $current['tagihan']) {
        throw new DomainException('Nominal pada catatan diskon berbeda dengan tagihan. Tinjau data terlebih dahulu.');
    }
    $tagihan = max(0, $tarif - $diskon);
    $ok = $hapus
        ? salamHapusDiskonPelangganById($koneksi, (int) $existing['id'])
        : salamCatatDiskonPelanggan($koneksi, [
            'pelanggan_id' => $pelangganId,
            'id_pelanggan' => $current['id_pelanggan'],
            'nama_pelanggan' => $current['nama'],
            'periode' => $periode,
            'nominal_diskon' => $diskon,
            'keterangan' => (string) ($input['keterangan'] ?? $existing['keterangan'] ?? ''),
            'tarif_normal' => $tarif,
            'tarif_setelah_diskon' => $tagihan,
            'admin_nama' => (string) ($_SESSION['username'] ?? 'Admin'),
            'sumber' => 'manual',
        ]);
    $stmt = $koneksi->prepare('UPDATE pelanggan_samiran SET tagihan=? WHERE id=?');
    if (!$ok || !$stmt->execute([$tagihan, $pelangganId])) {
        throw new RuntimeException('Penyimpanan diskon gagal.');
    }
    $stmt->close();
    $koneksi->commit();
    kirimJsonDiskon(true, $hapus ? 'Diskon dicabut. Tagihan kembali ke tarif normal.' : 'Diskon periode berjalan disimpan.');
} catch (Throwable $error) {
    $koneksi->rollback();
    if (!$error instanceof DomainException) {
        error_log($error->getMessage());
    }
    kirimJsonDiskon(false, $error instanceof DomainException ? $error->getMessage() : 'Penyimpanan diskon gagal.');
}
