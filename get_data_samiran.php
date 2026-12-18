<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/samiran_bootstrap.php';
require_once __DIR__ . '/config_samiran.php';
require_once __DIR__ . '/tagihan_periode_helper.php';
require_once __DIR__ . '/riwayat_paket_helper.php';
require_once __DIR__ . '/diskon_helper.php';
header('Content-Type: application/json; charset=utf-8');
salamRequireLogin();

$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = min(100, max(1, (int) ($_GET['limit'] ?? 10)));
$offset = ($page - 1) * $limit;
$search = trim($_GET['search'] ?? '');
$targetCustomer = max(0, (int) ($_GET['pelanggan_id'] ?? 0));
$targetHistory = max(0, (int) ($_GET['history_id'] ?? 0));
$filter = strtolower(trim((string) ($_GET['filter'] ?? 'all')));
$isCustomerDirectoryFilter = in_array($filter, ['all', 'aktif', 'tidak aktif'], true);
$wilayahFilter = trim((string) ($_GET['wilayah'] ?? 'all'));
$periodeRange = salamPeriodeRange($_GET['periode'] ?? date('Y-m'));
$periode = $periodeRange['value'];
$periodeMulai = $koneksi->real_escape_string($periodeRange['start']);
$periodeSelesai = $koneksi->real_escape_string($periodeRange['end']);
$periodeEsc = $koneksi->real_escape_string($periode);
$isYear2025 = (substr($periode, 0, 4) === '2025');
$isYearFilter = $isYear2025 || preg_match('/^\d{4}$/', $periode) === 1;
$periodeYear = (int) substr($periode, 0, 4);
$detailAlamatSql = salamTableHasColumn($koneksi, 'detail_alamat') ? 'p.detail_alamat' : 'NULL';
$paketRiwayatBerubah = "(LOWER(TRIM(rps.paket_lama)) NOT IN ('', '-', 'belum diisi')
    AND LOWER(TRIM(rps.paket_baru)) NOT IN ('', '-', 'belum diisi')
    AND LOWER(TRIM(rps.paket_lama)) <> LOWER(TRIM(rps.paket_baru)))";
$riwayatValid = "({$paketRiwayatBerubah} OR rps.tarif_lama <> rps.tarif_baru)";

$nominalTagihan = salamSqlNominalTagihanBerjalan();
$sourceSql = "
    SELECT
        p.id,
        p.id AS pelanggan_id,
        p.id_pelanggan,
        COALESCE(p.kode_pelanggan,'') AS kode_pelanggan,
        p.nama,
        COALESCE(p.nomor_pelanggan,'') AS nomor_pelanggan,
        p.alamat,
        {$detailAlamatSql} AS detail_alamat,
        COALESCE(p.tanggal_pasang, '-') AS tanggal_pasang,
        p.paket,
        p.tarif_langganan,
        {$nominalTagihan} AS nominal_tagihan,
        GREATEST(0, {$nominalTagihan} - COALESCE(p.nominal_dibayar, 0)) AS tagihan,
        CASE WHEN GREATEST(0, {$nominalTagihan} - COALESCE(p.nominal_dibayar, 0)) <= 0.0001
            THEN 'Lunas' ELSE 'Belum Lunas' END AS status_bayar,
        p.status_pelanggan,
        p.waktu,
        p.langganan_selesai,
        p.tanggal_bayar,
        p.nominal_dibayar,
        p.nomor_invoice,
        NULL AS history_id,
        'berjalan' AS sumber_data
    FROM pelanggan_samiran p
    WHERE " . ($isYear2025 ? "1=0" : "p.waktu >= '{$periodeMulai}' AND p.waktu < '{$periodeSelesai}'") . "

    UNION ALL

    SELECT
        p.id,
        t.pelanggan_id,
        COALESCE(NULLIF(t.id_pelanggan_snapshot,''),p.id_pelanggan) AS id_pelanggan,
        COALESCE(p.kode_pelanggan,'') AS kode_pelanggan,
        COALESCE(NULLIF(t.nama_snapshot,''),p.nama) AS nama,
        COALESCE(p.nomor_pelanggan,'') AS nomor_pelanggan,
        COALESCE(NULLIF(t.alamat_snapshot,''),p.alamat) AS alamat,
        NULL AS detail_alamat,
        COALESCE(p.tanggal_pasang, '-') AS tanggal_pasang,
        COALESCE(NULLIF(t.paket_snapshot,''),p.paket) AS paket,
        t.tarif_snapshot AS tarif_langganan,
        t.nominal_tagihan,
        GREATEST(0, t.nominal_tagihan - COALESCE(t.nominal_dibayar, 0)) AS tagihan,
        CASE WHEN GREATEST(0, t.nominal_tagihan - COALESCE(t.nominal_dibayar, 0)) <= 0.0001
            THEN 'Lunas' ELSE 'Belum Lunas' END AS status_bayar,
        COALESCE(p.status_pelanggan,'Aktif') AS status_pelanggan,
        t.periode AS waktu,
        t.tanggal_jatuh_tempo AS langganan_selesai,
        t.tanggal_bayar,
        t.nominal_dibayar,
        t.nomor_invoice,
        t.id AS history_id,
        'riwayat' AS sumber_data
    FROM tagihan_samiran t
    LEFT JOIN pelanggan_samiran p ON p.id=t.pelanggan_id
    WHERE " . ($isYear2025 ? "YEAR(t.periode) = 2025" : "t.periode >= '{$periodeMulai}' AND t.periode < '{$periodeSelesai}' AND NOT EXISTS (
          SELECT 1 FROM pelanggan_samiran p2
          WHERE p2.id=t.pelanggan_id
            AND DATE_FORMAT(p2.waktu,'%Y-%m')=DATE_FORMAT(t.periode,'%Y-%m')
      )") . "
