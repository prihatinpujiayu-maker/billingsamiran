<?php
/**
 * Integration test snapshot bagi hasil. Jalankan hanya pada database testing
 * billing_samiran_snapshot_test setelah skema migrasi bagi hasil disiapkan.
 */
$namaDbTest = getenv('BILLING_SAMIRAN_TEST_DB') ?: '';
if ($namaDbTest !== 'billing_samiran_snapshot_test') {
    fwrite(STDERR, "BILLING_SAMIRAN_TEST_DB harus tepat billing_samiran_snapshot_test.\n");
    exit(2);
}
putenv('BILLING_SAMIRAN_DB_NAME=' . $namaDbTest);

require_once dirname(__DIR__) . '/keuangan_bagihasil_helper.php';
global $koneksi;
if (!$koneksi instanceof mysqli || $koneksi->connect_error) {
    fwrite(STDERR, "Koneksi ke database testing gagal.\n");
    exit(2);
}
$dbAktif = $koneksi->query('SELECT DATABASE() AS db')->fetch_assoc()['db'] ?? '';
if ($dbAktif !== 'billing_samiran_snapshot_test') {
    fwrite(STDERR, "Tes dihentikan karena database aktif bukan database testing yang diizinkan.\n");
    exit(2);
}

function cekSnapshot(bool $kondisi, string $pesan): void
{
    if (!$kondisi) throw new RuntimeException('FAIL: ' . $pesan);
    echo "PASS: {$pesan}\n";
}

function jumlahTest(string $sql): int
{
    global $koneksi;
    return (int) ($koneksi->query($sql)->fetch_row()[0] ?? 0);
}

// Semua isi berikut hanya dibersihkan dari database testing yang telah diverifikasi.
$koneksi->query('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'transaksi_keuangan_samiran', 'pembayaran_bagi_hasil_samiran',
    'bagi_hasil_snapshot_riwayat_samiran', 'bagi_hasil_periode_samiran',
    'konfigurasi_bagi_hasil_samiran', 'tagihan_samiran', 'pelanggan_samiran'
] as $tabel) {
    $koneksi->query("TRUNCATE TABLE `{$tabel}`");
}
$koneksi->query('SET FOREIGN_KEY_CHECKS = 1');

