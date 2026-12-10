
<?php
session_start();

require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';

salamRequireLogin();

header('Content-Type: application/json; charset=utf-8');

function kirimJson($success, $message = '', $data = [])
{
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit;
}

function tanggalValid($tanggal)
{
    if ($tanggal === '' || $tanggal === null) {
        return true;
    }

    $date = DateTime::createFromFormat('Y-m-d', $tanggal);
    return $date && $date->format('Y-m-d') === $tanggal;
}

$method = $_SERVER['REQUEST_METHOD'];

// AMBIL DATA BIAYA INSTALASI
if ($method === 'GET') {

    // AMBIL RIWAYAT TERHAPUS
    if (($_GET['riwayat'] ?? '') === '1') {
        $sqlRiwayat = "
            SELECT
                b.id,
                b.pelanggan_id,
                p.id_pelanggan,
                p.nama,
                b.nominal,
                b.tanggal_instalasi,
                b.deleted_at,
                DATEDIFF(
                    DATE_ADD(b.deleted_at, INTERVAL 30 DAY),
                    NOW()
                ) AS sisa_hari
            FROM biaya_instalasi_samiran b
            INNER JOIN pelanggan_samiran p ON p.id = b.pelanggan_id
            WHERE b.deleted_at IS NOT NULL
            ORDER BY b.deleted_at DESC
        ";

        $resultRiwayat = $koneksi->query($sqlRiwayat);

        if (!$resultRiwayat) {
            kirimJson(false, 'Gagal mengambil riwayat: ' . $koneksi->error);
        }

        $riwayat = [];
        while ($rowRiwayat = $resultRiwayat->fetch_assoc()) {
            $riwayat[] = $rowRiwayat;
        }

        kirimJson(true, 'Riwayat terhapus berhasil diambil.', $riwayat);
    }

    $sql = "
        SELECT
            b.id,
            p.id AS pelanggan_id,
            p.id_pelanggan,
            p.nama,
            p.alamat,
            b.nominal,
            b.status_bayar,
            b.tanggal_instalasi,
            b.tanggal_bayar,
            b.keterangan
        FROM biaya_instalasi_samiran b
        INNER JOIN pelanggan_samiran p ON p.id = b.pelanggan_id
        WHERE b.deleted_at IS NULL AND b.nominal > 0
        ORDER BY p.nama ASC, p.id ASC
    ";

    $result = $koneksi->query($sql);

    if (!$result) {
        kirimJson(false, 'Gagal mengambil data: ' . $koneksi->error);
    }

    $data = [];
    while ($row = $result->fetch_assoc()) {
        $data[] = $row;
    }

    kirimJson(true, 'Data pelanggan berhasil diambil.', $data);
}