";

// Kartu Total/Aktif/Tidak Aktif adalah daftar pelanggan, jadi hasilnya harus
// satu baris per pelanggan. Jika periode dipilih, tampilkan tagihan periode
// tersebut; untuk pilihan tahun ambil periode terakhir dalam tahun itu.
if ($isCustomerDirectoryFilter) {
    $directoryStart = $isYear2025 ? '2025-01-01' : $periodeRange['start'];
    $directoryEnd = $isYear2025 ? '2026-01-01' : $periodeRange['end'];
    $directoryStartEsc = $koneksi->real_escape_string($directoryStart);
    $directoryEndEsc = $koneksi->real_escape_string($directoryEnd);
    $hasRunningRecord = "(p.waktu >= '{$directoryStartEsc}' AND p.waktu < '{$directoryEndEsc}')";
    $nominalTagihanBerjalan = salamSqlNominalTagihanBerjalan('p');
    $nominalTagihanTerpilih = "CASE WHEN {$hasRunningRecord} THEN {$nominalTagihanBerjalan} WHEN t.id IS NOT NULL THEN t.nominal_tagihan ELSE 0 END";
    $nominalDibayarTerpilih = "CASE WHEN {$hasRunningRecord} THEN COALESCE(p.nominal_dibayar,0) WHEN t.id IS NOT NULL THEN COALESCE(t.nominal_dibayar,0) ELSE 0 END";
    $sisaTagihanTerpilih = "GREATEST(0, {$nominalTagihanTerpilih} - {$nominalDibayarTerpilih})";
    $waktuTerpilih = "CASE WHEN {$hasRunningRecord} THEN p.waktu WHEN t.id IS NOT NULL THEN t.periode ELSE '{$directoryStartEsc}' END";

    $sourceSql = "
        SELECT
            p.id,
            p.id AS pelanggan_id,
            p.id_pelanggan,
            COALESCE(p.kode_pelanggan,'') AS kode_pelanggan,
            CASE WHEN t.id IS NOT NULL THEN COALESCE(NULLIF(t.nama_snapshot,''),p.nama) ELSE p.nama END AS nama,
            COALESCE(p.nomor_pelanggan,'') AS nomor_pelanggan,
            p.alamat,
            {$detailAlamatSql} AS detail_alamat,
            COALESCE(p.tanggal_pasang, '-') AS tanggal_pasang,
            CASE WHEN t.id IS NOT NULL THEN COALESCE(NULLIF(t.paket_snapshot,''),p.paket) ELSE p.paket END AS paket,
            CASE WHEN t.id IS NOT NULL THEN t.tarif_snapshot ELSE p.tarif_langganan END AS tarif_langganan,
            {$nominalTagihanTerpilih} AS nominal_tagihan,
            {$sisaTagihanTerpilih} AS tagihan,
            CASE WHEN NOT {$hasRunningRecord} AND t.id IS NULL THEN 'Tidak Ada Tagihan'
                 WHEN {$sisaTagihanTerpilih} <= 0.0001 THEN 'Lunas' ELSE 'Belum Lunas' END AS status_bayar,
            p.status_pelanggan,
            {$waktuTerpilih} AS waktu,
            CASE WHEN {$hasRunningRecord} THEN p.langganan_selesai WHEN t.id IS NOT NULL THEN t.tanggal_jatuh_tempo ELSE NULL END AS langganan_selesai,
            CASE WHEN {$hasRunningRecord} THEN p.tanggal_bayar WHEN t.id IS NOT NULL THEN t.tanggal_bayar ELSE NULL END AS tanggal_bayar,
            {$nominalDibayarTerpilih} AS nominal_dibayar,
            CASE WHEN {$hasRunningRecord} THEN p.nomor_invoice WHEN t.id IS NOT NULL THEN t.nomor_invoice ELSE p.nomor_invoice END AS nomor_invoice,
            t.id AS history_id,
            CASE WHEN {$hasRunningRecord} THEN 'berjalan' WHEN t.id IS NOT NULL THEN 'riwayat' ELSE 'tanpa_tagihan' END AS sumber_data
        FROM pelanggan_samiran p
        LEFT JOIN tagihan_samiran t ON t.id = (
            SELECT t2.id
            FROM tagihan_samiran t2
            WHERE t2.pelanggan_id=p.id
              AND t2.periode >= '{$directoryStartEsc}' AND t2.periode < '{$directoryEndEsc}'
              AND NOT {$hasRunningRecord}
            ORDER BY t2.periode DESC, t2.id DESC
            LIMIT 1
        )
    ";
}

