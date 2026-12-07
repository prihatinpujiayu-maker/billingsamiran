<?php
/**
 * Helper Rekapitulasi Keuangan dan Bagi Hasil Internal
 * Sistem Billing SAMIRAN / UKOOMED
 */

require_once __DIR__ . '/db_salam.php';
require_once __DIR__ . '/helpers_salam.php';

/**
 * Mendapatkan rentang tanggal Y-m-d dari parameter bulan/tahun atau tanggal bayar
 */
function salamNormalisasiRentangTanggal(string $periodeAwal, string $periodeAkhir): array
{
    // Jika format YYYY-MM
    if (preg_match('/^\d{4}-\d{2}$/', $periodeAwal)) {
        $tglAwal = $periodeAwal . '-01';
    } else {
        $tglAwal = $periodeAwal;
    }

    if (preg_match('/^\d{4}-\d{2}$/', $periodeAkhir)) {
        $tglAkhir = date('Y-m-t', strtotime($periodeAkhir . '-01'));
    } else {
        $tglAkhir = $periodeAkhir;
    }

    return [$tglAwal, $tglAkhir];
}

/**
 * Menghitung Total Pemasukan Aktual dari Tagihan Internet yang Lunas pada rentang periode
 */
function salamGetPemasukanBillingPeriode(mysqli $koneksi, string $periodeAwal, string $periodeAkhir, string $filterMode = 'periode'): float
{
    $total = 0.0;

    if ($filterMode === 'tanggal_bayar') {
        [$tglAwal, $tglAkhir] = salamNormalisasiRentangTanggal($periodeAwal, $periodeAkhir);
        
        // Dari pelanggan_salam
        $stmt1 = $koneksi->prepare("SELECT COALESCE(SUM(nominal_dibayar), 0) total FROM pelanggan_salam WHERE status_bayar = 'Lunas' AND tanggal_bayar BETWEEN ? AND ?");
        if ($stmt1) {
            $stmt1->bind_param('ss', $tglAwal, $tglAkhir);
            $stmt1->execute();
            $total += (float) ($stmt1->get_result()->fetch_assoc()['total'] ?? 0);
            $stmt1->close();
        }

        // Dari tagihan_salam
        $stmt2 = $koneksi->prepare("SELECT COALESCE(SUM(t.nominal_dibayar), 0) total FROM tagihan_salam t WHERE t.status_bayar = 'Lunas' AND t.tanggal_bayar BETWEEN ? AND ?");
        if ($stmt2) {
            $stmt2->bind_param('ss', $tglAwal, $tglAkhir);
            $stmt2->execute();
            $total += (float) ($stmt2->get_result()->fetch_assoc()['total'] ?? 0);
            $stmt2->close();
        }
    } else {
        // Berdasarkan Periode Tagihan (YYYY-MM)
        $ymAwal = substr($periodeAwal, 0, 7);
        $ymAkhir = substr($periodeAkhir, 0, 7);

        // Dari pelanggan_salam (bulan berjalan)
        $stmt1 = $koneksi->prepare("SELECT COALESCE(SUM(nominal_dibayar), 0) total FROM pelanggan_salam WHERE status_bayar = 'Lunas' AND DATE_FORMAT(waktu, '%Y-%m') BETWEEN ? AND ?");
        if ($stmt1) {
            $stmt1->bind_param('ss', $ymAwal, $ymAkhir);
            $stmt1->execute();
            $total += (float) ($stmt1->get_result()->fetch_assoc()['total'] ?? 0);
            $stmt1->close();
        }

        // Dari tagihan_salam (arsip / riwayat)
        $stmt2 = $koneksi->prepare("SELECT COALESCE(SUM(t.nominal_dibayar), 0) total FROM tagihan_salam t WHERE t.status_bayar = 'Lunas' AND DATE_FORMAT(t.periode, '%Y-%m') BETWEEN ? AND ?");
        if ($stmt2) {
            $stmt2->bind_param('ss', $ymAwal, $ymAkhir);
            $stmt2->execute();
            $total += (float) ($stmt2->get_result()->fetch_assoc()['total'] ?? 0);
            $stmt2->close();
        }
    }

    return $total;
}

/**
 * Menghitung Total Pemasukan Aktual dari Biaya Instalasi yang Lunas
 */
