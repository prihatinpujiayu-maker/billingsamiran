<?php
// Tanggal daftar pada data impor bisa lebih baru daripada pemasangan atau tagihan.
// Semua periode dashboard berakhir pada tanggal 1 bulan berikutnya (eksklusif).
function salamTerdaftarPadaPeriodeSql(mysqli $db, array $range): string
{
    $end = $db->real_escape_string($range['end']);
    $bulan = ['januari','februari','maret','april','mei','juni','juli','agustus',
        'september','oktober','november','desember'];
    $pasang = "LOWER(TRIM(p.tanggal_pasang))";
    foreach ($bulan as $i => $nama) {
        $nomor = sprintf('%02d', $i + 1);
        $pasang = "REPLACE({$pasang}, ' {$nama} ', '-{$nomor}-')";
    }
    $pasang = "REPLACE({$pasang}, '/', '-')";
    $tanggal = "CASE
        WHEN {$pasang} REGEXP '^[1-9][0-9]{3}-[0-9]{1,2}-[0-9]{1,2}$'
            THEN STR_TO_DATE({$pasang}, '%Y-%m-%d')
        WHEN {$pasang} REGEXP '^[0-9]{1,2}-[0-9]{1,2}-[1-9][0-9]{3}$'
            THEN STR_TO_DATE({$pasang}, '%d-%m-%Y')
        END";
    return "((p.tanggal_daftar >= '1000-01-01' AND p.tanggal_daftar < '{$end}')
        OR (p.tanggal_daftar IS NULL AND p.created_at < '{$end}')
        OR (p.waktu >= '1000-01-01' AND p.waktu < '{$end}')
        OR {$tanggal} < '{$end}'
        OR EXISTS (SELECT 1 FROM tagihan_samiran awal
            WHERE awal.pelanggan_id=p.id AND awal.periode >= '1000-01-01' AND awal.periode < '{$end}'))";
}

// Ekspresi yang sama untuk kartu dan tabel. Alias pelanggan harus p.
function salamStatusPeriodeSql(mysqli $db, array $range): string
{
    if ($range['end'] > date('Y-m-d')) return 'p.status_pelanggan';
    $start = $db->real_escape_string($range['start']);
    $end = $db->real_escape_string($range['end']);
    $history = $db->query("SELECT 1 FROM information_schema.tables
        WHERE table_schema=DATABASE() AND table_name='riwayat_status_pelanggan_samiran'")->num_rows > 0;
    // Batas akhir eksklusif. Jika perubahan pertama terjadi sesudah periode,
    // status sebelum perubahan itu adalah petunjuk terakhir yang tersedia.
    $recorded = $history ? "
        (SELECT r.status_baru FROM riwayat_status_pelanggan_samiran r
         WHERE r.pelanggan_id=p.id AND r.created_at < '{$end}'
         ORDER BY r.created_at DESC, r.id DESC LIMIT 1),
        (SELECT r.status_lama FROM riwayat_status_pelanggan_samiran r
         WHERE r.pelanggan_id=p.id AND r.created_at >= '{$end}'
         ORDER BY r.created_at, r.id LIMIT 1)," : '';
    return "COALESCE({$recorded}
        CASE WHEN (p.waktu >= '{$start}' AND p.waktu < '{$end}') OR EXISTS
            (SELECT 1 FROM tagihan_samiran b WHERE b.pelanggan_id=p.id
             AND b.periode >= '{$start}' AND b.periode < '{$end}')
        THEN 'Aktif*' ELSE 'Tidak tercatat' END)";
}

/** Dipanggil setelah UPDATE, dalam transaksi yang mengunci baris pelanggan sebelum perubahan. */
function salamCatatRiwayatStatusPelanggan(
    mysqli $koneksi,
    array $pelanggan,
    string $statusBaru,
    string $sumber,
    string $dicatatOleh,
    string $catatan = ''
): void {
    $statusLama = (string) ($pelanggan['status_pelanggan'] ?? '');
    $valid = ['Aktif', 'Tidak Aktif'];
    if (!in_array($statusLama, $valid, true) || !in_array($statusBaru, $valid, true)
        || !in_array($sumber, ['admin', 'sistem'], true)) {
        throw new InvalidArgumentException('Status atau sumber perubahan tidak valid.');
    }
    if ($statusLama === $statusBaru) return;

    // Aktivasi dapat sekaligus memajukan periode. Ambil nilai yang benar-benar tersimpan.
    $pelangganId = (int) ($pelanggan['id'] ?? 0);
    $cek = $koneksi->prepare('SELECT id_pelanggan, nama, status_pelanggan, waktu, langganan_selesai
        FROM pelanggan_samiran WHERE id=? FOR UPDATE');
    $cek->execute([$pelangganId]);
    $pelanggan = $cek->get_result()->fetch_assoc();
    $cek->close();
    if (!$pelanggan || $pelanggan['status_pelanggan'] !== $statusBaru) {
        throw new RuntimeException('Status pelanggan tidak sesuai hasil pembaruan.');
    }
    $waktu = trim((string) ($pelanggan['waktu'] ?? ''));
    $periodeTerakhir = null;
    if (preg_match('/^\d{4}-\d{2}-\d{2}/', $waktu)) {
        $periodeTerakhir = substr($waktu, 0, 7) . '-01';
    }

    $masaAktifSampai = trim((string) ($pelanggan['langganan_selesai'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $masaAktifSampai)) {
        $masaAktifSampai = null;
    }

    $stmt = $koneksi->prepare("INSERT INTO riwayat_status_pelanggan_samiran
        (pelanggan_id, id_pelanggan, nama_pelanggan, status_lama, status_baru,
         periode_terakhir, masa_aktif_sampai, sumber, dicatat_oleh, catatan)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) throw new RuntimeException($koneksi->error);

    $idPelanggan = (string) ($pelanggan['id_pelanggan'] ?? '');
    $nama = (string) ($pelanggan['nama'] ?? '');
    $dicatatOleh = trim($dicatatOleh) !== '' ? trim($dicatatOleh) : ($sumber === 'sistem' ? 'Sistem' : 'Admin');
    $stmt->bind_param(
        'isssssssss',
        $pelangganId,
        $idPelanggan,
        $nama,
        $statusLama,
        $statusBaru,
        $periodeTerakhir,
        $masaAktifSampai,
        $sumber,
        $dicatatOleh,
        $catatan
    );
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException($error);
    }
    $stmt->close();
}
