<?php
/**
 * Helper Keterangan & Riwayat Diskon Pelanggan
 * Billing Samiran Multiwilayah
 *
 * Memisahkan secara tegas antara kasus Diskon Tagihan (potongan harga pada periode tertentu)
 * dengan kasus Perubahan Paket (Upgrade / Downgrade yang bersifat permanen pada paket langganan).
 */

require_once __DIR__ . '/helpers_samiran.php';

/**
 * Memastikan tabel diskon_pelanggan_samiran siap digunakan.
 */
function salamDiskonTableReady(mysqli $koneksi): bool
{
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }

    $check = $koneksi->query("SHOW TABLES LIKE 'diskon_pelanggan_samiran'");
    if ($check instanceof mysqli_result && $check->num_rows > 0) {
        $ready = true;
        return true;
    }

    $createSql = "CREATE TABLE IF NOT EXISTS `diskon_pelanggan_samiran` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `pelanggan_id` INT UNSIGNED NOT NULL COMMENT 'Mengacu ke pelanggan_samiran.id',
        `id_pelanggan` VARCHAR(60) NOT NULL DEFAULT '',
        `nama_pelanggan` VARCHAR(120) NOT NULL DEFAULT '',
        `periode` VARCHAR(7) NOT NULL COMMENT 'Format YYYY-MM (misal: 2026-05)',
        `nominal_diskon` DECIMAL(12,2) NOT NULL DEFAULT '0.00',
        `keterangan` VARCHAR(255) NOT NULL DEFAULT '',
        `tarif_normal` DECIMAL(12,2) NOT NULL DEFAULT '0.00',
        `tarif_setelah_diskon` DECIMAL(12,2) NOT NULL DEFAULT '0.00',
        `admin_nama` VARCHAR(100) DEFAULT 'Sistem (Data Billing)',
        `sumber` ENUM('manual','spreadsheet') NOT NULL DEFAULT 'spreadsheet',
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX `idx_pelanggan_id` (`pelanggan_id`),
        INDEX `idx_periode` (`periode`),
        INDEX `idx_pelanggan_periode` (`pelanggan_id`, `periode`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

    if ($koneksi->query($createSql)) {
        $ready = true;
        return true;
    }

    error_log('Gagal membuat tabel diskon_pelanggan_samiran: ' . $koneksi->error);
    $ready = false;
    return false;
}

/**
 * Mencatat atau memperbarui data diskon pelanggan untuk periode tertentu.
 */
