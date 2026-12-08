<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db_salam.php';
require_once __DIR__ . '/salam_bootstrap.php';
require_once __DIR__ . '/config_salam.php';
require_once __DIR__ . '/tagihan_periode_helper.php';
require_once __DIR__ . '/riwayat_paket_helper.php';
require_once __DIR__ . '/diskon_helper.php';
header('Content-Type: application/json; charset=utf-8');
salamRequireLogin();

$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = min(100, max(1, (int) ($_GET['limit'] ?? 10)));
$offset = ($page - 1) * $limit;
$search = trim($_GET['search'] ?? '');
$filter = strtolower(trim((string) ($_GET['filter'] ?? 'all')));
$wilayahFilter = trim((string) ($_GET['wilayah'] ?? 'all'));
$periodeRange = salamPeriodeRange($_GET['periode'] ?? date('Y-m'));
$periode = $periodeRange['value'];
$periodeMulai = $koneksi->real_escape_string($periodeRange['start']);
$periodeSelesai = $koneksi->real_escape_string($periodeRange['end']);
$periodeEsc = $koneksi->real_escape_string($periode);
$isYear2025 = (substr($periode, 0, 4) === '2025');
$isYearFilter = $isYear2025 || preg_match('/^\d{4}$/', $periode) === 1;
$periodeYear = (int) substr($periode, 0, 4);
$isCustomerDirectoryFilter = in_array($filter, ['all', 'aktif', 'tidak aktif'], true);
$detailAlamatSql = salamTableHasColumn($koneksi, 'detail_alamat') ? 'p.detail_alamat' : 'NULL';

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
        p.tagihan,
        p.status_bayar,
        p.status_pelanggan,
        p.waktu,
        p.langganan_selesai,
        p.tanggal_bayar,
        p.nominal_dibayar,
        p.nomor_invoice,
        'berjalan' AS sumber_data
    FROM pelanggan_salam p
    WHERE " . ($isCustomerDirectoryFilter ? "1=1" : ($isYear2025 ? "1=0" : "p.waktu >= '{$periodeMulai}' AND p.waktu < '{$periodeSelesai}'")) . "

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
        COALESCE(NULLIF(t.tarif_snapshot,0),p.tarif_langganan,t.nominal_tagihan,0) AS tarif_langganan,
        CASE WHEN t.status_bayar='Lunas' THEN 0 ELSE t.nominal_tagihan END AS tagihan,
        t.status_bayar,
        COALESCE(p.status_pelanggan,'Aktif') AS status_pelanggan,
        t.periode AS waktu,
        t.tanggal_jatuh_tempo AS langganan_selesai,
        t.tanggal_bayar,
        t.nominal_dibayar,
        t.nomor_invoice,
        'riwayat' AS sumber_data
    FROM tagihan_salam t
    LEFT JOIN pelanggan_salam p ON p.id=t.pelanggan_id
    WHERE " . ($isCustomerDirectoryFilter ? "1=0" : ($isYear2025 ? "YEAR(t.periode) = 2025" : "t.periode >= '{$periodeMulai}' AND t.periode < '{$periodeSelesai}' AND NOT EXISTS (
          SELECT 1 FROM pelanggan_salam p2
          WHERE p2.id=t.pelanggan_id
            AND DATE_FORMAT(p2.waktu,'%Y-%m')=DATE_FORMAT(t.periode,'%Y-%m')
      )")) . "
";

