<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/keuangan_bagihasil_helper.php';
require_once __DIR__ . '/keuangan_export_xlsx_helper.php';
salamRequireSuperAdmin();

date_default_timezone_set('Asia/Jakarta');

if (!function_exists('salamBindParams')) {
    function salamBindParams(mysqli_stmt $stmt, string $types, array &$params): void {
        $refs = [];
        foreach ($params as $key => &$value) {
            $refs[$key] = &$value;
        }
        array_unshift($refs, $types);
        call_user_func_array([$stmt, 'bind_param'], $refs);
    }
}

$format = $_GET['format'] ?? 'excel';
$filterMode = trim((string) ($_GET['filter_mode'] ?? 'periode'));
if (!in_array($filterMode, ['periode', 'tanggal_bayar'], true)) {
    $filterMode = 'periode';
}
$defaultPeriodeAkhir = date('Y-m');
$defaultPeriodeAwal = substr($defaultPeriodeAkhir, 0, 4) . '-01';

$rawBulanAwal = trim($_GET['bulan_awal'] ?? substr($defaultPeriodeAwal, 5, 2));
$rawTahunAwal = trim($_GET['tahun_awal'] ?? substr($defaultPeriodeAwal, 0, 4));
$rawBulanAkhir = trim($_GET['bulan_akhir'] ?? substr($defaultPeriodeAkhir, 5, 2));
$rawTahunAkhir = trim($_GET['tahun_akhir'] ?? substr($defaultPeriodeAkhir, 0, 4));

$selectedTahunAwal = (preg_match('/^\d{4}$/', $rawTahunAwal)) ? (int) $rawTahunAwal : (int) substr($defaultPeriodeAwal, 0, 4);
$selectedBulanAwal = (preg_match('/^(0?[1-9]|1[0-2])$/', $rawBulanAwal)) ? sprintf('%02d', (int) $rawBulanAwal) : substr($defaultPeriodeAwal, 5, 2);
$selectedTahunAkhir = (preg_match('/^\d{4}$/', $rawTahunAkhir)) ? (int) $rawTahunAkhir : (int) substr($defaultPeriodeAkhir, 0, 4);
$selectedBulanAkhir = (preg_match('/^(0?[1-9]|1[0-2])$/', $rawBulanAkhir)) ? sprintf('%02d', (int) $rawBulanAkhir) : substr($defaultPeriodeAkhir, 5, 2);

$periodeAwal = sprintf('%04d-%02d', $selectedTahunAwal, (int) $selectedBulanAwal);
$periodeAkhir = sprintf('%04d-%02d', $selectedTahunAkhir, (int) $selectedBulanAkhir);

$today = date('Y-m-d');
$rawTanggalAwal = trim((string) ($_GET['tanggal_awal'] ?? $today));
$rawTanggalAkhir = trim((string) ($_GET['tanggal_akhir'] ?? $today));
$validDate = static function (string $value): bool {
    $date = DateTime::createFromFormat('Y-m-d', $value);
    return $date instanceof DateTime && $date->format('Y-m-d') === $value;
};
$tanggalAwal = $validDate($rawTanggalAwal) ? $rawTanggalAwal : $today;
$tanggalAkhir = $validDate($rawTanggalAkhir) ? $rawTanggalAkhir : $today;

// Validasi urutan rentang tanpa menukar filter secara otomatis
$isRentangTidakValid = ($filterMode === 'tanggal_bayar')
    ? ($tanggalAwal > $tanggalAkhir)
    : (strcmp($periodeAwal, $periodeAkhir) > 0);

$statusBayar = $_GET['status_bayar'] ?? 'all';
if ($filterMode === 'tanggal_bayar') {
    $statusBayar = 'Lunas';
}
$statusPelanggan = $_GET['status_pelanggan'] ?? 'all';
$alamatFilter = trim($_GET['alamat'] ?? 'all');
$search = trim($_GET['search'] ?? '');

$exportType = trim((string) ($_GET['type'] ?? 'billing'));
$persenAlokasiOperasional = salamGetAlokasiOperasionalPersen(salamGetKonfigurasiBagiHasil($koneksi));

if ($filterMode === 'tanggal_bayar') {
    $tanggalAwalLabel = salamBulananIndonesia($tanggalAwal, true);
    $tanggalAkhirLabel = salamBulananIndonesia($tanggalAkhir, true);
    $periodeLabel = $tanggalAwal === $tanggalAkhir ? $tanggalAwalLabel : $tanggalAwalLabel . ' - ' . $tanggalAkhirLabel;
} elseif ($periodeAwal === $periodeAkhir) {
    $periodeLabel = salamBulananIndonesia($periodeAwal . '-01', false);
} else {
    $periodeLabel = salamBulananIndonesia($periodeAwal . '-01', false) . ' - ' . salamBulananIndonesia($periodeAkhir . '-01', false);
}

