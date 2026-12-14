<?php
/** Catat perubahan status beserta periode dan tanggal aktif yang berlaku saat itu. */
function salamCatatRiwayatStatusPelanggan(
    mysqli $koneksi,
    array $pelanggan,
    string $statusBaru,
    string $sumber,
    string $dicatatOleh,
    string $catatan = ''
): void {
    $statusLama = (string) ($pelanggan['status_pelanggan'] ?? 'Aktif');
    if ($statusLama === $statusBaru) return;

    $waktu = trim((string) ($pelanggan['waktu'] ?? ''));
    $periodeTerakhir = null;
    if (preg_match('/^\d{4}-\d{2}-\d{2}/', $waktu)) {
        $periodeTerakhir = substr($waktu, 0, 7) . '-01';
    }

    $masaAktifSampai = trim((string) ($pelanggan['langganan_selesai'] ?? ''));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $masaAktifSampai)) {
        $masaAktifSampai = null;
    }

    $pelangganId = (int) ($pelanggan['id'] ?? 0);
    if ($pelangganId <= 0) throw new InvalidArgumentException('ID pelanggan untuk riwayat status tidak valid.');

    $stmt = $koneksi->prepare("INSERT INTO riwayat_status_pelanggan_samiran
        (pelanggan_id, id_pelanggan, nama_pelanggan, status_lama, status_baru,
         periode_terakhir, masa_aktif_sampai, sumber, dicatat_oleh, catatan)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) throw new RuntimeException($koneksi->error);

    $idPelanggan = (string) ($pelanggan['id_pelanggan'] ?? '');
    $nama = (string) ($pelanggan['nama'] ?? '');
    $statusLama = in_array($statusLama, ['Aktif', 'Tidak Aktif'], true) ? $statusLama : 'Aktif';
    $statusBaru = in_array($statusBaru, ['Aktif', 'Tidak Aktif'], true) ? $statusBaru : 'Aktif';
    $sumber = $sumber === 'sistem' ? 'sistem' : 'admin';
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