// PROSES SIMPAN / UBAH DATA
if ($method === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'reset') {
        $id = (int) ($_POST['id'] ?? 0);
        $pelangganId = (int) ($_POST['pelanggan_id'] ?? 0);
        $nominal = trim((string) ($_POST['nominal'] ?? ''));

        if ($id <= 0 || $pelangganId <= 0 || $nominal !== '') {
            kirimJson(false, 'Data reset biaya instalasi tidak valid.');
        }

        $stmt = $koneksi->prepare(
            "UPDATE biaya_instalasi_samiran
             SET nominal = 0,
                 status_bayar = 'Belum Lunas',
                 tanggal_instalasi = NULL,
                 tanggal_bayar = NULL,
                 keterangan = NULL
             WHERE id = ? AND pelanggan_id = ? AND deleted_at IS NULL"
        );

        if (!$stmt) {
            kirimJson(false, 'Gagal menyiapkan reset biaya instalasi.');
        }

        $stmt->bind_param('ii', $id, $pelangganId);

        if (!$stmt->execute()) {
            kirimJson(false, 'Gagal mereset biaya instalasi: ' . $stmt->error);
        }

        if ($stmt->affected_rows === 0) {
            $stmt->close();
            kirimJson(false, 'Data biaya instalasi tidak ditemukan atau sudah direset.');
        }

        $stmt->close();
        kirimJson(true, 'Biaya instalasi berhasil direset.');
    }

    // SIMPAN BIAYA INSTALASI
    if ($action === 'simpan') {
        $pelangganId = (int) ($_POST['pelanggan_id'] ?? 0);
        $nominal = (float) ($_POST['nominal'] ?? 0);
        $status = $_POST['status_bayar'] ?? 'Belum Lunas';
        $tanggalInstalasi = trim($_POST['tanggal_instalasi'] ?? '');
        $tanggalBayar = trim($_POST['tanggal_bayar'] ?? '');
        $keterangan = trim($_POST['keterangan'] ?? '');

        if ($pelangganId <= 0 || $nominal <= 0) {
            kirimJson(false, 'Pelanggan dan nominal biaya wajib diisi.');
        }

        if (!in_array($status, ['Lunas', 'Belum Lunas'], true)) {
            kirimJson(false, 'Status pembayaran tidak valid.');
        }

        if (!tanggalValid($tanggalInstalasi) || !tanggalValid($tanggalBayar)) {
            kirimJson(false, 'Format tanggal tidak valid.');
        }

        if ($tanggalInstalasi === '') {
            $tanggalInstalasi = null;
        }

        if ($status === 'Lunas') {
            if ($tanggalBayar === '') {
                $tanggalBayar = date('Y-m-d');
            }
        } else {
            $tanggalBayar = null;
        }

        $cek = $koneksi->prepare(
            "SELECT id FROM pelanggan_samiran WHERE id = ?"
        );
        $cek->bind_param('i', $pelangganId);
        $cek->execute();
        $pelangganAda = $cek->get_result()->num_rows > 0;
        $cek->close();

        if (!$pelangganAda) {
            kirimJson(false, 'Data pelanggan tidak ditemukan.');
        }

        $sql = "
            INSERT INTO biaya_instalasi_samiran
                (pelanggan_id, nominal, status_bayar,
                 tanggal_instalasi, tanggal_bayar, keterangan)
            VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                 nominal = IF(status_bayar = 'Lunas', nominal, VALUES(nominal)),
                 tanggal_instalasi = IF(status_bayar = 'Lunas', tanggal_instalasi, VALUES(tanggal_instalasi)),
                 tanggal_bayar = IF(status_bayar = 'Lunas', tanggal_bayar, VALUES(tanggal_bayar)),
                 keterangan = IF(status_bayar = 'Lunas', keterangan, VALUES(keterangan)),
                 deleted_at = IF(status_bayar = 'Lunas', deleted_at, NULL),
                 status_bayar = IF(status_bayar = 'Lunas', status_bayar, VALUES(status_bayar))
        ";

        $stmt = $koneksi->prepare($sql);

        if (!$stmt) {
            kirimJson(false, 'Gagal menyiapkan penyimpanan data.');
        }

        $stmt->bind_param(
            'idssss',
            $pelangganId,
            $nominal,
            $status,
            $tanggalInstalasi,
            $tanggalBayar,
            $keterangan
        );

        if (!$stmt->execute()) {
            kirimJson(false, 'Gagal menyimpan biaya instalasi: ' . $stmt->error);
        }

        $tersimpan = $stmt->affected_rows > 0;
        $stmt->close();
        kirimJson(true, $tersimpan
            ? 'Biaya instalasi berhasil disimpan.'
            : 'Data instalasi sudah tersimpan. Gunakan Edit bila perlu mengoreksinya.');
}

