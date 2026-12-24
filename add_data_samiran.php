<?php
session_start();
require_once __DIR__ . '/samiran_bootstrap.php';
require_once __DIR__ . '/pelanggan_detail_helper.php';
require_once __DIR__ . '/diskon_helper.php';
require_once __DIR__ . '/biaya_instalasi_helper.php';
header('Content-Type: application/json; charset=utf-8');
if (!salamIsSuperAdmin()) {
    http_response_code(403);
    echo json_encode(['success'=>false,'message'=>'Hanya Super Admin yang dapat menambah pelanggan.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success'=>false,'message'=>'Metode tidak valid.']);
    exit;
}

if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    http_response_code(413);
    echo json_encode(['success'=>false, 'message'=>'Ukuran formulir melebihi batas server. Pilih foto lebih kecil.']);
    exit;
}
$idPelanggan = trim($_POST['id_pelanggan'] ?? '');
$kodePelanggan = trim($_POST['kode_pelanggan'] ?? '');
$nama = trim($_POST['nama'] ?? '');
$paket = trim((string) ($_POST['paket'] ?? ''));
$tanggalPasangInput = trim((string) ($_POST['tanggal_pasang'] ?? ''));
$tanggalPasang = $tanggalPasangInput !== '' ? $tanggalPasangInput : '-';
// Kolom `waktu` dipakai sebagai periode tanggal untuk data tagihan lama.
// Form pelanggan baru tidak perlu meminta input terpisah; tetapkan tanggal saat pelanggan dicatat.
$waktu = date('Y-m-d');
$nomor = trim($_POST['nomor_pelanggan'] ?? '');
$alamatInput = salamCanAccessAllWilayah()
    ? (string) ($_POST['alamat'] ?? '')
    : salamWilayahLogin();
$alamatTerpisah = salamPisahkanAlamatDetail($alamatInput, $_POST['detail_alamat'] ?? null);
$alamat = salamNormalisasiAlamatInput($alamatTerpisah['alamat']);
$detailAlamatInput = $alamatTerpisah['detail_alamat'] !== '' ? $alamatTerpisah['detail_alamat'] : null;
$tarif = filter_var(str_replace(',', '.', (string) ($_POST['tagihan'] ?? '')), FILTER_VALIDATE_FLOAT);
$diskonRaw = trim((string) ($_POST['nominal_diskon'] ?? ''));
$nominalDiskonInput = $diskonRaw === '' ? 0.0 : filter_var(str_replace(',', '.', $diskonRaw), FILTER_VALIDATE_FLOAT);
$keteranganDiskonInput = trim((string) ($_POST['keterangan_diskon'] ?? ''));
$namaKtp = trim((string) ($_POST['nama_ktp'] ?? ''));
$nik = preg_replace('/\s+/', '', trim((string) ($_POST['nik'] ?? ''))) ?? '';
try {
    [$koordinatX, $koordinatY] = salamParseKoordinatBilling(
        $_POST['koordinat_x'] ?? '',
        $_POST['koordinat_y'] ?? ''
    );
} catch (Throwable $e) {
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
    exit;
}
try {
    $nomor = salamValidasiProfilPelanggan($nama, $paket, $alamat, $nik, $nomor);
    [$merekRouter, $keteranganPelanggan] = salamValidasiCatatanPelanggan($_POST);
    $instalasi = salamValidasiBiayaInstalasi((array) ($_POST['instalasi'] ?? []));
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
    exit;
}
if ($tarif === false || $tarif < 0 || $nominalDiskonInput === false || $nominalDiskonInput < 0) {
    echo json_encode(['success'=>false,'message'=>'Tarif dan diskon harus berupa angka nol atau lebih.']);
    exit;
}

$tagihanAwal = max(0, $tarif - $nominalDiskonInput);
require_once __DIR__ . '/db_samiran.php';
if (!salamDetailPelangganTableReady($koneksi)) {
    echo json_encode(['success'=>false,'message'=>'Database fitur profil pelanggan belum dipasang. Import database_update_billing_pppoe_FINAL.sql terlebih dahulu.']);
    exit;
}

$adaDiskon = $nominalDiskonInput > 0 || $keteranganDiskonInput !== '';
if ($adaDiskon && !salamDiskonTableReady($koneksi)) {
    echo json_encode(['success'=>false,'message'=>'Pencatatan diskon belum tersedia.']);
    exit;
}