if ($exportType === 'keuangan') {
    if ($isRentangTidakValid) {
        $ringkasan = [
            'pemasukan' => [
                'internet' => 0.0,
                'instalasi' => 0.0,
                'instalasi_pelanggan_tercatat' => 0.0,
                'setoran_instalasi_kas' => 0.0,
                'wifi_koin' => 0.0,
                'lainnya' => 0.0,
                'total_aktual' => 0.0,
            ],
            'pengeluaran' => [
                'operasional' => 0.0,
                'freelance' => 0.0,
                'bagi_hasil' => 0.0,
                'lainnya' => 0.0,
                'total_aktual' => 0.0,
            ],
            'saldo_kas' => 0.0,
            'total_penyetoran_excel' => 0.0,
            'bagi_hasil' => [
                'alokasi_operasional_persen' => $persenAlokasiOperasional,
                'alokasi_operasional_nominal' => 0.0,
                'dasar_pendapatan_bersih' => 0.0,
                'total_alokasi' => 0.0,
                'total_dibayar' => 0.0,
                'total_belum_dibayar' => 0.0,
            ],
        ];
        $transaksiList = [];
    } else {
        $tglAwalFilter = $filterMode === 'tanggal_bayar' ? $tanggalAwal : null;
        $tglAkhirFilter = $filterMode === 'tanggal_bayar' ? $tanggalAkhir : null;
        $ringkasan = salamGetRingkasanKeuanganLengkap($koneksi, $periodeAwal, $periodeAkhir, $filterMode, $tglAwalFilter, $tglAkhirFilter);
        $transaksiList = salamGetDaftarTransaksiKas($koneksi, [
            'periode_awal' => $periodeAwal,
            'periode_akhir' => $periodeAkhir,
            'tanggal_awal' => $tglAwalFilter,
            'tanggal_akhir' => $tglAkhirFilter,
            'limit' => 1000,
        ]);
    }

    $filename = 'rekap_keuangan_samiran_' . str_replace('-', '_', $periodeAwal) . '_sd_' . str_replace('-', '_', $periodeAkhir);

    if ($format === 'excel') {
        salamExportKeuanganXlsx($ringkasan, $transaksiList, $filename, $periodeLabel);
        exit;
    } else {
        header('Content-Type: text/html; charset=utf-8');
    }
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <title>Rekapitulasi Keuangan SAMIRAN / UKOOMED</title>
        <style>
            * {
                box-sizing: border-box;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }
            body {
                font-family: Arial, Helvetica, sans-serif;
                font-size: 11px;
                color: #111827;
                background: #ffffff;
                margin: 20px;
                line-height: 1.35;
            }
            .toolbar { margin: 0 0 16px; }
            .toolbar button {
                padding: 9px 16px;
                background: #0284c7;
                color: #ffffff;
                border: 0;
                border-radius: 6px;
                cursor: pointer;
                font-weight: bold;
                font-size: 13px;
                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            }
            .toolbar button:hover { background: #0369a1; }
            .report-title {
                font-size: 18px;
                font-weight: bold;
                color: #0f2f4f;
                margin-bottom: 3px;
            }
            .report-subtitle {
                font-size: 11.5px;
                color: #5b677a;
                margin-bottom: 12px;
            }
            /* META TABLE */
            table.meta-table {
                width: 100%;
                table-layout: fixed;
                border-collapse: collapse;
                margin-bottom: 14px;
                font-size: 11px;
            }
            table.meta-table td {
                border: 1px solid #cbd5e1;
                padding: 6px 10px;
                vertical-align: middle;
            }
            .meta-label {
                background: #eaf3fb !important;
                font-weight: bold;
                color: #183b5b !important;
                width: 18%;
            }
            .meta-value {
                width: 32%;
                background: #ffffff;
            }
            /* REPORT TABLES */
            table.report-table {
                width: 100%;
                table-layout: fixed;
                border-collapse: collapse;
                margin-bottom: 14px;
                font-size: 11px;
            }
            table.report-table th, table.report-table td {
                border: 1px solid #8aa9c5;
                padding: 6px 8px;
                vertical-align: middle;
            }
            /* HEADERS */
            .th-header-blue {
                background: #2f80b7 !important;
                color: #ffffff !important;
                font-weight: bold;
                font-size: 12px;
                text-align: left;
                padding: 7px 10px;
                letter-spacing: 0.3px;
            }
            .th-header-green {
                background: #16a34a !important;
                color: #ffffff !important;
                font-weight: bold;
                font-size: 12px;
                text-align: left;
                padding: 7px 10px;
                letter-spacing: 0.3px;
            }
            .th-header-red {
                background: #dc2626 !important;
                color: #ffffff !important;
                font-weight: bold;
                font-size: 12px;
                text-align: left;
                padding: 7px 10px;
                letter-spacing: 0.3px;
            }
            .th-header-slate {
                background: #334155 !important;
                color: #ffffff !important;
                font-weight: bold;
                font-size: 12px;
                text-align: left;
                padding: 7px 10px;
                letter-spacing: 0.3px;
            }
            .th-sub-blue {
                background: #d8ecff !important;
                color: #0f2f4f !important;
                font-weight: bold;
                text-align: center;
                padding: 6px 4px;
                border: 1px solid #7aa0c2 !important;
            }
            /* CELL STYLES */
            .label-cell {
                background: #f8fafc !important;
                font-weight: 500;
                color: #1e293b;
            }
            .label-bold {
                background: #f1f5f9 !important;
                font-weight: bold;
                color: #0f172a;
            }
            .money {
                text-align: right;
                font-weight: bold;
                color: #0f172a;
            }
            .text-center { text-align: center; }
            .text-right { text-align: right; }
            .text-left { text-align: left; }
            /* BADGES */
            .badge-status {
                display: inline-block;
                padding: 3px 8px;
                border-radius: 4px;
                font-weight: bold;
                font-size: 10.5px;
                text-align: center;
            }
            .badge-surplus { background: #dcfce7 !important; color: #15803d !important; }
            .badge-defisit { background: #fee2e2 !important; color: #b91c1c !important; }
            .badge-masuk { background: #dcfce7 !important; color: #15803d !important; }
            .badge-keluar { background: #fee2e2 !important; color: #b91c1c !important; }
            /* PRINT MEDIA */
            @media print {
                @page {
                    size: A4 landscape;
                    margin: 6mm 8mm;
                }
                html, body {
                    width: 281mm !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: #ffffff !important;
                    color: #111827 !important;
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                    color-adjust: exact !important;
                }
                * {
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                    color-adjust: exact !important;
                }
                .no-print { display: none !important; }
                table.report-table, table.meta-table {
                    width: 100% !important;
                    table-layout: fixed !important;
                }
                table.report-table th, table.report-table td, table.meta-table td {
                    word-break: break-word !important;
                    overflow-wrap: break-word !important;
                }
                thead { display: table-header-group; }
                tr { page-break-inside: avoid; break-inside: avoid; }
            }
        </style>
    </head>
    <body>
        <div class="no-print toolbar">
            <button onclick="window.print()">
                <i class="fas fa-print"></i> Cetak / Simpan PDF
            </button>
        </div>
        <div class="report-title">Laporan Rekapitulasi Keuangan Operasional &amp; Arus Kas</div>
        <div class="report-subtitle">Sistem Billing SAMIRAN / UKOOMED | Periode: <strong><?= htmlspecialchars($periodeLabel); ?></strong> | Dicetak: <?= salamTanggalWaktuIndonesia(); ?></div>

        <!-- META TABLE INFO -->
        <table class="meta-table">
            <tr>
                <td class="meta-label">Periode Laporan</td>
                <td class="meta-value"><strong><?= htmlspecialchars($periodeLabel); ?></strong></td>
                <td class="meta-label">Status Kas Periode</td>
                <td class="meta-value">
                    <span class="badge-status <?= $ringkasan['saldo_kas'] >= 0 ? 'badge-surplus' : 'badge-defisit'; ?>">
                        <?= $ringkasan['saldo_kas'] >= 0 ? 'Surplus / Kas Positif' : 'Defisit Kas'; ?>
                    </span>
                </td>
            </tr>
            <tr>
                <td class="meta-label">Saldo Kas Aktual</td>
                <td class="meta-value" style="font-weight:bold; color:#0284c7; font-size:12px;"><?= salamRupiah($ringkasan['saldo_kas']); ?></td>
                <td class="meta-label">Dicetak Pada</td>
                <td class="meta-value"><?= salamTanggalWaktuIndonesia(); ?></td>
            </tr>
        </table>

        <!-- 1. TIGA ANGKA UTAMA REKAP KEUANGAN -->
        <table class="report-table">
            <colgroup>
                <col style="width: 25%;">
                <col style="width: 25%;">
                <col style="width: 25%;">
                <col style="width: 25%;">
            </colgroup>
            <thead>
                <tr>
                    <th colspan="4" class="th-header-blue">1. RINGKASAN REKAPITULASI KEUANGAN</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="label-cell">Total Pemasukan Aktual</td>
                    <td class="money"><?= salamRupiah($ringkasan['pemasukan']['total_aktual']); ?></td>
                    <td class="label-cell">Total Pengeluaran Aktual</td>
                    <td class="money"><?= salamRupiah($ringkasan['pengeluaran']['total_aktual']); ?></td>
                </tr>
                <tr>
                    <td class="label-bold">Saldo Kas Aktual</td>
                    <td class="money" style="color:#0284c7; font-size:12px;"><?= salamRupiah($ringkasan['saldo_kas']); ?></td>
                    <td class="label-cell">Total Penyetoran (Rumus Excel)</td>
                    <td class="money" style="color:#7c3aed;"><?= salamRupiah($ringkasan['total_penyetoran_excel'] ?? 0); ?></td>
                </tr>
            </tbody>
        </table>
        <div class="report-subtitle" style="margin-top:-8px; margin-bottom:10px;">
            Total Penyetoran = Pendapatan Internet + Penyetoran Instalasi + WiFi Koin - Bagi Hasil Penarik - Operasional - Freelance. Nilai ini berbeda dari Saldo Kas Aktual.
        </div>
        <?php if (($ringkasan['pemasukan']['instalasi_pelanggan_tercatat'] ?? 0) > 0 && ($ringkasan['pemasukan']['setoran_instalasi_kas'] ?? 0) > 0): ?>
            <div class="report-subtitle" style="margin-top:-6px; margin-bottom:10px; color:#92400e;">
                Catatan: pembayaran instalasi pelanggan dan setoran instalasi kas belum memiliki tautan transaksi untuk memastikan apakah keduanya transaksi yang berbeda atau setoran yang sama.
            </div>
        <?php endif; ?>

        <!-- 2 & 3. RINCIAN PEMASUKAN DAN PENGELUARAN -->
        <table class="report-table">
            <colgroup>
                <col style="width: 32%;">
                <col style="width: 18%;">
                <col style="width: 32%;">
                <col style="width: 18%;">
            </colgroup>
            <thead>
                <tr>
                    <th colspan="2" class="th-header-green">2. RINCIAN PEMASUKAN KAS RIIL</th>
                    <th colspan="2" class="th-header-red">3. RINCIAN PENGELUARAN KAS RIIL</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="label-cell">Pembayaran Internet Bulanan (Lunas)</td>
                    <td class="money"><?= salamRupiah($ringkasan['pemasukan']['internet']); ?></td>
                    <td class="label-cell">Biaya Operasional Tercatat</td>
                    <td class="money"><?= salamRupiah($ringkasan['pengeluaran']['operasional']); ?></td>
                </tr>
                <tr>
                    <td class="label-cell">Pembayaran + Setoran Biaya Instalasi (gabungan)</td>
                    <td class="money"><?= salamRupiah($ringkasan['pemasukan']['instalasi']); ?></td>
                    <td class="label-cell">Pembayaran Bagi Hasil (Penarik + Internal)</td>
                    <td class="money"><?= salamRupiah($ringkasan['pengeluaran']['bagi_hasil']); ?></td>
                </tr>
                <tr>
                    <td class="label-cell">Penyetoran WiFi Koin</td>
                    <td class="money"><?= salamRupiah($ringkasan['pemasukan']['wifi_koin']); ?></td>
                    <td class="label-cell">Upah Tenaga Freelance / Teknisi</td>
                    <td class="money"><?= salamRupiah($ringkasan['pengeluaran']['freelance']); ?></td>
                </tr>
                <tr>
                    <td class="label-cell">Pemasukan Operasional Lainnya</td>
                    <td class="money"><?= salamRupiah($ringkasan['pemasukan']['lainnya']); ?></td>
                    <td class="label-cell">Pengeluaran Operasional Lainnya</td>
                    <td class="money"><?= salamRupiah($ringkasan['pengeluaran']['lainnya']); ?></td>
                </tr>
                <tr style="font-weight:bold;">
                    <td class="label-bold" style="background:#eafaf1 !important; color:#14532d;">Total Pemasukan Kas Aktual</td>
                    <td class="money" style="background:#dcfce7 !important; color:#15803d; font-size:12px;"><?= salamRupiah($ringkasan['pemasukan']['total_aktual']); ?></td>
                    <td class="label-bold" style="background:#fef2f2 !important; color:#7f1d1d;">Total Pengeluaran Kas Aktual</td>
                    <td class="money" style="background:#fee2e2 !important; color:#b91c1c; font-size:12px;"><?= salamRupiah($ringkasan['pengeluaran']['total_aktual']); ?></td>
                </tr>
            </tbody>
        </table>

        <!-- 4. JURNAL TRANSAKSI KAS OPERASIONAL -->
        <table class="report-table">
            <colgroup>
                <col style="width: 4%;">
                <col style="width: 11%;">
                <col style="width: 10%;">
                <col style="width: 16%;">
                <col style="width: 23%;">
                <col style="width: 12%;">
                <col style="width: 12%;">
                <col style="width: 12%;">
            </colgroup>
            <thead>
                <tr>
                    <th colspan="8" class="th-header-slate">4. JURNAL TRANSAKSI KAS OPERASIONAL (PERIODE: <?= htmlspecialchars($periodeLabel); ?>)</th>
                </tr>
                <tr>
                    <th class="th-sub-blue">No</th>
                    <th class="th-sub-blue">Tanggal</th>
                    <th class="th-sub-blue">Jenis</th>
                    <th class="th-sub-blue">Kategori</th>
                    <th class="th-sub-blue">Keterangan</th>
                    <th class="th-sub-blue">Sumber / Ref</th>
                    <th class="th-sub-blue">Pihak Terkait</th>
                    <th class="th-sub-blue">Nominal (Rp)</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transaksiList)): ?>
                    <?php for ($k = 1; $k <= 3; $k++): ?>
                        <tr>
                            <td class="text-center" style="color:#94a3b8;"><?= $k; ?></td>
                            <td class="text-center" style="color:#94a3b8;">-</td>
                            <td class="text-center" style="color:#94a3b8;">-</td>
                            <td style="color:#94a3b8;">-</td>
                            <td style="color:#64748b; font-style:italic;">
                                <?= $k === 1 ? '(Belum ada pencatatan kas manual untuk periode ini)' : '-'; ?>
                            </td>
                            <td style="color:#94a3b8;">-</td>
                            <td style="color:#94a3b8;">-</td>
                            <td class="money" style="color:#94a3b8;">Rp0</td>
                        </tr>
                    <?php endfor; ?>
                <?php else: ?>
                    <?php $no = 1; foreach ($transaksiList as $t): ?>
                        <?php
                        $jenisTransaksi = (string) ($t['jenis_transaksi'] ?? $t['jenis'] ?? '');
                        $isMasuk = in_array($jenisTransaksi, ['pemasukan', 'masuk'], true);
                        $badgeClass = $isMasuk ? 'badge-masuk' : 'badge-keluar';
                        $jenisText = $isMasuk ? 'Kas Masuk' : 'Kas Keluar';
                        $nominalColor = $isMasuk ? '#16a34a' : '#dc2626';
                        $prefix = $isMasuk ? '+ ' : '- ';
                        $tanggalTransaksi = $t['tanggal_transaksi'] ?? $t['tanggal'] ?? null;
                        $kategoriTransaksi = ucwords(str_replace('_', ' ', (string) ($t['kategori'] ?? '-')));
                        ?>
                        <tr>
                            <td class="text-center"><?= $no++; ?></td>
                            <td class="text-center"><?= salamBulananIndonesia($tanggalTransaksi, true); ?></td>
                            <td class="text-center"><span class="badge-status <?= $badgeClass; ?>"><?= $jenisText; ?></span></td>
                            <td><?= htmlspecialchars($kategoriTransaksi); ?></td>
                            <td><?= htmlspecialchars($t['keterangan'] ?: '-'); ?></td>
                            <td><?= htmlspecialchars($t['sumber_transaksi'] ?: '-'); ?></td>
                            <td><?= htmlspecialchars($t['penerima_pembayar'] ?: '-'); ?></td>
                            <td class="money" style="color:<?= $nominalColor; ?>;">
                                <?= $prefix . salamRupiah($t['nominal']); ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ($format !== 'excel'): ?>
            <script>window.addEventListener('load', function(){ setTimeout(function(){ window.print(); }, 500); });</script>
        <?php endif; ?>
    </body>
    </html>
    <?php
    exit;
}

if ($exportType === 'bagihasil') {
    if ($isRentangTidakValid) {
        $hitung = [
            'periode_awal' => $periodeAwal,
            'periode_akhir' => $periodeAkhir,
            'pemasukan_kotor' => 0.0,
            'persen_operasional' => $persenAlokasiOperasional,
            'alokasi_operasional' => 0.0,
            'dasar_bersih' => 0.0,
            'items' => [],
        ];
        $riwayat = [];
    } else {
        $tglAwalFilter = $filterMode === 'tanggal_bayar' ? $tanggalAwal : null;
        $tglAkhirFilter = $filterMode === 'tanggal_bayar' ? $tanggalAkhir : null;
        $hitung = salamHitungBagiHasilPeriode($koneksi, $periodeAwal, $periodeAkhir, $filterMode, $tglAwalFilter, $tglAkhirFilter);
        $riwayat = salamGetRiwayatPembayaranBagiHasil($koneksi, $periodeAwal, $periodeAkhir);
    }

    $filename = 'bagi_hasil_samiran_' . str_replace('-', '_', $periodeAwal) . '_sd_' . str_replace('-', '_', $periodeAkhir);

    if ($format === 'excel') {
        salamExportBagiHasilXlsx($hitung, $riwayat, $filename, $periodeLabel);
        exit;
    } else {
        header('Content-Type: text/html; charset=utf-8');
    }
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <title>Laporan Bagi Hasil Internal SAMIRAN / UKOOMED</title>
        <style>
            * {
                box-sizing: border-box;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }
            body {
                font-family: Arial, Helvetica, sans-serif;
                font-size: 11px;
                color: #111827;
                background: #ffffff;
                margin: 20px;
                line-height: 1.35;
            }
            .toolbar { margin: 0 0 16px; }
            .toolbar button {
                padding: 9px 16px;
                background: #d97706;
                color: #ffffff;
                border: 0;
                border-radius: 6px;
                cursor: pointer;
                font-weight: bold;
                font-size: 13px;
                box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            }
            .toolbar button:hover { background: #b45309; }
            .report-title {
                font-size: 18px;
                font-weight: bold;
                color: #0f2f4f;
                margin-bottom: 3px;
            }
            .report-subtitle {
                font-size: 11.5px;
                color: #5b677a;
                margin-bottom: 12px;
            }
            /* META TABLE */
            table.meta-table {
                width: 100%;
                table-layout: fixed;
                border-collapse: collapse;
                margin-bottom: 14px;
                font-size: 11px;
            }
            table.meta-table td {
                border: 1px solid #cbd5e1;
                padding: 6px 10px;
                vertical-align: middle;
            }
            .meta-label {
                background: #eaf3fb !important;
                font-weight: bold;
                color: #183b5b !important;
                width: 18%;
            }
            .meta-value {
                width: 32%;
                background: #ffffff;
            }
            /* REPORT TABLES */
            table.report-table {
                width: 100%;
                table-layout: fixed;
                border-collapse: collapse;
                margin-bottom: 14px;
                font-size: 11px;
            }
            table.report-table th, table.report-table td {
                border: 1px solid #8aa9c5;
                padding: 6px 8px;
                vertical-align: middle;
            }
            /* HEADERS */
            .th-header-amber {
                background: #d97706 !important;
                color: #ffffff !important;
                font-weight: bold;
                font-size: 12px;
                text-align: left;
                padding: 7px 10px;
                letter-spacing: 0.3px;
            }
            .th-header-blue {
                background: #0284c7 !important;
                color: #ffffff !important;
                font-weight: bold;
                font-size: 12px;
                text-align: left;
                padding: 7px 10px;
                letter-spacing: 0.3px;
            }
            .th-header-slate {
                background: #334155 !important;
                color: #ffffff !important;
                font-weight: bold;
                font-size: 12px;
                text-align: left;
                padding: 7px 10px;
                letter-spacing: 0.3px;
            }
            .th-sub-blue {
                background: #d8ecff !important;
                color: #0f2f4f !important;
                font-weight: bold;
                text-align: center;
                padding: 6px 4px;
                border: 1px solid #7aa0c2 !important;
            }
            /* CELL STYLES */
            .label-cell {
                background: #f8fafc !important;
                font-weight: 500;
                color: #1e293b;
            }
            .label-bold {
                background: #f1f5f9 !important;
                font-weight: bold;
                color: #0f172a;
            }
            .money {
                text-align: right;
                font-weight: bold;
                color: #0f172a;
            }
            .text-center { text-align: center; }
            .text-right { text-align: right; }
            .text-left { text-align: left; }
            /* BADGES */
            .status-lunas { background: #dcfce7 !important; color: #15803d !important; font-weight: bold; text-align: center; padding: 3px 6px; border-radius: 4px; }
            .status-sebagian { background: #fef9c3 !important; color: #a16207 !important; font-weight: bold; text-align: center; padding: 3px 6px; border-radius: 4px; }
            .status-belum { background: #fee2e2 !important; color: #b91c1c !important; font-weight: bold; text-align: center; padding: 3px 6px; border-radius: 4px; }
            /* PRINT MEDIA */
            @media print {
                @page {
                    size: A4 landscape;
                    margin: 6mm 8mm;
                }
                html, body {
                    width: 281mm !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: #ffffff !important;
                    color: #111827 !important;
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                    color-adjust: exact !important;
                }
                * {
                    -webkit-print-color-adjust: exact !important;
                    print-color-adjust: exact !important;
                    color-adjust: exact !important;
                }
                .no-print { display: none !important; }
                table.report-table, table.meta-table {
                    width: 100% !important;
                    table-layout: fixed !important;
                }
                table.report-table th, table.report-table td, table.meta-table td {
                    word-break: break-word !important;
                    overflow-wrap: break-word !important;
                }
                thead { display: table-header-group; }
                tr { page-break-inside: avoid; break-inside: avoid; }
            }
        </style>
    </head>
    <body>
        <div class="no-print toolbar">
            <button onclick="window.print()">
                <i class="fas fa-print"></i> Cetak / Simpan PDF
            </button>
        </div>
        <div class="report-title">Laporan Perhitungan &amp; Pembagian Hasil Internal</div>
        <div class="report-subtitle">Sistem Billing SAMIRAN / UKOOMED | Periode: <strong><?= htmlspecialchars($periodeLabel); ?></strong> | Dicetak: <?= salamTanggalWaktuIndonesia(); ?></div>

        <!-- META TABLE INFO -->
        <table class="meta-table">
            <tr>
                <td class="meta-label">Periode Perhitungan</td>
                <td class="meta-value"><strong><?= htmlspecialchars($periodeLabel); ?></strong></td>
                <td class="meta-label">Net Pool Bagi Hasil</td>
                <td class="meta-value" style="font-weight:bold; color:#15803d; font-size:12px;"><?= salamRupiah($hitung['dasar_bersih']); ?></td>
            </tr>
            <tr>
                <td class="meta-label">Alokasi Biaya Op (<?= rtrim(rtrim(number_format((float)$hitung['persen_operasional'], 2, ',', '.'), '0'), ','); ?>%)</td>
                <td class="meta-value" style="font-weight:bold; color:#7c3aed;"><?= salamRupiah($hitung['alokasi_operasional']); ?></td>
                <td class="meta-label">Dicetak Pada</td>
                <td class="meta-value"><?= salamTanggalWaktuIndonesia(); ?></td>
            </tr>
        </table>

        <!-- 1. DASAR PERHITUNGAN -->
        <table class="report-table">
            <colgroup>
                <col style="width: 45%;">
                <col style="width: 25%;">
                <col style="width: 30%;">
            </colgroup>
            <thead>
                <tr>
                    <th colspan="3" class="th-header-amber">1. DASAR PERHITUNGAN &amp; ALOKASI BIAYA OPERASIONAL</th>
                </tr>
                <tr>
                    <th class="th-sub-blue" style="text-align:left; padding-left:10px;">Komponen Pendapatan</th>
                    <th class="th-sub-blue">Formula / Ketentuan</th>
                    <th class="th-sub-blue" style="text-align:right; padding-right:10px;">Nominal (Rp)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="label-cell">Penerimaan Kotor Tagihan Internet (Lunas)</td>
                    <td class="text-center">Total Tagihan Lunas Periode</td>
                    <td class="money"><?= salamRupiah($hitung['pemasukan_kotor']); ?></td>
                </tr>
                <tr>
                    <td class="label-cell">Alokasi Biaya Operasional (<?= rtrim(rtrim(number_format((float)$hitung['persen_operasional'], 2, ',', '.'), '0'), ','); ?>%)</td>
                    <td class="text-center"><?= rtrim(rtrim(number_format((float)$hitung['persen_operasional'], 2, ',', '.'), '0'), ','); ?>% dari Penerimaan Kotor</td>
                    <td class="money" style="color:#7c3aed;">- <?= salamRupiah($hitung['alokasi_operasional']); ?></td>
                </tr>
                <tr style="font-weight:bold;">
                    <td class="label-bold" style="background:#eafaf1 !important; color:#14532d;">Dasar Pendapatan Bersih Bagi Hasil (Net Pool)</td>
                    <td class="text-center" style="background:#eafaf1 !important; color:#14532d;">Penerimaan Kotor - Biaya Op</td>
                    <td class="money" style="background:#dcfce7 !important; color:#15803d; font-size:12px;"><?= salamRupiah($hitung['dasar_bersih']); ?></td>
                </tr>
            </tbody>
        </table>

        <!-- 2. TABEL RINCIAN PENERIMA -->
        <table class="report-table">
            <colgroup>
                <col style="width: 4%;">
                <col style="width: 22%;">
                <col style="width: 14%;">
                <col style="width: 10%;">
                <col style="width: 13%;">
                <col style="width: 13%;">
                <col style="width: 14%;">
                <col style="width: 10%;">
            </colgroup>
            <thead>
                <tr>
                    <th colspan="8" class="th-header-blue">2. RINCIAN HAK BAGI HASIL TIAP PIHAK</th>
                </tr>
                <tr>
                    <th class="th-sub-blue">No</th>
                    <th class="th-sub-blue">Nama Penerima</th>
                    <th class="th-sub-blue">Peran</th>
                    <th class="th-sub-blue">Porsi (%)</th>
                    <th class="th-sub-blue">Hak Bagi Hasil</th>
                    <th class="th-sub-blue">Sudah Dibayar</th>
                    <th class="th-sub-blue">Sisa Kewajiban</th>
                    <th class="th-sub-blue">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($hitung['items'])): ?>
                    <?php for ($k = 1; $k <= 2; $k++): ?>
                        <tr>
                            <td class="text-center" style="color:#94a3b8;"><?= $k; ?></td>
                            <td style="color:#64748b; font-style:italic;"><?= $k === 1 ? '(Belum ada data konfigurasi bagi hasil)' : '-'; ?></td>
                            <td style="color:#94a3b8;">-</td>
                            <td class="text-center" style="color:#94a3b8;">0%</td>
                            <td class="money" style="color:#94a3b8;">Rp0</td>
                            <td class="money" style="color:#94a3b8;">Rp0</td>
                            <td class="money" style="color:#94a3b8;">Rp0</td>
                            <td class="text-center" style="color:#94a3b8;">-</td>
                        </tr>
                    <?php endfor; ?>
                <?php else: ?>
                    <?php $bNo = 1; foreach ($hitung['items'] as $it): ?>
                        <tr>
                            <td class="text-center"><?= $bNo++; ?></td>
                            <td><strong><?= htmlspecialchars($it['nama_penerima']); ?></strong></td>
                            <td><?= htmlspecialchars($it['peran']); ?></td>
                            <td class="text-center" style="font-weight:bold;"><?= (float)$it['persentase']; ?>%</td>
                            <td class="money"><?= salamRupiah($it['nominal_bagi_hasil']); ?></td>
                            <td class="money" style="color:#15803d;"><?= salamRupiah($it['nominal_dibayar']); ?></td>
                            <td class="money" style="color:<?= $it['sisa_kewajiban'] > 0 ? '#b91c1c' : '#15803d'; ?>;">
                                <?= salamRupiah($it['sisa_kewajiban']); ?>
                            </td>
                            <td class="text-center">
                                <span class="<?= $it['status_bayar'] === 'Sudah Dibayar' ? 'status-lunas' : ($it['status_bayar'] === 'Dibayar Sebagian' ? 'status-sebagian' : 'status-belum'); ?>">
                                    <?= htmlspecialchars($it['status_bayar']); ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- 3. RIWAYAT PEMBAYARAN -->
        <table class="report-table">
            <colgroup>
                <col style="width: 4%;">
                <col style="width: 12%;">
                <col style="width: 18%;">
                <col style="width: 11%;">
                <col style="width: 13%;">
                <col style="width: 14%;">
                <col style="width: 16%;">
                <col style="width: 12%;">
            </colgroup>
            <thead>
                <tr>
                    <th colspan="8" class="th-header-slate">3. RIWAYAT PEMBAYARAN / PENCAIRAN BAGI HASIL</th>
                </tr>
                <tr>
                    <th class="th-sub-blue">No</th>
                    <th class="th-sub-blue">Tanggal Bayar</th>
                    <th class="th-sub-blue">Penerima</th>
                    <th class="th-sub-blue">Metode</th>
                    <th class="th-sub-blue">Sumber Akun Kas</th>
                    <th class="th-sub-blue">No. Referensi / Bukti</th>
                    <th class="th-sub-blue">Catatan</th>
                    <th class="th-sub-blue">Nominal Dibayar</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($riwayat)): ?>
                    <?php for ($k = 1; $k <= 2; $k++): ?>
                        <tr>
                            <td class="text-center" style="color:#94a3b8;"><?= $k; ?></td>
                            <td class="text-center" style="color:#94a3b8;">-</td>
                            <td style="color:#64748b; font-style:italic;"><?= $k === 1 ? '(Belum ada riwayat pencairan bagi hasil)' : '-'; ?></td>
                            <td class="text-center" style="color:#94a3b8;">-</td>
                            <td style="color:#94a3b8;">-</td>
                            <td style="color:#94a3b8;">-</td>
                            <td style="color:#94a3b8;">-</td>
                            <td class="money" style="color:#94a3b8;">Rp0</td>
                        </tr>
                    <?php endfor; ?>
                <?php else: ?>
                    <?php $rNo = 1; foreach ($riwayat as $rw): ?>
                        <tr>
                            <td class="text-center"><?= $rNo++; ?></td>
                            <td class="text-center"><?= salamBulananIndonesia($rw['tanggal_bayar'], true); ?></td>
                            <td><strong><?= htmlspecialchars($rw['nama_penerima']); ?></strong></td>
                            <td class="text-center"><?= htmlspecialchars($rw['metode_pembayaran']); ?></td>
                            <td><?= htmlspecialchars($rw['akun_kas'] ?? 'Kas Operasional'); ?></td>
                            <td><code><?= htmlspecialchars($rw['referensi_bukti'] ?: '-'); ?></code></td>
                            <td><?= htmlspecialchars($rw['catatan'] ?: '-'); ?></td>
                            <td class="money" style="color:#15803d;"><?= salamRupiah($rw['nominal_bayar']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>

        <?php if ($format !== 'excel'): ?>
            <script>window.addEventListener('load', function(){ setTimeout(function(){ window.print(); }, 500); });</script>
        <?php endif; ?>
    </body>
    </html>
    <?php
    exit;
}

$alamatDefaultOptions = array_values(salamDaftarWilayahResmi());
$alamatOptions = [];
$alamatSeen = [];
$addAlamatOption = function ($value) use (&$alamatOptions, &$alamatSeen) {
    $value = salamNamaWilayahDariAlamat($value);
    if ($value === '' || $value === '-') {
        return;
    }
    $key = salamNormalisasiKunci($value);
    if (isset($alamatSeen[$key])) {
        return;
    }
    $alamatSeen[$key] = true;
    $alamatOptions[] = $value;
};
foreach ($alamatDefaultOptions as $alamatDefaultOption) {
    $addAlamatOption($alamatDefaultOption);
}
$alamatResult = $koneksi->query("
    SELECT alamat
    FROM (
        SELECT alamat
        FROM pelanggan_samiran
        WHERE alamat IS NOT NULL AND TRIM(alamat) <> ''

        UNION

        SELECT alamat_snapshot AS alamat
        FROM tagihan_samiran
        WHERE alamat_snapshot IS NOT NULL AND TRIM(alamat_snapshot) <> ''
    ) AS daftar_alamat
    ORDER BY alamat ASC
");
if ($alamatResult instanceof mysqli_result) {
    while ($alamatRow = $alamatResult->fetch_assoc()) {
        $addAlamatOption($alamatRow['alamat']);
    }
}

function salamNormalizeText(string $value): string {
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/i', ' ', $value);
    return trim(preg_replace('/\s+/', ' ', $value));
}

function salamTextFuzzyMatch(string $needle, string $haystack): bool {
    $needle = salamNormalizeText($needle);
    $haystack = salamNormalizeText($haystack);
    if ($needle === '') return true;
    if ($haystack === '') return false;
    if (strpos($haystack, $needle) !== false) return true;

    $needleWords = array_filter(explode(' ', $needle));
    $haystackWords = array_filter(explode(' ', $haystack));
    foreach ($needleWords as $needleWord) {
        if (strlen($needleWord) < 4) continue;
        foreach ($haystackWords as $haystackWord) {
            if (abs(strlen($needleWord) - strlen($haystackWord)) > 2) continue;
            if (levenshtein($needleWord, $haystackWord) <= 2) return true;
            similar_text($needleWord, $haystackWord, $percent);
            if ($percent >= 78) return true;
        }
    }
    return false;
}

function salamRowMatchesSearch(array $row, string $search): bool {
    if ($search === '') return true;
    $fields = [
        $row['nama'] ?? '',
        $row['id_pelanggan'] ?? '',
        $row['kode_pelanggan'] ?? '',
        $row['nomor_pelanggan'] ?? '',
        $row['paket'] ?? '',
        $row['alamat'] ?? '',
    ];
    foreach ($fields as $field) {
        if (salamTextFuzzyMatch($search, (string) $field)) return true;
    }
    return false;
}

$currentRangeSql = $filterMode === 'tanggal_bayar'
    ? 'p.tanggal_bayar >= ? AND p.tanggal_bayar < DATE_ADD(?, INTERVAL 1 DAY)'
    : "DATE_FORMAT(p.waktu, '%Y-%m') BETWEEN ? AND ?";
$historyRangeSql = $filterMode === 'tanggal_bayar'
    ? 't.tanggal_bayar >= ? AND t.tanggal_bayar < DATE_ADD(?, INTERVAL 1 DAY)'
    : "DATE_FORMAT(t.periode, '%Y-%m') BETWEEN ? AND ?";

$baseLaporanSql = "
    SELECT
        p.id AS id,
        p.id AS pelanggan_id,
        p.id_pelanggan,
        COALESCE(p.kode_pelanggan, '') AS kode_pelanggan,
        p.nama,
        COALESCE(p.nomor_pelanggan, '') AS nomor_pelanggan,
        p.alamat,
        p.paket,
        p.tarif_langganan,
        " . salamSqlNominalTagihanBerjalan() . " AS tagihan,
        p.status_bayar,
        p.status_pelanggan,
        p.waktu,
        p.langganan_selesai,
        p.tanggal_daftar,
        p.tanggal_bayar,
        p.nominal_dibayar,
        p.nomor_invoice,
        'berjalan' AS sumber_data
    FROM pelanggan_samiran p
    WHERE {$currentRangeSql}

    UNION ALL

    SELECT
        t.id AS id,
        t.pelanggan_id,
        t.id_pelanggan_snapshot AS id_pelanggan,
        COALESCE(p.kode_pelanggan, '') AS kode_pelanggan,
        t.nama_snapshot AS nama,
        COALESCE(p.nomor_pelanggan, '') AS nomor_pelanggan,
        t.alamat_snapshot AS alamat,
        t.paket_snapshot AS paket,
        t.tarif_snapshot AS tarif_langganan,
        t.nominal_tagihan AS tagihan,
        t.status_bayar,
        COALESCE(p.status_pelanggan, 'Aktif') AS status_pelanggan,
        t.periode AS waktu,
        t.tanggal_jatuh_tempo AS langganan_selesai,
        p.tanggal_daftar,
        t.tanggal_bayar,
        t.nominal_dibayar,
        t.nomor_invoice,
        'riwayat' AS sumber_data
    FROM tagihan_samiran t
    LEFT JOIN pelanggan_samiran p ON p.id = t.pelanggan_id
    WHERE {$historyRangeSql}
      AND " . salamSqlRiwayatTanpaDuplikat() . "
";

$conditions = ['1 = 1'];
$types = 'ssss';
$params = $filterMode === 'tanggal_bayar'
    ? [$tanggalAwal, $tanggalAkhir, $tanggalAwal, $tanggalAkhir]
    : [$periodeAwal, $periodeAkhir, $periodeAwal, $periodeAkhir];

if (in_array($statusBayar, ['Lunas', 'Belum Lunas'], true)) {
    $conditions[] = 'status_bayar = ?';
    $types .= 's';
    $params[] = $statusBayar;
} else {
    $statusBayar = 'all';
}

if (in_array($statusPelanggan, ['Aktif', 'Tidak Aktif'], true)) {
    $conditions[] = 'status_pelanggan = ?';
    $types .= 's';
    $params[] = $statusPelanggan;
} else {
    $statusPelanggan = 'all';
}

if ($alamatFilter !== 'all' && $alamatFilter !== '') {
    $alamatFilter = salamNamaWilayahDariAlamat($alamatFilter);
    $conditions[] = salamSqlNormalisasiAlamat('alamat') . ' = ?';
    $types .= 's';
    $params[] = salamNormalisasiKunci($alamatFilter);
} else {
    $alamatFilter = 'all';
}

$where = 'WHERE ' . implode(' AND ', $conditions);
$sql = "SELECT * FROM ({$baseLaporanSql}) AS laporan {$where} ORDER BY waktu ASC, alamat ASC, nama ASC, pelanggan_id ASC, id ASC";
$rows = [];

if (!$isRentangTidakValid) {
    $stmt = $koneksi->prepare($sql);
    if (!$stmt) {
        die('Query laporan multiwilayah gagal disiapkan: ' . $koneksi->error);
    }
    salamBindParams($stmt, $types, $params);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    $stmt->close();
}

if ($search !== '') {
    $rows = array_values(array_filter($rows, function ($row) use ($search) {
        return salamRowMatchesSearch($row, $search);
    }));
}

if ($filterMode === 'tanggal_bayar') {
    $tanggalAwalLabel = salamBulananIndonesia($tanggalAwal, true);
    $tanggalAkhirLabel = salamBulananIndonesia($tanggalAkhir, true);
    $periodeLabel = $tanggalAwal === $tanggalAkhir
        ? $tanggalAwalLabel
        : $tanggalAwalLabel . ' - ' . $tanggalAkhirLabel;
    $filenameBase = 'laporan_billing_semua_wilayah_tanggal_'
        . str_replace('-', '_', $tanggalAwal) . '_sd_' . str_replace('-', '_', $tanggalAkhir);
} elseif ($periodeAwal === $periodeAkhir) {
    $periodeLabel = salamBulananIndonesia($periodeAwal . '-01', false);
    $filenameBase = 'laporan_billing_semua_wilayah_' . str_replace('-', '_', $periodeAwal);
} else {
    $periodeLabel = salamBulananIndonesia($periodeAwal . '-01', false)
        . ' - ' . salamBulananIndonesia($periodeAkhir . '-01', false);
    $filenameBase = 'laporan_billing_semua_wilayah_'
        . str_replace('-', '_', $periodeAwal) . '_sd_' . str_replace('-', '_', $periodeAkhir);
}

function h($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function numberPlain($value): string { return number_format((float) $value, 0, ',', '.'); }

function salamXmlEscape($value): string {
    return htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function salamExcelColumn(int $number): string {
    $column = '';
    while ($number > 0) {
        $number--;
        $column = chr(65 + ($number % 26)) . $column;
        $number = intdiv($number, 26);
    }
    return $column;
}

function salamExcelTextCell(string $cell, $value, int $style = 0): string {
    return '<c r="' . $cell . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">'
        . salamXmlEscape($value)
        . '</t></is></c>';
}

function salamExcelNumberCell(string $cell, $value, int $style = 0): string {
    $number = is_numeric($value) ? (float) $value : 0;
    return '<c r="' . $cell . '" t="n" s="' . $style . '"><v>' . $number . '</v></c>';
}

function salamExportXlsx(
    array $rows,
    string $filenameBase,
    string $periodeLabel,
    string $statusBayar,
    string $statusPelanggan,
    string $alamatFilter,
    string $filterMode = 'periode'
): void {
    if (!class_exists('ZipArchive')) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        exit(
            "Export XLSX membutuhkan ekstensi PHP ZIP.\n"
            . "Aktifkan extension=zip pada PHP Laragon/server, lalu restart web server."
        );
    }

    $headers = [
        'No', 'ID Pelanggan', 'Kode', 'Nama', 'Wilayah', 'No. WhatsApp',
        'Paket', 'Periode', 'Masa Aktif', 'Tarif', 'Status Bayar',
        'Status Pelanggan', 'Tanggal Bayar', 'Nominal Dibayar',
    ];

    $totalTagihan = 0.0;
    $totalDibayar = 0.0;
    foreach ($rows as $row) {
        $totalTagihan += (float) ($row['tagihan'] ?? 0);
        $totalDibayar += (float) ($row['nominal_dibayar'] ?? 0);
    }

    $sheetRows = [];

    $sheetRows[] = '<row r="1" ht="28" customHeight="1">'
        . salamExcelTextCell('A1', 'Laporan Billing SAMIRAN', 1)
        . '</row>';
    $sheetRows[] = '<row r="2" ht="20" customHeight="1">'
        . salamExcelTextCell('A2', 'Rekap data pelanggan dan tagihan', 2)
        . '</row>';

    $sheetRows[] = '<row r="4">'
        . salamExcelTextCell('A4', $filterMode === 'tanggal_bayar' ? 'Tanggal Bayar' : 'Periode', 3)
        . salamExcelTextCell('B4', $periodeLabel, 4)
        . salamExcelTextCell('C4', 'Status Bayar', 3)
        . salamExcelTextCell('D4', $statusBayar === 'all' ? 'Semua' : $statusBayar, 4)
        . '</row>';
    $sheetRows[] = '<row r="5">'
        . salamExcelTextCell('A5', 'Status Pelanggan', 3)
        . salamExcelTextCell('B5', $statusPelanggan === 'all' ? 'Semua' : $statusPelanggan, 4)
        . salamExcelTextCell('C5', 'Wilayah', 3)
        . salamExcelTextCell('D5', $alamatFilter === 'all' ? 'Semua' : $alamatFilter, 4)
        . '</row>';
    $sheetRows[] = '<row r="6">'
        . salamExcelTextCell('A6', 'Dicetak', 3)
        . salamExcelTextCell('B6', salamTanggalWaktuIndonesia(), 4)
        . '</row>';

    $sheetRows[] = '<row r="8" ht="22" customHeight="1">'
        . salamExcelTextCell('A8', 'Total Data', 5)
        . salamExcelNumberCell('B8', count($rows), 6)
        . salamExcelTextCell('C8', 'Total Tagihan Berjalan', 5)
        . salamExcelNumberCell('D8', $totalTagihan, 7)
        . salamExcelTextCell('E8', 'Total Dibayar', 5)
        . salamExcelNumberCell('F8', $totalDibayar, 7)
        . '</row>';

    $headerCells = '';
    foreach ($headers as $index => $header) {
        $headerCells .= salamExcelTextCell(salamExcelColumn($index + 1) . '10', $header, 8);
    }
    $sheetRows[] = '<row r="10" ht="34" customHeight="1">' . $headerCells . '</row>';

    $excelRow = 11;
    $no = 1;
    foreach ($rows as $row) {
        $statusBayarValue = (string) ($row['status_bayar'] ?? '-');
        $statusPelangganValue = (string) ($row['status_pelanggan'] ?? '-');

        $statusBayarStyle = $statusBayarValue === 'Lunas' ? 12 : 13;
        $statusPelangganStyle = $statusPelangganValue === 'Aktif' ? 14 : 15;

        $cells = '';
        $cells .= salamExcelNumberCell('A' . $excelRow, $no++, 9);
        $cells .= salamExcelTextCell('B' . $excelRow, $row['id_pelanggan'] ?: '-', 10);
        $cells .= salamExcelTextCell('C' . $excelRow, $row['kode_pelanggan'] ?: '-', 10);
        $cells .= salamExcelTextCell('D' . $excelRow, $row['nama'] ?? '-', 10);
        $cells .= salamExcelTextCell('E' . $excelRow, salamNamaWilayahDariAlamat($row['alamat'] ?? ''), 10);
        $cells .= salamExcelTextCell('F' . $excelRow, $row['nomor_pelanggan'] ?: '-', 10);
        $cells .= salamExcelTextCell('G' . $excelRow, $row['paket'] ?? '-', 10);
        $cells .= salamExcelTextCell('H' . $excelRow, salamBulananIndonesia($row['waktu'] ?? null, false), 9);
        $cells .= salamExcelTextCell('I' . $excelRow, salamBulananIndonesia($row['langganan_selesai'] ?? null, true), 9);
        $cells .= salamExcelNumberCell('J' . $excelRow, $row['tarif_langganan'] ?? 0, 11);
        $cells .= salamExcelTextCell('K' . $excelRow, $statusBayarValue, $statusBayarStyle);
        $cells .= salamExcelTextCell('L' . $excelRow, $statusPelangganValue, $statusPelangganStyle);
        $cells .= salamExcelTextCell('M' . $excelRow, salamBulananIndonesia($row['tanggal_bayar'] ?? null, true), 9);
        $cells .= salamExcelNumberCell('N' . $excelRow, $row['nominal_dibayar'] ?? 0, 11);

        $sheetRows[] = '<row r="' . $excelRow . '" ht="21" customHeight="1">' . $cells . '</row>';
        $excelRow++;
    }

    if (!$rows) {
        $emptyCells = salamExcelNumberCell('A11', 1, 9)
            . salamExcelTextCell('B11', '-', 10)
            . salamExcelTextCell('C11', '-', 10)
            . salamExcelTextCell('D11', '(Tidak ada data billing untuk filter ini)', 10)
            . salamExcelTextCell('E11', '-', 10)
            . salamExcelTextCell('F11', '-', 10)
            . salamExcelTextCell('G11', '-', 10)
            . salamExcelTextCell('H11', '-', 9)
            . salamExcelTextCell('I11', '-', 9)
            . salamExcelNumberCell('J11', 0, 11)
            . salamExcelTextCell('K11', '-', 9)
            . salamExcelTextCell('L11', '-', 9)
            . salamExcelTextCell('M11', '-', 9)
            . salamExcelNumberCell('N11', 0, 11);
        $sheetRows[] = '<row r="11" ht="21" customHeight="1">' . $emptyCells . '</row>';
    }

    $lastRow = max(11, $excelRow - 1);

    $columnWidths = [
        6, 17, 18, 24, 27, 18, 19, 15, 17, 15, 17, 19, 17, 19,
    ];
    $cols = '';
    foreach ($columnWidths as $index => $width) {
        $columnNumber = $index + 1;
        $cols .= '<col min="' . $columnNumber . '" max="' . $columnNumber
            . '" width="' . $width . '" customWidth="1"/>';
    }

    $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheetViews><sheetView workbookViewId="0">'
        . '<pane ySplit="10" topLeftCell="A11" activePane="bottomLeft" state="frozen"/>'
        . '</sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="18"/>'
        . '<cols>' . $cols . '</cols>'
        . '<sheetData>' . implode('', $sheetRows) . '</sheetData>'
        . '<autoFilter ref="A10:N' . $lastRow . '"/>'
        . '<mergeCells count="3">'
        . '<mergeCell ref="A1:N1"/><mergeCell ref="A2:N2"/><mergeCell ref="B6:D6"/>'
        . '</mergeCells>'
        . '<pageMargins left="0.25" right="0.25" top="0.35" bottom="0.35" header="0.15" footer="0.15"/>'
        . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';

    $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;Rp&quot; #,##0"/></numFmts>'
        . '<fonts count="4">'
        . '<font><sz val="10"/><name val="Arial"/></font>'
        . '<font><b/><color rgb="FFFFFFFF"/><sz val="16"/><name val="Arial"/></font>'
        . '<font><i/><color rgb="FF5B677A"/><sz val="10"/><name val="Arial"/></font>'
        . '<font><b/><color rgb="FFFFFFFF"/><sz val="10"/><name val="Arial"/></font>'
        . '</fonts>'
        . '<fills count="9">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF0F2F4F"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFEAF3FB"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCEEFE"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF2F80B7"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCFCE7"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFE0F2FE"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"><color rgb="FF9AA9B8"/></left><right style="thin"><color rgb="FF9AA9B8"/></right><top style="thin"><color rgb="FF9AA9B8"/></top><bottom style="thin"><color rgb="FF9AA9B8"/></bottom><diagonal/></border>'
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="16">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyFont="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="4" borderId="1" xfId="0" applyFill="1" applyBorder="1"><alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="6" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="8" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="' . salamXmlEscape(substr('Laporan ' . $periodeLabel, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets>'
        . '</workbook>';

    $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
        . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
        . '</Types>';

    $rootRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
        . '</Relationships>';

    $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    $nowIso = gmdate('Y-m-d\TH:i:s\Z');
    $coreXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
        . 'xmlns:dc="http://purl.org/dc/elements/1.1/" '
        . 'xmlns:dcterms="http://purl.org/dc/terms/" '
        . 'xmlns:dcmitype="http://purl.org/dc/dcmitype/" '
        . 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
        . '<dc:creator>Billing Salam</dc:creator><cp:lastModifiedBy>Billing Salam</cp:lastModifiedBy>'
        . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $nowIso . '</dcterms:created>'
        . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $nowIso . '</dcterms:modified>'
        . '</cp:coreProperties>';

    $appXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" '
        . 'xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
        . '<Application>Billing Salam</Application>'
        . '</Properties>';

    $tempFile = tempnam(sys_get_temp_dir(), 'billing_salam_xlsx_');
    if ($tempFile === false) {
        http_response_code(500);
        exit('Gagal membuat file sementara untuk export XLSX.');
    }

    $zip = new ZipArchive();
    $opened = $zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    if ($opened !== true) {
        @unlink($tempFile);
        http_response_code(500);
        exit('Gagal membuat arsip XLSX. Kode error: ' . $opened);
    }

    $zip->addFromString('[Content_Types].xml', $contentTypesXml);
    $zip->addFromString('_rels/.rels', $rootRelsXml);
    $zip->addFromString('docProps/core.xml', $coreXml);
    $zip->addFromString('docProps/app.xml', $appXml);
    $zip->addFromString('xl/workbook.xml', $workbookXml);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
    $zip->addFromString('xl/styles.xml', $stylesXml);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
    $zip->close();

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filenameBase . '.xlsx"');
    header('Content-Length: ' . filesize($tempFile));
    header('Cache-Control: max-age=0, must-revalidate');
    header('Pragma: public');

    readfile($tempFile);
    @unlink($tempFile);
    exit;
}

if ($format === 'excel') {
    salamExportXlsx(
        $rows,
        $filenameBase,
        $periodeLabel,
        $statusBayar,
        $statusPelanggan,
        $alamatFilter,
        $filterMode
    );
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Billing SAMIRAN <?= h($periodeLabel); ?></title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #111827;
            background: #ffffff;
        }
        h2, p { margin: 0 0 8px; }
        .report-title {
            font-size: 20px;
            font-weight: bold;
            color: #0f2f4f;
            margin-bottom: 4px;
        }
        .report-subtitle {
            font-size: 13px;
            color: #5b677a;
            margin-bottom: 14px;
        }
        .meta-table {
            width: auto;
            border-collapse: collapse;
            margin-bottom: 14px;
            font-size: 12px;
        }
        .meta-table td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
        }
        .meta-label {
            background: #eaf3fb;
            font-weight: bold;
            color: #183b5b;
            min-width: 135px;
        }
        table { width: 100%; border-collapse: collapse; font-size: 12px; color: #111827; }
        th, td { border: 1px solid #7f8fa3; padding: 7px; vertical-align: middle; color: #111827; }
        thead th {
            background: #d8ecff;
            color: #0f172a;
            text-align: center;
            font-weight: bold;
            white-space: nowrap;
            border: 1px solid #5f7892;
        }
        tbody tr:nth-child(even) td { background: #f7fbff; }
        tbody td { color: #111827; }
        tbody td.text { color: #0f172a; font-weight: 500; }
        .right { text-align: right; }
        .center { text-align: center; }
        .text { mso-number-format: "\@"; }
        .summary {
            margin: 12px 0 16px;
            border-collapse: collapse;
            width: 100%;
            font-size: 12px;
        }
        .summary td {
            border: 1px solid #8aa9c5;
            padding: 8px;
            font-weight: bold;
        }
        .summary-label {
            background: #dceefe;
            color: #123d63;
        }
        .summary-value {
            background: #ffffff;
            color: #111827;
            text-align: right;
        }
        .status-lunas {
            background: #dcfce7 !important;
            color: #166534;
            font-weight: bold;
            text-align: center;
        }
        .status-belum {
            background: #fee2e2 !important;
            color: #991b1b;
            font-weight: bold;
            text-align: center;
        }
        .status-aktif {
            background: #e0f2fe !important;
            color: #075985;
            font-weight: bold;
            text-align: center;
        }
        .status-nonaktif {
            background: #f3f4f6 !important;
            color: #4b5563;
            font-weight: bold;
            text-align: center;
        }
        .money { text-align: right; mso-number-format: "#,##0"; }
        .toolbar { margin: 0 0 18px; }
        .toolbar button { padding: 9px 14px; background:#8e44ad; color:#fff; border:0; border-radius:6px; cursor:pointer; font-weight:bold; }
        @media print {
            /* Mode hemat kertas A4: tetap terbaca, tapi muat lebih banyak baris per halaman. */
            @page { size: A4 landscape; margin: 6mm; }

            html, body {
                width: 285mm !important;
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                color: #111827 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }
            .no-print { display:none !important; }
            * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                color-adjust: exact !important;
            }
            .report-title {
                font-size: 15px !important;
                margin-bottom: 2px !important;
            }
            .report-subtitle {
                font-size: 9px !important;
                margin-bottom: 6px !important;
            }
            .meta-table {
                font-size: 8.5px !important;
                margin-bottom: 5px !important;
            }
            .meta-table td {
                padding: 3px 4px !important;
            }
            .summary {
                font-size: 8.5px !important;
                margin: 5px 0 6px !important;
            }
            .summary td {
                padding: 4px 5px !important;
            }
            table {
                width: 100% !important;
                table-layout: fixed !important;
                font-size: 8px !important;
                line-height: 1.12 !important;
            }
            th, td {
                padding: 3px 3px !important;
                line-height: 1.12 !important;
                word-break: normal !important;
                overflow-wrap: break-word !important;
            }
            table, th, td {
                color: #111827 !important;
                border-color: #7f8fa3 !important;
            }
            thead { display: table-header-group; }
            tr { page-break-inside: avoid; break-inside: avoid; }

            /* Lebar kolom khusus saat dicetak A4 landscape */
            th:nth-child(1), td:nth-child(1) { width: 22px !important; }
            th:nth-child(2), td:nth-child(2) { width: 62px !important; }
            th:nth-child(3), td:nth-child(3) { width: 66px !important; }
            th:nth-child(4), td:nth-child(4) { width: 82px !important; }
            th:nth-child(5), td:nth-child(5) { width: 92px !important; }
            th:nth-child(6), td:nth-child(6) { width: 76px !important; }
            th:nth-child(7), td:nth-child(7) { width: 66px !important; }
            th:nth-child(8), td:nth-child(8) { width: 50px !important; }
            th:nth-child(9), td:nth-child(9) { width: 56px !important; }
            th:nth-child(10), td:nth-child(10) { width: 52px !important; }
            th:nth-child(11), td:nth-child(11) { width: 64px !important; }
            th:nth-child(12), td:nth-child(12) { width: 68px !important; }
            th:nth-child(13), td:nth-child(13) { width: 62px !important; }
            th:nth-child(14), td:nth-child(14) { width: 70px !important; }
            .report-title { color: #0f2f4f !important; }
            .report-subtitle { color: #5b677a !important; }
            .meta-label {
                background-color: #eaf3fb !important;
                color: #183b5b !important;
                font-weight: bold !important;
            }
            .summary-label {
                background-color: #dceefe !important;
                color: #123d63 !important;
                font-weight: bold !important;
            }
            .summary-value {
                background-color: #ffffff !important;
                color: #111827 !important;
                font-weight: bold !important;
            }
            thead th {
                background-color: #2f80b7 !important;
                color: #ffffff !important;
                border-color: #4f6f87 !important;
                font-weight: bold !important;
            }
            tbody tr:nth-child(even) td { background-color: #f7fbff !important; }
            tbody td.text { color: #0f172a !important; font-weight: 500 !important; }
            .status-lunas {
                background-color: #dcfce7 !important;
                color: #166534 !important;
                font-weight: bold !important;
            }
            .status-belum {
                background-color: #fee2e2 !important;
                color: #991b1b !important;
                font-weight: bold !important;
            }
            .status-aktif {
                background-color: #e0f2fe !important;
                color: #075985 !important;
                font-weight: bold !important;
            }
            .status-nonaktif {
                background-color: #f3f4f6 !important;
                color: #4b5563 !important;
                font-weight: bold !important;
            }
        }
    </style>
</head>
<body>
<?php if ($format !== 'excel'): ?>
    <div class="toolbar no-print"><button onclick="window.print()">Cetak / Simpan PDF</button></div>
<?php endif; ?>
    <div class="report-title">Laporan Billing SAMIRAN</div>
    <div class="report-subtitle">Rekap data pelanggan dan tagihan </div>

    <table class="meta-table">
        <tr>
            <td class="meta-label"><?= $filterMode === 'tanggal_bayar' ? 'Tanggal Bayar' : 'Periode'; ?></td>
            <td><?= h($periodeLabel); ?></td>
            <td class="meta-label">Status Bayar</td>
            <td><?= h($statusBayar === 'all' ? 'Semua' : $statusBayar); ?></td>
        </tr>
        <tr>
            <td class="meta-label">Status Pelanggan</td>
            <td><?= h($statusPelanggan === 'all' ? 'Semua' : $statusPelanggan); ?></td>
            <td class="meta-label">Wilayah</td>
            <td><?= h($alamatFilter === 'all' ? 'Semua' : $alamatFilter); ?></td>
        </tr>
        <tr>
            <td class="meta-label">Dicetak</td>
            <td colspan="3"><?= h(salamTanggalWaktuIndonesia()); ?></td>
        </tr>
    </table>

    <table class="summary">
        <tr>
            <td class="summary-label">Total Data</td>
            <td class="summary-value"><?= count($rows); ?></td>
            <td class="summary-label">Total Tagihan Berjalan</td>
            <td class="summary-value"><?php $sum=0; foreach($rows as $r) $sum+=(float)$r['tagihan']; echo h(salamRupiah($sum)); ?></td>
            <td class="summary-label">Total Dibayar</td>
            <td class="summary-value"><?php $sum=0; foreach($rows as $r) $sum+=(float)$r['nominal_dibayar']; echo h(salamRupiah($sum)); ?></td>
        </tr>
    </table>

    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>ID Pelanggan</th>
                <th>Kode</th>
                <th>Nama</th>
                <th>Wilayah</th>
                <th>No. WhatsApp</th>
                <th>Paket</th>
                <th>Periode</th>
                <th>Masa Aktif</th>
                <th>Tarif</th>
                <th>Status Bayar</th>
                <th>Status Pelanggan</th>
                <th>Tanggal Bayar</th>
                <th>Nominal Dibayar</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="14" class="center">Tidak ada data untuk filter ini.</td></tr>
            <?php else: ?>
                <?php $no = 1; foreach ($rows as $row): ?>
                    <tr>
                        <td class="center"><?= $no++; ?></td>
                        <td class="text"><?= h($row['id_pelanggan'] ?: '-'); ?></td>
                        <td class="text"><?= h($row['kode_pelanggan'] ?: '-'); ?></td>
                        <td><?= h($row['nama']); ?></td>
                        <td><?= h(salamNamaWilayahDariAlamat($row['alamat'] ?? '')); ?></td>
                        <td class="text"><?= h($row['nomor_pelanggan'] ?: '-'); ?></td>
                        <td><?= h($row['paket']); ?></td>
                        <td><?= h(salamBulananIndonesia($row['waktu'] ?? null, false)); ?></td>
                        <td><?= h(salamBulananIndonesia($row['langganan_selesai'] ?? null, true)); ?></td>
                        <td class="money"><?= h(numberPlain($row['tarif_langganan'] ?? 0)); ?></td>
                        <td class="<?= ($row['status_bayar'] ?? '') === 'Lunas' ? 'status-lunas' : 'status-belum'; ?>"><?= h($row['status_bayar'] ?? '-'); ?></td>
                        <td class="<?= ($row['status_pelanggan'] ?? '') === 'Aktif' ? 'status-aktif' : 'status-nonaktif'; ?>"><?= h($row['status_pelanggan'] ?? '-'); ?></td>
                        <td><?= h(salamBulananIndonesia($row['tanggal_bayar'] ?? null, true)); ?></td>
                        <td class="money"><?= h(numberPlain($row['nominal_dibayar'] ?? 0)); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    <?php if ($format !== 'excel'): ?>
    <script>window.addEventListener('load', function(){ setTimeout(function(){ window.print(); }, 500); });</script>
    <?php endif; ?>
</body>
</html>
