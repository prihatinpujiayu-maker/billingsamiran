<?php
require_once __DIR__ . '/tagihan_nominal_helper.php';
/**
 * Helper periode tagihan untuk Dashboard Billing.
 * Tidak mengubah struktur database. Data bulan berjalan tetap berasal dari
 * pelanggan_samiran, sedangkan periode lama dibaca dari tagihan_samiran.
 */

function salamPeriodeYm(?string $value, ?string $fallback = null): string
{
    $value = trim((string) $value);
    if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
        return $value;
    }
    if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])-\d{2}$/', $value, $m)) {
        return $m[1] . '-' . $m[2];
    }
    if ($fallback !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $fallback)) {
        return $fallback;
    }
    return date('Y-m');
}

/**
 * Normalisasi pilihan periode dashboard; nilai YYYY berarti satu tahun penuh.
 */
function salamPeriodeRange(?string $value): array
{
    $value = trim((string) $value);
    if (!preg_match('/^(\d{4})(?:-(0[1-9]|1[0-2]))?$/', $value, $matches)) {
        $value = date('Y-m');
        preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $matches);
    }

    $year = (int) $matches[1];
    if ($year < 1000 || $year > 9998) {
        $value = date('Y-m');
        preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $matches);
        $year = (int) $matches[1];
    }

    if (isset($matches[2]) && $matches[2] !== '') {
        $start = $value . '-01';
        $end = (new DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');
    } else {
        $start = sprintf('%04d-01-01', $year);
        $end = sprintf('%04d-01-01', $year + 1);
        $value = (string) $year;
    }

    return ['value' => $value, 'start' => $start, 'end' => $end];
}

function salamPeriodeTanggalPertama(string $periodeYm): string
{
    return salamPeriodeYm($periodeYm) . '-01';
}

