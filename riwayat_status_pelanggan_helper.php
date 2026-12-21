<?php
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