function salamGetPemasukanInstalasiPeriode(mysqli $koneksi, string $periodeAwal, string $periodeAkhir): float
{
    [$tglAwal, $tglAkhir] = salamNormalisasiRentangTanggal($periodeAwal, $periodeAkhir);
    $total = 0.0;

    $stmt = $koneksi->prepare("SELECT COALESCE(SUM(nominal), 0) total FROM biaya_instalasi_samiran WHERE status_bayar = 'Lunas' AND (
        (tanggal_bayar IS NOT NULL AND tanggal_bayar BETWEEN ? AND ?) OR
        (tanggal_bayar IS NULL AND tanggal_instalasi BETWEEN ? AND ?)
    ) AND deleted_at IS NULL");
    
    if ($stmt) {
        $stmt->bind_param('ssss', $tglAwal, $tglAkhir, $tglAwal, $tglAkhir);
        $stmt->execute();
        $total = (float) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
    }

    return $total;
}

/**
 * Mendapatkan Rekap Kategori dari Tabel Transaksi Keuangan Kas
 */
function salamGetRekapTransaksiKasPeriode(mysqli $koneksi, string $periodeAwal, string $periodeAkhir): array
{
    [$tglAwal, $tglAkhir] = salamNormalisasiRentangTanggal($periodeAwal, $periodeAkhir);
    
    $result = [
        'pemasukan' => [
            'setoran_instalasi' => 0.0,
            'wifi_koin' => 0.0,
            'pemasukan_lain' => 0.0,
            'total' => 0.0
        ],
        'pengeluaran' => [
            'biaya_operasional' => 0.0,
            'tenaga_freelance' => 0.0,
            'bagi_hasil_penarik' => 0.0,
            'pengeluaran_lain' => 0.0,
            'total' => 0.0
        ]
    ];

    $stmt = $koneksi->prepare("SELECT jenis, kategori, SUM(nominal) as total 
        FROM transaksi_keuangan_salam 
        WHERE tanggal BETWEEN ? AND ? 
        GROUP BY jenis, kategori");
    
    if ($stmt) {
        $stmt->bind_param('ss', $tglAwal, $tglAkhir);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $j = $r['jenis'];
            $k = $r['kategori'];
            $nom = (float) $r['total'];
            if (isset($result[$j][$k])) {
                $result[$j][$k] = $nom;
            } elseif ($j === 'pemasukan') {
                $result['pemasukan']['pemasukan_lain'] += $nom;
            } elseif ($j === 'pengeluaran') {
                $result['pengeluaran']['pengeluaran_lain'] += $nom;
            }
        }
        $stmt->close();
    }

    $result['pemasukan']['total'] = array_sum([
        $result['pemasukan']['wifi_koin'],
        $result['pemasukan']['pemasukan_lain']
    ]);

    $result['pengeluaran']['total'] = array_sum([
        $result['pengeluaran']['biaya_operasional'],
        $result['pengeluaran']['tenaga_freelance'],
        $result['pengeluaran']['bagi_hasil_penarik'],
        $result['pengeluaran']['pengeluaran_lain']
    ]);

    return $result;
}

/**
 * Ringkasan Keuangan Lengkap Berdasarkan Periode
 */