function salamFindTagihanPeriode(mysqli $koneksi, int $pelangganId, string $periodeYm, int $historyId = 0): ?array
{
    if ($pelangganId <= 0) return null;
    $periodeYm = salamPeriodeYm($periodeYm);
    $isYear2025 = (substr($periodeYm, 0, 4) === '2025');

    if (!$isYear2025 && $historyId === 0) {
        $nominalTagihan = salamSqlNominalTagihanBerjalan();
        $scopeCurrent = salamScopeCondition($koneksi, 'p.alamat');
        $stmt = $koneksi->prepare("SELECT p.*, {$nominalTagihan} AS nominal_tagihan_asli,
            p.id AS pelanggan_id, 'berjalan' AS sumber_data, NULL AS tagihan_riwayat_id
            FROM pelanggan_samiran p
            WHERE p.id = ? AND DATE_FORMAT(p.waktu, '%Y-%m') = ? AND {$scopeCurrent}
            LIMIT 1");
        $stmt->bind_param('is', $pelangganId, $periodeYm);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        if ($row) return $row;
    }

    $scopeHistory = salamScopeCondition($koneksi, 't.alamat_snapshot');
    $wherePeriod = "DATE_FORMAT(t.periode,'%Y-%m') = ?";
    $whereId = $historyId > 0 ? 'AND t.id = ?' : '';
    $stmt = $koneksi->prepare("SELECT
            p.id,
            t.pelanggan_id,
            COALESCE(NULLIF(t.id_pelanggan_snapshot,''), p.id_pelanggan) AS id_pelanggan,
            COALESCE(p.kode_pelanggan,'') AS kode_pelanggan,
            COALESCE(NULLIF(t.nama_snapshot,''), p.nama) AS nama,
            COALESCE(p.nomor_pelanggan,'') AS nomor_pelanggan,
            COALESCE(NULLIF(t.alamat_snapshot,''), p.alamat) AS alamat,
            COALESCE(NULLIF(t.paket_snapshot,''), p.paket) AS paket,
            t.tarif_snapshot AS tarif_langganan,
            GREATEST(0, t.nominal_tagihan - COALESCE(t.nominal_dibayar, 0)) AS tagihan,
            t.status_bayar,
            COALESCE(p.status_pelanggan,'Aktif') AS status_pelanggan,
            t.periode AS waktu,
            t.tanggal_jatuh_tempo AS langganan_selesai,
            p.tanggal_daftar,
            t.tanggal_bayar,
            t.nominal_dibayar,
            t.nomor_invoice,
            'riwayat' AS sumber_data,
            t.id AS tagihan_riwayat_id,
            t.nominal_tagihan AS nominal_tagihan_asli
        FROM tagihan_samiran t
        LEFT JOIN pelanggan_samiran p ON p.id=t.pelanggan_id
        WHERE t.pelanggan_id=? AND {$wherePeriod} AND {$scopeHistory} {$whereId}");
    if ($historyId > 0) {
        $stmt->bind_param('isi', $pelangganId, $periodeYm, $historyId);
    } else {
        $stmt->bind_param('is', $pelangganId, $periodeYm);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->num_rows === 1 ? $result->fetch_assoc() : null;
    $stmt->close();
    return $row;
}

function salamListTunggakanPelanggan(mysqli $koneksi, int $pelangganId): array
{
    if ($pelangganId <= 0) return [];
    $master = salamFindPelangganById($koneksi, $pelangganId);
    if (!$master) return [];

    $rows = [];
    $nominal = max(0, (float) $master['tagihan'] - (float) ($master['nominal_dibayar'] ?? 0));
    if ($nominal > 0 && ($master['status_bayar'] ?? '') === 'Belum Lunas' && !empty($master['waktu'])) {
        $rows[] = [
            'periode' => salamPeriodeYm((string) $master['waktu']),
            'nominal' => $nominal,
            'sumber_data' => 'berjalan',
            'history_id' => 0,
        ];
    }

    $scope = salamScopeCondition($koneksi, 't.alamat_snapshot');
    $stmt = $koneksi->prepare("SELECT t.id AS history_id, DATE_FORMAT(t.periode,'%Y-%m') AS periode,
        t.nominal_tagihan - COALESCE(t.nominal_dibayar, 0) AS nominal
        FROM tagihan_samiran t
        WHERE t.pelanggan_id=? AND t.status_bayar='Belum Lunas' AND {$scope}
          AND t.nominal_tagihan > COALESCE(t.nominal_dibayar, 0)
          AND " . salamSqlRiwayatTanpaDuplikat() . "
        ORDER BY t.periode ASC");
    $stmt->bind_param('i', $pelangganId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($r = $result->fetch_assoc()) {
        $rows[] = [
            'periode' => salamPeriodeYm((string) $r['periode']),
            'nominal' => (float) ($r['nominal'] ?? 0),
            'sumber_data' => 'riwayat',
            'history_id' => (int) $r['history_id'],
        ];
    }
    $stmt->close();

    usort($rows, fn($a, $b) => strcmp($a['periode'], $b['periode']));
    return $rows;
}

function salamUpdateStatusTagihanPeriode(mysqli $koneksi, int $pelangganId, string $periodeYm, string $status, int $historyId = 0): bool
{
    if (!in_array($status, ['Lunas', 'Belum Lunas'], true)) return false;
    $record = salamFindTagihanPeriode($koneksi, $pelangganId, $periodeYm, $historyId);
    if (!$record) return false;
    if ($record['status_bayar'] === $status) return true;

    if (($record['sumber_data'] ?? '') === 'berjalan') {
        if ($status === 'Lunas') {
            $stmt = $koneksi->prepare("UPDATE pelanggan_samiran
                SET status_bayar='Lunas', nominal_dibayar=tagihan, tanggal_bayar=NOW()
                WHERE id=? AND DATE_FORMAT(waktu,'%Y-%m')=? AND status_bayar='Belum Lunas'");
            $stmt->bind_param('is', $pelangganId, $periodeYm);
        } else {
            $stmt = $koneksi->prepare("UPDATE pelanggan_samiran
                SET tagihan=" . salamSqlNominalTagihanBerjalan('pelanggan_samiran') . ",
                    status_bayar='Belum Lunas', nominal_dibayar=NULL, tanggal_bayar=NULL
                WHERE id=? AND DATE_FORMAT(waktu,'%Y-%m')=? AND status_bayar='Lunas'");
            $stmt->bind_param('is', $pelangganId, $periodeYm);
        }
    } else {
        $historyId = (int) ($record['tagihan_riwayat_id'] ?? 0);
        if ($historyId <= 0) return false;
        if ($status === 'Lunas') {
            $stmt = $koneksi->prepare("UPDATE tagihan_samiran
                SET status_bayar='Lunas', nominal_dibayar=nominal_tagihan, tanggal_bayar=NOW()
                WHERE id=? AND status_bayar='Belum Lunas'");
            $stmt->bind_param('i', $historyId);
        } else {
            $stmt = $koneksi->prepare("UPDATE tagihan_samiran
                SET status_bayar='Belum Lunas', nominal_dibayar=NULL, tanggal_bayar=NULL
                WHERE id=? AND status_bayar='Lunas'");
            $stmt->bind_param('i', $historyId);
        }
    }

    $ok = $stmt->execute() && $stmt->affected_rows === 1;
    $stmt->close();
    return $ok;
}
