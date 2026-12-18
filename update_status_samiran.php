<?php
session_start();
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/config_samiran.php';
require_once __DIR__ . '/tagihan_periode_helper.php';
header('Content-Type: application/json; charset=utf-8');
salamRequireLogin();

$input = json_decode(file_get_contents('php://input'), true) ?: [];
try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    if (!in_array($input['aksi'] ?? '', ['detail','bayar','batal'], true)
        || empty($_SESSION['csrf_bayar']) || !hash_equals($_SESSION['csrf_bayar'], $input['csrf'] ?? '')) {
        throw new DomainException('Muat ulang dashboard sebelum melanjutkan.');
    }
    $data = salamPembayaran($koneksi, $input, $_SESSION['username'] ?? '');
    $config = salamConfigPembayaranBilling();
    $template = salamTemplatePesanBilling('teks_resi', $config);
    if (!str_contains($template, '{rincian}')) $template .= "\n{rincian}";
    $data['ringkasan'] = '';
    if ($data['tunggakan']) {
        $lines = ["Sisa seluruh periode per ".date('d-m-Y')];
        foreach ($data['tunggakan'] as $bill) {
            $lines[] = '- '.salamBulananIndonesia($bill['periode'].'-01', false).': '.salamRupiah($bill['nominal'])
                . ($bill['dibayar'] > 0 ? ' (sudah dibayar '.salamRupiah($bill['dibayar']).')' : '');
        }
        $lines[] = 'Total sisa sekarang: '.salamRupiah(array_sum(array_column($data['tunggakan'],'nominal')));
        $data['ringkasan'] = implode("\n",$lines);
    }
    foreach ($data['riwayat'] as &$item) {
        $detail = "Bukti pembayaran internet #".($item['id'] ?? 'lama')
            ."\nID Pelanggan: ".$data['id_pelanggan']."\nPaket: ".$data['paket']
            ."\nPeriode: ".salamBulananIndonesia($data['periode'].'-01', false)
            ."\nTagihan: ".salamRupiah($item['tagihan'] ?? $data['tagihan'])
            ."\nTanggal: ".($item['tanggal_bayar'] ?? '-')."\nPetugas: ".$item['petugas']
            ."\nDiterima: ".salamRupiah($item['nominal'])."\nSisa saat transaksi: ".salamRupiah($item['sisa'])
            ."\nStatus saat transaksi: ".($item['sisa'] > 0 ? 'Kurang Bayar' : 'Lunas');
        if ($item['alokasi']) {
            $detail = 'Bukti pembayaran #P-'.$item['alokasi'][0]['id']."\nTanggal: ".$item['tanggal_bayar'];
            foreach ($item['alokasi'] as $bagian) {
                $detail .= "\n".salamBulananIndonesia($bagian['periode'].'-01',false).': '.salamRupiah($bagian['nominal'])
                    . ($bagian['sisa'] > 0 ? ' (sisa '.salamRupiah($bagian['sisa']).')' : ' (Lunas)');
            }
            $detail .= "\nTotal diterima: ".salamRupiah(array_sum(array_column($item['alokasi'],'nominal')));
        }
        $item['pesan'] = strtr($template, [
            '{nama}'=>$data['nama'],'{layanan}'=>salamNamaLayananUntukAlamat($data['alamat'] ?? ''),
            '{rincian}'=>$detail,
        ]);
    }
    unset($item);
    echo json_encode(['success'=>true]+$data, JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    if (!$e instanceof DomainException) error_log($e->getMessage());
    echo json_encode(['success'=>false,'message'=>$e instanceof DomainException ? $e->getMessage()
        : 'Pembayaran gagal atau sudah tercatat. Periksa riwayat sebelum mencoba lagi.']);
}
