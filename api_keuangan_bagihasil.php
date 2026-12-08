<?php
session_start();
require_once __DIR__ . '/db_salam.php';
require_once __DIR__ . '/helpers_salam.php';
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
            'message' => 'Transaksi kas berhasil dicatat.',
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
    $chk = $koneksi->prepare("SELECT sumber_transaksi FROM transaksi_keuangan_salam WHERE id = ?");
    $chk->bind_param('i', $id);
    $chk->execute();
    $row = $chk->get_result()->fetch_assoc();
    $chk->close();

    if ($row && ($row['sumber_transaksi'] ?? '') === 'bagi_hasil') {
        echo json_encode(['success' => false, 'message' => 'Transaksi otomatis dari pembayaran bagi hasil tidak dapat dihapus manual dari jurnal kas.']);
        exit;
    }

    $stmt = $koneksi->prepare("DELETE FROM transaksi_keuangan_salam WHERE id = ?");
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();

    echo json_encode([
        'success' => $ok,
        'message' => $ok ? 'Transaksi kas berhasil dihapus.' : 'Gagal menghapus transaksi.'
    ]);
    exit;
}

if ($action === 'simpan_perhitungan') {
    $periodeAwal = trim((string) ($_POST['periode_awal'] ?? ''));
    $periodeAkhir = trim((string) ($_POST['periode_akhir'] ?? ''));

    if (!$periodeAwal || !$periodeAkhir) {
        echo json_encode(['success' => false, 'message' => 'Periode awal dan akhir harus diisi.']);
        exit;
    }

    $ok = salamSimpanPerhitunganBagiHasil($koneksi, $periodeAwal, $periodeAkhir, $adminNama);
    echo json_encode([
        'success' => $ok,
        'message' => $ok ? 'Perhitungan bagi hasil periode ini berhasil disimpan dan disahkan.' : 'Gagal menyimpan perhitungan bagi hasil.'
    ]);
    exit;
}

if ($action === 'bayar_bagihasil') {
    $bagiHasilId = (int) ($_POST['bagi_hasil_id'] ?? 0);
    $konfigId = (int) ($_POST['konfigurasi_id'] ?? 0);
    $periodeAwal = trim((string) ($_POST['periode_awal'] ?? ''));
    $periodeAkhir = trim((string) ($_POST['periode_akhir'] ?? ''));
    $nominal = (float) ($_POST['nominal_bayar'] ?? $_POST['nominal'] ?? 0);
    $tanggalBayar = trim((string) ($_POST['tanggal_bayar'] ?? date('Y-m-d')));
    $metode = trim((string) ($_POST['metode_pembayaran'] ?? $_POST['metode_bayar'] ?? 'Transfer Bank'));
    $catatan = trim((string) ($_POST['catatan'] ?? ''));
    $refBukti = trim((string) ($_POST['referensi_bukti'] ?? ''));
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
        if ($bagiHasilId <= 0 && $konfigId > 0 && $periodeAwal && $periodeAkhir) {
            salamSimpanPerhitunganBagiHasil($koneksi, $periodeAwal, $periodeAkhir, $adminNama);
            $chk = $koneksi->prepare("SELECT id FROM bagi_hasil_periode_salam WHERE periode_awal = ? AND periode_akhir = ? AND konfigurasi_id = ? LIMIT 1");
            if ($chk) {
                $ymAwal = substr($periodeAwal, 0, 7);
                $ymAkhir = substr($periodeAkhir, 0, 7);
                $chk->bind_param('ssi', $ymAwal, $ymAkhir, $konfigId);
                $chk->execute();
                $resChk = $chk->get_result()->fetch_assoc();
                if ($resChk) {
                    $bagiHasilId = (int) $resChk['id'];
                }
                $chk->close();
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
            $buktiPembayaran
        );
    } catch (Throwable $e) {
        $res = ['success' => false, 'message' => 'Gagal mencatat pembayaran: ' . $e->getMessage()];
    }

    if (empty($res['success']) && $buktiPembayaran !== null) {
        salamHapusBuktiPembayaranBagiHasil($buktiPembayaran);
    }
    echo json_encode($res);
    exit;
}

if ($action === 'simpan_konfigurasi') {
    $potonganOp = (float) ($_POST['alokasi_operasional_persen'] ?? 5.0);
    $configs = $_POST['konfigurasi'] ?? [];

    if (!empty($configs) && is_array($configs)) {
        $koneksi->begin_transaction();
        try {
            foreach ($configs as $cfg) {
                $cId = (int) ($cfg['id'] ?? 0);
                $cNama = trim((string) ($cfg['nama_penerima'] ?? ''));
                $cPeran = trim((string) ($cfg['peran'] ?? ''));
                $cPersen = (float) ($cfg['persentase'] ?? 0);
                if ($cId > 0 && $cNama !== '') {
                    $up = $koneksi->prepare("UPDATE konfigurasi_bagi_hasil_salam SET nama_pihak = ?, peran = ?, persentase = ?, potongan_operasional_persen = ? WHERE id = ?");
                    $up->bind_param('ssddi', $cNama, $cPeran, $cPersen, $potonganOp, $cId);
                    $up->execute();
                    $up->close();
                }
            }
            $koneksi->commit();
            echo json_encode(['success' => true, 'message' => 'Konfigurasi bagi hasil berhasil disimpan.']);
        } catch (\Throwable $e) {
            $koneksi->rollback();
            echo json_encode(['success' => false, 'message' => 'Gagal menyimpan: ' . $e->getMessage()]);
        }
        exit;
    }

    $id = (int) ($_POST['id'] ?? 0);
    $namaPihak = trim((string) ($_POST['nama_pihak'] ?? ''));
    $peran = trim((string) ($_POST['peran'] ?? ''));
    $persen = (float) ($_POST['persentase'] ?? 0);
    $potonganOp = (float) ($_POST['potongan_operasional_persen'] ?? 5.0);
    $status = in_array($_POST['status'] ?? '', ['aktif', 'nonaktif'], true) ? $_POST['status'] : 'aktif';
    $keterangan = trim((string) ($_POST['keterangan'] ?? ''));

    if ($namaPihak === '' || $peran === '') {
        echo json_encode(['success' => false, 'message' => 'Nama pihak dan peran wajib diisi.']);
        exit;
    }
    if ($persen < 0 || $persen > 100) {
        echo json_encode(['success' => false, 'message' => 'Persentase bagi hasil harus antara 0% dan 100%.']);
        exit;
    }

    if ($id > 0) {
        $stmt = $koneksi->prepare("UPDATE konfigurasi_bagi_hasil_salam SET 
            nama_pihak = ?, peran = ?, persentase = ?, potongan_operasional_persen = ?, status = ?, keterangan = ?
            WHERE id = ?");
        $stmt->bind_param('ssddssi', $namaPihak, $peran, $persen, $potonganOp, $status, $keterangan, $id);
    } else {
        $stmt = $koneksi->prepare("INSERT INTO konfigurasi_bagi_hasil_salam 
            (nama_pihak, peran, persentase, potongan_operasional_persen, status, keterangan) 
            VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('ssddss', $namaPihak, $peran, $persen, $potonganOp, $status, $keterangan);
    }

    $ok = $stmt->execute();
    $stmt->close();

    echo json_encode([
        'success' => $ok,
        'message' => $ok ? 'Konfigurasi bagi hasil berhasil disimpan.' : 'Gagal menyimpan konfigurasi.'
    ]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenal.']);
