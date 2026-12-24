<?php
session_start();
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/keuangan_bagihasil_helper.php';
require_once __DIR__ . '/bukti_bagi_hasil_helper.php';
header('Content-Type: application/json; charset=utf-8');
salamRequireSuperAdmin();

$action = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
$adminNama = $_SESSION['username'] ?? 'admin';

if ($action === 'tambah_transaksi') {
    $tanggal = trim((string) ($_POST['tanggal'] ?? $_POST['tanggal_transaksi'] ?? date('Y-m-d')));
    $jenis = trim((string) ($_POST['jenis'] ?? $_POST['jenis_transaksi'] ?? ''));
    $kategori = trim((string) ($_POST['kategori'] ?? ''));
    $nominal = (float) ($_POST['nominal'] ?? 0);
    $sumber = trim((string) ($_POST['sumber'] ?? $_POST['sumber_transaksi'] ?? 'manual'));
    $pihakTerkait = trim((string) ($_POST['pihak_terkait'] ?? $_POST['penerima_pembayar'] ?? ''));
    $keterangan = trim((string) ($_POST['keterangan'] ?? ''));

    if (!in_array($jenis, ['pemasukan', 'pengeluaran'], true)) {
        echo json_encode(['success' => false, 'message' => 'Jenis transaksi harus berupa pemasukan atau pengeluaran.']);
        exit;
    }
    if ($nominal <= 0) {
        echo json_encode(['success' => false, 'message' => 'Nominal transaksi harus lebih besar dari 0.']);
        exit;
    }
    if ($kategori === '') {
        echo json_encode(['success' => false, 'message' => 'Kategori transaksi wajib dipilih.']);
        exit;
    }

    try {
        $insertId = salamCatatTransaksiKas($koneksi, [
            'tanggal_transaksi' => $tanggal,
            'jenis_transaksi' => $jenis,
            'kategori' => $kategori,
            'nominal' => $nominal,
            'sumber_transaksi' => $sumber,
            'penerima_pembayar' => $pihakTerkait,
            'keterangan' => $keterangan,
            'created_by' => $adminNama
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'Transaksi berhasil dicatat.',
            'id' => $insertId
        ]);
    } catch (\Throwable $e) {
        echo json_encode([
            'success' => false,
            'message' => 'Gagal menyimpan transaksi: ' . $e->getMessage()
        ]);
    }
    exit;
}

if ($action === 'hapus_transaksi') {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'ID transaksi tidak valid.']);
        exit;
    }

    // Cek apakah transaksi berasal dari sistem bagi hasil
    $chk = $koneksi->prepare("SELECT sumber_transaksi FROM transaksi_keuangan_samiran WHERE id = ?");
    $chk->bind_param('i', $id);
    $chk->execute();
    $row = $chk->get_result()->fetch_assoc();
    $chk->close();

    if ($row && ($row['sumber_transaksi'] ?? '') === 'bagi_hasil') {
        echo json_encode(['success' => false, 'message' => 'Transaksi otomatis dari pembayaran bagi hasil tidak dapat dihapus manual dari catatan transaksi.']);
        exit;
    }

    $stmt = $koneksi->prepare("DELETE FROM transaksi_keuangan_samiran WHERE id = ?");
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();

    echo json_encode([
        'success' => $ok,
        'message' => $ok ? 'Transaksi berhasil dihapus.' : 'Gagal menghapus transaksi.'
    ]);
    exit;
}

