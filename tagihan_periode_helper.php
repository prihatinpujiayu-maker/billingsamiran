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
    $nominalBerjalan = (float) ($master['tagihan'] ?? 0);
    if (($master['status_bayar'] ?? '') === 'Lunas' && $nominalBerjalan <= 0) {
        $nominalBerjalan = (float) ($master['nominal_dibayar'] ?? 0);
    }
    $periodeBerjalan = salamPeriodeYm((string) ($master['waktu'] ?? ''));
    $nominalBerjalan = salamHitungTagihanSetelahDiskon($diskonPelanggan[$periodeBerjalan] ?? null, $nominalBerjalan);
    $dibayarBerjalan = max(0, (float) ($master['nominal_dibayar'] ?? 0));
    $nominal = round(max(0, $nominalBerjalan - $dibayarBerjalan), 2);
    if ($nominal > 0 && !empty($master['waktu'])) {
        $rows[] = [
            'periode' => $periodeBerjalan,
            'nominal' => $nominal,
            'nominal_tagihan' => $nominalBerjalan,
            'dibayar' => $dibayarBerjalan,
            'tanggal_bayar' => $master['tanggal_bayar'],
            'sumber_data' => 'berjalan',
            'history_id' => 0,
        ];
    }

    $scope = salamScopeCondition($koneksi, 't.alamat_snapshot');
    $stmt = $koneksi->prepare("SELECT t.id AS history_id, t.nominal_tagihan, t.nominal_dibayar, t.tanggal_bayar, DATE_FORMAT(t.periode,'%Y-%m') AS periode
        FROM tagihan_samiran t
        WHERE t.pelanggan_id=? AND t.status_bayar='Belum Lunas' AND {$scope}
          AND (COALESCE(t.nomor_invoice,'') NOT LIKE 'ADV-%' OR t.periode <= (SELECT waktu FROM pelanggan_samiran WHERE id=t.pelanggan_id))
          AND t.nominal_tagihan > COALESCE(t.nominal_dibayar, 0)
          AND " . salamSqlRiwayatTanpaDuplikat() . "
        ORDER BY t.periode ASC");
    $stmt->bind_param('i', $pelangganId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($r = $result->fetch_assoc()) {
        $periodeRiwayat = salamPeriodeYm((string) $r['periode']);
        $nominalTagihanRiwayat = salamHitungTagihanSetelahDiskon(
            $diskonPelanggan[$periodeRiwayat] ?? null,
            (float) ($r['nominal_tagihan'] ?? 0)
        );
        $nominalDibayarRiwayat = max(0, (float) ($r['nominal_dibayar'] ?? 0));
        $sisaRiwayat = round(max(0, $nominalTagihanRiwayat - $nominalDibayarRiwayat), 2);
        if ($sisaRiwayat <= 0.0001) continue;
        $rows[] = [
            'periode' => $periodeRiwayat,
            'nominal_tagihan' => $nominalTagihanRiwayat,
            'dibayar' => $nominalDibayarRiwayat,
            'tanggal_bayar'=>$r['tanggal_bayar'],
            'nominal' => $sisaRiwayat,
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

/** Daftar resi aktif pelanggan, dengan seluruh periode yang dibayar dalam satu transaksi. */
function salamDaftarResiPelanggan(mysqli $db, int $id): array
{
    if ($id <= 0) return [];
    $stmt = $db->prepare('SELECT r.id,r.periode,r.arsip_id,r.tanggal_bayar,r.petugas,
            r.nominal,r.tagihan,r.sisa,COALESCE(a.resi_id,r.id) AS resi_id
        FROM riwayat_pembayaran_samiran r
        LEFT JOIN alokasi_pembayaran_samiran a ON a.transaksi_id=r.id
        WHERE r.pelanggan_id=?
          AND NOT EXISTS (SELECT 1 FROM pembatalan_pembayaran_samiran b WHERE b.transaksi_id=r.id)
        ORDER BY r.id ASC');
    $stmt->execute([$id]);
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $receipts = [];
    foreach ($rows as $row) {
        $receiptId = (int) ($row['resi_id'] ?? $row['id']);
        if (!isset($receipts[$receiptId])) {
            $receipts[$receiptId] = [
                'receipt_id' => $receiptId,
                'item' => $row,
                'alokasi' => [],
                'total' => 0.0,
            ];
        }
        $receipts[$receiptId]['alokasi'][] = [
            'resi_id' => $receiptId,
            'id' => (int) $row['id'],
            'periode' => (string) $row['periode'],
            'arsip_id' => (int) $row['arsip_id'],
            'nominal' => (float) $row['nominal'],
            'sisa' => (float) $row['sisa'],
            'tanggal_bayar' => $row['tanggal_bayar'],
        ];
        $receipts[$receiptId]['total'] += (float) $row['nominal'];
    }

    return array_reverse(array_values($receipts));
}

// Siapkan hanya satu periode berikutnya, tanpa memajukan siklus pelanggan.
function salamOpsiMuka(mysqli $db, array $ref, array $detail): ?array
{
    if (!$detail['sisa'] || $ref['history_id'] || count($detail['tunggakan']) !== 1) return null;
    $p = salamFindPelangganById($db,$ref['id']);
    if (!$p || $p['status_pelanggan'] !== 'Aktif' || substr($p['waktu'],0,7) !== $ref['periode']) return null;
    $next = salamBillingPeriodMonth($p['waktu'])->modify('+1 month')->format('Y-m');
    $check = $db->prepare("SELECT id FROM tagihan_samiran WHERE pelanggan_id=? AND DATE_FORMAT(periode,'%Y-%m')=?");
    $check->execute([$p['id'],$next]);
    if ($check->get_result()->num_rows) return null;
    $tarif = (float)$p['tarif_langganan'];
    $diskon = $db->prepare("SELECT periode,nominal_diskon,sumber FROM diskon_pelanggan_samiran
        WHERE pelanggan_id=? AND periode IN (?,?) FOR UPDATE");
    $diskon->execute([$p['id'],$ref['periode'],$next]);
    $rows = $diskon->get_result()->fetch_all(MYSQLI_ASSOC);
    $map = array_column($rows,null,'periode');
    if (count($rows)!==count($map)) return null;
    $d = $map[$ref['periode']] ?? [];
    $potongan = ($d['sumber'] ?? '')==='manual' ? (float)$d['nominal_diskon'] : 0;
    if (isset($map[$next]) && (float)$map[$next]['nominal_diskon'] !== $potongan) return null;
    $amount = round($tarif-$potongan,2);
    return $amount > 0 ? ['periode'=>$next,'history_id'=>0,'nominal'=>$amount,'dibayar'=>0] : null;
}

function salamBuatTagihanMuka(mysqli $db, int $id, array $next): void
{
    $p = salamFindPelangganById($db,$id);
    $date = $next['periode'].'-01';
    $invoice = 'ADV-'.salamBillingInvoiceCode($p,$date);
    $stmt = $db->prepare("INSERT INTO tagihan_samiran
        (pelanggan_id,periode,id_pelanggan_snapshot,nama_snapshot,alamat_snapshot,paket_snapshot,
         tarif_snapshot,nominal_tagihan,status_bayar,tanggal_jatuh_tempo,nomor_invoice)
        VALUES (?,?,?,?,?,?,?,?,'Belum Lunas',?,?)");
    $stmt->execute([$id,$date,$p['id_pelanggan'] ?? '',$p['nama'],$p['alamat'],$p['paket'],
        $p['tarif_langganan'],$next['nominal'],salamBillingEndDate($p,$date),$invoice]);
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
        foreach (['SELECT id FROM pelanggan_samiran WHERE id=? FOR UPDATE',
                  'SELECT id FROM tagihan_samiran WHERE pelanggan_id=? FOR UPDATE'] as $sql) {
            $lock = $db->prepare($sql);
            $lock->execute([$id]);
            $lock->store_result();
            $lock->close();
        }
        $waktu = $db->query('SELECT NOW()')->fetch_row()[0];
        $ref = ['id'=>$id,'periode'=>$periode,'history_id'=>$history];
        $detail = salamProsesPeriode($db,$ref,$petugas,$waktu);
        $muka = salamOpsiMuka($db,$ref,$detail);
        if ($bayar && (!empty($input['gabung']) || !empty($input['muka']))) {
            $remaining = $input['nominal'] ?? 0;
            if (!is_int($remaining) || $remaining <= 0 || !$detail['sisa']) {
                throw new DomainException('Periksa nominal dan sisa tagihan.');
            }
            $bills = array_filter($detail['tunggakan'],fn($b)=>$b['periode'] < $periode);
            if (isset($input['pilihan'])) {
                $bills = array_filter($bills,fn($b)=>in_array($b['periode'].'/'.$b['history_id'],$input['pilihan'],true));
            }
            $bills[] = $ref + ['nominal'=>$detail['sisa'],'dibayar'=>$detail['dibayar']];
            if (!empty($input['muka'])) {
                if (!$muka || $remaining <= $detail['sisa']) throw new DomainException('Periksa tagihan bulan depan.');
                $bills[] = $muka;
            }
            $plan = [];
            foreach ($bills as $bill) {
                if (!$remaining) break;
                $part = min($remaining,(int)$bill['nominal']);
                if ($part <= 0) throw new DomainException('Periksa saldo tagihan.');
                $plan[] = ['periode'=>$bill['periode'],'history_id'=>(int)$bill['history_id'],
                    'sisa'=>(float)$bill['nominal'],'dibayar'=>(float)$bill['dibayar'],'nominal'=>$part];
                $remaining -= $part;
            }
            if ($remaining || $plan != ($input['alokasi'] ?? null)) {
                throw new DomainException('Pembagian berubah. Buka ulang tagihan dan periksa nominal.');
            }
            if (!empty($input['muka'])) salamBuatTagihanMuka($db,$id,$muka);
            $ids = [];
            foreach ($plan as $index=>$part) {
                $payment = $part + ['id'=>$id,'aksi'=>'bayar','token'=>$index ? bin2hex(random_bytes(32)) : ($input['token'] ?? '')];
                $result = salamProsesPeriode($db,$payment,$petugas,$waktu);
                $ids[] = end($result['riwayat'])['id'];
            }
            if (count($ids)>1) {
                $link = $db->prepare('INSERT INTO alokasi_pembayaran_samiran (transaksi_id,resi_id) VALUES (?,?)');
                foreach ($ids as $key) $link->execute([$key,$ids[0]]);
            }
            $detail = salamProsesPeriode($db,$ref,$petugas,$waktu);
            $detail['alokasi'] = $plan;
            $resiId = (int) $ids[0];
            $detail['resi_baru'] = [
                'id' => $resiId,
                'resi_id' => $resiId,
                'periode' => $plan[0]['periode'],
                'history_id' => (int) $plan[0]['history_id'],
                'tanggal_bayar' => $waktu,
                'petugas' => $petugas,
                'nominal' => array_sum(array_column($plan, 'nominal')),
                'alokasi' => array_map(static fn(array $part): array => [
                    'resi_id' => $resiId,
                    'periode' => $part['periode'],
                    'arsip_id' => (int) ($part['history_id'] ?? 0),
                    'nominal' => (float) $part['nominal'],
                    'sisa' => round(max(0, (float) $part['sisa'] - (float) $part['nominal']), 2),
                ], $plan),
            ];
        } elseif ($batal) {
            if (!empty($input['seluruh_resi'])) {
                throw new DomainException('Muat ulang halaman. Pembatalan hanya berlaku untuk bulan yang dipilih.');
            }
            // Nomor resi hanya mengelompokkan bukti, bukan cakupan pembatalan.
            $detail = salamProsesPeriode($db,$input,$petugas,$waktu);
            // Bersihkan tagihan sementara hanya jika periode uang muka itu sendiri dibatalkan.
            $clear = $db->prepare("DELETE t FROM tagihan_samiran t JOIN pelanggan_samiran p ON p.id=t.pelanggan_id
                WHERE p.id=? AND t.periode=? AND t.periode>p.waktu AND t.nomor_invoice LIKE 'ADV-%'
                AND t.nominal_dibayar IS NULL AND t.status_bayar='Belum Lunas'");
            $clear->execute([$id,$periode.'-01']);
        } elseif ($bayar) {
            $detail = salamProsesPeriode($db,$input,$petugas,$waktu);
        }
        $detail['berikutnya'] = !$bayar && !$batal ? $muka : null;
        foreach ($detail['riwayat'] as &$item) {
            $item['alokasi'] = salamAlokasiResi($db,$id,(int)$item['id']);
        }
        unset($item);
        $db->commit();
        return $detail;
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}

function salamAlokasiResi(mysqli $db, int $id, int $transaksi): array
{
    if (!$transaksi) return [];
    $stmt = $db->prepare('SELECT a.resi_id,r.id,r.periode,r.arsip_id,r.nominal,r.sisa,r.tanggal_bayar
        FROM alokasi_pembayaran_samiran a JOIN alokasi_pembayaran_samiran b ON a.resi_id=b.resi_id
        JOIN riwayat_pembayaran_samiran r ON r.id=b.transaksi_id
        WHERE a.transaksi_id=? AND r.pelanggan_id=?
        AND NOT EXISTS (SELECT 1 FROM pembatalan_pembayaran_samiran c WHERE c.transaksi_id=r.id)
        ORDER BY r.id');
    $stmt->execute([$transaksi,$id]);
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// Hanya dipanggil dalam transaksi setelah semua tagihan pelanggan dikunci.
function salamProsesPeriode(mysqli $db, array $input, string $petugas, string $waktu): array
{
    $id = (int)$input['id'];
    $periode = $input['periode'];
    $history = (int)($input['history_id'] ?? 0);
    $bayar = ($input['aksi'] ?? '') === 'bayar';
    $batal = ($input['aksi'] ?? '') === 'batal';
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
            $insert->execute([$id,$periode,$arsip,$token,$petugas,$amount,$total,$left,$waktu]);
        }
        $items = salamRiwayatBayar($db, $id, $periode, $arsip);
        $date = $items ? end($items)['tanggal_bayar'] : null;
        $status = $left > 0 ? 'Belum Lunas' : 'Lunas';
        $table = $row['sumber_data'] === 'berjalan' ? 'pelanggan_samiran' : 'tagihan_samiran';
        $update = $db->prepare("UPDATE $table SET nominal_dibayar=?, tanggal_bayar=?, status_bayar=? WHERE id=?");
        $update->execute([$paid ?: null,$date,$status,$row['tagihan_riwayat_id'] ?? $id]);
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
    return ['nama'=>$row['nama'],'alamat'=>$row['alamat'],'id_pelanggan'=>$row['id_pelanggan'],
        'paket'=>$row['paket'],'tunggakan'=>$outstanding,'periode'=>$periode,'tagihan'=>$total,'dibayar'=>$paid,'sisa'=>$left,
        'status'=>$left > 0 ? ($paid > 0 ? 'Kurang Bayar' : 'Belum Bayar') : ($total > 0 ? 'Lunas' : 'Tanpa tagihan'),
        'riwayat'=>$items,'token'=>bin2hex(random_bytes(32))];
}
