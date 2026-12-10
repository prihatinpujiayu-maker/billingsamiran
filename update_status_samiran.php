<?php
session_start();
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/config_samiran.php';
require_once __DIR__ . '/tagihan_periode_helper.php';
header('Content-Type: application/json; charset=utf-8');
salamRequireLogin();

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$id = (int) ($input['id'] ?? 0);
$historyId = max(0, (int) ($input['history_id'] ?? 0));
$status = (string) ($input['status'] ?? '');
$periode = (string) ($input['periode'] ?? date('Y-m'));

if ($id <= 0 || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $periode) || !in_array($status, ['Lunas','Belum Lunas'], true)) {
    echo json_encode(['success'=>false,'message'=>'Data status tidak valid.']);
    exit;
}

$data = salamFindTagihanPeriode($koneksi, $id, $periode, $historyId);
if (!$data) {
    echo json_encode(['success'=>false,'message'=>'Tagihan tidak ditemukan atau terdapat beberapa baris. Pilih kembali baris yang dimaksud dari Dashboard.']);
    exit;
}

$ok = salamUpdateStatusTagihanPeriode($koneksi, $id, $periode, $status, $historyId);
if (!$ok) {
    echo json_encode(['success'=>false,'message'=>'Status pembayaran gagal diperbarui.']);
    exit;
}

$updated = salamFindTagihanPeriode($koneksi, $id, $periode, $historyId);
$response = ['success'=>true,'message'=>'Status pembayaran diperbarui.','receipt'=>[
    'nama'=>$updated['nama'] ?? '-',
    'id_pelanggan'=>$updated['id_pelanggan'] ?? '-',
    'paket'=>$updated['paket'] ?? '-',
    'periode'=>substr($periode, 0, 4) === '2025' || substr((string)($updated['waktu'] ?? ''), 0, 4) === '2025' ? 'Sisa Tagihan 2025 ? ' . $updated['waktu'] . ' ? #' . $updated['tagihan_riwayat_id'] : salamBulananIndonesia($updated['waktu'] ?? null, false),
    'masa_aktif'=>salamBulananIndonesia($updated['langganan_selesai'] ?? null, true),
    'tanggal_bayar'=>salamBulananIndonesia($updated['tanggal_bayar'] ?? null, true),
    'nominal'=>salamRupiah($updated['nominal_dibayar'] ?? 0),
    'nama_layanan'=>salamNamaLayananUntukAlamat($updated['alamat'] ?? ''),
    'wilayah'=>salamNamaWilayahTampilan($updated['alamat'] ?? ''),
    'periode_ym'=>$periode,
    'history_id'=>$updated['tagihan_riwayat_id'] ?? null,
]];
$receipt = $response['receipt'];
$config = salamConfigPembayaranBilling();
$receiptDetails = "ID Pelanggan: {$receipt['id_pelanggan']}\n"
    . "Paket: {$receipt['paket']}\n"
    . "Periode Tagihan: {$receipt['periode']}\n"
    . "Masa Aktif Sampai: {$receipt['masa_aktif']}\n"
    . "Nominal Dibayar: {$receipt['nominal']}\n"
    . "Tanggal Bayar: {$receipt['tanggal_bayar']}\n"
    . "Status: {$status}";
$response['receipt']['pesan'] = strtr(salamTemplatePesanBilling('teks_resi', $config), [
    '{nama}' => $receipt['nama'],
    '{layanan}' => $receipt['nama_layanan'],
    '{rincian}' => $receiptDetails,
]);
$koneksi->close();
echo json_encode($response);