function salamGetRingkasanKeuanganLengkap(
    mysqli $koneksi, 
    string $periodeAwal, 
    string $periodeAkhir, 
    ?string $filterMode = 'periode',
    ?string $tanggalAwal = null,
    ?string $tanggalAkhir = null
): array {
    if (!$filterMode || !in_array($filterMode, ['periode', 'tanggal_bayar'], true)) {
        $filterMode = 'periode';
    }

    $pAwal = ($filterMode === 'tanggal_bayar' && $tanggalAwal) ? $tanggalAwal : $periodeAwal;
    $pAkhir = ($filterMode === 'tanggal_bayar' && $tanggalAkhir) ? $tanggalAkhir : $periodeAkhir;

    // 1. Pemasukan dari Billing & Instalasi
    $pemasukanInternet = salamGetPemasukanBillingPeriode($koneksi, $pAwal, $pAkhir, $filterMode);
    $pemasukanInstalasiTable = salamGetPemasukanInstalasiPeriode($koneksi, $pAwal, $pAkhir);

    // 2. Transaksi Kas Operasional
    $transaksiKas = salamGetRekapTransaksiKasPeriode($koneksi, $pAwal, $pAkhir);
    $pemasukanInstalasi = $pemasukanInstalasiTable + $transaksiKas['pemasukan']['setoran_instalasi'];
    $wifiKoin = $transaksiKas['pemasukan']['wifi_koin'];
    $pemasukanLain = $transaksiKas['pemasukan']['pemasukan_lain'];

    $totalPemasukanAktual = $pemasukanInternet + $pemasukanInstalasi + $wifiKoin + $pemasukanLain;

    // 3. Pengeluaran Aktual
    $pengeluaranOperasional = $transaksiKas['pengeluaran']['biaya_operasional'];
    $pengeluaranFreelance = $transaksiKas['pengeluaran']['tenaga_freelance'];
    $pengeluaranBagiHasil = $transaksiKas['pengeluaran']['bagi_hasil_penarik'];
    $pengeluaranLain = $transaksiKas['pengeluaran']['pengeluaran_lain'];

    $totalPengeluaranAktual = $pengeluaranOperasional + $pengeluaranFreelance + $pengeluaranBagiHasil + $pengeluaranLain;

    // 4. Saldo Kas Riil
    $saldoKas = $totalPemasukanAktual - $totalPengeluaranAktual;

    // 5. Perhitungan Alokasi Bagi Hasil Internal
    $alokasiPersenOp = 5.00; // Standar SAMIRAN
    $alokasiBiayaOperasional = round($pemasukanInternet * ($alokasiPersenOp / 100.0), 2);
    $dasarBagiHasilBersih = max(0.0, $pemasukanInternet - $alokasiBiayaOperasional);

    // Ambil data snapshot bagi hasil jika sudah dihitung/disahkan
    $ymAwal = substr($periodeAwal, 0, 7);
    $ymAkhir = substr($periodeAkhir, 0, 7);
    $stmtBH = $koneksi->prepare("SELECT 
        COALESCE(SUM(nominal_bagi_hasil), 0) total_alokasi,
        COALESCE(SUM(nominal_dibayar), 0) total_dibayar,
        COALESCE(SUM(sisa_kewajiban), 0) total_sisa
        FROM bagi_hasil_periode_salam
        WHERE periode_awal = ? AND periode_akhir = ?");
    
    $totalAlokasiBagiHasil = 0.0;
    $totalBagiHasilDibayar = 0.0;
    $totalBagiHasilBelumDibayar = 0.0;

    if ($stmtBH) {
        $stmtBH->bind_param('ss', $ymAwal, $ymAkhir);
        $stmtBH->execute();
        $bhRow = $stmtBH->get_result()->fetch_assoc();
        $totalAlokasiBagiHasil = (float) ($bhRow['total_alokasi'] ?? 0);
        $totalBagiHasilDibayar = (float) ($bhRow['total_dibayar'] ?? 0);
        $totalBagiHasilBelumDibayar = (float) ($bhRow['total_sisa'] ?? 0);
        $stmtBH->close();
    }

    // Jika belum ada snapshot yang disimpan, hitung estimasi alokasi dari konfigurasi aktif
    if ($totalAlokasiBagiHasil <= 0 && $dasarBagiHasilBersih > 0) {
        $configs = salamGetKonfigurasiBagiHasil($koneksi);
        foreach ($configs as $cfg) {
            $persen = (float) ($cfg['persentase'] ?? 0);
            $totalAlokasiBagiHasil += round($dasarBagiHasilBersih * ($persen / 100.0), 2);
        }
        $totalBagiHasilBelumDibayar = max(0.0, $totalAlokasiBagiHasil - $totalBagiHasilDibayar);
    }

    return [
        'pemasukan' => [
            'internet' => $pemasukanInternet,
            'instalasi' => $pemasukanInstalasi,
            'wifi_koin' => $wifiKoin,
            'lainnya' => $pemasukanLain,
            'total_aktual' => $totalPemasukanAktual,
        ],
        'pengeluaran' => [
            'operasional' => $pengeluaranOperasional,
            'freelance' => $pengeluaranFreelance,
            'bagi_hasil' => $pengeluaranBagiHasil,
            'lainnya' => $pengeluaranLain,
            'total_aktual' => $totalPengeluaranAktual,
        ],
        'saldo_kas' => $saldoKas,
        'bagi_hasil' => [
            'alokasi_operasional_persen' => $alokasiPersenOp,
            'alokasi_operasional_nominal' => $alokasiBiayaOperasional,
            'dasar_pendapatan_bersih' => $dasarBagiHasilBersih,
            'total_alokasi' => $totalAlokasiBagiHasil,
            'total_dibayar' => $totalBagiHasilDibayar,
            'total_belum_dibayar' => $totalBagiHasilBelumDibayar,
        ]
    ];
}

/**
 * Mengambil Daftar Konfigurasi Bagi Hasil Aktif
 */
function salamGetKonfigurasiBagiHasil(mysqli $koneksi): array
{
    $rows = [];
    $res = $koneksi->query("SELECT * FROM konfigurasi_bagi_hasil_salam ORDER BY id ASC");
    if ($res instanceof mysqli_result) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
    }
    return $rows;
}