function salamCatatDiskonPelanggan(mysqli $koneksi, array $data): bool
{
    if (!salamDiskonTableReady($koneksi)) {
        return false;
    }

    $pelangganId = (int) ($data['pelanggan_id'] ?? 0);
    if ($pelangganId <= 0) {
        return false;
    }

    $idPelanggan = trim((string) ($data['id_pelanggan'] ?? ''));
    $namaPelanggan = trim((string) ($data['nama_pelanggan'] ?? ''));
    $periode = trim((string) ($data['periode'] ?? '')); // YYYY-MM
    if (!preg_match('/^\d{4}-\d{2}$/', $periode)) {
        $periode = date('Y-m');
    }

    $nominalDiskon = (float) ($data['nominal_diskon'] ?? 0);
    $keterangan = trim((string) ($data['keterangan'] ?? ''));
    $tarifNormal = (float) ($data['tarif_normal'] ?? 0);
    $tarifSetelahDiskon = (float) ($data['tarif_setelah_diskon'] ?? ($tarifNormal - $nominalDiskon));
    $adminNama = trim((string) ($data['admin_nama'] ?? 'Sistem (Data Billing)'));
    $sumber = ($data['sumber'] ?? 'spreadsheet') === 'manual' ? 'manual' : 'spreadsheet';
    $tanggalMulai = $data['tanggal_mulai'] ?? null;

    // Cek apakah sudah ada catatan untuk pelanggan & periode ini
    $checkStmt = $koneksi->prepare("SELECT id FROM diskon_pelanggan_samiran WHERE pelanggan_id = ? AND periode = ? LIMIT 1");
    if ($checkStmt) {
        $checkStmt->bind_param('is', $pelangganId, $periode);
        $checkStmt->execute();
        $existing = $checkStmt->get_result()->fetch_assoc();
        $checkStmt->close();

        if ($existing) {
            $updateStmt = $koneksi->prepare(
                "UPDATE diskon_pelanggan_samiran
                 SET created_at = CASE WHEN nominal_diskon <= 0 AND ? > 0 THEN CURRENT_TIMESTAMP ELSE created_at END,
                     nominal_diskon = ?, keterangan = ?, tarif_normal = ?, tarif_setelah_diskon = ?, admin_nama = ?, sumber = ?
                 WHERE id = ?"
            );
            $existId = (int) $existing['id'];
            $updateStmt->bind_param('ddsddssi', $nominalDiskon, $nominalDiskon, $keterangan, $tarifNormal, $tarifSetelahDiskon, $adminNama, $sumber, $existId);
            $ok = $updateStmt->execute();
            $updateStmt->close();
            return $ok;
        }
    }

    $stmt = $koneksi->prepare(
        "INSERT INTO `diskon_pelanggan_samiran`
        (`pelanggan_id`, `id_pelanggan`, `nama_pelanggan`, `periode`, `nominal_diskon`, `keterangan`, `tarif_normal`, `tarif_setelah_diskon`, `admin_nama`, `sumber`, `created_at`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, COALESCE(?, CURRENT_TIMESTAMP))"
    );

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param(
        'isssdsddsss',
        $pelangganId,
        $idPelanggan,
        $namaPelanggan,
        $periode,
        $nominalDiskon,
        $keterangan,
        $tarifNormal,
        $tarifSetelahDiskon,
        $adminNama,
        $sumber,
        $tanggalMulai
    );

    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/** Hitung tarif periode setelah potongan diskon yang tercatat. */
function salamHitungTagihanSetelahDiskon(?array $diskon, float $tagihanNormal): float
{
    $tagihanNormal = max(0, $tagihanNormal);
    if (!$diskon) {
        return round($tagihanNormal, 2);
    }

    $nominalDiskon = max(0, (float) ($diskon['nominal_diskon'] ?? 0));
    if ($nominalDiskon <= 0) {
        return round($tagihanNormal, 2);
    }

    $tarifNormalDiskon = max(0, (float) ($diskon['tarif_normal'] ?? 0));
    if ($tarifNormalDiskon <= 0) {
        $tarifNormalDiskon = $tagihanNormal;
    }

    return round(max(0, $tarifNormalDiskon - $nominalDiskon), 2);
}

/**
 * Ekspresi SQL untuk memperoleh nilai tagihan bersih pada periode tertentu.
 * Ini dipakai ketika status/filter harus dihitung di SQL, supaya hasilnya sama
 * dengan nilai yang ditampilkan setelah diskon diterapkan di PHP.
 * Pemanggil harus memastikan tabel diskon_pelanggan_samiran tersedia.
 */
function salamSqlTagihanSetelahDiskon(string $nominalSql, string $pelangganIdSql, string $periodeSql): string
{
    $alias = 'dps_status';
    return "COALESCE((
        SELECT GREATEST(0, COALESCE(NULLIF({$alias}.tarif_normal, 0), {$nominalSql}) - {$alias}.nominal_diskon)
        FROM diskon_pelanggan_samiran {$alias}
        WHERE {$alias}.pelanggan_id = {$pelangganIdSql}
          AND {$alias}.periode = DATE_FORMAT({$periodeSql}, '%Y-%m')
          AND {$alias}.nominal_diskon > 0
        ORDER BY {$alias}.id DESC
        LIMIT 1
    ), {$nominalSql})";
}

