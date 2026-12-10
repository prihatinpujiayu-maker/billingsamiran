<?php
session_start();
require_once __DIR__ . '/helpers_samiran.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function salamDeleteReply(int $status, string $message): never
{
    http_response_code($status);
    echo json_encode(['success' => $status === 200, 'message' => $message]);
    exit;
}

if (!salamIsSuperAdmin()) {
    salamDeleteReply(403, 'Hanya Super Admin yang dapat menghapus data pelanggan.');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    salamDeleteReply(405, 'Gunakan tombol Hapus di Dashboard.');
}

$token = $_POST['csrf_token'] ?? '';
if (($_POST['confirmed'] ?? '') !== '1' || !is_string($token) || empty($_SESSION['csrf_hapus_pelanggan'])
    || !hash_equals($_SESSION['csrf_hapus_pelanggan'], $token)) {
    salamDeleteReply(400, 'Konfirmasi penghapusan tidak valid. Muat ulang Dashboard dan coba lagi.');
}

$id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$periode = $_POST['periode'] ?? '';
$target = $_POST['target'] ?? '';
if (!$id || !is_string($periode) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $periode)
    || !in_array($target, ['pelanggan', 'riwayat'], true)) {
    salamDeleteReply(400, 'Data yang akan dihapus tidak valid.');
}

require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/pelanggan_detail_helper.php';

function salamDeleteQuery(mysqli $db, string $sql, array $params): mysqli_stmt
{
    $stmt = $db->prepare($sql);
    if (!$stmt || !$stmt->execute($params)) {
        throw new RuntimeException('Query penghapusan gagal.');
    }
    return $stmt;
}

function salamDeleteHasPayment(array $row): bool
{
    return ($row['status_bayar'] ?? '') === 'Lunas'
        || !in_array($row['tanggal_bayar'] ?? '', ['', '0000-00-00', '0000-00-00 00:00:00'], true)
        || (float) ($row['nominal_dibayar'] ?? 0) > 0;
}