if ($action === 'edit') {
    $id = (int) ($_POST['id'] ?? 0);
    $pelangganId = (int) ($_POST['pelanggan_id'] ?? 0);
    $nominal = (float) ($_POST['nominal'] ?? 0);
    $status = $_POST['status_bayar'] ?? 'Belum Lunas';
    $tanggalInstalasi = trim($_POST['tanggal_instalasi'] ?? '');
    $tanggalBayar = trim($_POST['tanggal_bayar'] ?? '');
    $keterangan = trim($_POST['keterangan'] ?? '');

    if ($id <= 0 || $pelangganId <= 0 || $nominal <= 0) {
        kirimJson(false, 'Data ID, pelanggan, dan nominal wajib diisi.');
    }

    if (!in_array($status, ['Lunas', 'Belum Lunas'], true)) {
        kirimJson(false, 'Status pembayaran tidak valid.');
    }

    if (!tanggalValid($tanggalInstalasi) || !tanggalValid($tanggalBayar)) {
        kirimJson(false, 'Format tanggal tidak valid.');
    }

    if ($tanggalInstalasi === '') {
        $tanggalInstalasi = null;
    }

    if ($status === 'Lunas') {
        if ($tanggalBayar === '') {
            $tanggalBayar = date('Y-m-d');
        }
    } else {
        $tanggalBayar = null;
    }

    $sql = "
        UPDATE biaya_instalasi_samiran
        SET pelanggan_id = ?,
            nominal = ?,
            status_bayar = ?,
            tanggal_instalasi = ?,
            tanggal_bayar = ?,
            keterangan = ?
        WHERE id = ? AND deleted_at IS NULL
    ";

    $stmt = $koneksi->prepare($sql);

    if (!$stmt) {
        kirimJson(false, 'Gagal menyiapkan perubahan data.');
    }

    $stmt->bind_param(
        'idssssi',
        $pelangganId,
        $nominal,
        $status,
        $tanggalInstalasi,
        $tanggalBayar,
        $keterangan,
        $id
    );

    if (!$stmt->execute()) {
        kirimJson(false, 'Gagal mengubah data: ' . $stmt->error);
    }

    if ($stmt->affected_rows === 0) {
        $stmt->close();
        kirimJson(false, 'Data tidak ditemukan atau tidak mengalami perubahan.');
    }

    $stmt->close();
    kirimJson(true, 'Data biaya instalasi berhasil diperbarui.');
}
   
    // UBAH STATUS PEMBAYARAN
    if ($action === 'ubah_status') {
        $id = (int) ($_POST['id'] ?? 0);
        $status = $_POST['status_bayar'] ?? '';

        if ($id <= 0 || !in_array($status, ['Lunas', 'Belum Lunas'], true)) {
            kirimJson(false, 'Data perubahan status tidak valid.');
        }

        if ($status === 'Lunas') {
            $sql = "
                UPDATE biaya_instalasi_samiran
                SET status_bayar = 'Lunas',
                    tanggal_bayar = CURDATE()
                WHERE id = ? AND status_bayar = 'Belum Lunas' AND deleted_at IS NULL
            ";
        } else {
            $sql = "
                UPDATE biaya_instalasi_samiran
                SET status_bayar = 'Belum Lunas',
                    tanggal_bayar = NULL
                WHERE id = ? AND status_bayar = 'Lunas' AND deleted_at IS NULL
            ";
        }

        $stmt = $koneksi->prepare($sql);
        $stmt->bind_param('i', $id);

        if (!$stmt->execute()) {
            kirimJson(false, 'Gagal mengubah status pembayaran.');
        }

        if ($stmt->affected_rows === 0) {
            $cek = $koneksi->prepare(
                "SELECT id FROM biaya_instalasi_samiran WHERE id = ? AND deleted_at IS NULL"
            );
            $cek->bind_param('i', $id);
            $cek->execute();
            $ada = $cek->get_result()->num_rows > 0;
            $cek->close();

            if (!$ada) {
                kirimJson(false, 'Data biaya instalasi tidak ditemukan.');
            }
            $stmt->close();
            kirimJson(true, 'Status pembayaran sudah tersimpan.');
        }

        $stmt->close();
        kirimJson(true, 'Status pembayaran berhasil diperbarui.');
    }

    // HAPUS BIAYA INSTALASI
   if ($action === 'hapus') {
    $id = (int) ($_POST['id'] ?? 0);

    if ($id <= 0) {
        kirimJson(false, 'ID biaya instalasi tidak valid.');
    }

    $stmt = $koneksi->prepare(
        "UPDATE biaya_instalasi_samiran
         SET deleted_at = NOW()
         WHERE id = ? AND deleted_at IS NULL"
    );

    if (!$stmt) {
        kirimJson(false, 'Gagal menyiapkan penghapusan data.');
    }

    $stmt->bind_param('i', $id);

    if (!$stmt->execute()) {
        kirimJson(false, 'Gagal menghapus data: ' . $stmt->error);
    }

    if ($stmt->affected_rows === 0) {
        $stmt->close();
        kirimJson(false, 'Data biaya instalasi tidak ditemukan.');
    }

    $stmt->close();

    kirimJson(true, 'Data berhasil dipindahkan ke Riwayat Terhapus.');
}


// TAMBAHKAN FUNGSI PULIHKAN DI SINI
if ($action === 'pulihkan') {
    $id = (int) ($_POST['id'] ?? 0);

    if ($id <= 0) {
        kirimJson(false, 'ID biaya instalasi tidak valid.');
    }

    $stmt = $koneksi->prepare(
        "UPDATE biaya_instalasi_samiran
         SET deleted_at = NULL
         WHERE id = ? AND deleted_at IS NOT NULL"
    );

    if (!$stmt) {
        kirimJson(false, 'Gagal menyiapkan pemulihan data.');
    }

    $stmt->bind_param('i', $id);

    if (!$stmt->execute()) {
        kirimJson(false, 'Gagal memulihkan data: ' . $stmt->error);
    }

    if ($stmt->affected_rows === 0) {
        $stmt->close();
        kirimJson(false, 'Data tidak ditemukan atau sudah dipulihkan.');
    }

    $stmt->close();

    kirimJson(true, 'Data biaya instalasi berhasil dipulihkan.');
}


kirimJson(false, 'Perintah tidak dikenal.');

}

kirimJson(false, 'Metode permintaan tidak diizinkan.');