/**
 * Menghitung Rincian Bagi Hasil per Pihak untuk Periode Tertentu
 */
function salamHitungBagiHasilPeriode(
    mysqli $koneksi, 
    string $periodeAwal, 
    string $periodeAkhir, 
    ?string $filterMode = 'periode',
    ?string $tanggalAwal = null,
    ?string $tanggalAkhir = null
): array {
    if (!$filterMode || !in_array($filterMode, ['periode', 'tanggal_bayar'], true)) {
        $filterMode = 'periode';
    }

    $pAwal = ($filterMode === 'tanggal_bayar' && $tanggalAwal) ? $tanggalAwal : $periodeAwal;
    $pAkhir = ($filterMode === 'tanggal_bayar' && $tanggalAkhir) ? $tanggalAkhir : $periodeAkhir;

    $ymAwal = substr($periodeAwal, 0, 7);
    $ymAkhir = substr($periodeAkhir, 0, 7);
    $pemasukanInternet = salamGetPemasukanBillingPeriode($koneksi, $pAwal, $pAkhir, $filterMode);

    $alokasiPersenOp = 5.00;
    $nominalOperasional = round($pemasukanInternet * ($alokasiPersenOp / 100.0), 2);
    $dasarBersih = max(0.0, $pemasukanInternet - $nominalOperasional);

    // Cek apakah sudah ada data snapshot tersimpan
    $savedRows = [];
    $stmt = $koneksi->prepare("SELECT * FROM bagi_hasil_periode_salam WHERE periode_awal = ? AND periode_akhir = ? ORDER BY id ASC");
    if ($stmt) {
        $stmt->bind_param('ss', $ymAwal, $ymAkhir);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $savedRows[$r['konfigurasi_id'] ?? $r['nama_penerima']] = $r;
        }
        $stmt->close();
    }

    $configs = salamGetKonfigurasiBagiHasil($koneksi);
    $items = [];

    foreach ($configs as $cfg) {
        $cfgId = (int) $cfg['id'];
        $persen = (float) $cfg['persentase'];
        $nominalBagiHasil = round($dasarBersih * ($persen / 100.0), 2);
        
        $saved = $savedRows[$cfgId] ?? $savedRows[$cfg['nama_pihak']] ?? null;

        if ($saved) {
            $dibayar = (float) ($saved['nominal_dibayar'] ?? 0);
            $nominalBH = (float) ($saved['nominal_bagi_hasil'] ?? $nominalBagiHasil);
            $sisa = max(0.0, $nominalBH - $dibayar);
            $status = $sisa <= 0 ? 'Sudah Dibayar' : ($dibayar > 0 ? 'Dibayar Sebagian' : 'Belum Dibayar');

            $items[] = [
                'id' => (int) $saved['id'],
                'konfigurasi_id' => $cfgId,
                'nama_penerima' => $saved['nama_penerima'],
                'peran' => $saved['peran'],
                'dasar_pendapatan_label' => $saved['dasar_pendapatan_label'],
                'pemasukan_kotor' => (float) $saved['nominal_pemasukan_kotor'],
                'persen_operasional' => (float) $saved['persen_operasional'],
                'nominal_operasional' => (float) $saved['nominal_alokasi_operasional'],
                'dasar_bersih' => (float) $saved['nominal_dasar_bersih'],
                'persentase' => (float) $saved['persentase_bagi_hasil'],
                'nominal_bagi_hasil' => $nominalBH,
                'nominal_dibayar' => $dibayar,
                'sisa_kewajiban' => $sisa,
                'status_bayar' => $status,
                'status_persetujuan' => $saved['status_persetujuan'] ?? 'Disetujui',
                'is_saved' => true,
            ];
        } else {
            $items[] = [
                'id' => 0,
                'konfigurasi_id' => $cfgId,
                'nama_penerima' => $cfg['nama_pihak'],
                'peran' => $cfg['peran'],
                'dasar_pendapatan_label' => 'Penerimaan Internet Bersih (Setelah Op 5%)',
                'pemasukan_kotor' => $pemasukanInternet,
                'persen_operasional' => $alokasiPersenOp,
                'nominal_operasional' => $nominalOperasional,
                'dasar_bersih' => $dasarBersih,
                'persentase' => $persen,
                'nominal_bagi_hasil' => $nominalBagiHasil,
                'nominal_dibayar' => 0.0,
                'sisa_kewajiban' => $nominalBagiHasil,
                'status_bayar' => 'Belum Dibayar',
                'status_persetujuan' => 'Draft',
                'is_saved' => false,
            ];
        }
    }

    return [
        'pemasukan_kotor' => $pemasukanInternet,
        'alokasi_operasional' => $nominalOperasional,
        'dasar_bersih' => $dasarBersih,
        'items' => $items
    ];
}

