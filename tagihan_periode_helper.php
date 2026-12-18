<?php
require_once __DIR__ . '/tagihan_nominal_helper.php';
require_once __DIR__ . '/diskon_helper.php';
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
        if ($row) {
            $diskon = salamGetDiskonTagihanPeriode($koneksi, $pelangganId, $periodeYm);
            $nominalBersih = salamHitungTagihanSetelahDiskon($diskon, (float) ($row['nominal_tagihan_asli'] ?? 0));
            $row['nominal_tagihan_asli'] = $nominalBersih;
            $row['tagihan'] = round(max(0, $nominalBersih - (float) ($row['nominal_dibayar'] ?? 0)), 2);
            $row['status_bayar'] = $row['tagihan'] <= 0.0001 ? 'Lunas' : 'Belum Lunas';
            return $row;
        }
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
    if ($row) {
        $diskon = salamGetDiskonTagihanPeriode($koneksi, $pelangganId, $periodeYm);
        $nominalBersih = salamHitungTagihanSetelahDiskon($diskon, (float) ($row['nominal_tagihan_asli'] ?? 0));
        $row['nominal_tagihan_asli'] = $nominalBersih;
        $row['tagihan'] = round(max(0, $nominalBersih - (float) ($row['nominal_dibayar'] ?? 0)), 2);
        $row['status_bayar'] = $row['tagihan'] <= 0.0001 ? 'Lunas' : 'Belum Lunas';
    }
    return $row;
}

