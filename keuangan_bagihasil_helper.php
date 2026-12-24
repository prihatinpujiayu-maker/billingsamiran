<?php
/**
 * Helper Rekapitulasi Keuangan dan Bagi Hasil Internal
 * Sistem Billing SAMIRAN / UKOOMED
 */

require_once __DIR__ . '/db_samiran.php';
require_once __DIR__ . '/helpers_samiran.php';
require_once __DIR__ . '/tagihan_nominal_helper.php';

/** Kunci lintas-request untuk perubahan snapshot dan pembayaran bagi hasil. */
function salamAmbilKunciBagiHasil(mysqli $koneksi, int $timeoutDetik = 15): bool
{
    $stmt = $koneksi->prepare("SELECT GET_LOCK('billing_samiran_bagihasil', ?) AS terkunci");
    if (!$stmt) return false;
    $stmt->bind_param('i', $timeoutDetik);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int) ($row['terkunci'] ?? 0) === 1;
}

function salamLepasKunciBagiHasil(mysqli $koneksi): void
{
    $koneksi->query("SELECT RELEASE_LOCK('billing_samiran_bagihasil')");
}

/** Merekam satu versi snapshot sebagai jejak audit yang tidak ikut ditimpa. */
function salamCatatRiwayatSnapshotBagiHasil(
    mysqli $koneksi,
    string $periodeAwal,
    string $periodeAkhir,
    string $aksi,
    ?string $adminNama,
    array $detail
): void {
    $json = json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $stmt = $koneksi->prepare("INSERT INTO bagi_hasil_snapshot_riwayat_samiran
        (periode_awal, periode_akhir, aksi, admin_nama, detail_snapshot)
        VALUES (?, ?, ?, ?, ?)");
    if (!$stmt) throw new RuntimeException('Tabel riwayat snapshot belum tersedia. Jalankan migrasi database bagi hasil terbaru.');
    $stmt->bind_param('sssss', $periodeAwal, $periodeAkhir, $aksi, $adminNama, $json);
    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Riwayat perubahan snapshot gagal disimpan.');
    }
    $stmt->close();
}

function salamAdaPembayaranBagiHasilPeriode(mysqli $koneksi, string $periodeAwal, string $periodeAkhir): bool
{
    $stmt = $koneksi->prepare("SELECT 1
        FROM pembayaran_bagi_hasil_samiran p
        INNER JOIN bagi_hasil_periode_samiran b ON b.id = p.bagi_hasil_id
        WHERE b.periode_awal = ? AND b.periode_akhir = ?
        LIMIT 1");
    // Jika status pembayaran tidak bisa diverifikasi, perlakukan sebagai ada
    // pembayaran agar snapshot tidak terbuka secara keliru.
    if (!$stmt) return true;
    $stmt->bind_param('ss', $periodeAwal, $periodeAkhir);
    $stmt->execute();
    $ada = (bool) $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $ada;
}

function salamAmbilPembayaranDenganToken(mysqli $koneksi, string $requestToken): ?array
{
    $stmt = $koneksi->prepare("SELECT id, bagi_hasil_id, nominal_bayar
        FROM pembayaran_bagi_hasil_samiran WHERE request_token = ? LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param('s', $requestToken);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $row;
}

function salamGetRiwayatSnapshotBagiHasil(mysqli $koneksi, string $periodeAwal, string $periodeAkhir): array
{
    $riwayat = [];
    $stmt = $koneksi->prepare("SELECT id, aksi, admin_nama, detail_snapshot, created_at
        FROM bagi_hasil_snapshot_riwayat_samiran
        WHERE periode_awal = ? AND periode_akhir = ?
        ORDER BY id DESC");
    if (!$stmt) return $riwayat;
    $stmt->bind_param('ss', $periodeAwal, $periodeAkhir);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $detail = json_decode((string) ($row['detail_snapshot'] ?? ''), true);
        $row['detail_snapshot'] = is_array($detail) ? $detail : [];
        $riwayat[] = $row;
    }
    $stmt->close();
    return $riwayat;
}

function salamSnapshotSemuaDraft(array $rows): bool
{
    if (!$rows) return false;
    foreach ($rows as $row) {
        if (($row['status_persetujuan'] ?? '') !== 'Draft') return false;
    }
    return true;
}

function salamSnapshotMengandungPembayaran(array $rows): bool
{
    foreach ($rows as $row) {
        if ((float) ($row['nominal_dibayar'] ?? 0) > 0.0001
            || ($row['status_bayar'] ?? 'Belum Dibayar') !== 'Belum Dibayar') {
            return true;
        }
    }
    return false;
}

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
 * Menghitung Total Pemasukan Aktual dari Tagihan Internet berdasarkan tanggal penerimaan
 */
function salamGetPemasukanBillingPeriode(mysqli $koneksi, string $periodeAwal, string $periodeAkhir, string $filterMode = 'periode'): float
{
    // Setoran dan bagi hasil mengikuti pembayaran yang benar-benar diterima,
    // termasuk cicilan dan pembatalan; denominator hak memakai data billing yang sama.
    [$awal, $akhir] = salamNormalisasiRentangTanggal($periodeAwal, $periodeAkhir);
    $diskonSiap = salamDiskonTableReady($koneksi);
    $sql = salamSqlLaporanBilling(true, $diskonSiap);
    $stmt = $koneksi->prepare("SELECT COALESCE(SUM(q.nominal_dibayar),0) AS total FROM ($sql) q");
    $stmt->execute([$awal,$akhir,$awal,$akhir]);
    $total = (float) $stmt->get_result()->fetch_assoc()['total'];
    $stmt->close();
    return $total;
}

/**
 * Membuat rekap hak Admin Samiran dengan aturan yang sama untuk halaman dan export.
 * Pada filter bulan, hak dibulatkan per bulan lalu dijumlahkan seperti tabel halaman.
 * Pada filter tanggal bayar, hak dihitung dari total penerimaan di rentang tanggal.
 */
function salamGetRekapHakAdminSamiran(
    mysqli $koneksi,
    string $periodeAwal,
    string $periodeAkhir,
    string $filterMode = 'periode',
    ?string $tanggalAwal = null,
    ?string $tanggalAkhir = null
): array {
    $rekap = [
        'persentase' => 7.0,
        'mode' => $filterMode,
        'baris' => [],
        'total_penerimaan' => 0.0,
        'total_hak_admin' => 0.0,
    ];

    if ($filterMode === 'tanggal_bayar') {
        if ($tanggalAwal === null || $tanggalAkhir === null
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalAwal)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalAkhir)
            || $tanggalAwal > $tanggalAkhir) {
            return $rekap;
        }

        $penerimaan = salamGetPemasukanBillingPeriode($koneksi, $tanggalAwal, $tanggalAkhir, 'tanggal_bayar');
        $hakAdmin = round($penerimaan * ($rekap['persentase'] / 100));
        $rekap['baris'][] = [
            'jenis' => 'tanggal_bayar',
            'tanggal_awal' => $tanggalAwal,
            'tanggal_akhir' => $tanggalAkhir,
            'penerimaan' => $penerimaan,
            'hak_admin' => $hakAdmin,
        ];
        $rekap['total_penerimaan'] = $penerimaan;
        $rekap['total_hak_admin'] = $hakAdmin;
        return $rekap;
    }

    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodeAwal)
        || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periodeAkhir)
        || $periodeAwal > $periodeAkhir) {
        return $rekap;
    }

    $rekap['mode'] = 'periode';
    $bulan = new DateTimeImmutable($periodeAwal . '-01');
    $bulanAkhir = new DateTimeImmutable($periodeAkhir . '-01');
    while ($bulan <= $bulanAkhir) {
        $periode = $bulan->format('Y-m');
        $penerimaan = salamGetPemasukanBillingPeriode($koneksi, $periode, $periode, 'periode');
        $hakAdmin = round($penerimaan * ($rekap['persentase'] / 100));
        $rekap['baris'][] = [
            'jenis' => 'periode',
            'periode' => $periode,
            'penerimaan' => $penerimaan,
            'hak_admin' => $hakAdmin,
        ];
        $rekap['total_penerimaan'] += $penerimaan;
        $rekap['total_hak_admin'] += $hakAdmin;
        $bulan = $bulan->modify('+1 month');
    }

    return $rekap;
}