$conditions = [salamScopeCondition($koneksi, 'q.alamat')];
if (salamCanAccessAllWilayah() && $wilayahFilter !== '' && strtolower($wilayahFilter) !== 'all') {
    $conditions[] = salamWilayahFilterCondition($koneksi, $wilayahFilter, 'q.alamat');
}
if ($search !== '') {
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
            SELECT 1 FROM diskon_pelanggan_salam dps 
            WHERE dps.pelanggan_id = q.pelanggan_id 
              AND " . ($isYearFilter ? "dps.periode LIKE '{$periodeYear}%'" : "dps.periode = '{$periodeEsc}'") . "
              AND (dps.keterangan LIKE '%{$escaped}%' OR 'diskon' LIKE '%{$escaped}%' OR 'disk' LIKE '%{$escaped}%')
        )
        OR EXISTS (
            SELECT 1 FROM riwayat_paket_salam rps 
            WHERE rps.pelanggan_id = q.pelanggan_id 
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
    // Kartu status menghitung semua pelanggan dari tabel pelanggan_salam,
    // jadi daftar ini juga harus lintas periode dan menormalkan spasi/huruf.
    $conditions[] = "LOWER(TRIM(COALESCE(q.status_pelanggan,'')))='tidak aktif'";
} elseif ($filter === 'diskon') {
    $conditions[] = "EXISTS (SELECT 1 FROM diskon_pelanggan_salam dps WHERE dps.pelanggan_id = q.pelanggan_id AND " . ($isYearFilter ? "dps.periode LIKE '{$periodeYear}%'" : "dps.periode = '{$periodeEsc}'") . ")";
} elseif ($filter === 'upgrade') {
    $conditions[] = "EXISTS (SELECT 1 FROM riwayat_paket_salam rps WHERE rps.pelanggan_id = q.pelanggan_id AND rps.jenis_perubahan = 'Upgrade')";
} elseif ($filter === 'downgrade') {
    $conditions[] = "EXISTS (SELECT 1 FROM riwayat_paket_salam rps WHERE rps.pelanggan_id = q.pelanggan_id AND rps.jenis_perubahan = 'Downgrade')";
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
if (!function_exists('salamBlokPembayaranSamiran')) {
    function salamBlokPembayaranSamiran(): string {
        return "Pembayaran dapat dilakukan melalui:\n"
            . "Bank BRI - No. rek 23469980000 atas nama SUSANTI\n\n"
            . "Konfirmasikan pembayaran ke WhatsApp admin:\n"
            . "wa.me/628997788000\n\n"
            . "Konfirmasikan pembayaran kepada admin wilayah SAMIRAN.\n\n"
            . "Silakan mengirimkan bukti pembayaran untuk konfirmasi.\n"
            . "Terima kasih.";
    }
}
if (!function_exists('salamPesanTagihanPeriode')) {
    function salamPesanTagihanPeriode(array $row, ?array $diskonInfo = null): string {
        $periodeYm = salamPeriodeYm((string) ($row['waktu'] ?? date('Y-m')), date('Y-m'));
        $is2025 = substr($periodeYm, 0, 4) === '2025';
        $periodeLabel = $is2025 ? 'Sisa Tagihan 2025' : salamBulananIndonesia(($periodeYm . '-01'), false);
        $masaAktif = salamBulananIndonesia($row['langganan_selesai'] ?? null, true);
        $nominalValue = (float) ($row['tagihan'] ?? 0);
        if ($nominalValue <= 0) $nominalValue = (float) ($row['tarif_langganan'] ?? 0);
        $nominal = salamRupiah($nominalValue);
        $nominalDiskon = (float) ($diskonInfo['nominal_diskon'] ?? 0);
        $rincianNominal = $nominalDiskon > 0
            ? "Tarif Normal: " . salamRupiah((float) ($diskonInfo['tarif_normal'] ?? ($nominalValue + $nominalDiskon))) . "\n"
                . "Potongan Diskon: -" . salamRupiah($nominalDiskon) . "\n"
                . "Nominal Tagihan: {$nominal}"
            : "Nominal Tagihan: {$nominal}";
        $layanan = salamNamaLayananUntukAlamat($row['alamat'] ?? '');
        $pembayaran = salamInfoPembayaranUntukAlamat($row['alamat'] ?? '');
        $isTunggakanLama = $periodeYm < date('Y-m') && (($row['status_bayar'] ?? 'Belum Lunas') !== 'Lunas');

        $pembuka = $isTunggakanLama
            ? "Kami informasikan bahwa hingga saat ini masih terdapat tunggakan tagihan layanan {$layanan} untuk {$periodeLabel} yang belum dilunasi."
            : "Berikut informasi tagihan layanan {$layanan}.";

        return "Halo Bapak/Ibu " . ($row['nama'] ?? '-') . ",\n\n"
            . $pembuka . "\n\n"
            . "ID Pelanggan: " . ($row['id_pelanggan'] ?? '-') . "\n"
            . "Paket: " . ($row['paket'] ?? '-') . "\n"
            . "Periode: {$periodeLabel}\n"
            . "Masa Aktif Sampai: {$masaAktif}\n"
            . $rincianNominal . "\n"
            . "Status: " . ($row['status_bayar'] ?? 'Belum Lunas') . "\n\n"
            . $pembayaran . "\n\n"
            . "Mohon mengirimkan bukti pembayaran untuk proses konfirmasi.\n"
            . "Terima kasih.";
    }
}
if (!function_exists('salamPesanRincianTagihan')) {
function salamPesanRincianTagihan(array $row, array $tunggakan, string $pembuka, string $labelTotal): string {
    $layanan = salamNamaLayananUntukAlamat($row['alamat'] ?? '');
    $pembayaran = salamInfoPembayaranUntukAlamat($row['alamat'] ?? '');
    $lines = [];
    $total = 0.0;
    foreach ($tunggakan as $item) {
        $total += (float) ($item['nominal'] ?? 0);
        $itemPeriode = (string) ($item['periode'] ?? '');
        $lbl = substr($itemPeriode, 0, 4) === '2025' ? 'Sisa Tagihan 2025' : salamBulananIndonesia($itemPeriode . '-01', false);
        $lines[] = '- ' . $lbl . ': ' . salamRupiah($item['nominal'] ?? 0);
    }
    return "Halo Bapak/Ibu " . ($row['nama'] ?? '-') . ",\n\n"
        . $pembuka . " layanan {$layanan} yang belum dilunasi.\n\n"
        . "ID Pelanggan: " . ($row['id_pelanggan'] ?? '-') . "\n"
        . "Paket: " . ($row['paket'] ?? '-') . "\n\n"
        . "Rincian tagihan:\n"
        . implode("\n", $lines) . "\n\n"
        . $labelTotal . ": " . salamRupiah($total) . "\n\n"
        . $pembayaran . "\n\n"
        . "Mohon mengirimkan bukti pembayaran untuk proses konfirmasi.\n"
        . "Terima kasih.";
}
}

ob_start();
?>
<table class="modern-table">
    <thead><tr><th>No</th><th>ID Pelanggan</th><th>Nama Pelanggan</th><th>Wilayah</th><th class="address-detail">Detail Alamat</th><th>Tanggal Pasang</th><th>Status Pelanggan</th><th>Paket</th><th>Masa Aktif Sampai</th><th>Tagihan Bulan</th><th>Tagihan</th><th>Tunggakan Sebelumnya</th><th>Status</th><th>Aksi</th></tr></thead>
    <tbody>
<?php if (!empty($pageRows)): ?>
<?php $no = $offset + 1; foreach ($pageRows as $row):
    $pelangganId = (int) ($row['pelanggan_id'] ?? $row['id']);
    $alamatPelanggan = salamPisahkanAlamatDetail(
        (string) ($row['alamat'] ?? ''),
        (string) ($row['detail_alamat'] ?? '')
    );
    $rowPeriode = salamPeriodeYm((string) ($row['waktu'] ?? $periode), $periode);
    $rowIs2025 = substr($rowPeriode, 0, 4) === '2025' || substr($periode, 0, 4) === '2025';
    $changeInfo = $rowIs2025 ? null : ($paketStatusMap[$pelangganId] ?? null);
    $diskonInfo = $rowIs2025 ? null : ($diskonMap[$pelangganId] ?? null);
    $wa = salamNormalisasiWhatsApp($row['nomor_pelanggan'] ?? '');
    $statusPelanggan = ($row['status_pelanggan'] ?? 'Aktif') === 'Tidak Aktif' ? 'Tidak Aktif' : 'Aktif';
    $statusBayar = ($row['status_bayar'] ?? 'Belum Lunas') === 'Lunas' ? 'Lunas' : 'Belum Lunas';
    $isCurrentUnpaid = $statusBayar === 'Belum Lunas';
    $displayPeriodeLabel = (substr($rowPeriode, 0, 4) === '2025')
        ? 'Sisa Tagihan 2025'
        : salamBulananIndonesia($rowPeriode . '-01', false);
    $currentMessage = salamPesanTagihanPeriode($row, $diskonInfo);
    $semuaTunggakan = salamListTunggakanPelanggan($koneksi, $pelangganId);
    $tunggakanSebelumnya = array_values(array_filter($semuaTunggakan, static function (array $item) use ($rowPeriode): bool {
        $itemPeriode = salamPeriodeYm((string) ($item['periode'] ?? ''), $rowPeriode);
        return $itemPeriode < $rowPeriode;
    }));
    $tunggakanPeriodeIni = array_values(array_filter($semuaTunggakan, static function (array $item) use ($rowPeriode): bool {
        return salamPeriodeYm((string) ($item['periode'] ?? ''), $rowPeriode) === $rowPeriode;
    }));
    $nominalPeriodeIni = (float) ($row['tagihan'] ?? 0);
    if ($nominalPeriodeIni <= 0) {
        $nominalPeriodeIni = (float) ($row['tarif_langganan'] ?? 0);
    }
    if ($isCurrentUnpaid && count($tunggakanPeriodeIni) === 0) {
        $tunggakanPeriodeIni[] = ['periode' => $rowPeriode, 'nominal' => $nominalPeriodeIni];
    }
    $tunggakanGabungan = array_merge($tunggakanSebelumnya, $isCurrentUnpaid ? $tunggakanPeriodeIni : []);
    $jumlahTunggakanSebelumnya = count($tunggakanSebelumnya);
    $totalTunggakanSebelumnya = array_sum(array_map(static fn(array $item): float => (float) ($item['nominal'] ?? 0), $tunggakanSebelumnya));
    $totalGabungan = array_sum(array_map(static fn(array $item): float => (float) ($item['nominal'] ?? 0), $tunggakanGabungan));
    $pesanTunggakanSebelumnya = $jumlahTunggakanSebelumnya > 0
        ? salamPesanRincianTagihan($row, $tunggakanSebelumnya, 'Kami informasikan bahwa masih terdapat tunggakan tagihan dari periode sebelumnya untuk', 'Total Tunggakan')
        : '';
    $pesanGabungan = count($tunggakanGabungan) > 0
        ? salamPesanRincianTagihan($row, $tunggakanGabungan, 'Kami informasikan rincian tunggakan sebelumnya dan tagihan periode ' . $displayPeriodeLabel . ' untuk', 'Total yang Ditagihkan')
        : $currentMessage;

    // Format nama paket yang tampil
    $rawPaket = trim((string) ($row['paket'] ?? ''));
    if ($rawPaket !== '' && $rawPaket !== '-' && strcasecmp($rawPaket, 'belum diisi') !== 0) {
        $displayPaket = $rawPaket;
    } else {
        $tVal = (float) ($row['tarif_langganan'] ?? 0);
        if ($tVal >= 150000) $displayPaket = 'Paket 150K';
        elseif ($tVal >= 100000) $displayPaket = 'Paket 100K';
        elseif ($tVal >= 85000) $displayPaket = 'Paket 85K';
        elseif ($tVal >= 70000) $displayPaket = 'Paket 70K';
        elseif ($tVal >= 50000) $displayPaket = 'Paket 50K';
        elseif ($tVal > 0) $displayPaket = 'Paket Rp ' . number_format($tVal, 0, ',', '.');
        else $displayPaket = '-';
    }
?>
<tr>
<td><?= $no++; ?></td>
<td><span class="id-pill"><?= esc($row['id_pelanggan'] ?: '-'); ?></span></td>
<td><div class="name-cell"><?= esc($row['nama']); ?></div><small class="muted"><?= esc($row['nomor_pelanggan'] ?: '-'); ?></small></td>
<td><?= esc(salamNamaWilayahTampilan($alamatPelanggan['alamat'] ?: '-')); ?></td>
<td class="address-detail"><?= esc($alamatPelanggan['detail_alamat'] ?: '-'); ?></td>
<td><?= esc($row['tanggal_pasang'] ?: '-'); ?></td>
<td><button type="button" class="badge <?= $statusPelanggan === 'Aktif' ? 'badge-success' : 'badge-danger'; ?>" onclick="updateStatusPelanggan(<?= $pelangganId; ?>, '<?= $statusPelanggan; ?>')" title="Klik untuk mengubah status pelanggan" style="border:0;cursor:pointer;"><?= esc($statusPelanggan); ?></button></td>
<td>
    <div class="paket-cell">
        <span class="paket-name"><?= esc($displayPaket); ?></span>
        <?php if ($changeInfo): ?>
            <?php
            $jenis = (string) ($changeInfo['jenis_perubahan'] ?? 'Penyesuaian Tarif');
            $badgeClass = ($jenis === 'Upgrade') ? 'badge-upgrade' : (($jenis === 'Downgrade') ? 'badge-downgrade' : 'badge-penyesuaian');
            $icon = ($jenis === 'Upgrade') ? '↑' : (($jenis === 'Downgrade') ? '↓' : '↔');
            $jenisLabel = $jenis;
            $selisih = abs((float) ($changeInfo['selisih_tarif'] ?? 0));
            $selisihLabel = $selisih > 0 ? ' (' . ($jenis === 'Upgrade' ? '+' : '-') . 'Rp ' . number_format($selisih, 0, ',', '.') . ')' : '';
            $tglEfektifFmt = salamBulananIndonesia($changeInfo['tanggal_efektif'] ?? null, false);
            $tooltip = $jenis . ': ' . ($changeInfo['paket_lama'] ?: 'Rp ' . number_format((float)$changeInfo['tarif_lama'], 0, ',', '.')) . ' → ' . ($changeInfo['paket_baru'] ?: 'Rp ' . number_format((float)$changeInfo['tarif_baru'], 0, ',', '.')) . ' | Efektif: ' . $tglEfektifFmt . (!empty($changeInfo['alasan']) ? ' | ' . $changeInfo['alasan'] : '');
            $modalPayload = [
                'nama' => (string) ($row['nama'] ?? '-'),
                'id_pelanggan' => (string) ($row['id_pelanggan'] ?? '-'),
                'jenis' => $jenis,
                'paket_lama' => (string) ($changeInfo['paket_lama'] ?? '-'),
                'paket_baru' => (string) ($changeInfo['paket_baru'] ?? '-'),
                'tarif_lama' => salamRupiah((float) ($changeInfo['tarif_lama'] ?? 0)),
                'tarif_baru' => salamRupiah((float) ($changeInfo['tarif_baru'] ?? 0)),
                'selisih' => ($jenis === 'Upgrade' ? '+' : ($jenis === 'Downgrade' ? '-' : '')) . salamRupiah($selisih),
                'tanggal_efektif' => $tglEfektifFmt,
                'alasan' => (string) ($changeInfo['alasan'] ?: '-'),
                'admin' => (string) ($changeInfo['admin_nama'] ?: 'Admin')
            ];
            ?>
            <div class="paket-badge-wrapper">
                <span class="paket-badge <?= $badgeClass; ?>"
                      title="<?= esc($tooltip); ?>"
                      onclick='showPaketDetail(<?= json_encode($modalPayload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                    <?= $icon; ?> <?= esc($jenisLabel); ?>
                </span>
            </div>
        <?php endif; ?>
        <?php if ($diskonInfo): ?>
            <?php
            $nomDisk = (float) ($diskonInfo['nominal_diskon'] ?? 0);
            $labelDisk = (string) ($diskonInfo['label_singkat'] ?: 'Diskon');
            $modalDiskonPayload = [
                'nama' => (string) ($row['nama'] ?? '-'),
                'id_pelanggan' => (string) ($row['id_pelanggan'] ?? '-'),
                'periode' => salamBulananIndonesia($periode . '-01', false),
                'tarif_normal' => salamRupiah((float) ($diskonInfo['tarif_normal'] ?? 0)),
                'nominal_diskon' => salamRupiah($nomDisk),
                'tarif_setelah' => salamRupiah((float) ($diskonInfo['tarif_setelah_diskon'] ?? 0)),
                'keterangan' => (string) ($diskonInfo['keterangan'] ?: '-'),
                'admin' => (string) ($diskonInfo['admin_nama'] ?: 'Sistem (Data Billing)')
            ];
            $tooltipDisk = "Diskon " . ($nomDisk > 0 ? salamRupiah($nomDisk) : $labelDisk) . " | Periode: " . salamBulananIndonesia($periode . '-01', false) . (!empty($diskonInfo['keterangan']) ? " (" . $diskonInfo['keterangan'] . ")" : "");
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
        <span class="badge bill-period-badge" style="background:#eaf2f8;color:#1b4f72;font-weight:600;padding:4px 8px;border-radius:6px;border:1px solid #aed6f1;">Sisa Tagihan 2025</span>
    <?php else: ?>
        <?= esc($displayPeriodeLabel); ?>
    <?php endif; ?>
</td>
<td class="bill-amount-cell">
    <strong class="bill-amount-value"><?= esc(salamRupiah($row['tagihan'] ?? 0)); ?></strong>
    <?php if ($diskonInfo && (float)$diskonInfo['nominal_diskon'] > 0): ?>
        <small class="tagihan-diskon-note" title="Mendapat potongan harga <?= esc(salamRupiah((float)$diskonInfo['nominal_diskon'])); ?> (<?= esc($diskonInfo['keterangan']); ?>)">
            Potongan -<?= esc(salamRupiah((float)$diskonInfo['nominal_diskon'])); ?>
        </small>
    <?php endif; ?>
</td>
<td title="Tagihan belum lunas sebelum <?= esc($displayPeriodeLabel); ?>">
    <?php if ($jumlahTunggakanSebelumnya > 0): ?>
        <span class="badge badge-danger"><?= $jumlahTunggakanSebelumnya; ?> periode</span><br>
        <strong><?= esc(salamRupiah($totalTunggakanSebelumnya)); ?></strong>
    <?php else: ?>
        <span class="badge badge-success">Tidak ada</span>
    <?php endif; ?>
</td>
<td><span class="badge <?= $statusBayar === 'Lunas' ? 'badge-success' : 'badge-danger'; ?>" onclick="updateStatus(<?= $pelangganId; ?>, '<?= $statusBayar; ?>', '<?= esc($rowPeriode); ?>')" title="Klik untuk ubah status periode <?= esc($rowPeriode); ?>"><?= esc($statusBayar); ?></span></td>
<td class="actions-cell"><div class="action-row">
<?php if ($wa !== ''): ?>
<button type="button" class="action-btn btn-tagihan" onclick="openTagihanChoice(this)"
    data-wa="<?= esc($wa); ?>"
    data-current-message="<?= esc(rawurlencode($currentMessage)); ?>"
    data-arrears-message="<?= esc(rawurlencode($pesanTunggakanSebelumnya)); ?>"
    data-combined-message="<?= esc(rawurlencode($pesanGabungan)); ?>"
    data-arrears-count="<?= $jumlahTunggakanSebelumnya; ?>"
    data-arrears-total="<?= esc((string) $totalTunggakanSebelumnya); ?>"
    data-period-total="<?= esc((string) ($isCurrentUnpaid ? $nominalPeriodeIni : 0)); ?>"
    data-combined-total="<?= esc((string) $totalGabungan); ?>"
    data-current-unpaid="<?= $isCurrentUnpaid ? '1' : '0'; ?>"
    data-period-label="<?= esc($displayPeriodeLabel); ?>">Kirim Tagihan</button>
<?php else: ?>
<button type="button" class="action-btn btn-tagihan" onclick="Swal.fire({icon:'warning',title:'Nomor WhatsApp belum valid',text:'Isi nomor pelanggan dengan format 08..., +62..., atau 62... terlebih dahulu.'})">Kirim Tagihan</button>
<?php endif; ?>
<button class="action-btn btn-resi" onclick="sendReceipt(<?= $pelangganId; ?>, '<?= esc($wa); ?>', '<?= $statusBayar; ?>', '<?= esc($rowPeriode); ?>')">Kirim Resi</button>
<button class="action-btn btn-print" onclick="window.open('nota_salam.php?id=<?= $pelangganId; ?>&periode=<?= esc($rowPeriode); ?>', '_blank')">Print Nota</button>
<button class="action-btn btn-edit icon-only" onclick="openEditModal(<?= $pelangganId; ?>, '<?= esc($rowPeriode); ?>')" title="Edit"><i class="fas fa-edit"></i></button>
<?php if ($statusBayar === 'Belum Lunas'): ?>
<button class="action-btn btn-delete icon-only" onclick="confirmDelete(<?= $pelangganId; ?>, '<?= esc($rowPeriode); ?>')" title="Hapus"><i class="fas fa-trash-alt"></i></button>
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