$conditions = [salamScopeCondition($koneksi, 'q.alamat')];
if (salamCanAccessAllWilayah() && $wilayahFilter !== '' && strtolower($wilayahFilter) !== 'all') {
    $conditions[] = salamWilayahFilterCondition($koneksi, $wilayahFilter, 'q.alamat');
}
if ($targetCustomer > 0) {
    $conditions[] = "q.pelanggan_id={$targetCustomer}";
    if ($targetHistory > 0) {
        $conditions[] = "q.history_id={$targetHistory}";
    }
} elseif ($search !== '') {
    $escaped = $koneksi->real_escape_string($search);
    $conditions[] = "(
        LOWER(q.nama) LIKE LOWER('%{$escaped}%') 
        OR SOUNDEX(q.nama)=SOUNDEX('{$escaped}') 
        OR q.id_pelanggan LIKE '%{$escaped}%' 
        OR q.nomor_pelanggan LIKE '%{$escaped}%' 
        OR q.paket LIKE '%{$escaped}%' 
        OR q.alamat LIKE '%{$escaped}%'
        OR q.detail_alamat LIKE '%{$escaped}%'
        OR EXISTS (
            SELECT 1 FROM diskon_pelanggan_samiran dps 
            WHERE dps.pelanggan_id = q.pelanggan_id 
              AND " . ($isYearFilter ? "dps.periode LIKE '{$periodeYear}%'" : "dps.periode = '{$periodeEsc}'") . "
              AND (dps.keterangan LIKE '%{$escaped}%' OR 'diskon' LIKE '%{$escaped}%' OR 'disk' LIKE '%{$escaped}%')
        )
        OR EXISTS (
            SELECT 1 FROM riwayat_paket_samiran rps 
            WHERE rps.pelanggan_id = q.pelanggan_id 
              AND {$riwayatValid}
              AND (rps.jenis_perubahan LIKE '%{$escaped}%' OR rps.alasan LIKE '%{$escaped}%' OR 'upgrade' LIKE '%{$escaped}%' OR 'downgrade' LIKE '%{$escaped}%')
        )
    )";
}
if ($filter === 'lunas') {
    $conditions[] = "q.status_bayar='Lunas'";
} elseif ($filter === 'belum lunas') {
    $conditions[] = "q.status_bayar='Belum Lunas'";
} elseif ($filter === 'aktif') {
    $conditions[] = "LOWER(TRIM(COALESCE(q.status_pelanggan,'')))='aktif'";
} elseif ($filter === 'tidak aktif') {
    // Kartu status menghitung semua pelanggan dari tabel pelanggan_samiran,
    // jadi daftar ini juga harus lintas periode dan menormalkan spasi/huruf.
    $conditions[] = "LOWER(TRIM(COALESCE(q.status_pelanggan,'')))='tidak aktif'";
} elseif ($filter === 'diskon') {
    $conditions[] = "EXISTS (SELECT 1 FROM diskon_pelanggan_samiran dps WHERE dps.pelanggan_id = q.pelanggan_id AND " . ($isYearFilter ? "dps.periode LIKE '{$periodeYear}%'" : "dps.periode = '{$periodeEsc}'") . ")";
} elseif ($filter === 'upgrade') {
    $conditions[] = "EXISTS (SELECT 1 FROM riwayat_paket_samiran rps WHERE rps.pelanggan_id = q.pelanggan_id AND rps.tarif_baru > rps.tarif_lama)";
} elseif ($filter === 'downgrade') {
    $conditions[] = "EXISTS (SELECT 1 FROM riwayat_paket_samiran rps WHERE rps.pelanggan_id = q.pelanggan_id AND rps.tarif_baru < rps.tarif_lama)";
}
$where = ' WHERE ' . implode(' AND ', $conditions);

$countResult = $koneksi->query("SELECT COUNT(*) total FROM ({$sourceSql}) q {$where}");
$totalData = (int) ($countResult?->fetch_assoc()['total'] ?? 0);
$totalPages = max(1, (int) ceil($totalData / $limit));
$result = $koneksi->query("SELECT * FROM ({$sourceSql}) q {$where} ORDER BY q.id ASC LIMIT {$limit} OFFSET {$offset}");

