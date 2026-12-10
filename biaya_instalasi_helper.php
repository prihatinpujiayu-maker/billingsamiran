<?php

require_once __DIR__ . '/samiran_bootstrap.php';

function salamBiayaInstalasiTersedia(mysqli $koneksi): bool
{
    $result = $koneksi->query("SHOW TABLES LIKE 'biaya_instalasi_samiran'");
    return $result instanceof mysqli_result && $result->num_rows > 0;
}

function salamBacaBiayaInstalasi(mysqli $koneksi, int $pelangganId, bool $kunci = false): ?array
{
    $sql = 'SELECT id, nominal, status_bayar, tanggal_bayar, keterangan, deleted_at, updated_at
        FROM biaya_instalasi_samiran WHERE pelanggan_id=?';
    $stmt = $koneksi->prepare($sql . ($kunci ? ' FOR UPDATE' : ''));
    $stmt->execute([$pelangganId]);
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row;
}

function salamVersiBiayaInstalasi(?array $row): string
{
    return hash('sha256', serialize($row));
}

function salamValidasiBiayaInstalasi(array $input, ?array $lama = null): ?array
{
    $raw = trim((string) ($input['nominal'] ?? ''));
    if ($raw === '') {
        if ((float) ($lama['nominal'] ?? 0) > 0) {
            throw new InvalidArgumentException('Biaya instalasi yang sudah tercatat harus memiliki nominal.');
        }
        return null;
    }

    $nominal = filter_var($raw, FILTER_VALIDATE_FLOAT);
    if ($nominal === false || !is_finite($nominal) || $nominal <= 0 || $nominal > 9999999999.99 || round($nominal, 2) <= 0) {
        throw new InvalidArgumentException('Masukkan biaya instalasi yang valid dan lebih dari Rp0.');
    }
    $status = (string) ($input['status_bayar'] ?? 'Belum Lunas');
    if (!in_array($status, ['Lunas', 'Belum Lunas'], true)) {
        throw new InvalidArgumentException('Status pembayaran instalasi tidak valid.');
    }
    $tanggal = $status === 'Lunas' ? trim((string) ($input['tanggal_bayar'] ?? '')) : '';
    if ($tanggal !== '' && !salamDateIsValid($tanggal)) {
        throw new InvalidArgumentException('Tanggal bayar instalasi tidak valid.');
    }
    $tanggalBayar = $status !== 'Lunas' ? null
        : ($tanggal !== '' ? $tanggal : (($lama['status_bayar'] ?? '') === 'Lunas'
            ? $lama['tanggal_bayar'] : (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d')));
    $nominal = round($nominal, 2);
    if ((($lama['status_bayar'] ?? '') === 'Lunas' || !empty($lama['tanggal_bayar']))
        && ($nominal !== (float) $lama['nominal'] || $status !== $lama['status_bayar'] || $tanggalBayar !== $lama['tanggal_bayar'])
        && ($input['konfirmasi_koreksi'] ?? '') !== '1') {
        throw new InvalidArgumentException('Centang konfirmasi koreksi untuk mengubah pembayaran instalasi yang sudah tercatat.');
    }

    return [
        'nominal' => $nominal,
        'status_bayar' => $status,
        'tanggal_bayar' => $tanggalBayar,
        'keterangan' => trim((string) ($input['keterangan'] ?? '')),
    ];
}

function salamSimpanBiayaInstalasiPelanggan(mysqli $koneksi, int $pelangganId, array $data, ?array $lama = null): void
{
    if (!empty($lama['deleted_at'])) {
        throw new InvalidArgumentException('Pulihkan data instalasi dari Riwayat Terhapus sebelum mengeditnya.');
    }
    if ($lama && (float) $lama['nominal'] === $data['nominal'] && $lama['status_bayar'] === $data['status_bayar']
        && $lama['tanggal_bayar'] === $data['tanggal_bayar'] && (string) $lama['keterangan'] === $data['keterangan']) {
        return;
    }
    $args = [$data['nominal'], $data['status_bayar'], $data['tanggal_bayar'], $data['keterangan'], $pelangganId];
    if ($lama) {
        $stmt = $koneksi->prepare('UPDATE biaya_instalasi_samiran
            SET nominal=?, status_bayar=?, tanggal_bayar=?, keterangan=? WHERE pelanggan_id=? AND deleted_at IS NULL');
    } else {
        $stmt = $koneksi->prepare('INSERT INTO biaya_instalasi_samiran
            (nominal, status_bayar, tanggal_bayar, keterangan, pelanggan_id) VALUES (?,?,?,?,?)');
    }
    if (!$stmt->execute($args)) {
        throw new RuntimeException('Biaya instalasi gagal disimpan.');
    }
    $stmt->close();
}