/** Ambil rincian diskon untuk satu pelanggan dan periode tagihan. */
function salamGetDiskonTagihanPeriode(mysqli $koneksi, int $pelangganId, string $periodeYm): ?array
{
    if ($pelangganId <= 0 || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $periodeYm)) {
        return null;
    }
    $table = $koneksi->query("SHOW TABLES LIKE 'diskon_pelanggan_samiran'");
    if (!$table instanceof mysqli_result || $table->num_rows === 0) {
        return null;
    }

    $stmt = $koneksi->prepare(
        'SELECT nominal_diskon, tarif_normal, tarif_setelah_diskon
         FROM diskon_pelanggan_samiran
         WHERE pelanggan_id = ? AND periode = ?
         ORDER BY id DESC LIMIT 1'
    );
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('is', $pelangganId, $periodeYm);
    if (!$stmt->execute()) {
        $stmt->close();
        return null;
    }
    $diskon = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $diskon;
}

/** Ambil seluruh diskon pelanggan sekaligus untuk menghitung daftar tunggakan. */
function salamGetDiskonPelangganMap(mysqli $koneksi, int $pelangganId): array
{
    if ($pelangganId <= 0) {
        return [];
    }
    $table = $koneksi->query("SHOW TABLES LIKE 'diskon_pelanggan_samiran'");
    if (!$table instanceof mysqli_result || $table->num_rows === 0) {
        return [];
    }

    $stmt = $koneksi->prepare(
        'SELECT periode, nominal_diskon, tarif_normal, tarif_setelah_diskon
         FROM diskon_pelanggan_samiran
         WHERE pelanggan_id = ?
         ORDER BY id DESC'
    );
    if (!$stmt) {
        return [];
    }
    $stmt->bind_param('i', $pelangganId);
    if (!$stmt->execute()) {
        $stmt->close();
        return [];
    }
    $result = $stmt->get_result();
    $map = [];
    while ($row = $result->fetch_assoc()) {
        $map[(string) $row['periode']] ??= $row;
    }
    $stmt->close();
    return $map;
}