$pageRows = [];
$pagePelangganIds = [];
if ($result instanceof mysqli_result && $result->num_rows > 0) {
    while ($r = $result->fetch_assoc()) {
        $pageRows[] = $r;
        $pid = (int) ($r['pelanggan_id'] ?? $r['id']);
        if ($pid > 0) {
            $pagePelangganIds[] = $pid;
        }
    }
}
$paketStatusMap = $isYear2025 ? [] : salamGetLatestPaketStatusMap($koneksi, $pagePelangganIds);
$diskonMap = $isYearFilter ? [] : salamGetDiskonPeriodeMap($koneksi, $pagePelangganIds, $periode);
if (!function_exists('esc')) {
    function esc($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
}
function salamRenderPesanTagihan(array $row, string $rincian): string
{
    $config = salamConfigPembayaranBilling();
    return strtr(salamTemplatePesanBilling('teks_tagihan', $config), [
        '{nama}' => (string) ($row['nama'] ?? '-'),
        '{layanan}' => $config['nama_layanan'],
        '{rincian}' => $rincian,
        '{pembayaran}' => $config['info_pembayaran'],
    ]);
}

if (!function_exists('salamPesanTagihanPeriode')) {
    function salamPesanTagihanPeriode(array $row, ?array $diskonInfo = null): string {
        $periodeYm = salamPeriodeYm((string) ($row['waktu'] ?? date('Y-m')), date('Y-m'));
        $periodeLabel = salamBulananIndonesia(($periodeYm . '-01'), false);
        $is2025 = substr($periodeYm, 0, 4) === '2025';
        $masaAktif = salamBulananIndonesia($row['langganan_selesai'] ?? null, true);
        $nominalValue = (float) ($row['tagihan'] ?? 0);
        $nominalInvoice = max(0, (float) ($row['nominal_tagihan'] ?? ($nominalValue + (float) ($row['nominal_dibayar'] ?? 0))));
        $nominalDibayar = max(0, (float) ($row['nominal_dibayar'] ?? 0));
        $nominalDiskon = (float) ($diskonInfo['nominal_diskon'] ?? 0);
        if ($nominalDiskon > 0) {
            $tarifNormal = (float) ($diskonInfo['tarif_normal'] ?? ($nominalInvoice + $nominalDiskon));
            $tagihanSetelahDiskon = salamHitungTagihanSetelahDiskon($diskonInfo, $nominalInvoice);
            $rincianNominal = "Tarif Normal: " . salamRupiah($tarifNormal) . "\n"
                . "Potongan Diskon: -" . salamRupiah($nominalDiskon) . "\n"
                . "Tagihan Setelah Diskon: " . salamRupiah($tagihanSetelahDiskon);
            if ($nominalDibayar > 0) {
                $rincianNominal .= "\nPembayaran yang Sudah Masuk: -" . salamRupiah($nominalDibayar);
            }
            $rincianNominal .= "\nSisa Tagihan: " . salamRupiah($nominalValue);
        } elseif ($nominalDibayar > 0) {
            $rincianNominal = "Tagihan Periode: " . salamRupiah($nominalInvoice) . "\n"
                . "Pembayaran yang Sudah Masuk: -" . salamRupiah($nominalDibayar) . "\n"
                . "Sisa Tagihan: " . salamRupiah($nominalValue);
        } else {
            $rincianNominal = "Jumlah Tagihan : " . salamRupiah($nominalValue);
        }
        $layanan = salamNamaLayananUntukAlamat($row['alamat'] ?? '');
        $periodeMulai = $periodeYm . '-01';
        $periodeAkhir = date('Y-m-t', strtotime($periodeMulai));
        $periodeBerjalan = $is2025 ? $periodeLabel
            : salamBulananIndonesia($periodeMulai, true) . ' - ' . salamBulananIndonesia($periodeAkhir, true);

        $rincian = "Informasi Pembayaran Layanan CLEON\n"
            . "Nomor Pelanggan : " . (($row['id_pelanggan'] ?? '') ?: '-') . "\n"
            . "Kode Pelanggan : " . (($row['kode_pelanggan'] ?? '') ?: '-') . "\n"
            . "Nomor Invoice : " . (($row['nomor_invoice'] ?? '') ?: '-') . "\n"
            . "Layanan : {$layanan}\n"
            . "Periode Berjalan : {$periodeBerjalan}\n"
            . "Jatuh Tempo : {$masaAktif}\n"
            . $rincianNominal;
        return salamRenderPesanTagihan($row, $rincian);
    }
}
if (!function_exists('salamPesanRincianTagihan')) {
function salamPesanRincianTagihan(array $row, array $tunggakan, string $pembuka, string $labelTotal): string {
    $layanan = salamNamaLayananUntukAlamat($row['alamat'] ?? '');
    $lines = [];
    $total = 0.0;
    foreach ($tunggakan as $item) {
        $total += (float) ($item['nominal'] ?? 0);
        $itemPeriode = (string) ($item['periode'] ?? '');
        $lbl = salamBulananIndonesia($itemPeriode . '-01', false);
        $lines[] = '- ' . $lbl . ': ' . salamRupiah($item['nominal'] ?? 0);
    }
    $rincian = $pembuka . " layanan {$layanan} yang belum dilunasi.\n\n"
        . "ID Pelanggan: " . ($row['id_pelanggan'] ?? '-') . "\n"
        . "Paket: " . ($row['paket'] ?? '-') . "\n\n"
        . "Rincian tagihan:\n"
        . implode("\n", $lines) . "\n\n"
        . $labelTotal . ": " . salamRupiah($total);
    return salamRenderPesanTagihan($row, $rincian);
}
}

ob_start();
?>
<table class="modern-table">
    <thead><tr><th>No</th><th>ID Pelanggan</th><th>Nama Pelanggan</th><th>Alamat</th><th class="address-detail">Detail Alamat</th><th>Tanggal Pasang</th><th>Status Pelanggan</th><th>Paket</th><th>Masa Aktif Sampai</th><th>Tagihan Bulan</th><th>Tagihan</th><th>Tunggakan Periode Sebelumnya</th><th>Status</th><th>Aksi</th></tr></thead>
    <tbody>
<?php if (!empty($pageRows)): ?>
<?php $no = $offset + 1; foreach ($pageRows as $row):
    $pelangganId = (int) ($row['pelanggan_id'] ?? $row['id']);
    $alamatPelanggan = salamPisahkanAlamatDetail(
        (string) ($row['alamat'] ?? ''),
        (string) ($row['detail_alamat'] ?? '')
    );
    $rowPeriode = salamPeriodeYm((string) ($row['waktu'] ?? $periode), $periode);
    $historyId = (int) $row['history_id'];
    $rowIs2025 = substr($rowPeriode, 0, 4) === '2025' || substr($periode, 0, 4) === '2025';
    $changeInfo = $rowIs2025 ? null : ($paketStatusMap[$pelangganId] ?? null);
    $diskonInfo = $rowIs2025 ? null : ($diskonMap[$pelangganId] ?? null);
    if ($diskonInfo && (float) ($diskonInfo['nominal_diskon'] ?? 0) > 0) {
        $nominalTagihanBersih = salamHitungTagihanSetelahDiskon($diskonInfo, (float) ($row['nominal_tagihan'] ?? 0));
        $row['nominal_tagihan'] = $nominalTagihanBersih;
        $row['tagihan'] = round(max(0, $nominalTagihanBersih - (float) ($row['nominal_dibayar'] ?? 0)), 2);
        $row['status_bayar'] = $row['tagihan'] <= 0.0001 ? 'Lunas' : 'Belum Lunas';
    }
    $wa = salamNormalisasiWhatsApp($row['nomor_pelanggan'] ?? '');
    $statusPelanggan = strtolower(trim((string) ($row['status_pelanggan'] ?? ''))) === 'tidak aktif' ? 'Tidak Aktif' : 'Aktif';
    $isNoBillPeriod = ($row['sumber_data'] ?? '') === 'tanpa_tagihan';
    $sisaTagihanPeriode = round(max(0, (float) ($row['tagihan'] ?? 0)), 2);
    $statusPeriodeBayar = $isNoBillPeriod ? 'Tidak Ada Tagihan' : ($sisaTagihanPeriode <= 0.0001 ? 'Lunas' : 'Belum Lunas');
    $isCurrentUnpaid = !$isNoBillPeriod && $sisaTagihanPeriode > 0.0001;
    $displayPeriodeLabel = salamBulananIndonesia($rowPeriode . '-01', false);
    $currentMessage = salamPesanTagihanPeriode($row, $diskonInfo);
    $semuaTunggakan = salamListTunggakanPelanggan($koneksi, $pelangganId);
    $tunggakanSebelumnya = array_values(array_filter($semuaTunggakan, static function (array $item) use ($rowPeriode): bool {
        $itemPeriode = salamPeriodeYm((string) ($item['periode'] ?? ''), $rowPeriode);
        return $itemPeriode < $rowPeriode;
    }));
    $nominalPeriodeIni = $sisaTagihanPeriode;
    $nominalTagihanAwal = (float) ($row['nominal_tagihan'] ?? 0);
    $nominalSudahDibayar = (float) ($row['nominal_dibayar'] ?? 0);
    $rincianTunggakanPayload = array_map(static function (array $item): array {
        $itemPeriode = salamPeriodeYm((string) ($item['periode'] ?? ''), date('Y-m'));
        return [
            'periode' => salamBulananIndonesia($itemPeriode . '-01', false),
            'periode_ym' => $itemPeriode,
            'nominal' => (float) ($item['nominal'] ?? 0),
            'nominal_tagihan' => (float) ($item['nominal_tagihan'] ?? $item['nominal'] ?? 0),
            'nominal_dibayar' => (float) ($item['nominal_dibayar'] ?? 0),
            'sumber_data' => (string) ($item['sumber_data'] ?? 'riwayat'),
            'history_id' => (int) ($item['history_id'] ?? 0),
        ];
    }, $tunggakanSebelumnya);
    $tunggakanGabungan = $tunggakanSebelumnya;
    if ($isCurrentUnpaid) {
        $tunggakanGabungan[] = ['periode' => $rowPeriode, 'nominal' => $nominalPeriodeIni];
    }
    $jumlahTunggakanSebelumnya = count($tunggakanSebelumnya);
    $totalTunggakanSebelumnya = array_sum(array_map(static fn(array $item): float => (float) ($item['nominal'] ?? 0), $tunggakanSebelumnya));
    $statusBayar = ($statusPeriodeBayar === 'Belum Lunas' || $totalTunggakanSebelumnya > 0.0001)
        ? 'Belum Lunas'
        : ($isNoBillPeriod ? 'Tidak Ada Tagihan' : 'Lunas');
    $totalGabungan = array_sum(array_map(static fn(array $item): float => (float) ($item['nominal'] ?? 0), $tunggakanGabungan));
    $pesanTunggakanSebelumnya = $jumlahTunggakanSebelumnya > 0
        ? salamPesanRincianTagihan($row, $tunggakanSebelumnya, 'Kami informasikan bahwa masih terdapat tunggakan tagihan dari periode sebelumnya untuk', 'Total Tunggakan')
        : '';
    $pesanGabungan = count($tunggakanGabungan) > 0
        ? salamPesanRincianTagihan($row, $tunggakanGabungan, 'Kami informasikan rincian tunggakan sebelumnya dan tagihan periode ' . $displayPeriodeLabel . ' untuk', 'Total yang Ditagihkan')
        : $currentMessage;

    $displayPaket = salamNamaPaketTampilan($row['paket'] ?? null, (float) ($row['tarif_langganan'] ?? 0));
?>
<tr>
<td><?= $no++; ?></td>
<td><span class="id-pill"><?= esc($row['id_pelanggan'] ?: '-'); ?></span></td>
<td><div class="name-cell"><?= esc($row['nama']); ?></div><small class="muted"><?= esc($row['nomor_pelanggan'] ?: '-'); ?></small></td>
<td><?= esc(salamNamaWilayahTampilan($alamatPelanggan['alamat'] ?: '-')); ?></td>
<td class="address-detail"><?= esc($alamatPelanggan['detail_alamat'] ?: '-'); ?></td>
<td><?= esc($row['tanggal_pasang'] ?: '-'); ?></td>
<td><div class="status-cell"><button type="button" class="badge <?= $statusPelanggan === 'Aktif' ? 'badge-success' : 'badge-danger'; ?>" onclick="updateStatusPelanggan(<?= $pelangganId; ?>, '<?= $statusPelanggan; ?>')" title="Klik untuk mengubah status pelanggan" style="border:0;cursor:pointer;"><?= esc($statusPelanggan); ?></button><button type="button" class="status-history-button" onclick="lihatRiwayatStatusPelanggan(<?= $pelangganId; ?>)" title="Lihat periode terakhir dan riwayat masa aktif" aria-label="Lihat riwayat status"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i></button></div></td>
<td>
    <div class="paket-cell">
        <span class="paket-name"><?= esc($displayPaket); ?></span>
        <?php if (in_array($changeInfo['jenis_tampilan'] ?? null, ['Upgrade', 'Downgrade'], true)): ?>
            <?php
            $jenis = $changeInfo['jenis_tampilan'];
            $badgeClass = $jenis === 'Upgrade' ? 'badge-upgrade' : 'badge-downgrade';
            $selisih = $changeInfo['selisih_tarif'];
            $tglEfektifFmt = salamBulananIndonesia($changeInfo['tanggal_efektif'], $changeInfo['sumber'] !== 'deteksi_historis');
            $modalPayload = [
                'nama' => $row['nama'],
                'id_pelanggan' => $row['id_pelanggan'],
                'jenis' => $jenis,
                'paket_lama' => $changeInfo['paket_lama'] ?: '-',
                'paket_baru' => $changeInfo['paket_baru'] ?: '-',
                'tarif_lama' => salamTarifRiwayatLabel($changeInfo['tarif_lama']),
                'tarif_baru' => salamTarifRiwayatLabel($changeInfo['tarif_baru']),
                'selisih' => ($selisih > 0 ? '+' : '') . salamTarifRiwayatLabel($selisih),
                'tanggal_efektif' => $tglEfektifFmt,
                'alasan' => $changeInfo['keterangan_tampilan'],
            ];
            ?>
            <div class="paket-badge-wrapper">
                <button type="button" class="paket-badge <?= $badgeClass; ?>"
                      title="<?= esc($jenis . ' ? ' . $tglEfektifFmt); ?>"
                      onclick='showPaketDetail(<?= json_encode($modalPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                    <?= esc($jenis); ?>
                </button>
            </div>
        <?php endif; ?>
        <?php if ((float) ($diskonInfo['nominal_diskon'] ?? 0) > 0): ?>
            <?php
            $nomDisk = (float) ($diskonInfo['nominal_diskon'] ?? 0);
            $labelDisk = salamRupiah($nomDisk);
            $modalDiskonPayload = [
                'nama' => (string) ($row['nama'] ?? '-'),
                'id_pelanggan' => (string) ($row['id_pelanggan'] ?? '-'),
                'periode' => salamBulananIndonesia($rowPeriode . '-01', false),
                'tarif_normal' => salamRupiah((float) ($diskonInfo['tarif_normal'] ?? 0)),
                'nominal_diskon' => salamRupiah($nomDisk),
                'tarif_setelah' => salamRupiah((float) ($row['nominal_tagihan'] ?? 0)),
                'tanggal_pencatatan' => salamBulananIndonesia($diskonInfo['created_at'] ?? null, true),
            ];
            $tooltipDisk = "Diskon " . salamRupiah($nomDisk)
                . " | Periode: " . salamBulananIndonesia($rowPeriode . '-01', false);
            ?>
            <div class="paket-badge-wrapper">
                <span class="paket-badge badge-diskon"
                      title="<?= esc($tooltipDisk); ?>"
                      onclick='showDiskonDetail(<?= json_encode($modalDiskonPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                    <i class="fas fa-tag" aria-hidden="true"></i> Diskon <?= esc($labelDisk); ?>
                </span>
            </div>
        <?php endif; ?>
    </div>
</td>
<?php
?>
<td class="muted"><?= esc(salamBulananIndonesia($row['langganan_selesai'] ?? null, true)); ?></td>
<td class="bill-period-cell">
    <?php if ($rowIs2025): ?>
        <span class="badge bill-period-badge" style="background:#eaf2f8;color:#1b4f72;font-weight:600;padding:4px 8px;border-radius:6px;border:1px solid #aed6f1;"><?= esc($displayPeriodeLabel); ?></span>
    <?php else: ?>
        <?= esc($displayPeriodeLabel); ?>
    <?php endif; ?>
</td>
<td class="bill-amount-cell">
    <strong class="bill-amount-value"><?= esc(salamRupiah($statusPeriodeBayar === 'Lunas' ? 0 : $row['tagihan'])); ?></strong>
    <?php if (!$isNoBillPeriod && $statusPeriodeBayar !== 'Lunas' && $diskonInfo && (float)$diskonInfo['nominal_diskon'] > 0): ?>
        <small class="tagihan-diskon-note" title="Mendapat potongan harga <?= esc(salamRupiah((float)$diskonInfo['nominal_diskon'])); ?>">
            Potongan -<?= esc(salamRupiah((float)$diskonInfo['nominal_diskon'])); ?>
        </small>
    <?php endif; ?>
</td>
<td title="Sisa tagihan dari periode sebelum <?= esc($displayPeriodeLabel); ?>. Tagihan periode ini dihitung terpisah.">
    <?php if ($jumlahTunggakanSebelumnya > 0): ?>
        <button type="button" class="badge badge-danger arrears-toggle" aria-expanded="false"
            aria-label="Lihat <?= $jumlahTunggakanSebelumnya; ?> tagihan periode sebelumnya yang belum lunas, total <?= esc(salamRupiah($totalTunggakanSebelumnya)); ?>"
            title="Klik untuk melihat rincian tunggakan periode sebelumnya"
            data-customer="<?= $pelangganId; ?>" data-search="<?= esc($row['id_pelanggan'] ?: $row['nama']); ?>"><?= $jumlahTunggakanSebelumnya; ?> periode</button><br>
        <strong><?= esc(salamRupiah($totalTunggakanSebelumnya)); ?></strong>
        <template class="arrears-items">
            <div class="arrears-popover-list">
                <?php foreach ($tunggakanSebelumnya as $item): ?>
                    <button type="button" class="arrears-item" data-period="<?= esc($item['periode']); ?>" data-history="<?= $item['history_id']; ?>">
                        <span><?= esc(salamBulananIndonesia($item['periode'] . '-01', false)); ?></span>
                        <strong><?= esc(salamRupiah($item['nominal'])); ?></strong>
                    </button>
                <?php endforeach; ?>
            </div>
        </template>
    <?php else: ?>
        <span class="badge badge-success">Tidak ada</span>
    <?php endif; ?>
</td>
<td>
    <?php if ($isNoBillPeriod && $totalTunggakanSebelumnya > 0.0001): ?>
        <span class="badge badge-danger" onclick='updateStatus(<?= $pelangganId; ?>, "Tidak Ada Tagihan", <?= json_encode($rowPeriode, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= $historyId; ?>, 0, <?= (float) $totalTunggakanSebelumnya; ?>, <?= json_encode($displayPeriodeLabel, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= json_encode($rincianTunggakanPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, 0, 0)' title="Tidak ada tagihan bulan ini. Klik untuk mencatat pembayaran tunggakan sebesar <?= esc(salamRupiah($totalTunggakanSebelumnya)); ?>.">Belum Lunas</span>
    <?php elseif ($isNoBillPeriod): ?>
        <span class="badge" style="background:#eef2f7;color:#64748b;">Tidak ada tagihan</span>
    <?php elseif ($statusPeriodeBayar === 'Lunas' && $totalTunggakanSebelumnya > 0.0001): ?>
        <span class="badge badge-danger" onclick='updateStatus(<?= $pelangganId; ?>, <?= json_encode($statusPeriodeBayar, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= json_encode($rowPeriode, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= $historyId; ?>, <?= (float) $row['tagihan']; ?>, <?= (float) $totalTunggakanSebelumnya; ?>, <?= json_encode($displayPeriodeLabel, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= json_encode($rincianTunggakanPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= $nominalTagihanAwal; ?>, <?= $nominalSudahDibayar; ?>)' title="Tagihan <?= esc($displayPeriodeLabel); ?> sudah lunas; masih ada <?= $jumlahTunggakanSebelumnya; ?> periode tunggakan. Klik untuk mencatat pembayaran ke periode tunggakan tertua.">Belum Lunas</span>
    <?php else: ?>
        <span class="badge <?= $statusBayar === 'Lunas' ? 'badge-success' : 'badge-danger'; ?>" onclick='updateStatus(<?= $pelangganId; ?>, <?= json_encode($statusPeriodeBayar, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= json_encode($rowPeriode, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= $historyId; ?>, <?= (float) $row['tagihan']; ?>, <?= (float) $totalTunggakanSebelumnya; ?>, <?= json_encode($displayPeriodeLabel, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= json_encode($rincianTunggakanPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= $nominalTagihanAwal; ?>, <?= $nominalSudahDibayar; ?>)' title="Klik untuk mencatat pembayaran atau mengubah status periode <?= esc($rowPeriode); ?>"><?= esc($statusBayar); ?></span>
    <?php endif; ?>
</td>
<td class="actions-cell"><div class="action-row">
<?php if ($isNoBillPeriod): ?>
<?php if ($totalTunggakanSebelumnya > 0.0001): ?>
<button class="action-btn btn-resi" onclick='sendReceipt(<?= $pelangganId; ?>, <?= json_encode($wa, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, "Tidak Ada Tagihan", <?= json_encode($rowPeriode, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= $historyId; ?>, 0, <?= (float) $totalTunggakanSebelumnya; ?>, <?= json_encode($displayPeriodeLabel, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= json_encode($rincianTunggakanPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, 0, 0)'>Bayar &amp; Kirim Resi</button>
<?php else: ?>
<span class="muted">Tidak ada tagihan pada periode ini</span>
<?php endif; ?>
<?php else: ?>
<?php if ($wa !== ''): ?>
<button type="button" class="action-btn btn-tagihan" onclick="openTagihanChoice(this)"
    data-wa="<?= esc($wa); ?>"
    data-current-message="<?= esc(rawurlencode($currentMessage)); ?>"
    data-arrears-message="<?= esc(rawurlencode($pesanTunggakanSebelumnya)); ?>"
    data-combined-message="<?= esc(rawurlencode($pesanGabungan)); ?>"
    data-arrears-count="<?= $jumlahTunggakanSebelumnya; ?>"
    data-arrears-total="<?= esc((string) $totalTunggakanSebelumnya); ?>"
    data-arrears-items="<?= esc((string) json_encode($rincianTunggakanPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)); ?>"
    data-period-total="<?= esc((string) ($isCurrentUnpaid ? $nominalPeriodeIni : 0)); ?>"
    data-period-original="<?= esc((string) $nominalTagihanAwal); ?>"
    data-period-paid="<?= esc((string) $nominalSudahDibayar); ?>"
    data-combined-total="<?= esc((string) $totalGabungan); ?>"
    data-current-unpaid="<?= $isCurrentUnpaid ? '1' : '0'; ?>"
    data-period-label="<?= esc($displayPeriodeLabel); ?>">Kirim Tagihan</button>
<?php else: ?>
<button type="button" class="action-btn btn-tagihan" onclick="Swal.fire({icon:'warning',title:'Nomor WhatsApp belum valid',text:'Isi nomor pelanggan dengan format 08..., +62..., atau 62... terlebih dahulu.'})">Kirim Tagihan</button>
<?php endif; ?>
<button class="action-btn btn-resi" onclick='sendReceipt(<?= $pelangganId; ?>, <?= json_encode($wa, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= json_encode($statusPeriodeBayar, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= json_encode($rowPeriode, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= $historyId; ?>, <?= (float) $row['tagihan']; ?>, <?= (float) $totalTunggakanSebelumnya; ?>, <?= json_encode($displayPeriodeLabel, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= json_encode($rincianTunggakanPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>, <?= $nominalTagihanAwal; ?>, <?= $nominalSudahDibayar; ?>)'>Kirim Resi</button>
<button class="action-btn btn-print" onclick="window.open('nota_samiran.php?id=<?= $pelangganId; ?>&periode=<?= esc($rowPeriode); ?>&history_id=<?= $historyId; ?>', '_blank')">Print Nota</button>
<button class="action-btn btn-edit icon-only" onclick="openEditModal(<?= $pelangganId; ?>, '<?= esc($rowPeriode); ?>', <?= $historyId; ?>)" title="Edit"><i class="fas fa-edit"></i></button>
<?php if (salamIsSuperAdmin() && $statusPeriodeBayar === 'Belum Lunas'): ?>
<button class="action-btn btn-delete icon-only" onclick="confirmDelete(<?= $pelangganId; ?>, '<?= esc($rowPeriode); ?>', '<?= $row['sumber_data'] === 'riwayat' ? 'riwayat' : 'pelanggan'; ?>')" title="Hapus"><i class="fas fa-trash-alt"></i></button>
<?php endif; ?>
<?php endif; ?>
</div></td>
</tr>
<?php endforeach; else: ?><tr><td colspan="14" style="text-align:center; padding:30px; color:#6c757d;">Tidak ada data ditemukan untuk periode ini.</td></tr><?php endif; ?>
</tbody></table>
<?php
$table = ob_get_clean();
$koneksi->close();
echo json_encode(['table'=>$table,'totalPages'=>$totalPages,'totalData'=>$totalData,'periode'=>$periode]);
?>
