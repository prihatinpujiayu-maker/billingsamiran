<?php
session_start();
require_once __DIR__ . '/db_salam.php';
require_once __DIR__ . '/salam_bootstrap.php';
require_once __DIR__ . '/pelanggan_detail_helper.php';
require_once __DIR__ . '/diskon_helper.php';
header('Content-Type: application/json; charset=utf-8');
salamRequireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success'=>false,'message'=>'Metode tidak valid.']);
    exit;
}

$idPelanggan = trim($_POST['id_pelanggan'] ?? '');
$kodePelanggan = trim($_POST['kode_pelanggan'] ?? '');
$nama = trim($_POST['nama'] ?? '');
$paketInput = trim($_POST['paket'] ?? '');
$paket = $paketInput !== '' ? $paketInput : '-';
$tanggalPasangInput = trim((string) ($_POST['tanggal_pasang'] ?? ''));
$tanggalPasang = $tanggalPasangInput !== '' ? $tanggalPasangInput : '-';
$nomor = trim($_POST['nomor_pelanggan'] ?? '');
$alamatInput = salamCanAccessAllWilayah()
    ? (string) ($_POST['alamat'] ?? '')
    : salamWilayahLogin();
$alamatTerpisah = salamPisahkanAlamatDetail($alamatInput, $_POST['detail_alamat'] ?? null);
$alamat = salamNamaWilayahTampilan($alamatTerpisah['alamat']);
$detailAlamatInput = array_key_exists('detail_alamat', $_POST)
    ? $alamatTerpisah['detail_alamat']
    : null;
$tarif = (float) str_replace(',', '.', (string) ($_POST['tagihan'] ?? 0));
$nominalDiskonInput = isset($_POST['nominal_diskon']) ? (float) str_replace(',', '.', (string) $_POST['nominal_diskon']) : 0.0;
$keteranganDiskonInput = trim((string) ($_POST['keterangan_diskon'] ?? ''));
$tagihanAwal = $nominalDiskonInput > 0 ? max(0, $tarif - $nominalDiskonInput) : $tarif;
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
if ($nik !== '' && !preg_match('/^[0-9]{8,32}$/', $nik)) {
    echo json_encode(['success'=>false,'message'=>'NIK hanya boleh berisi angka.']);
    exit;
}
if (!salamDetailPelangganTableReady($koneksi)) {
    echo json_encode(['success'=>false,'message'=>'Database fitur profil pelanggan belum dipasang. Import database_update_billing_pppoe_FINAL.sql terlebih dahulu.']);
    exit;
}

if ($nama === '') {
    echo json_encode(['success'=>false,'message'=>'Nama dan paket wajib diisi.']);
    exit;
}
if ($alamat === '' || $alamat === '-') {
    echo json_encode(['success'=>false,'message'=>'Alamat/wilayah wajib diisi.']);
    exit;
}
if ($tarif < 0) {
    echo json_encode(['success'=>false,'message'=>'Tarif langganan tidak boleh negatif.']);
    exit;
}

$fotoBaru = null;
$koneksi->begin_transaction();
try {
    if (salamCariPelangganWhatsAppDuplikat($koneksi, $nomor) !== null) {
        throw new RuntimeException('Nomor WhatsApp ini sudah terdaftar pada pelanggan lain.');
    }

    $stmt = $koneksi->prepare('INSERT INTO pelanggan_salam (id_pelanggan, kode_pelanggan, nama, nomor_pelanggan, alamat, tanggal_pasang, paket, tarif_langganan, tagihan) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('sssssssdd', $idPelanggan, $kodePelanggan, $nama, $nomor, $alamat, $tanggalPasang, $paket, $tarif, $tagihanAwal);
    if (!$stmt->execute()) {
        throw new RuntimeException('Gagal menyimpan pelanggan: ' . $stmt->error);
    }

    $id = (int) $stmt->insert_id;
    $stmt->close();
    salamSimpanDetailAlamat($koneksi, $id, $detailAlamatInput);
    $kodeWilayah = salamKodeWilayah($alamat);
    $generatedId = $idPelanggan !== '' ? $idPelanggan : $kodeWilayah . '-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    $invoice = $kodeWilayah . '/INV/' . str_pad((string) $id, 5, '0', STR_PAD_LEFT) . '/' . date('m/Y');
    $fix = $koneksi->prepare('UPDATE pelanggan_salam SET id_pelanggan = ?, nomor_invoice = ? WHERE id = ?');
    $fix->bind_param('ssi', $generatedId, $invoice, $id);
    if (!$fix->execute()) {
        throw new RuntimeException('Gagal melengkapi ID pelanggan: ' . $fix->error);
    }
    $fix->close();

    // Catat diskon jika ada input diskon
    if ($nominalDiskonInput > 0 || $keteranganDiskonInput !== '') {
        salamCatatDiskonPelanggan($koneksi, [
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
        ]);
    }

    $fotoBaru = salamFotoRumahUpload($_FILES['foto_rumah'] ?? [], $generatedId);
    salamUpsertPelangganDetailBilling(
        $koneksi,
        $id,
        $namaKtp,
        $nik,
        $fotoBaru ?? ''
    );
    salamUpdatePelangganKoordinatBilling($koneksi, $id, $koordinatX, $koordinatY);

    $koneksi->commit();
} catch (Throwable $e) {
    $koneksi->rollback();
    if ($fotoBaru !== null) {
        salamHapusFotoRumah($fotoBaru);
    }
    http_response_code(400);
    echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
    $koneksi->close();
    exit;
}

$koneksi->close();
echo json_encode(['success'=>true,'message'=>'Pelanggan wilayah '.$alamat.' berhasil ditambahkan.']);
?>