/** Bawa diskon manual dari tagihan berjalan ke tagihan berikutnya. */
function salamTeruskanDiskonTagihan(
    mysqli $koneksi,
    array $pelanggan,
    string $periodeLama,
    string $periodeBaru,
    float $tarif
): float {
    $pelangganId = (int) $pelanggan['id'];
    $bulanLama = substr($periodeLama, 0, 7);
    $bulanBaru = substr($periodeBaru, 0, 7);
    $stmt = $koneksi->prepare('SELECT * FROM diskon_pelanggan_samiran
        WHERE pelanggan_id=? AND periode IN (?, ?) FOR UPDATE');
    $stmt->execute([$pelangganId, $bulanLama, $bulanBaru]);
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $perBulan = array_column($rows, null, 'periode');
    if (count($perBulan) !== count($rows)) {
        throw new DomainException("Diskon tidak unik untuk pelanggan {$pelangganId} ({$bulanLama}/{$bulanBaru}).");
    }
    $diskon = $perBulan[$bulanLama] ?? null;
    $nominal = ($diskon['sumber'] ?? '') === 'manual' ? (float) $diskon['nominal_diskon'] : 0.0;
    $tagihan = round(max(0, $tarif - $nominal), 2);
    $diskonTujuan = $perBulan[$bulanBaru] ?? null;
    if ($diskonTujuan) {
        if ((float) $diskonTujuan['nominal_diskon'] !== $nominal
            || (float) $diskonTujuan['tarif_normal'] !== $tarif
            || (float) $diskonTujuan['tarif_setelah_diskon'] !== $tagihan
            || ($nominal > 0 && $diskonTujuan['sumber'] !== 'manual')) {
            throw new DomainException("Diskon {$bulanBaru} sudah tercatat untuk pelanggan {$pelangganId} dan perlu ditinjau.");
        }
        return $tagihan;
    }
    if ($nominal > 0 && !salamCatatDiskonPelanggan($koneksi, [
        'pelanggan_id' => $pelangganId,
        'id_pelanggan' => $pelanggan['id_pelanggan'],
        'nama_pelanggan' => $pelanggan['nama'],
        'periode' => $bulanBaru,
        'nominal_diskon' => $nominal,
        'keterangan' => $diskon['keterangan'],
        'tarif_normal' => $tarif,
        'tarif_setelah_diskon' => $tagihan,
        'admin_nama' => $diskon['admin_nama'],
        'tanggal_mulai' => $diskon['created_at'],
        'sumber' => 'manual',
    ])) {
        throw new RuntimeException("Diskon {$bulanBaru} gagal disimpan untuk pelanggan {$pelangganId}.");
    }
    return $tagihan;
}

/**
 * Mengambil map diskon pelanggan untuk sekumpulan pelanggan_id pada periode tertentu.
 * Digunakan untuk rendering baris tabel dashboard.
 *
 * @param mysqli $koneksi
 * @param array $pelangganIds
 * @param string $periodeYm Format YYYY-MM
 * @return array [pelanggan_id => row_diskon_lengkap]
 */
function salamGetDiskonPeriodeMap(mysqli $koneksi, array $pelangganIds, string $periodeYm): array
{
    $pelangganIds = array_values(array_filter(array_unique(array_map('intval', $pelangganIds))));
    if (empty($pelangganIds) || !salamDiskonTableReady($koneksi)) {
        return [];
    }

    $idList = implode(',', $pelangganIds);
    $escapedPeriode = $koneksi->real_escape_string($periodeYm);

    $sql = "
        SELECT *
        FROM `diskon_pelanggan_samiran`
        WHERE `pelanggan_id` IN ({$idList})
          AND `periode` = '{$escapedPeriode}'
    ";

    $map = [];
    $res = $koneksi->query($sql);
    if ($res instanceof mysqli_result) {
        while ($row = $res->fetch_assoc()) {
            $pid = (int) $row['pelanggan_id'];
            $map[$pid] = $row;
        }
    }

    return $map;
}

/**
 * Mengambil seluruh riwayat diskon untuk 1 pelanggan (untuk halaman detail / edit).
 */
function salamGetSemuaDiskonPelanggan(mysqli $koneksi, int $pelangganId): array
{
    if ($pelangganId <= 0 || !salamDiskonTableReady($koneksi)) {
        return [];
    }

    $stmt = $koneksi->prepare(
        "SELECT * FROM `diskon_pelanggan_samiran`
         WHERE `pelanggan_id` = ?
         ORDER BY `periode` DESC, `id` DESC"
    );

    if (!$stmt) {
        return [];
    }

    $stmt->bind_param('i', $pelangganId);
    $stmt->execute();
    $res = $stmt->get_result();
    $list = [];
    while ($row = $res->fetch_assoc()) {
        $list[] = $row;
    }
    $stmt->close();

    return $list;
}

/**
 * Mengambil ringkasan diskon pelanggan: apakah pernah mendapat diskon dan berapa totalnya.
 */
function salamGetRingkasanDiskonPelanggan(mysqli $koneksi, int $pelangganId): array
{
    if ($pelangganId <= 0 || !salamDiskonTableReady($koneksi)) {
        return ['punya_diskon' => false, 'total_kali' => 0, 'total_nominal' => 0];
    }

    $stmt = $koneksi->prepare(
        "SELECT COUNT(*) AS total_kali, SUM(nominal_diskon) AS total_nominal
         FROM `diskon_pelanggan_samiran`
         WHERE `pelanggan_id` = ?"
    );

    if (!$stmt) {
        return ['punya_diskon' => false, 'total_kali' => 0, 'total_nominal' => 0];
    }

    $stmt->bind_param('i', $pelangganId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $kali = (int) ($row['total_kali'] ?? 0);
    $nom = (float) ($row['total_nominal'] ?? 0);

    return [
        'punya_diskon' => $kali > 0,
        'total_kali' => $kali,
        'total_nominal' => $nom
    ];
}

/**
 * Menghapus catatan diskon pelanggan berdasarkan ID primer.
 */
function salamHapusDiskonPelangganById(mysqli $koneksi, int $id): bool
{
    if ($id <= 0 || !salamDiskonTableReady($koneksi)) {
        return false;
    }

    $stmt = $koneksi->prepare("DELETE FROM `diskon_pelanggan_samiran` WHERE `id` = ?");
    if (!$stmt) {
        return false;
    }

    $stmt->bind_param('i', $id);
    $ok = $stmt->execute();
    $stmt->close();

    return $ok;
}