/**
 * Menyimpan / Menetapkan Snapshot Perhitungan Bagi Hasil ke Database
 */
function salamSimpanPerhitunganBagiHasil(mysqli $koneksi, string $periodeAwal, string $periodeAkhir, ?string $adminNama = 'admin'): bool
{
    $calc = salamHitungBagiHasilPeriode($koneksi, $periodeAwal, $periodeAkhir);
    $ymAwal = substr($periodeAwal, 0, 7);
    $ymAkhir = substr($periodeAkhir, 0, 7);

    foreach ($calc['items'] as $item) {
        if ($item['id'] > 0) {
            // Update nominal dasar dan alokasi jika belum dikunci
            $stmt = $koneksi->prepare("UPDATE bagi_hasil_periode_salam SET 
                nominal_pemasukan_kotor = ?,
                nominal_alokasi_operasional = ?,
                nominal_dasar_bersih = ?,
                nominal_bagi_hasil = ?,
                sisa_kewajiban = GREATEST(0, ? - nominal_dibayar),
                status_bayar = CASE 
                    WHEN GREATEST(0, ? - nominal_dibayar) <= 0 THEN 'Sudah Dibayar' 
                    WHEN nominal_dibayar > 0 THEN 'Dibayar Sebagian' 
                    ELSE 'Belum Dibayar' 
                END
                WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param('ddddddi', 
                    $item['pemasukan_kotor'], 
                    $item['nominal_operasional'], 
                    $item['dasar_bersih'], 
                    $item['nominal_bagi_hasil'],
                    $item['nominal_bagi_hasil'],
                    $item['nominal_bagi_hasil'],
                    $item['id']
                );
                $stmt->execute();
                $stmt->close();
            }
        } else {
            // Insert baru
            $stmt = $koneksi->prepare("INSERT INTO bagi_hasil_periode_salam 
                (periode_awal, periode_akhir, konfigurasi_id, nama_penerima, peran, dasar_pendapatan_label, 
                 nominal_pemasukan_kotor, persen_operasional, nominal_alokasi_operasional, nominal_dasar_bersih, 
                 persentase_bagi_hasil, nominal_bagi_hasil, nominal_dibayar, sisa_kewajiban, status_bayar, status_persetujuan)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0.00, ?, 'Belum Dibayar', 'Disetujui')");
            if ($stmt) {
                $stmt->bind_param('ssisssddddddd', 
                    $ymAwal, 
                    $ymAkhir, 
                    $item['konfigurasi_id'], 
                    $item['nama_penerima'], 
                    $item['peran'], 
                    $item['dasar_pendapatan_label'],
                    $item['pemasukan_kotor'],
                    $item['persen_operasional'],
                    $item['nominal_operasional'],
                    $item['dasar_bersih'],
                    $item['persentase'],
                    $item['nominal_bagi_hasil'],
                    $item['nominal_bagi_hasil']
                );
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    return true;
}

/**
 * Mencatat Pembayaran Bagi Hasil
 */
function salamCatatPembayaranBagiHasil(
    mysqli $koneksi, 
    int $bagiHasilId, 
    float $nominal, 
    string $tanggalBayar, 
    string $metodeBayar = 'Kas Tunai', 
    string $catatan = '', 
    string $adminNama = 'admin',
    string $referensiBukti = '',
    ?string $buktiPembayaran = null
): array {
    if ($bagiHasilId <= 0 || $nominal <= 0) {
        return ['success' => false, 'message' => 'Nominal dan ID bagi hasil tidak valid.'];
    }

    $stmt = $koneksi->prepare("SELECT * FROM bagi_hasil_periode_salam WHERE id = ? FOR UPDATE");
    $stmt->bind_param('i', $bagiHasilId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return ['success' => false, 'message' => 'Data bagi hasil tidak ditemukan.'];
    }

    $sisa = (float) $row['sisa_kewajiban'];
    if ($nominal > $sisa) {
        return ['success' => false, 'message' => 'Nominal pembayaran melebihi sisa kewajiban (' . salamRupiah($sisa) . ').'];
    }

    $koneksi->begin_transaction();
    try {
        // 1. Simpan ke tabel pembayaran_bagi_hasil_salam
        $stmtPay = $koneksi->prepare("INSERT INTO pembayaran_bagi_hasil_salam 
            (bagi_hasil_id, tanggal_bayar, nominal_bayar, metode_bayar, referensi_bukti, bukti_pembayaran, catatan, admin_nama) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmtPay->bind_param('isdsssss', $bagiHasilId, $tanggalBayar, $nominal, $metodeBayar, $referensiBukti, $buktiPembayaran, $catatan, $adminNama);
        $stmtPay->execute();
        $pembayaranId = $koneksi->insert_id;
        $stmtPay->close();

        // 2. Update bagi_hasil_periode_salam
        $dibayarBaru = (float)$row['nominal_dibayar'] + $nominal;
        $sisaBaru = max(0.0, (float)$row['nominal_bagi_hasil'] - $dibayarBaru);
        $statusBaru = $sisaBaru <= 0 ? 'Sudah Dibayar' : 'Dibayar Sebagian';

        $stmtUp = $koneksi->prepare("UPDATE bagi_hasil_periode_salam SET 
            nominal_dibayar = ?, 
            sisa_kewajiban = ?, 
            status_bayar = ? 
            WHERE id = ?");
        $stmtUp->bind_param('ddsi', $dibayarBaru, $sisaBaru, $statusBaru, $bagiHasilId);
        $stmtUp->execute();
        $stmtUp->close();

        // 3. Catat otomatis ke transaksi_keuangan_salam sebagai pengeluaran kas aktual
        $ketKas = "Bagi hasil {$row['nama_penerima']} ({$row['peran']}) periode {$row['periode_awal']} s/d {$row['periode_akhir']}";
        if ($referensiBukti !== '') {
            $ketKas .= " - Ref: {$referensiBukti}";
        }
        if ($catatan !== '') {
            $ketKas .= " - {$catatan}";
        }
        $stmtKas = $koneksi->prepare("INSERT INTO transaksi_keuangan_salam 
            (tanggal, jenis, kategori, nominal, sumber_transaksi, referensi_id, pihak_terkait, keterangan, created_by)
            VALUES (?, 'pengeluaran', 'bagi_hasil_penarik', ?, 'bagi_hasil', ?, ?, ?, ?)");
        $refIdStr = (string) $pembayaranId;
        $stmtKas->bind_param('sdssss', $tanggalBayar, $nominal, $refIdStr, $row['nama_penerima'], $ketKas, $adminNama);
        $stmtKas->execute();
        $stmtKas->close();

        $koneksi->commit();
        return ['success' => true, 'message' => 'Pembayaran bagi hasil berhasil dicatat dan masuk ke arus kas pengeluaran.'];
    } catch (\Throwable $e) {
        $koneksi->rollback();
        return ['success' => false, 'message' => 'Gagal mencatat pembayaran: ' . $e->getMessage()];
    }
}

/**
 * Mengambil arsip seluruh pembayaran bagi hasil, tidak mengikuti filter periode laporan.
 */
function salamGetRiwayatPembayaranBagiHasil(mysqli $koneksi): array
{
    $rows = [];

    $sql = "SELECT p.*, p.metode_bayar AS metode_pembayaran, p.admin_nama AS dicatat_oleh,
                   b.nama_penerima, b.peran, b.periode_awal, b.periode_akhir, b.persentase_bagi_hasil
            FROM pembayaran_bagi_hasil_salam p
            LEFT JOIN bagi_hasil_periode_salam b ON b.id = p.bagi_hasil_id
            ORDER BY p.tanggal_bayar DESC, p.id DESC";
    
    $stmt = $koneksi->prepare($sql);
    if ($stmt) {
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            if (trim((string) ($r['referensi_bukti'] ?? '')) === ''
                && preg_match('/\[Ref:\s*([^\]]+)\]/i', (string) ($r['catatan'] ?? ''), $match)) {
                $r['referensi_bukti'] = trim($match[1]);
            }
            $rows[] = $r;
        }
        $stmt->close();
    }

    return $rows;
}

/**
 * Mengambil Daftar Transaksi Kas Lengkap untuk Tabel Jurnal
 */
function salamGetDaftarTransaksiKas(mysqli $koneksi, $arg1 = null, $arg2 = null, int $limit = 50, int $offset = 0): array
{
    if (is_array($arg1)) {
        $pAwal = $arg1['periode_awal'] ?? date('Y-m');
        $pAkhir = $arg1['periode_akhir'] ?? $pAwal;
        $tAwal = $arg1['tanggal_awal'] ?? null;
        $tAkhir = $arg1['tanggal_akhir'] ?? null;
        $limit = (int) ($arg1['limit'] ?? 50);
        $offset = (int) ($arg1['offset'] ?? 0);
    } else {
        $pAwal = (string) $arg1;
        $pAkhir = (string) $arg2;
        $tAwal = null;
        $tAkhir = null;
    }

    if ($tAwal && $tAkhir) {
        $tglAwal = $tAwal;
        $tglAkhir = $tAkhir;
    } else {
        [$tglAwal, $tglAkhir] = salamNormalisasiRentangTanggal($pAwal, $pAkhir);
    }

    $rows = [];
    $stmt = $koneksi->prepare("SELECT id, tanggal AS tanggal_transaksi, jenis AS jenis_transaksi, kategori, nominal, sumber_transaksi, referensi_id AS referensi_transaksi, pihak_terkait AS penerima_pembayar, keterangan, created_by 
        FROM transaksi_keuangan_salam 
        WHERE tanggal BETWEEN ? AND ? 
        ORDER BY tanggal DESC, id DESC 
        LIMIT ? OFFSET ?");
    if ($stmt) {
        $stmt->bind_param('ssii', $tglAwal, $tglAkhir, $limit, $offset);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        $stmt->close();
    }

    return $rows;
}

/**
 * Mencatat Transaksi Kas Manual (Pemasukan / Pengeluaran)
 */
function salamCatatTransaksiKas(mysqli $koneksi, array $data): int
{
    $tanggal = $data['tanggal_transaksi'] ?? $data['tanggal'] ?? date('Y-m-d');
    $jenis = $data['jenis_transaksi'] ?? $data['jenis'] ?? 'pemasukan';
    $kategori = $data['kategori'] ?? 'pemasukan_lain';
    $nominal = (float) ($data['nominal'] ?? 0);
    $sumber = $data['sumber_transaksi'] ?? $data['sumber'] ?? 'manual';
    $ref = $data['referensi_transaksi'] ?? $data['referensi_id'] ?? null;
    $pihak = $data['penerima_pembayar'] ?? $data['pihak_terkait'] ?? null;
    $ket = $data['keterangan'] ?? null;
    $createdBy = $data['created_by'] ?? 'admin';

    $stmt = $koneksi->prepare("INSERT INTO transaksi_keuangan_salam 
        (tanggal, jenis, kategori, nominal, sumber_transaksi, referensi_id, pihak_terkait, keterangan, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        throw new \Exception("Prepare statement gagal: " . $koneksi->error);
    }
    $stmt->bind_param('sssdsssss', $tanggal, $jenis, $kategori, $nominal, $sumber, $ref, $pihak, $ket, $createdBy);
    $stmt->execute();
    $insertId = $stmt->insert_id;
    $stmt->close();
    return $insertId;
}

/**
 * Menghapus Transaksi Kas Manual
 */
function salamHapusTransaksiKas(mysqli $koneksi, int $id): bool
{
    $stmt = $koneksi->prepare("DELETE FROM transaksi_keuangan_salam WHERE id = ?");
    if (!$stmt) return false;
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}