$fotoRumah = '';
try {
    if (!$koneksi->begin_transaction()) {
        throw new RuntimeException('Gagal memulai transaksi penghapusan.');
    }
    $stmt = salamDeleteQuery($koneksi, 'SELECT id_pelanggan, waktu, status_bayar, tanggal_bayar, nominal_dibayar, nomor_invoice
        FROM pelanggan_samiran WHERE id = ? FOR UPDATE', [$id]);
    $pelanggan = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($target === 'riwayat') {
        $stmt = salamDeleteQuery($koneksi, "SELECT id, status_bayar, tanggal_bayar, nominal_dibayar
            FROM tagihan_samiran WHERE pelanggan_id = ? AND DATE_FORMAT(periode, '%Y-%m') = ? FOR UPDATE", [$id, $periode]);
        $riwayat = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (count($riwayat) !== 1) {
            throw new DomainException('Tagihan periode tersebut tidak ditemukan atau datanya tidak unik.');
        }
        if (salamDeleteHasPayment($riwayat[0])) {
            throw new DomainException('Tagihan ini sudah memiliki catatan pembayaran dan tidak bisa dihapus.');
        }
        salamDeleteQuery($koneksi, 'DELETE FROM tagihan_samiran WHERE id = ?', [$riwayat[0]['id']])->close();
        $message = 'Tagihan periode tersebut berhasil dihapus.';
    } else {
        if (!$pelanggan || substr((string) $pelanggan['waktu'], 0, 7) !== $periode) {
            throw new DomainException('Data pelanggan atau periode sudah berubah. Muat ulang Dashboard dan coba lagi.');
        }

        $stmt = salamDeleteQuery($koneksi, 'SELECT status_bayar, tanggal_bayar, nominal_dibayar, nomor_invoice, id_pelanggan_snapshot
            FROM tagihan_samiran WHERE pelanggan_id = ? FOR UPDATE', [$id]);
        $riwayat = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ([$pelanggan, ...$riwayat] as $tagihan) {
            if (salamDeleteHasPayment($tagihan)) {
                throw new DomainException('Pelanggan ini sudah memiliki riwayat pembayaran. Gunakan Nonaktifkan agar riwayat tetap tersimpan.');
            }
        }

        $tables = $koneksi->query('SHOW TABLES');
        if (!$tables) {
            throw new RuntimeException('Gagal memeriksa tabel terkait.');
        }
        $installed = array_column($tables->fetch_all(MYSQLI_NUM), 0);

        if (in_array('biaya_instalasi_samiran', $installed, true)) {
            $stmt = salamDeleteQuery($koneksi, 'SELECT status_bayar, tanggal_bayar
                FROM biaya_instalasi_samiran WHERE pelanggan_id = ? FOR UPDATE', [$id]);
            $instalasi = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            foreach ($instalasi as $biaya) {
                if (salamDeleteHasPayment($biaya)) {
                    throw new DomainException('Pelanggan ini sudah memiliki pembayaran instalasi. Gunakan Nonaktifkan agar riwayat tetap tersimpan.');
                }
            }
        }

        // Jurnal kas hanya dapat ditautkan lewat referensi nomor pelanggan atau invoice.
        if (in_array('transaksi_keuangan_samiran', $installed, true)) {
            $referensi = array_values(array_unique(array_filter([
                trim((string) $pelanggan['id_pelanggan']),
                trim((string) $pelanggan['nomor_invoice']),
                ...array_map(static fn(array $row): string => trim((string) $row['nomor_invoice']), $riwayat),
                ...array_map(static fn(array $row): string => trim((string) $row['id_pelanggan_snapshot']), $riwayat),
            ], static fn(string $nilai): bool => $nilai !== '')));
            if ($referensi !== []) {
                $placeholders = implode(', ', array_fill(0, count($referensi), '?'));
                $stmt = salamDeleteQuery($koneksi,
                    "SELECT id FROM transaksi_keuangan_samiran WHERE TRIM(referensi_id) IN ($placeholders) LIMIT 1 FOR UPDATE",
                    $referensi);
                $adaTransaksi = $stmt->get_result()->num_rows > 0;
                $stmt->close();
                if ($adaTransaksi) {
                    throw new DomainException('Pelanggan ini memiliki transaksi kas terkait. Gunakan Nonaktifkan agar riwayat tetap tersimpan.');
                }
            }
        }

        if (in_array('pelanggan_detail_samiran', $installed, true)) {
            $stmt = salamDeleteQuery($koneksi, 'SELECT foto_rumah FROM pelanggan_detail_samiran WHERE pelanggan_id = ? FOR UPDATE', [$id]);
            $detail = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $fotoRumah = (string) ($detail['foto_rumah'] ?? '');
        }

        foreach (['tagihan_samiran', 'biaya_instalasi_samiran', 'diskon_pelanggan_samiran',
            'riwayat_paket_samiran', 'pelanggan_pppoe_mapping', 'pelanggan_detail_samiran'] as $table) {
            if (in_array($table, $installed, true)) {
                salamDeleteQuery($koneksi, "DELETE FROM `$table` WHERE pelanggan_id = ?", [$id])->close();
            }
        }
        $stmt = salamDeleteQuery($koneksi, 'DELETE FROM pelanggan_samiran WHERE id = ?', [$id]);
        $deleted = $stmt->affected_rows;
        $stmt->close();
        if ($deleted !== 1) {
            throw new RuntimeException('Master pelanggan gagal dihapus.');
        }
        $message = 'Pelanggan berhasil dihapus dari Billing.';
    }

    if (!$koneksi->commit()) {
        throw new RuntimeException('Gagal menyimpan hasil penghapusan.');
    }
} catch (DomainException $error) {
    $koneksi->rollback();
    salamDeleteReply(409, $error->getMessage());
} catch (Throwable $error) {
    $koneksi->rollback();
    error_log('Hapus pelanggan Billing gagal: ' . $error->getMessage());
    salamDeleteReply(500, 'Data gagal dihapus. Silakan coba lagi.');
}

if ($fotoRumah !== '') {
    salamHapusFotoRumah($fotoRumah);
}

salamDeleteReply(200, $message);