if ($action === 'simpan_perhitungan') {
    $periodeAwal = trim((string) ($_POST['periode_awal'] ?? ''));
    $periodeAkhir = trim((string) ($_POST['periode_akhir'] ?? ''));
    $filterMode = trim((string) ($_POST['filter_mode'] ?? 'periode'));

    if ($filterMode !== 'periode') {
        echo json_encode(['success' => false, 'message' => 'Snapshot hanya dapat disimpan dari filter Periode Bulan.']);
        exit;
    }

    if (!$periodeAwal || !$periodeAkhir) {
        echo json_encode(['success' => false, 'message' => 'Periode awal dan akhir harus diisi.']);
        exit;
    }

    $ymAwal = substr($periodeAwal, 0, 7);
    $ymAkhir = substr($periodeAkhir, 0, 7);
    $stmtState = $koneksi->prepare("SELECT status_persetujuan FROM bagi_hasil_periode_samiran
        WHERE periode_awal = ? AND periode_akhir = ? AND status_persetujuan <> 'Dibatalkan' ORDER BY id ASC");
    $sudahDraft = false;
    if ($stmtState) {
        $stmtState->bind_param('ss', $ymAwal, $ymAkhir);
        $stmtState->execute();
        $stateRows = $stmtState->get_result()->fetch_all(MYSQLI_ASSOC);
        $sudahDraft = salamSnapshotSemuaDraft($stateRows);
        $stmtState->close();
    }

    $ok = salamSimpanPerhitunganBagiHasil($koneksi, $periodeAwal, $periodeAkhir, $adminNama);
    $pesan = $ok
        ? ($sudahDraft ? 'Snapshot hasil koreksi berhasil disimpan ulang.' : 'Perhitungan bagi hasil periode ini berhasil disimpan.')
        : 'Snapshot gagal disimpan. Periksa status periode dan pastikan tidak ada snapshot lain yang bertumpuk.';

    if (!$ok) {
        $stmt = $koneksi->prepare("SELECT id, status_persetujuan FROM bagi_hasil_periode_samiran
            WHERE periode_awal = ? AND periode_akhir = ? AND status_persetujuan <> 'Dibatalkan' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('ss', $ymAwal, $ymAkhir);
            $stmt->execute();
            $snapshotAda = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($snapshotAda && $snapshotAda['status_persetujuan'] !== 'Draft') {
                $pesan = 'Snapshot periode ini sudah terkunci. Buka kembali snapshot sebelum menyimpan koreksi.';
            } elseif ($snapshotAda) {
                $pesan = 'Snapshot Draft gagal disimpan ulang. Coba muat ulang halaman lalu simpan kembali.';
            } elseif ($rentangTumpangTindih = salamCariSnapshotBagiHasilTumpangTindih($koneksi, $periodeAwal, $periodeAkhir)) {
                $pesan = 'Snapshot tidak disimpan karena rentang ini beririsan dengan snapshot ' . $rentangTumpangTindih['periode_awal'] . ' sampai ' . $rentangTumpangTindih['periode_akhir'] . '.';
            }
        }
    }

    echo json_encode([
        'success' => $ok,
        'message' => $pesan
    ]);
    exit;
}

if ($action === 'buka_kembali_snapshot') {
    $periodeAwal = trim((string) ($_POST['periode_awal'] ?? ''));
    $periodeAkhir = trim((string) ($_POST['periode_akhir'] ?? ''));
    $filterMode = trim((string) ($_POST['filter_mode'] ?? 'periode'));
    if ($filterMode !== 'periode') {
        echo json_encode(['success' => false, 'message' => 'Snapshot hanya dapat dibuka kembali dari filter Periode Bulan.']);
        exit;
    }
    if (!$periodeAwal || !$periodeAkhir) {
        echo json_encode(['success' => false, 'message' => 'Periode awal dan akhir harus diisi.']);
        exit;
    }

    echo json_encode(salamBukaKembaliSnapshotBagiHasil($koneksi, $periodeAwal, $periodeAkhir, $adminNama));
    exit;
}

if ($action === 'batalkan_draft_snapshot') {
    $periodeAwal = trim((string) ($_POST['periode_awal'] ?? ''));
    $periodeAkhir = trim((string) ($_POST['periode_akhir'] ?? ''));
    $filterMode = trim((string) ($_POST['filter_mode'] ?? 'periode'));
    if ($filterMode !== 'periode') {
        echo json_encode(['success' => false, 'message' => 'Draft Snapshot hanya dapat dibatalkan dari filter Periode Bulan.']);
        exit;
    }
    if (!$periodeAwal || !$periodeAkhir) {
        echo json_encode(['success' => false, 'message' => 'Periode awal dan akhir harus diisi.']);
        exit;
    }

    echo json_encode(salamBatalkanDraftSnapshotBagiHasil($koneksi, $periodeAwal, $periodeAkhir, $adminNama));
    exit;
}

if ($action === 'bayar_bagihasil') {
    $bagiHasilId = (int) ($_POST['bagi_hasil_id'] ?? 0);
    $periodeAwal = trim((string) ($_POST['periode_awal'] ?? ''));
    $periodeAkhir = trim((string) ($_POST['periode_akhir'] ?? ''));
    $nominal = (float) ($_POST['nominal_bayar'] ?? $_POST['nominal'] ?? 0);
    $tanggalBayar = trim((string) ($_POST['tanggal_bayar'] ?? date('Y-m-d')));
    $metode = trim((string) ($_POST['metode_pembayaran'] ?? $_POST['metode_bayar'] ?? 'Transfer Bank'));
    $catatan = trim((string) ($_POST['catatan'] ?? ''));
    $refBukti = trim((string) ($_POST['referensi_bukti'] ?? ''));
    $requestToken = trim((string) ($_POST['request_token'] ?? ''));
    $filterMode = trim((string) ($_POST['filter_mode'] ?? 'periode'));
    if ($filterMode !== 'periode') {
        echo json_encode(['success' => false, 'message' => 'Pilih filter Periode Bulan untuk mencatat pembayaran bagi hasil.']);
        exit;
    }

    if ($bagiHasilId <= 0) {
        $rentangAda = salamCariSnapshotBagiHasilTumpangTindih($koneksi, $periodeAwal, $periodeAkhir);
        if ($rentangAda
            && ($rentangAda['periode_awal'] !== substr($periodeAwal, 0, 7)
                || $rentangAda['periode_akhir'] !== substr($periodeAkhir, 0, 7))) {
            echo json_encode(['success' => false, 'message' => 'Pembayaran tidak dapat dicatat karena rentang ini beririsan dengan snapshot ' . $rentangAda['periode_awal'] . ' sampai ' . $rentangAda['periode_akhir'] . '.']);
            exit;
        }
    }
    if (!preg_match('/^[A-Za-z0-9._:-]{16,80}$/', $requestToken)) {
        echo json_encode(['success' => false, 'message' => 'Token pencatatan pembayaran tidak valid. Tutup lalu buka kembali formulir pembayaran.']);
        exit;
    }
    if (!in_array($metode, ['Transfer Bank', 'Tunai / Kas'], true)) {
        echo json_encode(['success' => false, 'message' => 'Metode pembayaran tidak valid.']);
        exit;
    }

    if (strlen($refBukti) > 120) {
        echo json_encode(['success' => false, 'message' => 'Kode transaksi maksimal 120 karakter.']);
        exit;
    }
    if ($metode === 'Transfer Bank' && $refBukti === '') {
        echo json_encode(['success' => false, 'message' => 'Kode transaksi pada bukti transfer wajib diisi.']);
        exit;
    }

    $buktiPembayaran = null;
    $fileBukti = $_FILES['bukti_pembayaran'] ?? null;
    if ($metode === 'Transfer Bank' || (is_array($fileBukti) && ($fileBukti['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE)) {
        try {
            $buktiPembayaran = salamSimpanBuktiPembayaranBagiHasil(is_array($fileBukti) ? $fileBukti : []);
        } catch (Throwable $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            exit;
        }
    }

    try {
        // Jika snapshot belum ada, buat dahulu agar pembayaran punya catatan hak periode.
        if ($bagiHasilId <= 0 && $periodeAwal && $periodeAkhir) {
            $snapshotDisimpan = salamSimpanPerhitunganBagiHasil($koneksi, $periodeAwal, $periodeAkhir, $adminNama);
            $chk = $koneksi->prepare("SELECT id FROM bagi_hasil_periode_samiran
                WHERE periode_awal = ? AND periode_akhir = ? AND status_persetujuan <> 'Dibatalkan'
                ORDER BY id ASC LIMIT 1");
            if ($chk) {
                $ymAwal = substr($periodeAwal, 0, 7);
                $ymAkhir = substr($periodeAkhir, 0, 7);
                $chk->bind_param('ss', $ymAwal, $ymAkhir);
                $chk->execute();
                $resChk = $chk->get_result()->fetch_assoc();
                if ($resChk) {
                    $bagiHasilId = (int) $resChk['id'];
                }
                $chk->close();
            }
            if ($bagiHasilId <= 0 && !$snapshotDisimpan) {
                $overlap = salamCariSnapshotBagiHasilTumpangTindih($koneksi, $periodeAwal, $periodeAkhir);
                $message = $overlap
                    ? 'Rentang ini beririsan dengan snapshot ' . $overlap['periode_awal'] . ' sampai ' . $overlap['periode_akhir'] . '.'
                    : 'Snapshot periode gagal disimpan; pembayaran belum dicatat.';
                if ($buktiPembayaran !== null) salamHapusBuktiPembayaranBagiHasil($buktiPembayaran);
                echo json_encode(['success' => false, 'message' => $message]);
                exit;
            }
        }

        $res = salamCatatPembayaranBagiHasil(
            $koneksi,
            $bagiHasilId,
            $nominal,
            $tanggalBayar,
            $metode,
            $catatan,
            $adminNama,
            $refBukti,
            $buktiPembayaran,
            $requestToken
        );
    } catch (Throwable $e) {
        $res = ['success' => false, 'message' => 'Gagal mencatat pembayaran: ' . $e->getMessage()];
    }

    if (empty($res['success']) && $buktiPembayaran !== null) {
        salamHapusBuktiPembayaranBagiHasil($buktiPembayaran);
    }
    if (!empty($res['idempotent']) && $buktiPembayaran !== null) {
        salamHapusBuktiPembayaranBagiHasil($buktiPembayaran);
    }
    echo json_encode($res);
    exit;
}

if ($action === 'simpan_konfigurasi') {
    echo json_encode([
        'success' => false,
        'message' => 'Bagi hasil internal sudah tetap: Admin Samiran menerima 7% dari penerimaan tagihan internet. Pengaturan persentase tidak tersedia.'
    ]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenal.']);