/**
 * Menghitung Total Pemasukan Aktual dari Biaya Instalasi yang Lunas
 */
function salamGetPemasukanInstalasiPeriode(mysqli $koneksi, string $periodeAwal, string $periodeAkhir): float
{
    [$tglAwal, $tglAkhir] = salamNormalisasiRentangTanggal($periodeAwal, $periodeAkhir);
    $total = 0.0;

    // Tanggal instalasi bukan bukti tanggal uang diterima. Baris lunas tanpa
    // tanggal bayar tidak dipetakan ke periode secara asumtif.
    $stmt = $koneksi->prepare("SELECT COALESCE(SUM(nominal), 0) total FROM biaya_instalasi_samiran
        WHERE status_bayar = 'Lunas'
          AND tanggal_bayar >= ?
          AND tanggal_bayar < DATE_ADD(?, INTERVAL 1 DAY)
          AND deleted_at IS NULL");

    if ($stmt) {
        $stmt->bind_param('ss', $tglAwal, $tglAkhir);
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
            'pemasukan_lain' => 0.0,
            'total' => 0.0
        ],
        'pengeluaran' => [
            'biaya_operasional' => 0.0,
            'tenaga_freelance' => 0.0,
            'bagi_hasil_penarik' => 0.0,
            'bagi_hasil_internal' => 0.0,
            'pengeluaran_lain' => 0.0,
            'total' => 0.0
        ]
    ];

    $stmt = $koneksi->prepare("SELECT jenis, kategori, SUM(nominal) as total
        FROM transaksi_keuangan_samiran
        WHERE tanggal >= ?
          AND tanggal < DATE_ADD(?, INTERVAL 1 DAY)
        GROUP BY jenis, kategori");

    if ($stmt) {
        $stmt->bind_param('ss', $tglAwal, $tglAkhir);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $j = $r['jenis'];
            $k = $r['kategori'];
            $nom = (float) $r['total'];
            if ($j === 'pemasukan' && in_array($k, ['wifi_koin', 'pemasukan_lain'], true)) {
                // Kategori WiFi Koin sudah tidak aktif; riwayatnya digabung ke
                // pemasukan operasional lainnya agar total kas tetap utuh.
                $result['pemasukan']['pemasukan_lain'] += $nom;
            } elseif (isset($result[$j][$k])) {
                $result[$j][$k] = $nom;
            } elseif ($j === 'pemasukan') {
                $result['pemasukan']['pemasukan_lain'] += $nom;
            } elseif ($j === 'pengeluaran') {
                $result['pengeluaran']['pengeluaran_lain'] += $nom;
            }
        }
        $stmt->close();
    }

    $result['pemasukan']['total'] = $result['pemasukan']['pemasukan_lain'];

    $result['pengeluaran']['total'] = array_sum([
        $result['pengeluaran']['biaya_operasional'],
        $result['pengeluaran']['tenaga_freelance'],
        $result['pengeluaran']['bagi_hasil_penarik'],
        $result['pengeluaran']['bagi_hasil_internal'],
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
    $setoranInstalasiKas = $transaksiKas['pemasukan']['setoran_instalasi'];
    $pemasukanInstalasi = $pemasukanInstalasiTable + $setoranInstalasiKas;
    $pemasukanLain = $transaksiKas['pemasukan']['pemasukan_lain'];

    $totalPemasukanAktual = $pemasukanInternet + $pemasukanInstalasi + $pemasukanLain;

    // 3. Pengeluaran Aktual
    $pengeluaranOperasional = $transaksiKas['pengeluaran']['biaya_operasional'];
    $pengeluaranFreelance = $transaksiKas['pengeluaran']['tenaga_freelance'];
    $pengeluaranBagiHasil = $transaksiKas['pengeluaran']['bagi_hasil_penarik']
        + $transaksiKas['pengeluaran']['bagi_hasil_internal'];
    $pengeluaranLain = $transaksiKas['pengeluaran']['pengeluaran_lain'];

    $totalPengeluaranAktual = $pengeluaranOperasional + $pengeluaranFreelance + $pengeluaranBagiHasil + $pengeluaranLain;

    // 4. Selisih pemasukan dan pengeluaran pada periode yang dipilih.
    $saldoKas = $totalPemasukanAktual - $totalPengeluaranAktual;

    // 5. Hak bagi hasil baru mengikuti ketentuan tetap Admin Samiran sebesar 7%.
    $configs = salamGetKonfigurasiBagiHasil($koneksi, true);
    if (!$configs) {
        // ID konfigurasi hanya dipakai sebagai referensi teknis snapshot lama.
        $configs = salamGetKonfigurasiBagiHasil($koneksi);
    }
    $alokasiPersenOp = salamGetAlokasiOperasionalPersen($configs);
    $alokasiAktif = salamHitungAlokasiBagiHasilAktif($pemasukanInternet, $alokasiPersenOp, $configs);
    $alokasiBiayaOperasional = $alokasiAktif['nominal_operasional'];
    $dasarBagiHasilBersih = $alokasiAktif['dasar_setelah_operasional'];

    // Ambil snapshot sebagai satu kesatuan. Nilai alokasi dan dasar yang sudah
    // disimpan tidak boleh dihitung ulang dari pemasukan/config terbaru.
    $ymAwal = substr($periodeAwal, 0, 7);
    $ymAkhir = substr($periodeAkhir, 0, 7);
    $stmtBH = $filterMode === 'tanggal_bayar' ? false : $koneksi->prepare("SELECT *
        FROM bagi_hasil_periode_samiran
        WHERE periode_awal = ? AND periode_akhir = ? AND status_persetujuan <> 'Dibatalkan'
        ORDER BY id ASC");

    $totalAlokasiBagiHasil = 0.0;
    $totalBagiHasilDibayar = 0.0;
    $totalBagiHasilBelumDibayar = 0.0;
    $snapshotTersimpan = false;
    $pemasukanKotorBagiHasil = $pemasukanInternet;

    if ($stmtBH) {
        $stmtBH->bind_param('ss', $ymAwal, $ymAkhir);
        $stmtBH->execute();
        $snapshotRows = $stmtBH->get_result()->fetch_all(MYSQLI_ASSOC);
        $adaPembayaranSnapshot = $snapshotRows
            ? (salamAdaPembayaranBagiHasilPeriode($koneksi, $ymAwal, $ymAkhir)
                || salamSnapshotMengandungPembayaran($snapshotRows))
            : false;
        $snapshotTersimpan = $snapshotRows
            && (!salamSnapshotSemuaDraft($snapshotRows) || $adaPembayaranSnapshot);
        if (!$snapshotTersimpan) $snapshotRows = [];
        if ($snapshotTersimpan) {
            // Satu baris snapshot menyimpan dasar bersama; total hak dan pembayaran
            // dijumlahkan dari seluruh penerima yang menjadi bagian snapshot itu.
            $snapshotDasar = $snapshotRows[0];
            $pemasukanKotorBagiHasil = (float) ($snapshotDasar['nominal_pemasukan_kotor'] ?? 0);
            $alokasiPersenOp = (float) ($snapshotDasar['persen_operasional'] ?? $alokasiPersenOp);
            $alokasiBiayaOperasional = (float) ($snapshotDasar['nominal_alokasi_operasional'] ?? 0);
            $dasarBagiHasilBersih = salamAmbilDasarSetelahOperasionalSnapshot(
                $snapshotRows,
                max(0.0, $pemasukanKotorBagiHasil - $alokasiBiayaOperasional)
            );
            foreach ($snapshotRows as $snapshotRow) {
                $totalAlokasiBagiHasil += (float) ($snapshotRow['nominal_bagi_hasil'] ?? 0);
                $totalBagiHasilDibayar += (float) ($snapshotRow['nominal_dibayar'] ?? 0);
                $totalBagiHasilBelumDibayar += (float) ($snapshotRow['sisa_kewajiban'] ?? 0);
            }
        }
        $stmtBH->close();
    }

    // Jika belum ada snapshot, hitung estimasi dari pemasukan dan konfigurasi aktif.
    if (!$snapshotTersimpan && $dasarBagiHasilBersih > 0) {
        foreach ($alokasiAktif['items'] as $item) {
            $totalAlokasiBagiHasil += (float) $item['nominal_bagi_hasil'];
        }
        $totalBagiHasilBelumDibayar = max(0.0, $totalAlokasiBagiHasil - $totalBagiHasilDibayar);
    }

    return [
        'pemasukan' => [
            'internet' => $pemasukanInternet,
            'instalasi' => $pemasukanInstalasi,
            'instalasi_pelanggan_tercatat' => $pemasukanInstalasiTable,
            'setoran_instalasi_kas' => $setoranInstalasiKas,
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
        // Rumus PIC Excel: ambil pengeluaran aktual dari jurnal masing-masing satu kali;
        // alokasi bagi hasil dan operasional hasil perhitungan di atas tidak dikurangkan lagi.
        'total_penyetoran_excel' => $pemasukanInternet
            + $setoranInstalasiKas
            - $transaksiKas['pengeluaran']['bagi_hasil_penarik']
            - $pengeluaranOperasional
            - $pengeluaranFreelance,
        'bagi_hasil' => [
            'pemasukan_kotor' => $pemasukanKotorBagiHasil,
            'alokasi_operasional_persen' => $alokasiPersenOp,
            'alokasi_operasional_nominal' => $alokasiBiayaOperasional,
            'dasar_pendapatan_bersih' => $dasarBagiHasilBersih,
            'total_alokasi' => $totalAlokasiBagiHasil,
            'total_dibayar' => $totalBagiHasilDibayar,
            'total_belum_dibayar' => $totalBagiHasilBelumDibayar,
            'snapshot_tersimpan' => $snapshotTersimpan,
        ]
    ];
}

/**
 * Mengambil Daftar Konfigurasi Bagi Hasil Aktif
 */
function salamGetKonfigurasiBagiHasil(mysqli $koneksi, bool $aktifSaja = false): array
{
    $rows = [];
    $whereAktif = $aktifSaja ? " WHERE status = 'aktif'" : '';
    $res = $koneksi->query("SELECT * FROM konfigurasi_bagi_hasil_samiran{$whereAktif} ORDER BY id ASC");
    if ($res instanceof mysqli_result) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
    }
    return $rows;
}

/** Persentase bagi hasil internal yang sudah ditetapkan untuk Admin Samiran. */
const SALAM_BAGI_HASIL_ADMIN_PERSENTASE = 7.0;

/** Ketentuan baru tidak memotong alokasi operasional sebelum menghitung 7%. */
function salamGetAlokasiOperasionalPersen(array $configs): float
{
    return 0.0;
}

/**
 * Hak Admin Samiran selalu 7% dari penerimaan tagihan internet aktual.
 * Parameter konfigurasi dipakai hanya untuk mempertahankan ID teknis snapshot lama;
 * nama penerima, dasar, dan persentase tidak lagi dapat diatur dari aplikasi.
 */
function salamHitungAlokasiBagiHasilAktif(float $pemasukanKotor, float $persenOperasional, array $configs): array
{
    $pemasukanKotor = max(0.0, $pemasukanKotor);
    $konfigurasiId = 0;
    $fallbackId = 0;
    foreach ($configs as $cfg) {
        $id = (int) ($cfg['id'] ?? 0);
        if ($id <= 0) continue;
        if (!$fallbackId) $fallbackId = $id;
        $identitas = strtolower(trim((string) ($cfg['peran'] ?? '') . ' ' . (string) ($cfg['nama_pihak'] ?? '')));
        if (strpos($identitas, 'pengelola') !== false || strpos($identitas, 'admin samiran') !== false) {
            $konfigurasiId = $id;
            break;
        }
    }
    $konfigurasiId = $konfigurasiId ?: $fallbackId;
    $nominalTetap = round($pemasukanKotor * (SALAM_BAGI_HASIL_ADMIN_PERSENTASE / 100.0), 2);
    $dasarSetelahOperasional = $pemasukanKotor;
    $nominalOperasional = 0.0;
    $items = [[
        'id' => $konfigurasiId,
        'nama_penerima' => 'Admin Samiran',
        'peran' => 'Pengelola SAMIRAN',
        'dasar_pendapatan_label' => 'Penerimaan Tagihan Internet',
        'pemasukan_kotor' => $pemasukanKotor,
        'persen_operasional' => 0.0,
        'nominal_operasional' => 0.0,
        'dasar_bersih' => $dasarSetelahOperasional,
        'persentase' => SALAM_BAGI_HASIL_ADMIN_PERSENTASE,
        'nominal_bagi_hasil' => $nominalTetap,
    ]];

    return [
        'nominal_operasional' => $nominalOperasional,
        'dasar_setelah_operasional' => $dasarSetelahOperasional,
        'total_bagi_hasil_penarik' => 0.0,
        'sisa_setelah_penarik' => max(0.0, round($dasarSetelahOperasional - $nominalTetap, 2)),
        'items' => $items,
    ];
}

function salamAdalahPeranPenarikBagiHasil(string $peran): bool
{
    $peran = strtolower(trim($peran));
    return strpos($peran, 'penarik') !== false || strpos($peran, 'kolektor') !== false;
}

/** Mengambil dasar setelah operasional yang sudah tercatat pada snapshot periode. */
function salamAmbilDasarSetelahOperasionalSnapshot(array $snapshotRows, float $fallback): float
{
    foreach ($snapshotRows as $row) {
        if (!salamAdalahPeranPenarikBagiHasil((string) ($row['peran'] ?? ''))) {
            return (float) ($row['nominal_dasar_bersih'] ?? $fallback);
        }
    }
    return $fallback;
}

/** Mengembalikan snapshot yang rentangnya beririsan dengan periode yang dipilih. */
function salamCariSnapshotBagiHasilTumpangTindih(mysqli $koneksi, string $periodeAwal, string $periodeAkhir): ?array
{
    $ymAwal = substr($periodeAwal, 0, 7);
    $ymAkhir = substr($periodeAkhir, 0, 7);
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ymAwal)
        || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ymAkhir)
        || strcmp($ymAwal, $ymAkhir) > 0) {
        return null;
    }

    $stmt = $koneksi->prepare("SELECT id, periode_awal, periode_akhir
        FROM bagi_hasil_periode_samiran
        WHERE periode_awal <= ? AND periode_akhir >= ? AND status_persetujuan <> 'Dibatalkan'
        ORDER BY periode_awal ASC, periode_akhir ASC, id ASC LIMIT 1");
    if (!$stmt) return null;
    $stmt->bind_param('ss', $ymAkhir, $ymAwal);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $row;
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

    $configs = salamGetKonfigurasiBagiHasil($koneksi, true);
    if (!$configs) {
        // ID konfigurasi hanya dipakai sebagai referensi teknis snapshot lama.
        $configs = salamGetKonfigurasiBagiHasil($koneksi);
    }
    $alokasiPersenOp = salamGetAlokasiOperasionalPersen($configs);
    $alokasiAktif = salamHitungAlokasiBagiHasilAktif($pemasukanInternet, $alokasiPersenOp, $configs);
    $nominalOperasional = $alokasiAktif['nominal_operasional'];
    $dasarBersih = $alokasiAktif['dasar_setelah_operasional'];

    // Perhitungan menurut tanggal pembayaran hanya bersifat analitik. Snapshot
    // disimpan per periode tagihan, sehingga tidak boleh dicampur ke mode tanggal.
    $savedRows = [];
    $allPeriodRows = [];
    $snapshotOverlap = null;
    $snapshotHasPayment = false;
    if ($filterMode === 'periode') {
        $snapshotOverlap = salamCariSnapshotBagiHasilTumpangTindih($koneksi, $periodeAwal, $periodeAkhir);
    }
    $stmt = $filterMode === 'tanggal_bayar' ? false : $koneksi->prepare("SELECT * FROM bagi_hasil_periode_samiran
        WHERE periode_awal = ? AND periode_akhir = ? AND status_persetujuan <> 'Dibatalkan' ORDER BY id ASC");
    if ($stmt) {
        $stmt->bind_param('ss', $ymAwal, $ymAkhir);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $allPeriodRows[] = $r;
        }
        $stmt->close();
    }

    $snapshotHasPayment = $allPeriodRows
        ? (salamAdaPembayaranBagiHasilPeriode($koneksi, $ymAwal, $ymAkhir)
            || salamSnapshotMengandungPembayaran($allPeriodRows))
        : false;
    $snapshotIsDraft = salamSnapshotSemuaDraft($allPeriodRows) && !$snapshotHasPayment;
    if ($allPeriodRows && !$snapshotIsDraft) {
        $savedRows = $allPeriodRows;
    }

    // Jika periode sudah disimpan, ringkasan dan rincian sama-sama memakai
    // angka kotor/dasar/persen dari baris snapshot pertama yang tersimpan.
    $pemasukanKotorBagiHasil = $pemasukanInternet;
    if ($savedRows) {
        $snapshotDasar = $savedRows[0];
        $pemasukanKotorBagiHasil = (float) ($snapshotDasar['nominal_pemasukan_kotor'] ?? 0);
        $alokasiPersenOp = (float) ($snapshotDasar['persen_operasional'] ?? $alokasiPersenOp);
        $nominalOperasional = (float) ($snapshotDasar['nominal_alokasi_operasional'] ?? 0);
        $dasarBersih = salamAmbilDasarSetelahOperasionalSnapshot(
            $savedRows,
            max(0.0, $pemasukanKotorBagiHasil - $nominalOperasional)
        );
    }

    $items = [];

    if ($savedRows) {
        // Snapshot adalah arsip historis mandiri. Tampilkan semua penerima dari
        // snapshot walaupun konfigurasi penerima kini nonaktif atau berubah.
        foreach ($savedRows as $saved) {
            $dibayar = (float) ($saved['nominal_dibayar'] ?? 0);
            $nominalBH = (float) ($saved['nominal_bagi_hasil'] ?? 0);
            $sisa = max(0.0, $nominalBH - $dibayar);
            $items[] = [
                'id' => (int) $saved['id'],
                'konfigurasi_id' => (int) ($saved['konfigurasi_id'] ?? 0),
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
                'status_bayar' => $sisa <= 0 ? 'Sudah Dibayar' : ($dibayar > 0 ? 'Dibayar Sebagian' : 'Belum Dibayar'),
                'status_persetujuan' => $saved['status_persetujuan'] ?? 'Disetujui',
                'is_saved' => true,
            ];
        }
    } else foreach ($alokasiAktif['items'] as $alokasiItem) {
        $items[] = [
            'id' => 0,
            'konfigurasi_id' => $alokasiItem['id'],
            'nama_penerima' => $alokasiItem['nama_penerima'],
            'peran' => $alokasiItem['peran'],
            'dasar_pendapatan_label' => $alokasiItem['dasar_pendapatan_label'],
            'pemasukan_kotor' => $alokasiItem['pemasukan_kotor'],
            'persen_operasional' => $alokasiItem['persen_operasional'],
            'nominal_operasional' => $alokasiItem['nominal_operasional'],
            'dasar_bersih' => $alokasiItem['dasar_bersih'],
            'persentase' => $alokasiItem['persentase'],
            'nominal_bagi_hasil' => $alokasiItem['nominal_bagi_hasil'],
            'nominal_dibayar' => 0.0,
            'sisa_kewajiban' => $alokasiItem['nominal_bagi_hasil'],
            'status_bayar' => 'Belum Dibayar',
            'status_persetujuan' => 'Draft',
            'is_saved' => false,
        ];
    }

    return [
        'pemasukan_kotor' => $pemasukanKotorBagiHasil,
        'persen_operasional' => $alokasiPersenOp,
        'alokasi_operasional' => $nominalOperasional,
        'dasar_bersih' => $dasarBersih,
        'items' => $items,
        'snapshot_tersimpan' => count($savedRows) > 0,
        'snapshot_draft' => $snapshotIsDraft,
        'snapshot_ada' => count($allPeriodRows) > 0,
        'snapshot_has_payment' => $snapshotHasPayment,
        'snapshot_conflict' => $snapshotOverlap !== null && !$allPeriodRows,
        'snapshot_conflict_period' => $snapshotOverlap,
    ];
}

/**
 * Menyimpan / Menetapkan Snapshot Perhitungan Bagi Hasil ke Database
 */
function salamSimpanPerhitunganBagiHasil(mysqli $koneksi, string $periodeAwal, string $periodeAkhir, ?string $adminNama = 'admin'): bool
{
    $ymAwal = substr($periodeAwal, 0, 7);
    $ymAkhir = substr($periodeAkhir, 0, 7);
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ymAwal)
        || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ymAkhir)
        || strcmp($ymAwal, $ymAkhir) > 0) {
        return false;
    }

    if (!salamAmbilKunciBagiHasil($koneksi)) return false;
    $transaksiAktif = false;
    try {
        if (!$koneksi->begin_transaction()) {
            throw new RuntimeException('Transaksi penyimpanan snapshot tidak dapat dimulai.');
        }
        $transaksiAktif = true;

        // Periksa seluruh rentang dan kunci barisnya agar snapshot bertumpuk
        // tetap ditolak, termasuk ketika dua request berjalan berdekatan.
        $stmtExisting = $koneksi->prepare("SELECT * FROM bagi_hasil_periode_samiran
            WHERE periode_awal <= ? AND periode_akhir >= ? AND status_persetujuan <> 'Dibatalkan'
            ORDER BY id ASC FOR UPDATE");
        if (!$stmtExisting) {
            throw new \RuntimeException('Gagal memeriksa snapshot periode.');
        }
        $stmtExisting->bind_param('ss', $ymAkhir, $ymAwal);
        $stmtExisting->execute();
        $overlapRows = $stmtExisting->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtExisting->close();

        $exactRows = [];
        foreach ($overlapRows as $row) {
            if ($row['periode_awal'] === $ymAwal && $row['periode_akhir'] === $ymAkhir) {
                $exactRows[] = $row;
            } else {
                throw new RuntimeException('Rentang periode beririsan dengan snapshot lain.');
            }
        }

        if ($exactRows && !salamSnapshotSemuaDraft($exactRows)) {
            throw new RuntimeException('Snapshot periode sudah terkunci. Buka kembali snapshot sebelum menyimpan ulang.');
        }
        if ($exactRows && (salamAdaPembayaranBagiHasilPeriode($koneksi, $ymAwal, $ymAkhir)
            || salamSnapshotMengandungPembayaran($exactRows))) {
            throw new RuntimeException('Snapshot tidak dapat disimpan ulang karena sudah memiliki transaksi pembayaran.');
        }

        $calc = salamHitungBagiHasilPeriode($koneksi, $periodeAwal, $periodeAkhir);
        if (empty($calc['items'])) {
            throw new RuntimeException('Tidak ada rincian penerima untuk disimpan pada periode ini.');
        }

        $snapshotBaru = array_map(static function (array $item): array {
            return [
                'konfigurasi_id' => (int) $item['konfigurasi_id'],
                'nama_penerima' => (string) $item['nama_penerima'],
                'peran' => (string) $item['peran'],
                'dasar_pendapatan_label' => (string) $item['dasar_pendapatan_label'],
                'nominal_pemasukan_kotor' => (float) $item['pemasukan_kotor'],
                'persen_operasional' => (float) $item['persen_operasional'],
                'nominal_alokasi_operasional' => (float) $item['nominal_operasional'],
                'nominal_dasar_bersih' => (float) $item['dasar_bersih'],
                'persentase_bagi_hasil' => (float) $item['persentase'],
                'nominal_bagi_hasil' => (float) $item['nominal_bagi_hasil'],
            ];
        }, $calc['items']);

        salamCatatRiwayatSnapshotBagiHasil(
            $koneksi,
            $ymAwal,
            $ymAkhir,
            $exactRows ? 'DIKUNCI_ULANG' : 'DIKUNCI',
            $adminNama,
            $exactRows
                ? ['snapshot_sebelumnya_draft' => $exactRows, 'snapshot_baru' => $snapshotBaru]
                : ['snapshot_baru' => $snapshotBaru]
        );

        if ($exactRows) {
            $stmtDelete = $koneksi->prepare("DELETE FROM bagi_hasil_periode_samiran
                WHERE periode_awal = ? AND periode_akhir = ? AND status_persetujuan = 'Draft'");
            if (!$stmtDelete) throw new RuntimeException('Gagal menyiapkan pembaruan snapshot draft.');
            $stmtDelete->bind_param('ss', $ymAwal, $ymAkhir);
            if (!$stmtDelete->execute()) {
                $stmtDelete->close();
                throw new RuntimeException('Snapshot draft gagal diperbarui.');
            }
            $stmtDelete->close();
        }

        foreach ($calc['items'] as $item) {
            $stmt = $koneksi->prepare("INSERT INTO bagi_hasil_periode_samiran
                (periode_awal, periode_akhir, konfigurasi_id, nama_penerima, peran, dasar_pendapatan_label,
                 nominal_pemasukan_kotor, persen_operasional, nominal_alokasi_operasional, nominal_dasar_bersih,
                 persentase_bagi_hasil, nominal_bagi_hasil, nominal_dibayar, sisa_kewajiban, status_bayar, status_persetujuan)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0.00, ?, 'Belum Dibayar', 'Disetujui')");
            if (!$stmt) {
                throw new \RuntimeException('Gagal menyiapkan penyimpanan snapshot.');
            }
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
            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('Rincian snapshot gagal disimpan.');
            }
            $stmt->close();
        }

        if (!$koneksi->commit()) throw new RuntimeException('Snapshot gagal dikunci.');
        $transaksiAktif = false;
        return true;
    } catch (\Throwable $e) {
        return false;
    } finally {
        if ($transaksiAktif) $koneksi->rollback();
        salamLepasKunciBagiHasil($koneksi);
    }
}