$koneksi->query("INSERT INTO konfigurasi_bagi_hasil_samiran
    (nama_pihak, peran, persentase, dasar_pendapatan, potongan_operasional_persen, status)
    VALUES
    ('Penarik Lapangan', 'Penarik Lapangan', 20.00, 'internet_bersih', 5.00, 'aktif'),
    ('Kas Pengelola', 'Pengelola Inti', 80.00, 'internet_bersih', 5.00, 'aktif')");
$stmtSumber = $koneksi->prepare("INSERT INTO pelanggan_samiran
    (id, nominal_dibayar, tanggal_bayar, waktu, status_bayar, nomor_invoice)
    VALUES (?, 100000, ?, ?, 'Lunas', ?)");
foreach (range(1, 6) as $bulan) {
    $id = $bulan;
    $tanggalBayar = sprintf('2026-%02d-15', $bulan);
    $waktu = $tanggalBayar . ' 10:00:00';
    $invoice = 'TEST-' . $bulan;
    $stmtSumber->bind_param('isss', $id, $tanggalBayar, $waktu, $invoice);
    $stmtSumber->execute();
}
$stmtSumber->close();

// Skenario koreksi rentang: Snapshot Jan-Des dibuka dan dibatalkan, lalu
// Januari dapat dikunci sebagai rentang baru tanpa menghapus jejak sebelumnya.
cekSnapshot(salamSimpanPerhitunganBagiHasil($koneksi, '2026-01', '2026-12', 'tester'), 'snapshot Januari-Desember berhasil dikunci');
cekSnapshot(!salamSimpanPerhitunganBagiHasil($koneksi, '2026-01', '2026-01', 'tester'), 'snapshot aktif Januari-Desember menghalangi Snapshot Januari yang bertumpuk');
$hasilTahunan = salamHitungBagiHasilPeriode($koneksi, '2026-01', '2026-12');
cekSnapshot($hasilTahunan['snapshot_tersimpan'] && abs($hasilTahunan['persen_operasional'] - 5.0) < 0.001, 'Snapshot tahunan terkunci memakai konfigurasi 5% tersimpan');
$bukaTahunan = salamBukaKembaliSnapshotBagiHasil($koneksi, '2026-01', '2026-12', 'tester');
cekSnapshot($bukaTahunan['success'], 'Snapshot tahunan tanpa pembayaran dapat dibuka kembali');
cekSnapshot(jumlahTest("SELECT COUNT(*) FROM bagi_hasil_periode_samiran WHERE periode_awal='2026-01' AND periode_akhir='2026-12' AND status_persetujuan='Draft'") === 2, 'seluruh penerima Snapshot tahunan dikembalikan ke Draft');
cekSnapshot(!salamSimpanPerhitunganBagiHasil($koneksi, '2026-01', '2026-01', 'tester'), 'Draft aktif tetap menghalangi rentang Januari sebelum dibatalkan');
$barisDraftTahunan = $koneksi->query("SELECT id FROM bagi_hasil_periode_samiran WHERE periode_awal='2026-01' AND periode_akhir='2026-12' AND peran='Penarik Lapangan' AND status_persetujuan='Draft'")->fetch_assoc();
$batalTahunan = salamBatalkanDraftSnapshotBagiHasil($koneksi, '2026-01', '2026-12', 'tester');
cekSnapshot($batalTahunan['success'], 'Draft Januari-Desember berhasil dibatalkan');
cekSnapshot(jumlahTest("SELECT COUNT(*) FROM bagi_hasil_periode_samiran WHERE periode_awal='2026-01' AND periode_akhir='2026-12' AND status_persetujuan='Dibatalkan'") === 2, 'baris Draft lama dipertahankan sebagai status Dibatalkan');
cekSnapshot(salamCariSnapshotBagiHasilTumpangTindih($koneksi, '2026-01', '2026-01') === null, 'Snapshot yang dibatalkan tidak lagi menghalangi rentang Januari');
$eventBatal = $koneksi->query("SELECT aksi, admin_nama, periode_awal, periode_akhir, detail_snapshot, created_at
    FROM bagi_hasil_snapshot_riwayat_samiran WHERE periode_awal='2026-01' AND periode_akhir='2026-12' AND aksi='DRAFT_DIBATALKAN' ORDER BY id DESC LIMIT 1")->fetch_assoc();
$detailBatal = json_decode((string) ($eventBatal['detail_snapshot'] ?? ''), true);
cekSnapshot(($eventBatal['aksi'] ?? '') === 'DRAFT_DIBATALKAN'
    && ($eventBatal['admin_nama'] ?? '') === 'tester'
    && ($eventBatal['created_at'] ?? '') !== ''
    && ($detailBatal['periode_awal'] ?? '') === '2026-01'
    && ($detailBatal['periode_akhir'] ?? '') === '2026-12'
    && count($detailBatal['snapshot_sebelum_dibatalkan'] ?? []) === 2,
    'riwayat pembatalan menyimpan periode, admin, waktu, dan rincian Snapshot sebelumnya');
$tolakBayarDibatalkan = salamCatatPembayaranBagiHasil($koneksi, (int) $barisDraftTahunan['id'], 1000, '2026-01-20', 'Tunai / Kas', '', 'tester', '', null, 'test-cancelled-2026-0001');
cekSnapshot(!$tolakBayarDibatalkan['success'], 'Snapshot Dibatalkan tidak dapat menerima pembayaran');
cekSnapshot(jumlahTest("SELECT COUNT(*) FROM pembayaran_bagi_hasil_samiran WHERE bagi_hasil_id=" . (int) $barisDraftTahunan['id']) === 0, 'penolakan pembayaran Snapshot Dibatalkan tidak membuat riwayat pembayaran');
cekSnapshot(salamSimpanPerhitunganBagiHasil($koneksi, '2026-01', '2026-01', 'tester'), 'Snapshot Januari berhasil disimpan setelah Draft tahunan dibatalkan');
cekSnapshot(jumlahTest("SELECT COUNT(*) FROM bagi_hasil_periode_samiran WHERE periode_awal='2026-01' AND periode_akhir='2026-12' AND status_persetujuan='Dibatalkan'") === 2
    && jumlahTest("SELECT COUNT(*) FROM bagi_hasil_periode_samiran WHERE periode_awal='2026-01' AND periode_akhir='2026-01' AND status_persetujuan<>'Dibatalkan'") === 2,
    'histori tahunan tetap ada bersamaan dengan Snapshot aktif Januari');

// Draft koreksi tetap dapat dihitung ulang dan disimpan ulang memakai konfigurasi terbaru.
cekSnapshot(salamSimpanPerhitunganBagiHasil($koneksi, '2026-02', '2026-02', 'tester'), 'Snapshot Februari untuk uji penyimpanan ulang berhasil dibuat');
$bukaFeb = salamBukaKembaliSnapshotBagiHasil($koneksi, '2026-02', '2026-02', 'tester');
cekSnapshot($bukaFeb['success'], 'Snapshot Februari tanpa pembayaran dapat dibuka kembali');
$barisDraftFeb = $koneksi->query("SELECT id FROM bagi_hasil_periode_samiran WHERE periode_awal='2026-02' AND peran='Penarik Lapangan' AND status_persetujuan='Draft'")->fetch_assoc();
$bayarSaatDraft = salamCatatPembayaranBagiHasil($koneksi, (int) $barisDraftFeb['id'], 1000, '2026-02-20', 'Tunai / Kas', '', 'tester', '', null, 'test-draft-2026-0001');
cekSnapshot(!$bayarSaatDraft['success'], 'pembayaran saat Snapshot Draft ditolak');
cekSnapshot(jumlahTest("SELECT COUNT(*) FROM pembayaran_bagi_hasil_samiran WHERE bagi_hasil_id=" . (int) $barisDraftFeb['id']) === 0, 'penolakan pembayaran Draft tidak menulis pembayaran');
$koneksi->query("UPDATE konfigurasi_bagi_hasil_samiran SET
    persentase = CASE WHEN peran = 'Penarik Lapangan' THEN 25.00 ELSE 75.00 END,
    potongan_operasional_persen = 7.00 WHERE status='aktif'");
$draftFeb = salamHitungBagiHasilPeriode($koneksi, '2026-02', '2026-02');
cekSnapshot($draftFeb['snapshot_draft'] && !$draftFeb['snapshot_tersimpan'], 'periode Draft menampilkan hitungan aktif, bukan angka snapshot lama');
cekSnapshot(abs($draftFeb['persen_operasional'] - 7.0) < 0.001 && abs($draftFeb['alokasi_operasional'] - 7000.0) < 0.01, 'perubahan operasional 7% menghitung ulang nominal Februari');
cekSnapshot(abs((float) $draftFeb['items'][0]['persentase'] - 25.0) < 0.001, 'persentase penerima terbaru digunakan pada Draft');
cekSnapshot(salamSimpanPerhitunganBagiHasil($koneksi, '2026-02', '2026-02', 'tester'), 'snapshot Draft dapat disimpan ulang');
$hasilFebBaru = salamHitungBagiHasilPeriode($koneksi, '2026-02', '2026-02');
cekSnapshot($hasilFebBaru['snapshot_tersimpan'] && abs($hasilFebBaru['persen_operasional'] - 7.0) < 0.001, 'snapshot hasil koreksi memakai konfigurasi terbaru');
cekSnapshot(jumlahTest("SELECT COUNT(*) FROM bagi_hasil_snapshot_riwayat_samiran WHERE periode_awal='2026-02'") === 3, 'riwayat kunci, buka, dan kunci ulang tersimpan');

// Pembayaran sebagian menghalangi pembukaan ulang. Request dengan token yang sama
// mengembalikan transaksi pertama tanpa duplikasi pembayaran dan transaksi kas.
cekSnapshot(!salamSimpanPerhitunganBagiHasil($koneksi, '2026-02', '2026-02', 'tester'), 'Snapshot yang sudah dikunci ulang tidak terduplikasi sebelum uji pembayaran');
$parsial = $koneksi->query("SELECT id, sisa_kewajiban FROM bagi_hasil_periode_samiran WHERE periode_awal='2026-02' AND peran='Penarik Lapangan'")->fetch_assoc();
$tokenParsial = 'test-partial-2026-0001';
$hasilParsial = salamCatatPembayaranBagiHasil($koneksi, (int) $parsial['id'], 1000, '2026-02-20', 'Tunai / Kas', '', 'tester', '', null, $tokenParsial);
cekSnapshot($hasilParsial['success'], 'pembayaran sebagian berhasil dicatat');
$gagalBukaParsial = salamBukaKembaliSnapshotBagiHasil($koneksi, '2026-02', '2026-02', 'tester');
cekSnapshot(!$gagalBukaParsial['success'], 'snapshot dengan pembayaran sebagian tidak dapat dibuka');
$gagalBatalParsial = salamBatalkanDraftSnapshotBagiHasil($koneksi, '2026-02', '2026-02', 'tester');
cekSnapshot(!$gagalBatalParsial['success'], 'snapshot dengan pembayaran sebagian tidak dapat dibatalkan');
$ulanganParsial = salamCatatPembayaranBagiHasil($koneksi, (int) $parsial['id'], 1000, '2026-02-20', 'Tunai / Kas', '', 'tester', '', null, $tokenParsial);
cekSnapshot($ulanganParsial['success'] && !empty($ulanganParsial['idempotent']), 'request pembayaran sebagian yang diulang dikenali sebagai transaksi yang sama');
cekSnapshot(jumlahTest("SELECT COUNT(*) FROM pembayaran_bagi_hasil_samiran WHERE request_token='{$tokenParsial}'") === 1, 'tidak ada pembayaran ganda untuk token yang sama');
cekSnapshot(jumlahTest("SELECT COUNT(*) FROM transaksi_keuangan_samiran WHERE sumber_transaksi='bagi_hasil' AND referensi_id='{$hasilParsial['pembayaran_id']}'") === 1, 'pembayaran sebagian hanya menghasilkan satu transaksi kas');

// Pembayaran lunas juga menghalangi pembukaan ulang dan retry tidak menambah kas.
cekSnapshot(salamSimpanPerhitunganBagiHasil($koneksi, '2026-03', '2026-03', 'tester'), 'snapshot untuk uji pembayaran lunas berhasil dibuat');
$lunas = $koneksi->query("SELECT id, sisa_kewajiban FROM bagi_hasil_periode_samiran WHERE periode_awal='2026-03' AND peran='Penarik Lapangan'")->fetch_assoc();
$tokenLunas = 'test-full-2026-0001';
$hasilLunas = salamCatatPembayaranBagiHasil($koneksi, (int) $lunas['id'], (float) $lunas['sisa_kewajiban'], '2026-03-20', 'Tunai / Kas', '', 'tester', '', null, $tokenLunas);
cekSnapshot($hasilLunas['success'], 'pembayaran lunas berhasil dicatat');
$gagalBukaLunas = salamBukaKembaliSnapshotBagiHasil($koneksi, '2026-03', '2026-03', 'tester');
cekSnapshot(!$gagalBukaLunas['success'], 'snapshot dengan pembayaran lunas tidak dapat dibuka');
$gagalBatalLunas = salamBatalkanDraftSnapshotBagiHasil($koneksi, '2026-03', '2026-03', 'tester');
cekSnapshot(!$gagalBatalLunas['success'], 'snapshot dengan pembayaran lunas tidak dapat dibatalkan');
$ulanganLunas = salamCatatPembayaranBagiHasil($koneksi, (int) $lunas['id'], (float) $lunas['sisa_kewajiban'], '2026-03-20', 'Tunai / Kas', '', 'tester', '', null, $tokenLunas);
cekSnapshot($ulanganLunas['success'] && !empty($ulanganLunas['idempotent']), 'retry pembayaran lunas tidak membuat transaksi baru');
cekSnapshot(jumlahTest("SELECT COUNT(*) FROM pembayaran_bagi_hasil_samiran WHERE request_token='{$tokenLunas}'") === 1, 'riwayat pembayaran lunas hanya satu');
cekSnapshot(jumlahTest("SELECT COUNT(*) FROM transaksi_keuangan_samiran WHERE sumber_transaksi='bagi_hasil' AND referensi_id='{$hasilLunas['pembayaran_id']}'") === 1, 'pembayaran lunas hanya menghasilkan satu transaksi kas');

// Tumpang tindih tetap dilarang walaupun snapshot yang ada tersimpan sebagai Draft.
cekSnapshot(salamSimpanPerhitunganBagiHasil($koneksi, '2026-04', '2026-05', 'tester'), 'rentang snapshot uji overlap berhasil dibuat');
cekSnapshot(salamBukaKembaliSnapshotBagiHasil($koneksi, '2026-04', '2026-05', 'tester')['success'], 'rentang snapshot uji overlap dapat dibuka menjadi Draft');
cekSnapshot(!salamSimpanPerhitunganBagiHasil($koneksi, '2026-05', '2026-06', 'tester'), 'snapshot baru yang beririsan dengan Draft tetap ditolak');

// Verifikasi koneksi kedua tidak dapat masuk ke proses snapshot/pembayaran
// selama kunci transaksi lintas-request sedang dipegang koneksi pertama.
$koneksiKedua = new mysqli('localhost', 'root', '', 'billing_samiran_snapshot_test');
cekSnapshot(salamAmbilKunciBagiHasil($koneksi), 'koneksi pertama memperoleh kunci transaksi bagi hasil');
cekSnapshot(!salamAmbilKunciBagiHasil($koneksiKedua, 1), 'koneksi kedua tidak dapat menyalip proses yang sedang berlangsung');
salamLepasKunciBagiHasil($koneksi);
cekSnapshot(salamAmbilKunciBagiHasil($koneksiKedua, 1), 'koneksi kedua dapat berjalan setelah proses pertama selesai');
salamLepasKunciBagiHasil($koneksiKedua);
$koneksiKedua->close();

echo "Semua pengujian integrasi Snapshot Bagi Hasil lulus.\n";
