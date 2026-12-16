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
            'dibayar' => (float)$master['nominal_dibayar'],
            'tanggal_bayar' => $master['tanggal_bayar'],
            'sumber_data' => 'berjalan',
            'history_id' => 0,
        ];
    }

    $scope = salamScopeCondition($koneksi, 't.alamat_snapshot');
    $stmt = $koneksi->prepare("SELECT t.id AS history_id, t.nominal_dibayar, t.tanggal_bayar, DATE_FORMAT(t.periode,'%Y-%m') AS periode,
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
            'dibayar'=>(float)$r['nominal_dibayar'],
            'tanggal_bayar'=>$r['tanggal_bayar'],
            'nominal' => (float) ($r['nominal'] ?? 0),
            'sumber_data' => 'riwayat',
            'history_id' => (int) $r['history_id'],
        ];
    }
    $stmt->close();

    usort($rows, fn($a, $b) => strcmp($a['periode'], $b['periode']));
    return $rows;
}

function salamRiwayatBayar(mysqli $db, int $id, string $periode, int $arsip): array
{
    $stmt = $db->prepare('SELECT id, tanggal_bayar, petugas, nominal, tagihan, sisa
        FROM riwayat_pembayaran_samiran r WHERE pelanggan_id=? AND periode=? AND arsip_id=?
        AND NOT EXISTS (SELECT 1 FROM pembatalan_pembayaran_samiran b WHERE b.transaksi_id=r.id)
        ORDER BY id');
    $stmt->execute([$id, $periode, $arsip]);
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function salamPembayaran(mysqli $db, array $input, string $petugas): array
{
    $id = (int) ($input['id'] ?? 0);
    $periode = $input['periode'] ?? '';
    $history = (int) ($input['history_id'] ?? 0);
    $bayar = ($input['aksi'] ?? '') === 'bayar';
    $batal = ($input['aksi'] ?? '') === 'batal';
    if ($id < 1 || $history < 0 || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $periode)) {
        throw new DomainException('Periode atau pelanggan tidak valid.');
    }
    $db->begin_transaction();
    try {
        // Kunci master sebelum membaca periode agar tidak berlomba dengan pergantian bulan.
        $lock = $db->prepare('SELECT id FROM pelanggan_samiran WHERE id=? FOR UPDATE');
        $lock->execute([$id]);
        $lock->store_result();
        $lock->close();
        $lock = $db->prepare("SELECT id FROM tagihan_samiran WHERE pelanggan_id=?
            AND periode >= ? AND periode < DATE_ADD(?, INTERVAL 1 MONTH) FOR UPDATE");
        $lock->execute([$id, $periode.'-01', $periode.'-01']);
        $lock->store_result();
        $lock->close();
        $lama = substr($periode, 0, 4) === '2025';
        $row = salamFindTagihanPeriode($db, $id, $periode, $lama ? $history : 0);
        if (!$row || ($history && (int)$row['tagihan_riwayat_id'] !== $history)) {
            throw new DomainException('Tagihan tidak tersedia. Muat ulang dashboard.');
        }
        $arsip = $lama ? (int)$row['tagihan_riwayat_id'] : 0;
        $items = salamRiwayatBayar($db, $id, $periode, $arsip);
        $total = (float)$row['nominal_tagihan_asli'];
        $paid = (float)$row['nominal_dibayar'];
        $left = $row['status_bayar'] === 'Lunas' ? 0 : max(0, round($total - $paid, 2));
        // Sebagian arsip lama menyimpan nol setelah lunas.
        if (!$total && $row['status_bayar'] === 'Lunas') $total = $paid;
        if ($bayar || $batal) {
            $amount = $input['nominal'] ?? null;
            $token = $input['token'] ?? '';
            if ($bayar && (!is_int($amount) || $amount <= 0 || $amount > $left || !preg_match('/^[a-f0-9]{64}$/D', $token))) {
                throw new DomainException('Nominal harus berupa rupiah positif dan tidak melebihi sisa tagihan.');
            }
            if (($input['sisa'] ?? null) != $left || ($input['dibayar'] ?? null) != $paid || !$petugas) {
                throw new DomainException('Data berubah. Muat ulang sebelum membayar.');
            }
            if ($items && (float)end($items)['sisa'] != $left) {
                throw new DomainException('Saldo berbeda dari riwayat. Periksa tagihan terlebih dahulu.');
            }
            $last = $items ? end($items) : null;
            if ($batal && ($paid <= 0 || (int)($input['transaksi'] ?? -1) !== (int)($last['id'] ?? 0)
                || ($input['tanggal'] ?? '') !== ($last['tanggal_bayar'] ?? $row['tanggal_bayar'])
                || (float)($input['nominal'] ?? 0) !== (float)($last['nominal'] ?? $paid))) {
                throw new DomainException('Transaksi sudah berubah. Periksa ulang riwayat pembayaran.');
            }
            $insert = $db->prepare('INSERT INTO riwayat_pembayaran_samiran
                (pelanggan_id,periode,arsip_id,token,petugas,nominal,tagihan,sisa,tanggal_bayar)
                VALUES (?,?,?,?,?,?,?,?,COALESCE(?,NOW()))');
            if (!$items && $paid > 0) {
                if (!$row['tanggal_bayar']) throw new DomainException('Periksa tanggal pembayaran lama terlebih dahulu.');
                $insert->execute([$id,$periode,$arsip,bin2hex(random_bytes(32)),'Data lama',$paid,$total,$left,$row['tanggal_bayar']]);
            }
            if ($batal) {
                // Simpan jejak koreksi. Hanya transaksi aktif terakhir yang dapat dibatalkan.
                $transaksi = $last['id'] ?? $insert->insert_id;
                $void = $db->prepare('INSERT INTO pembatalan_pembayaran_samiran (transaksi_id,petugas) VALUES (?,?)');
                $void->execute([$transaksi,$petugas]);
                $paid = round($paid - (float)($last['nominal'] ?? $paid), 2);
                $left = round($total - $paid, 2);
            } else {
                $left = round($left - $amount, 2);
                $paid += $amount;
                $insert->execute([$id,$periode,$arsip,$token,$petugas,$amount,$total,$left,null]);
            }
            $items = salamRiwayatBayar($db, $id, $periode, $arsip);
            $date = $items ? end($items)['tanggal_bayar'] : null;
            $status = $left > 0 ? 'Belum Lunas' : 'Lunas';
            $table = $row['sumber_data'] === 'berjalan' ? 'pelanggan_samiran' : 'tagihan_samiran';
            $column = $table === 'pelanggan_samiran' ? 'tagihan' : 'nominal_tagihan';
            $update = $db->prepare("UPDATE $table SET $column=?, nominal_dibayar=?, tanggal_bayar=?, status_bayar=? WHERE id=?");
            $update->execute([$total,$paid ?: null,$date,$status,$row['tagihan_riwayat_id'] ?? $id]);
            if ($update->affected_rows !== 1) throw new RuntimeException('Update gagal');
            // Beberapa pelanggan nonaktif sudah memiliki arsip periode berjalan.
            if ($table === 'pelanggan_samiran') {
                $sync = $db->prepare("UPDATE tagihan_samiran SET nominal_dibayar=?, tanggal_bayar=?, status_bayar=?
                    WHERE pelanggan_id=? AND periode=?");
                $sync->execute([$paid ?: null,$date,$status,$id,$periode.'-01']);
            }
        }
        if (!$items && $paid > 0) {
            $items[] = ['id'=>null,'tanggal_bayar'=>$row['tanggal_bayar'],'petugas'=>'Data lama','nominal'=>$paid,'sisa'=>$left];
        }
        $outstanding = salamListTunggakanPelanggan($db, $id);
        $db->commit();
        return ['nama'=>$row['nama'],'alamat'=>$row['alamat'],'id_pelanggan'=>$row['id_pelanggan'],
            'paket'=>$row['paket'],'tunggakan'=>$outstanding,'periode'=>$periode,'tagihan'=>$total,'dibayar'=>$paid,'sisa'=>$left,
            'status'=>$left > 0 ? ($paid > 0 ? 'Kurang Bayar' : 'Belum Bayar') : ($total > 0 ? 'Lunas' : 'Tanpa tagihan'),
            'riwayat'=>$items,'token'=>bin2hex(random_bytes(32))];
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}