function salamListTunggakanPelanggan(mysqli $koneksi, int $pelangganId): array
{
    if ($pelangganId <= 0) return [];
    $master = salamFindPelangganById($koneksi, $pelangganId);
    if (!$master) return [];

    $rows = [];
    $diskonPelanggan = salamGetDiskonPelangganMap($koneksi, $pelangganId);
    $nominalTagihanBerjalan = (float) ($master['tagihan'] ?? 0);
    if (($master['status_bayar'] ?? '') === 'Lunas' && $nominalTagihanBerjalan <= 0) {
        $nominalTagihanBerjalan = (float) ($master['nominal_dibayar'] ?? 0);
    }
    $periodeBerjalan = salamPeriodeYm((string) ($master['waktu'] ?? ''));
    $diskonBerjalan = $diskonPelanggan[$periodeBerjalan] ?? null;
    $nominalTagihanBerjalan = salamHitungTagihanSetelahDiskon($diskonBerjalan, $nominalTagihanBerjalan);
    $nominalDibayarBerjalan = max(0, (float) ($master['nominal_dibayar'] ?? 0));
    $nominal = round(max(0, $nominalTagihanBerjalan - $nominalDibayarBerjalan), 2);
    if ($nominal > 0.0001 && !empty($master['waktu'])) {
        $rows[] = [
            'periode' => salamPeriodeYm((string) $master['waktu']),
            'nominal' => $nominal,
            'nominal_tagihan' => $nominalTagihanBerjalan,
            'nominal_dibayar' => $nominalDibayarBerjalan,
            'sumber_data' => 'berjalan',
            'history_id' => 0,
        ];
    }

    $scope = salamScopeCondition($koneksi, 't.alamat_snapshot');
    $stmt = $koneksi->prepare("SELECT t.id AS history_id, DATE_FORMAT(t.periode,'%Y-%m') AS periode,
        t.nominal_tagihan, COALESCE(t.nominal_dibayar, 0) AS nominal_dibayar,
        GREATEST(0, ROUND(t.nominal_tagihan - COALESCE(t.nominal_dibayar, 0), 2)) AS nominal
        FROM tagihan_samiran t
        WHERE t.pelanggan_id=? AND {$scope}
          AND t.nominal_tagihan > COALESCE(t.nominal_dibayar, 0) + 0.0001
          AND " . salamSqlRiwayatTanpaDuplikat() . "
        ORDER BY t.periode ASC");
    $stmt->bind_param('i', $pelangganId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($r = $result->fetch_assoc()) {
        $periodeRiwayat = salamPeriodeYm((string) ($r['periode'] ?? ''));
        $diskonRiwayat = $diskonPelanggan[$periodeRiwayat] ?? null;
        $nominalTagihanRiwayat = salamHitungTagihanSetelahDiskon($diskonRiwayat, (float) ($r['nominal_tagihan'] ?? 0));
        $nominalDibayarRiwayat = max(0, (float) ($r['nominal_dibayar'] ?? 0));
        $sisaRiwayat = round(max(0, $nominalTagihanRiwayat - $nominalDibayarRiwayat), 2);
        if ($sisaRiwayat <= 0.0001) {
            continue;
        }
        $rows[] = [
            'periode' => $periodeRiwayat,
            'nominal' => $sisaRiwayat,
            'nominal_tagihan' => $nominalTagihanRiwayat,
            'nominal_dibayar' => $nominalDibayarRiwayat,
            'sumber_data' => 'riwayat',
            'history_id' => (int) $r['history_id'],
        ];
    }
    $stmt->close();

    usort($rows, fn($a, $b) => strcmp($a['periode'], $b['periode']));
    return $rows;
}

/** Catat pembayaran (bisa sebagian) untuk satu periode secara atomik. */
function salamCatatPembayaranTagihanPeriode(
    mysqli $koneksi,
    int $pelangganId,
    string $periodeYm,
    float $nominalBayar,
    int $historyId = 0
): array {
    if ($pelangganId <= 0 || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $periodeYm)) {
        throw new InvalidArgumentException('Pelanggan atau periode tagihan tidak valid.');
    }
    if (!is_finite($nominalBayar) || $nominalBayar < 0) {
        throw new InvalidArgumentException('Nominal pembayaran tidak valid.');
    }

    $koneksi->begin_transaction();
    try {
        $record = salamFindTagihanPeriode($koneksi, $pelangganId, $periodeYm, $historyId);
        if (!$record) throw new DomainException('Tagihan tidak ditemukan. Muat ulang daftar lalu pilih baris yang sesuai.');

        if (($record['sumber_data'] ?? '') === 'berjalan') {
            $scope = salamScopeCondition($koneksi, 'p.alamat');
            $nominalTagihanSql = salamSqlNominalTagihanBerjalan('p');
            $stmt = $koneksi->prepare("SELECT {$nominalTagihanSql} AS nominal_tagihan,
                    COALESCE(p.nominal_dibayar, 0) AS nominal_dibayar, p.status_bayar
                FROM pelanggan_samiran p
                WHERE p.id=? AND DATE_FORMAT(p.waktu,'%Y-%m')=? AND {$scope}
                LIMIT 1 FOR UPDATE");
            if (!$stmt) throw new RuntimeException($koneksi->error);
            $stmt->bind_param('is', $pelangganId, $periodeYm);
        } else {
            $targetHistoryId = (int) ($record['tagihan_riwayat_id'] ?? 0);
            if ($targetHistoryId <= 0) throw new DomainException('Data periode tagihan tidak valid.');
            $scope = salamScopeCondition($koneksi, 't.alamat_snapshot');
            $stmt = $koneksi->prepare("SELECT t.nominal_tagihan,
                    COALESCE(t.nominal_dibayar, 0) AS nominal_dibayar, t.status_bayar
                FROM tagihan_samiran t
                WHERE t.id=? AND t.pelanggan_id=? AND DATE_FORMAT(t.periode,'%Y-%m')=? AND {$scope}
                LIMIT 1 FOR UPDATE");
            if (!$stmt) throw new RuntimeException($koneksi->error);
            $stmt->bind_param('iis', $targetHistoryId, $pelangganId, $periodeYm);
        }

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException($error);
        }
        $tagihan = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$tagihan) throw new DomainException('Tagihan tidak ditemukan atau tidak dapat diakses.');
        $nominalTagihan = max(0, (float) ($tagihan['nominal_tagihan'] ?? 0));
        $diskon = salamGetDiskonTagihanPeriode($koneksi, $pelangganId, $periodeYm);
        $nominalTagihan = salamHitungTagihanSetelahDiskon($diskon, $nominalTagihan);
        $nominalSebelumnya = max(0, (float) ($tagihan['nominal_dibayar'] ?? 0));
        $sisaSebelumnya = round(max(0, $nominalTagihan - $nominalSebelumnya), 2);
        if ($sisaSebelumnya <= 0.0001) {
            throw new DomainException('Periode ini sudah lunas.');
        }
        if ($sisaSebelumnya > 0 && $nominalBayar <= 0) {
            throw new DomainException('Nominal pembayaran harus lebih dari Rp0.');
        }
        if ($nominalBayar > $sisaSebelumnya + 0.0001) {
            throw new DomainException('Nominal pembayaran melebihi sisa tagihan periode ini.');
        }

        $nominalDibayarBaru = min($nominalTagihan, $nominalSebelumnya + $nominalBayar);
        $sisaTagihan = round(max(0, $nominalTagihan - $nominalDibayarBaru), 2);
        $statusBaru = $sisaTagihan <= 0.0001 ? 'Lunas' : 'Belum Lunas';

        if (($record['sumber_data'] ?? '') === 'berjalan') {
            $stmt = $koneksi->prepare("UPDATE pelanggan_samiran
                SET nominal_dibayar=?, status_bayar=?, tanggal_bayar=NOW()
                WHERE id=? AND DATE_FORMAT(waktu,'%Y-%m')=?");
            if (!$stmt) throw new RuntimeException($koneksi->error);
            $stmt->bind_param('dsis', $nominalDibayarBaru, $statusBaru, $pelangganId, $periodeYm);
        } else {
            $stmt = $koneksi->prepare("UPDATE tagihan_samiran
                SET nominal_dibayar=?, status_bayar=?, tanggal_bayar=NOW()
                WHERE id=? AND pelanggan_id=?");
            if (!$stmt) throw new RuntimeException($koneksi->error);
            $stmt->bind_param('dsii', $nominalDibayarBaru, $statusBaru, $targetHistoryId, $pelangganId);
        }

        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException($error);
        }
        $changed = $stmt->affected_rows === 1;
        $stmt->close();
        if (!$changed) throw new DomainException('Pembayaran tidak tersimpan. Muat ulang data lalu coba lagi.');

        $koneksi->commit();
        return [
            'nominal_tagihan' => $nominalTagihan,
            'nominal_dibayar' => $nominalDibayarBaru,
            'nominal_pembayaran' => $nominalBayar,
            'sisa_tagihan' => $sisaTagihan,
            'status_bayar' => $statusBaru,
        ];
    } catch (Throwable $e) {
        try {
            $koneksi->rollback();
        } catch (Throwable $ignored) {
        }
        throw $e;
    }
}

function salamUpdateStatusTagihanPeriode(mysqli $koneksi, int $pelangganId, string $periodeYm, string $status, int $historyId = 0): bool
{
    if (!in_array($status, ['Lunas', 'Belum Lunas'], true)) return false;
    $record = salamFindTagihanPeriode($koneksi, $pelangganId, $periodeYm, $historyId);
    if (!$record) return false;
    if ($record['status_bayar'] === $status) return true;

    if (($record['sumber_data'] ?? '') === 'berjalan') {
        if ($status === 'Lunas') {
            $nominalLunas = max(0, (float) ($record['nominal_tagihan_asli'] ?? 0));
            $stmt = $koneksi->prepare("UPDATE pelanggan_samiran
                SET status_bayar='Lunas', nominal_dibayar=?, tanggal_bayar=NOW()
                WHERE id=? AND DATE_FORMAT(waktu,'%Y-%m')=? AND status_bayar='Belum Lunas'");
            $stmt->bind_param('dis', $nominalLunas, $pelangganId, $periodeYm);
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
            $nominalLunas = max(0, (float) ($record['nominal_tagihan_asli'] ?? 0));
            $stmt = $koneksi->prepare("UPDATE tagihan_samiran
                SET status_bayar='Lunas', nominal_dibayar=?, tanggal_bayar=NOW()
                WHERE id=? AND status_bayar='Belum Lunas'");
            $stmt->bind_param('di', $nominalLunas, $historyId);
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