/** Membuka snapshot menjadi Draft, hanya jika belum ada pembayaran penerima. */
function salamBukaKembaliSnapshotBagiHasil(
    mysqli $koneksi,
    string $periodeAwal,
    string $periodeAkhir,
    ?string $adminNama = 'admin'
): array {
    $ymAwal = substr($periodeAwal, 0, 7);
    $ymAkhir = substr($periodeAkhir, 0, 7);
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ymAwal)
        || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ymAkhir)
        || strcmp($ymAwal, $ymAkhir) > 0) {
        return ['success' => false, 'message' => 'Rentang periode tidak valid.'];
    }
    if (!salamAmbilKunciBagiHasil($koneksi)) {
        return ['success' => false, 'message' => 'Proses bagi hasil sedang berlangsung. Coba kembali beberapa saat lagi.'];
    }

    $transaksiAktif = false;
    try {
        if (!$koneksi->begin_transaction()) throw new RuntimeException('Transaksi pembukaan snapshot tidak dapat dimulai.');
        $transaksiAktif = true;
        $stmt = $koneksi->prepare("SELECT * FROM bagi_hasil_periode_samiran
            WHERE periode_awal = ? AND periode_akhir = ? AND status_persetujuan <> 'Dibatalkan'
            ORDER BY id ASC FOR UPDATE");
        if (!$stmt) throw new RuntimeException('Gagal memeriksa snapshot periode.');
        $stmt->bind_param('ss', $ymAwal, $ymAkhir);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (!$rows) {
            return ['success' => false, 'message' => 'Snapshot untuk periode ini tidak ditemukan.'];
        }
        if (salamSnapshotSemuaDraft($rows)) {
            return ['success' => false, 'message' => 'Snapshot periode ini sudah berstatus Draft.'];
        }
        if (salamAdaPembayaranBagiHasilPeriode($koneksi, $ymAwal, $ymAkhir)
            || salamSnapshotMengandungPembayaran($rows)) {
            return ['success' => false, 'message' => 'Snapshot tidak dapat dibuka kembali karena sudah ada transaksi pembayaran bagi hasil.'];
        }

        salamCatatRiwayatSnapshotBagiHasil(
            $koneksi,
            $ymAwal,
            $ymAkhir,
            'DIBUKA_KEMBALI',
            $adminNama,
            ['snapshot_sebelum_dibuka' => $rows]
        );
        $stmtUpdate = $koneksi->prepare("UPDATE bagi_hasil_periode_samiran
            SET status_persetujuan = 'Draft'
            WHERE periode_awal = ? AND periode_akhir = ? AND status_persetujuan <> 'Dibatalkan'");
        if (!$stmtUpdate) throw new RuntimeException('Gagal menyiapkan perubahan status snapshot.');
        $stmtUpdate->bind_param('ss', $ymAwal, $ymAkhir);
        if (!$stmtUpdate->execute()) {
            $stmtUpdate->close();
            throw new RuntimeException('Snapshot gagal dikembalikan ke Draft.');
        }
        $stmtUpdate->close();
        if (!$koneksi->commit()) throw new RuntimeException('Perubahan snapshot gagal disimpan.');
        $transaksiAktif = false;
        return ['success' => true, 'message' => 'Snapshot dibuka kembali. Perhitungan periode ini sekarang mengikuti konfigurasi terbaru.'];
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Gagal membuka kembali snapshot: ' . $e->getMessage()];
    } finally {
        if ($transaksiAktif) $koneksi->rollback();
        salamLepasKunciBagiHasil($koneksi);
    }
}

/** Membatalkan seluruh baris Draft tanpa pembayaran dan menyimpan detailnya ke audit. */
function salamBatalkanDraftSnapshotBagiHasil(
    mysqli $koneksi,
    string $periodeAwal,
    string $periodeAkhir,
    ?string $adminNama = 'admin'
): array {
    $ymAwal = substr($periodeAwal, 0, 7);
    $ymAkhir = substr($periodeAkhir, 0, 7);
    if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ymAwal)
        || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ymAkhir)
        || strcmp($ymAwal, $ymAkhir) > 0) {
        return ['success' => false, 'message' => 'Rentang periode tidak valid.'];
    }
    if (!salamAmbilKunciBagiHasil($koneksi)) {
        return ['success' => false, 'message' => 'Proses bagi hasil sedang berlangsung. Coba kembali beberapa saat lagi.'];
    }

    $transaksiAktif = false;
    try {
        if (!$koneksi->begin_transaction()) throw new RuntimeException('Transaksi pembatalan Draft tidak dapat dimulai.');
        $transaksiAktif = true;
        $stmt = $koneksi->prepare("SELECT * FROM bagi_hasil_periode_samiran
            WHERE periode_awal = ? AND periode_akhir = ? AND status_persetujuan <> 'Dibatalkan'
            ORDER BY id ASC FOR UPDATE");
        if (!$stmt) throw new RuntimeException('Gagal memeriksa Draft Snapshot.');
        $stmt->bind_param('ss', $ymAwal, $ymAkhir);
        if (!$stmt->execute()) throw new RuntimeException('Gagal membaca Draft Snapshot.');
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (!$rows) {
            return ['success' => false, 'message' => 'Draft Snapshot untuk periode ini tidak ditemukan.'];
        }
        if (salamAdaPembayaranBagiHasilPeriode($koneksi, $ymAwal, $ymAkhir)
            || salamSnapshotMengandungPembayaran($rows)) {
            return ['success' => false, 'message' => 'Snapshot tidak dapat dibatalkan karena memiliki transaksi pembayaran bagi hasil.'];
        }
        if (!salamSnapshotSemuaDraft($rows)) {
            return ['success' => false, 'message' => 'Hanya Snapshot berstatus Draft yang dapat dibatalkan.'];
        }

        salamCatatRiwayatSnapshotBagiHasil(
            $koneksi,
            $ymAwal,
            $ymAkhir,
            'DRAFT_DIBATALKAN',
            $adminNama,
            [
                'periode_awal' => $ymAwal,
                'periode_akhir' => $ymAkhir,
                'snapshot_sebelum_dibatalkan' => $rows,
            ]
        );

        $stmtUpdate = $koneksi->prepare("UPDATE bagi_hasil_periode_samiran
            SET status_persetujuan = 'Dibatalkan'
            WHERE periode_awal = ? AND periode_akhir = ? AND status_persetujuan = 'Draft'");
        if (!$stmtUpdate) throw new RuntimeException('Gagal menyiapkan pembatalan Draft Snapshot.');
        $stmtUpdate->bind_param('ss', $ymAwal, $ymAkhir);
        if (!$stmtUpdate->execute() || $stmtUpdate->affected_rows !== count($rows)) {
            $stmtUpdate->close();
            throw new RuntimeException('Seluruh baris Draft Snapshot tidak berhasil dibatalkan.');
        }
        $stmtUpdate->close();

        if (!$koneksi->commit()) throw new RuntimeException('Pembatalan Draft Snapshot gagal disimpan.');
        $transaksiAktif = false;
        return ['success' => true, 'message' => 'Draft Snapshot dibatalkan. Rentang periode kini dapat digunakan untuk Snapshot baru.'];
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Gagal membatalkan Draft Snapshot: ' . $e->getMessage()];
    } finally {
        if ($transaksiAktif) $koneksi->rollback();
        salamLepasKunciBagiHasil($koneksi);
    }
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
    ?string $buktiPembayaran = null,
    string $requestToken = ''
): array {
    if ($bagiHasilId <= 0 || $nominal <= 0) {
        return ['success' => false, 'message' => 'Nominal dan ID bagi hasil tidak valid.'];
    }
    if (!preg_match('/^[A-Za-z0-9._:-]{16,80}$/', $requestToken)) {
        return ['success' => false, 'message' => 'Token pencatatan pembayaran tidak valid. Muat ulang formulir pembayaran.'];
    }
    if (!salamAmbilKunciBagiHasil($koneksi)) {
        return ['success' => false, 'message' => 'Proses bagi hasil sedang berlangsung. Coba kembali beberapa saat lagi.'];
    }

    $transaksiAktif = false;
    try {
        if (!$koneksi->begin_transaction()) throw new RuntimeException('Transaksi pembayaran tidak dapat dimulai.');
        $transaksiAktif = true;

        // Request yang diulang karena koneksi terputus akan mengembalikan hasil
        // pembayaran pertama tanpa membuat baris pembayaran atau kas baru.
        $pembayaranTerdahulu = salamAmbilPembayaranDenganToken($koneksi, $requestToken);
        if ($pembayaranTerdahulu) {
            $koneksi->rollback();
            $transaksiAktif = false;
            return [
                'success' => true,
                'idempotent' => true,
                'pembayaran_id' => (int) $pembayaranTerdahulu['id'],
                'message' => 'Pembayaran ini sudah tercatat sebelumnya.'
            ];
        }

        // Kunci baris hak bagi hasil sampai riwayat pembayaran, sisa kewajiban,
        // dan transaksi kas selesai dicatat secara atomik.
        $stmt = $koneksi->prepare("SELECT * FROM bagi_hasil_periode_samiran WHERE id = ? FOR UPDATE");
        if (!$stmt) throw new RuntimeException('Gagal mengunci data bagi hasil.');
        $stmt->bind_param('i', $bagiHasilId);
        if (!$stmt->execute()) throw new RuntimeException('Gagal membaca data bagi hasil.');
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return ['success' => false, 'message' => 'Data bagi hasil tidak ditemukan.'];
        }
        if (($row['status_persetujuan'] ?? '') === 'Draft') {
            return ['success' => false, 'message' => 'Snapshot masih Draft. Kunci kembali snapshot sebelum mencatat pembayaran.'];
        }
        if (($row['status_persetujuan'] ?? '') === 'Dibatalkan') {
            return ['success' => false, 'message' => 'Snapshot sudah dibatalkan dan tidak dapat menerima pembayaran.'];
        }

        $sisa = (float) $row['sisa_kewajiban'];
        if ($nominal > $sisa + 0.001) {
            return ['success' => false, 'message' => 'Nominal pembayaran melebihi sisa kewajiban (' . salamRupiah($sisa) . ').'];
        }

        // 1. Simpan ke tabel pembayaran_bagi_hasil_samiran
        $stmtPay = $koneksi->prepare("INSERT INTO pembayaran_bagi_hasil_samiran
            (bagi_hasil_id, tanggal_bayar, nominal_bayar, metode_bayar, referensi_bukti, bukti_pembayaran, catatan, admin_nama, request_token)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmtPay) throw new RuntimeException('Gagal menyiapkan pencatatan pembayaran.');
        $stmtPay->bind_param('isdssssss', $bagiHasilId, $tanggalBayar, $nominal, $metodeBayar, $referensiBukti, $buktiPembayaran, $catatan, $adminNama, $requestToken);
        if (!$stmtPay->execute()) throw new RuntimeException('Pembayaran gagal disimpan.');
        $pembayaranId = $koneksi->insert_id;
        $stmtPay->close();

        // 2. Update bagi_hasil_periode_samiran
        $dibayarBaru = (float)$row['nominal_dibayar'] + $nominal;
        $sisaBaru = max(0.0, (float)$row['nominal_bagi_hasil'] - $dibayarBaru);
        $statusBaru = $sisaBaru <= 0 ? 'Sudah Dibayar' : 'Dibayar Sebagian';

        $stmtUp = $koneksi->prepare("UPDATE bagi_hasil_periode_samiran SET
            nominal_dibayar = ?,
            sisa_kewajiban = ?,
            status_bayar = ?
            WHERE id = ?");
        if (!$stmtUp) throw new RuntimeException('Gagal memperbarui sisa kewajiban.');
        $stmtUp->bind_param('ddsi', $dibayarBaru, $sisaBaru, $statusBaru, $bagiHasilId);
        if (!$stmtUp->execute()) throw new RuntimeException('Sisa kewajiban gagal diperbarui.');
        $stmtUp->close();

        // 3. Catat otomatis ke transaksi_keuangan_samiran sebagai pengeluaran tercatat.
        $ketKas = "Bagi hasil {$row['nama_penerima']} ({$row['peran']}) periode {$row['periode_awal']} s/d {$row['periode_akhir']}";
        if ($referensiBukti !== '') {
            $ketKas .= " - Ref: {$referensiBukti}";
        }
        if ($catatan !== '') {
            $ketKas .= " - {$catatan}";
        }
        $peranPenerima = strtolower((string) ($row['peran'] ?? ''));
        $kategoriBagiHasil = (str_contains($peranPenerima, 'penarik') || str_contains($peranPenerima, 'kolektor'))
            ? 'bagi_hasil_penarik'
            : 'bagi_hasil_internal';
        $stmtKas = $koneksi->prepare("INSERT INTO transaksi_keuangan_samiran
            (tanggal, jenis, kategori, nominal, sumber_transaksi, referensi_id, pihak_terkait, keterangan, created_by)
            VALUES (?, 'pengeluaran', ?, ?, 'bagi_hasil', ?, ?, ?, ?)");
        if (!$stmtKas) throw new RuntimeException('Gagal menyiapkan transaksi kas pembayaran.');
        $refIdStr = (string) $pembayaranId;
        $stmtKas->bind_param('ssdssss', $tanggalBayar, $kategoriBagiHasil, $nominal, $refIdStr, $row['nama_penerima'], $ketKas, $adminNama);
        if (!$stmtKas->execute()) throw new RuntimeException('Transaksi kas gagal dicatat.');
        $stmtKas->close();

        if (!$koneksi->commit()) throw new RuntimeException('Pembayaran gagal diselesaikan.');
        $transaksiAktif = false;
        return ['success' => true, 'pembayaran_id' => (int) $pembayaranId, 'message' => 'Pembayaran bagi hasil berhasil dicatat dan masuk ke catatan pengeluaran.'];
    } catch (\Throwable $e) {
        return ['success' => false, 'message' => 'Gagal mencatat pembayaran: ' . $e->getMessage()];
    } finally {
        if ($transaksiAktif) $koneksi->rollback();
        salamLepasKunciBagiHasil($koneksi);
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
            FROM pembayaran_bagi_hasil_samiran p
            LEFT JOIN bagi_hasil_periode_samiran b ON b.id = p.bagi_hasil_id
            ORDER BY p.tanggal_bayar ASC, p.id ASC";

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
        FROM transaksi_keuangan_samiran
        WHERE tanggal >= ?
          AND tanggal < DATE_ADD(?, INTERVAL 1 DAY)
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

    // Pembayaran bagi hasil dari tombol "Bayar" sudah tercatat otomatis.
    // Tolak input manual yang cocok persis dengan jurnal otomatis agar satu
    // pencairan tidak masuk dua kali ke ringkasan pengeluaran.
    if ($jenis === 'pengeluaran'
        && in_array($kategori, ['bagi_hasil_penarik', 'bagi_hasil_internal'], true)
        && trim((string) $pihak) !== '') {
        $stmtDuplikat = $koneksi->prepare("SELECT id
            FROM transaksi_keuangan_samiran
            WHERE tanggal = ?
              AND jenis = 'pengeluaran'
              AND kategori = ?
              AND ABS(nominal - ?) < 0.005
              AND LOWER(TRIM(COALESCE(pihak_terkait, ''))) = LOWER(TRIM(?))
              AND sumber_transaksi = 'bagi_hasil'
            LIMIT 1");
        if (!$stmtDuplikat) {
            throw new \RuntimeException('Gagal memeriksa kemungkinan pencatatan ganda bagi hasil.');
        }
        $stmtDuplikat->bind_param('ssds', $tanggal, $kategori, $nominal, $pihak);
        $stmtDuplikat->execute();
        $transaksiDuplikat = $stmtDuplikat->get_result()->fetch_assoc();
        $stmtDuplikat->close();
        if ($transaksiDuplikat) {
            throw new \RuntimeException('Pembayaran bagi hasil dengan tanggal, nominal, dan penerima yang sama sudah tercatat otomatis di jurnal kas.');
        }
    }

    $stmt = $koneksi->prepare("INSERT INTO transaksi_keuangan_samiran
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
    $stmt = $koneksi->prepare("DELETE FROM transaksi_keuangan_samiran WHERE id = ?");
    if (!$stmt) return false;
    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}