$fotoBaru = null;
$nomorDikunci = false;
$gagalSimpan = false;
try {
    salamKunciNomorPelanggan($koneksi);
    $nomorDikunci = true;
    if (!$koneksi->begin_transaction()) {
        throw new RuntimeException('Gagal memulai penyimpanan pelanggan.');
    }
    if ($idPelanggan !== '') {
        salamPastikanNomorPelangganUnik($koneksi, $idPelanggan);
    }

    $stmt = $koneksi->prepare('INSERT INTO pelanggan_samiran (id_pelanggan, kode_pelanggan, nama, nomor_pelanggan, alamat, tanggal_pasang, waktu, paket, tarif_langganan, tagihan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('ssssssssdd', $idPelanggan, $kodePelanggan, $nama, $nomor, $alamat, $tanggalPasang, $waktu, $paket, $tarif, $tagihanAwal);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal menyimpan pelanggan: ' . $stmt->error);
    }

    $id = (int) $stmt->insert_id;
    $stmt->close();
    if ($instalasi !== null) {
        if (!salamBiayaInstalasiTersedia($koneksi)) {
            throw new RuntimeException('Tabel Biaya Instalasi belum tersedia.');
        }
        salamSimpanBiayaInstalasiPelanggan($koneksi, $id, $instalasi);
    }
    salamSimpanDetailAlamat($koneksi, $id, $detailAlamatInput);
    $kodeWilayah = salamKodeWilayah($alamat);
    $generatedId = $idPelanggan !== '' ? $idPelanggan : $kodeWilayah . '-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    if ($idPelanggan === '') {
        salamPastikanNomorPelangganUnik($koneksi, $generatedId, $id);
    }
    $invoice = $kodeWilayah . '/INV/' . str_pad((string) $id, 5, '0', STR_PAD_LEFT) . '/' . date('m/Y');
    // Trigger BEFORE INSERT dapat mengisi ulang nominal awal dengan tarif normal.
    $fix = $koneksi->prepare('UPDATE pelanggan_samiran SET id_pelanggan = ?, nomor_invoice = ?, tagihan = ? WHERE id = ?');
    $fix->bind_param('ssdi', $generatedId, $invoice, $tagihanAwal, $id);
    if (!$fix->execute()) {
        throw new RuntimeException('Gagal melengkapi ID pelanggan: ' . $fix->error);
    }
    $fix->close();

    // Catat diskon jika ada input diskon
    if ($adaDiskon && !salamCatatDiskonPelanggan($koneksi, [
        'pelanggan_id' => $id,
        'id_pelanggan' => $generatedId,
        'nama_pelanggan' => $nama,
        'periode' => date('Y-m'),
        'nominal_diskon' => $nominalDiskonInput,
        'keterangan' => $keteranganDiskonInput,
        'tarif_normal' => $tarif,
        'tarif_setelah_diskon' => $tagihanAwal,
        'admin_nama' => $_SESSION['username'] ?? 'Admin',
        'sumber' => 'manual',
    ])) {
        throw new RuntimeException('Diskon awal gagal disimpan.');
    }

    $fotoBaru = salamFotoRumahUpload($_FILES['foto_rumah'] ?? [], $generatedId);
    salamUpsertPelangganDetailBilling(
        $koneksi,
        $id,
        $namaKtp,
        $nik,
        $fotoBaru ?? ''
    );
    if ($merekRouter !== '' || $keteranganPelanggan !== '') {
        salamSimpanCatatanPelanggan($koneksi, $id, $merekRouter, $keteranganPelanggan);
    }
    salamUpdatePelangganKoordinatBilling($koneksi, $id, $koordinatX, $koordinatY);

    if (!$koneksi->commit()) {
        throw new RuntimeException('Pelanggan gagal disimpan.');
    }
} catch (Throwable $e) {
    $koneksi->rollback();
    if ($fotoBaru !== null) {
        salamHapusFotoRumah($fotoBaru);
    }
    http_response_code(400);
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
    $gagalSimpan = true;
} finally {
    if ($nomorDikunci) {
        salamLepasKunciNomorPelanggan($koneksi);
    }
}

$koneksi->close();
if ($gagalSimpan) exit;
echo json_encode(['success'=>true,'message'=>'Pelanggan wilayah '.$alamat.' berhasil ditambahkan.']);
?>
