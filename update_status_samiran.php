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
$hasNominalBayar = array_key_exists('nominal_bayar', $input);
$nominalBayarInput = $input['nominal_bayar'] ?? null;

if ($id <= 0 || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $periode) || !in_array($status, ['Lunas','Belum Lunas'], true)) {
    echo json_encode(['success'=>false,'message'=>'Data status tidak valid.']);
    exit;
}
if ($hasNominalBayar && (!is_scalar($nominalBayarInput) || !is_numeric($nominalBayarInput))) {
    echo json_encode(['success'=>false,'message'=>'Nominal pembayaran tidak valid.']);
    exit;
}

$data = salamFindTagihanPeriode($koneksi, $id, $periode, $historyId);
if (!$data) {
    echo json_encode(['success'=>false,'message'=>'Tagihan tidak ditemukan atau terdapat beberapa baris. Pilih kembali baris yang dimaksud dari Dashboard.']);
    exit;
}

$payment = null;
$nominalTagihanPeriode = max(0, (float) ($data['nominal_tagihan_asli'] ?? $data['tagihan'] ?? 0));
$nominalSudahDibayarPeriode = max(0, (float) ($data['nominal_dibayar'] ?? 0));
$sisaTagihanPeriode = round(max(0, $nominalTagihanPeriode - $nominalSudahDibayarPeriode), 2);
if ($status === 'Lunas' && $sisaTagihanPeriode > 0.0001) {
    if (!$hasNominalBayar) {
        echo json_encode(['success'=>false,'message'=>'Masukkan nominal pembayaran terlebih dahulu.']);
        exit;
    }
    try {
        $payment = salamCatatPembayaranTagihanPeriode($koneksi, $id, $periode, (float) $nominalBayarInput, $historyId);
    } catch (DomainException $e) {
        echo json_encode(['success'=>false,'message'=>$e->getMessage()]);
        exit;
    } catch (Throwable $e) {
        error_log('Pencatatan pembayaran tagihan gagal: ' . $e->getMessage());
        echo json_encode(['success'=>false,'message'=>'Pembayaran gagal disimpan. Muat ulang halaman lalu coba lagi.']);
        exit;
    }
} else {
    $ok = salamUpdateStatusTagihanPeriode($koneksi, $id, $periode, $status, $historyId);
    if (!$ok) {
        echo json_encode(['success'=>false,'message'=>'Status pembayaran gagal diperbarui.']);
        exit;
    }
}

$updated = salamFindTagihanPeriode($koneksi, $id, $periode, $historyId);
$nominalTagihanResi = max(0, (float) ($updated['nominal_tagihan_asli'] ?? $updated['tagihan'] ?? 0));
$nominalDibayarResi = max(0, (float) ($updated['nominal_dibayar'] ?? 0));
$sisaTagihanResi = max(0, $nominalTagihanResi - $nominalDibayarResi);
$response = ['success'=>true,'message'=>'Status pembayaran diperbarui.','receipt'=>[
    'nama'=>$updated['nama'] ?? '-',
    'id_pelanggan'=>$updated['id_pelanggan'] ?? '-',
    'paket'=>$updated['paket'] ?? '-',
    'periode'=>substr($periode, 0, 4) === '2025' || substr((string)($updated['waktu'] ?? ''), 0, 4) === '2025' ? 'Sisa Tagihan 2025 ? ' . $updated['waktu'] . ' ? #' . $updated['tagihan_riwayat_id'] : salamBulananIndonesia($updated['waktu'] ?? null, false),
    'masa_aktif'=>salamBulananIndonesia($updated['langganan_selesai'] ?? null, true),
    'tanggal_bayar'=>salamBulananIndonesia($updated['tanggal_bayar'] ?? null, true),
    'nominal'=>salamRupiah($updated['nominal_dibayar'] ?? 0),
    'nominal_pembayaran'=>$payment !== null ? salamRupiah($payment['nominal_pembayaran'] ?? 0) : null,
    'sisa_tagihan'=>salamRupiah($sisaTagihanResi),
    'nama_layanan'=>salamNamaLayananUntukAlamat($updated['alamat'] ?? ''),
    'wilayah'=>salamNamaWilayahTampilan($updated['alamat'] ?? ''),
    'periode_ym'=>$periode,
    'history_id'=>$updated['tagihan_riwayat_id'] ?? null,
]];
$statusFinal = (string) ($updated['status_bayar'] ?? $status);
if ($payment !== null) {
    $response['message'] = $statusFinal === 'Lunas'
        ? 'Pembayaran tercatat dan tagihan periode ini lunas.'
        : 'Pembayaran tercatat. Sisa ' . salamRupiah((float) ($payment['sisa_tagihan'] ?? 0)) . ' tetap menjadi tunggakan.';
    $response['payment'] = $payment;
}
$receipt = $response['receipt'];
$config = salamConfigPembayaranBilling();
$receiptDetails = "ID Pelanggan: {$receipt['id_pelanggan']}\n"
    . "Paket: {$receipt['paket']}\n"
    . "Periode Tagihan: {$receipt['periode']}\n"
    . "Masa Aktif Sampai: {$receipt['masa_aktif']}\n"
    . ($receipt['nominal_pembayaran'] !== null ? "Pembayaran Ini: {$receipt['nominal_pembayaran']}\n" : '')
    . "Total Dibayar: {$receipt['nominal']}\n"
    . "Sisa Tagihan Periode Ini: {$receipt['sisa_tagihan']}\n"
    . "Tanggal Bayar: {$receipt['tanggal_bayar']}\n"
    . "Status: {$statusFinal}";
$response['receipt']['pesan'] = strtr(salamTemplatePesanBilling('teks_resi', $config), [
    '{nama}' => $receipt['nama'],
    '{layanan}' => $receipt['nama_layanan'],
    '{rincian}' => $receiptDetails,
]);
$koneksi->close();
echo json_encode($response);
