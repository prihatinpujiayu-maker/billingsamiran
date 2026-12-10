<?php
$seedDatabase = (string) getenv('BILLING_SAMIRAN_DB_NAME');
if (!preg_match('/^billing_samiran_rekap_test(?:_[a-z0-9]+)+$/i', $seedDatabase)) {
    http_response_code(403);
    exit("Seed keuangan diblokir. Atur BILLING_SAMIRAN_DB_NAME ke database khusus billing_samiran_rekap_test sebelum menjalankan script.\n");
}

require_once __DIR__ . '/../db_samiran.php';
$databaseResult = $koneksi->query('SELECT DATABASE() AS db_name');
$connectedDatabase = $databaseResult ? (string) ($databaseResult->fetch_assoc()['db_name'] ?? '') : '';
if ($connectedDatabase !== $seedDatabase) {
    http_response_code(403);
    exit("Seed keuangan diblokir karena database aktif tidak cocok dengan database testing yang diizinkan.\n");
}

$transactions = [
    // JANUARI 2026
    [
        'tanggal' => '2026-01-25',
        'jenis' => 'pemasukan',
        'kategori' => 'setoran_instalasi',
        'nominal' => 1100000.00,
        'sumber_transaksi' => 'instalasi',
        'referensi_id' => 'INST-2026-01',
        'pihak_terkait' => 'Pelanggan Baru (Setoran Instalasi)',
        'keterangan' => 'Penyetoran Instalasi (8 Pelanggan: Selamet, Dewi, Tujianto, Darmanto, Anisa, Gimar, Sri Sumarni, Tukiyem)',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-01-26',
        'jenis' => 'pengeluaran',
        'kategori' => 'bagi_hasil_penarik',
        'nominal' => 2787890.00,
        'sumber_transaksi' => 'bagi_hasil',
        'referensi_id' => 'BH-2026-01',
        'pihak_terkait' => 'Penarik / Kolektor Lapangan',
        'keterangan' => 'Bagi hasil penarik periode Januari 2026',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-01-27',
        'jenis' => 'pengeluaran',
        'kategori' => 'biaya_operasional',
        'nominal' => 1500000.00,
        'sumber_transaksi' => 'operasional',
        'referensi_id' => 'OP-2026-01',
        'pihak_terkait' => 'Operasional Jaringan & Sistem',
        'keterangan' => '5% operasional periode Januari 2026',
        'created_by' => 'admin_salam'
    ],

    // FEBRUARI 2026
    [
        'tanggal' => '2026-02-25',
        'jenis' => 'pemasukan',
        'kategori' => 'setoran_instalasi',
        'nominal' => 900000.00,
        'sumber_transaksi' => 'instalasi',
        'referensi_id' => 'INST-2026-02',
        'pihak_terkait' => 'Pelanggan Baru (Setoran Instalasi)',
        'keterangan' => 'Penyetoran Instalasi (6 Pelanggan: Nafis, Senen, Teguh, Sugiarti, Jumiyem, Siti Lestari)',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-02-26',
        'jenis' => 'pengeluaran',
        'kategori' => 'bagi_hasil_penarik',
        'nominal' => 2592905.00,
        'sumber_transaksi' => 'bagi_hasil',
        'referensi_id' => 'BH-2026-02',
        'pihak_terkait' => 'Penarik / Kolektor Lapangan',
        'keterangan' => 'Bagi hasil penarik periode Februari 2026',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-02-27',
        'jenis' => 'pengeluaran',
        'kategori' => 'biaya_operasional',
        'nominal' => 1500000.00,
        'sumber_transaksi' => 'operasional',
        'referensi_id' => 'OP-2026-02',
        'pihak_terkait' => 'Operasional Jaringan & Sistem',
        'keterangan' => '5% operasional periode Februari 2026',
        'created_by' => 'admin_salam'
    ],

    // MARET 2026
    [
        'tanggal' => '2026-03-25',
        'jenis' => 'pemasukan',
        'kategori' => 'setoran_instalasi',
        'nominal' => 940000.00,
        'sumber_transaksi' => 'instalasi',
        'referensi_id' => 'INST-2026-03',
        'pihak_terkait' => 'Pelanggan Baru (Setoran Instalasi)',
        'keterangan' => 'Penyetoran Instalasi (8 Pelanggan: Azis, Suwarno, Sigit, Heri, Riyanto, Doyo, Tri Rahayu, Hadi)',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-03-26',
        'jenis' => 'pengeluaran',
        'kategori' => 'bagi_hasil_penarik',
        'nominal' => 2625000.00,
        'sumber_transaksi' => 'bagi_hasil',
        'referensi_id' => 'BH-2026-03',
        'pihak_terkait' => 'Penarik / Kolektor Lapangan',
        'keterangan' => 'Bagi hasil penarik periode Maret 2026',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-03-27',
        'jenis' => 'pengeluaran',
        'kategori' => 'biaya_operasional',
        'nominal' => 1500000.00,
        'sumber_transaksi' => 'operasional',
        'referensi_id' => 'OP-2026-03',
        'pihak_terkait' => 'Operasional Jaringan & Sistem',
        'keterangan' => '5% operasional periode Maret 2026',
        'created_by' => 'admin_salam'
    ],

    // APRIL 2026
    [
        'tanggal' => '2026-04-25',
        'jenis' => 'pemasukan',
        'kategori' => 'setoran_instalasi',
        'nominal' => 1950000.00,
        'sumber_transaksi' => 'instalasi',
        'referensi_id' => 'INST-2026-04',
        'pihak_terkait' => 'Pelanggan Baru (Setoran Instalasi)',
        'keterangan' => 'Penyetoran Instalasi (13 Pelanggan: Tri Suyatno, Sitiyah, Suwarti, Mia, Sabar, Manggeh, Denis, Mawardiyanto, Marwiyah, Giono, Ngatimin, Karsi, Ruhmadi)',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-04-26',
        'jenis' => 'pengeluaran',
        'kategori' => 'bagi_hasil_penarik',
        'nominal' => 2649920.00,
        'sumber_transaksi' => 'bagi_hasil',
        'referensi_id' => 'BH-2026-04',
        'pihak_terkait' => 'Penarik / Kolektor Lapangan',
        'keterangan' => 'Bagi hasil penarik periode April 2026',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-04-27',
        'jenis' => 'pengeluaran',
        'kategori' => 'biaya_operasional',
        'nominal' => 1500000.00,
        'sumber_transaksi' => 'operasional',
        'referensi_id' => 'OP-2026-04',
        'pihak_terkait' => 'Operasional Jaringan & Sistem',
        'keterangan' => '5% operasional periode April 2026',
        'created_by' => 'admin_salam'
    ],

    // MEI 2026
    [
        'tanggal' => '2026-05-25',
        'jenis' => 'pemasukan',
        'kategori' => 'setoran_instalasi',
        'nominal' => 2200000.00,
        'sumber_transaksi' => 'instalasi',
        'referensi_id' => 'INST-2026-05',
        'pihak_terkait' => 'Pelanggan Baru (Setoran Instalasi)',
        'keterangan' => 'Penyetoran Instalasi (16 Pelanggan: Gimu, Abdul, Widodo, Sangkal, Sidosari, Supomo, Andri, Sumarwan, Nurohman, Sutris, Suwarno, Suyadi, Khoirul, Haryono, Nurul, Sunardi)',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-05-26',
        'jenis' => 'pengeluaran',
        'kategori' => 'bagi_hasil_penarik',
        'nominal' => 2940350.00,
        'sumber_transaksi' => 'bagi_hasil',
        'referensi_id' => 'BH-2026-05',
        'pihak_terkait' => 'Penarik / Kolektor Lapangan',
        'keterangan' => 'Bagi hasil penarik periode Mei 2026',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-05-27',
        'jenis' => 'pengeluaran',
        'kategori' => 'biaya_operasional',
        'nominal' => 1500000.00,
        'sumber_transaksi' => 'operasional',
        'referensi_id' => 'OP-2026-05',
        'pihak_terkait' => 'Operasional Jaringan & Sistem',
        'keterangan' => '5% operasional periode Mei 2026',
        'created_by' => 'admin_salam'
    ],

    // JUNI 2026
    [
        'tanggal' => '2026-06-25',
        'jenis' => 'pemasukan',
        'kategori' => 'setoran_instalasi',
        'nominal' => 1150000.00,
        'sumber_transaksi' => 'instalasi',
        'referensi_id' => 'INST-2026-06',
        'pihak_terkait' => 'Pelanggan Baru (Setoran Instalasi)',
        'keterangan' => 'Penyetoran Instalasi (8 Pelanggan: Sudar, Iwan, Joko, Deni, Bini, Sumadi, Suprih, Kisnadi)',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-06-26',
        'jenis' => 'pengeluaran',
        'kategori' => 'bagi_hasil_penarik',
        'nominal' => 2807700.00,
        'sumber_transaksi' => 'bagi_hasil',
        'referensi_id' => 'BH-2026-06',
        'pihak_terkait' => 'Penarik / Kolektor Lapangan',
        'keterangan' => 'Bagi hasil penarik periode Juni 2026',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-06-27',
        'jenis' => 'pengeluaran',
        'kategori' => 'biaya_operasional',
        'nominal' => 1500000.00,
        'sumber_transaksi' => 'operasional',
        'referensi_id' => 'OP-2026-06',
        'pihak_terkait' => 'Operasional Jaringan & Sistem',
        'keterangan' => '5% operasional periode Juni 2026',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-06-28',
        'jenis' => 'pengeluaran',
        'kategori' => 'tenaga_freelance',
        'nominal' => 310000.00,
        'sumber_transaksi' => 'kas_manual',
        'referensi_id' => 'FREE-2026-06',
        'pihak_terkait' => 'Eksan (Teknisi / Freelance)',
        'keterangan' => 'Upah Tenaga Freelance / Teknisi (Eksan) periode Juni 2026',
        'created_by' => 'admin_salam'
    ],

    // JULI 2026
    [
        'tanggal' => '2026-07-25',
        'jenis' => 'pemasukan',
        'kategori' => 'setoran_instalasi',
        'nominal' => 1350000.00,
        'sumber_transaksi' => 'instalasi',
        'referensi_id' => 'INST-2026-07',
        'pihak_terkait' => 'Pelanggan Baru (Setoran Instalasi)',
        'keterangan' => 'Penyetoran Instalasi (12 Pelanggan: Repeater Selamet, Jumali, Prediyanto, Lasito, Sipar, Icsan, Sri Mulyani, Sumadi, Yadi, Sutini, Nurul, Sumiyati)',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-07-26',
        'jenis' => 'pengeluaran',
        'kategori' => 'bagi_hasil_penarik',
        'nominal' => 2874830.00,
        'sumber_transaksi' => 'bagi_hasil',
        'referensi_id' => 'BH-2026-07',
        'pihak_terkait' => 'Penarik / Kolektor Lapangan',
        'keterangan' => 'Bagi hasil penarik periode Juli 2026',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-07-27',
        'jenis' => 'pengeluaran',
        'kategori' => 'biaya_operasional',
        'nominal' => 1500000.00,
        'sumber_transaksi' => 'operasional',
        'referensi_id' => 'OP-2026-07',
        'pihak_terkait' => 'Operasional Jaringan & Sistem',
        'keterangan' => '5% operasional periode Juli 2026',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-07-28',
        'jenis' => 'pengeluaran',
        'kategori' => 'tenaga_freelance',
        'nominal' => 2591000.00,
        'sumber_transaksi' => 'kas_manual',
        'referensi_id' => 'FREE-2026-07',
        'pihak_terkait' => 'Eksan (Teknisi / Freelance)',
        'keterangan' => 'Upah Tenaga Freelance / Teknisi (Eksan) periode Juli 2026',
        'created_by' => 'admin_salam'
    ],

    // AGUSTUS 2026
    [
        'tanggal' => '2026-08-25',
        'jenis' => 'pemasukan',
        'kategori' => 'setoran_instalasi',
        'nominal' => 1050000.00,
        'sumber_transaksi' => 'instalasi',
        'referensi_id' => 'INST-2026-08',
        'pihak_terkait' => 'Pelanggan Baru (Setoran Instalasi)',
        'keterangan' => 'Penyetoran Instalasi (8 Pelanggan: Kari, Slamet, Maryoto, Slamet, Suyadi, Sutar, Suyit, Bandi)',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-08-26',
        'jenis' => 'pengeluaran',
        'kategori' => 'bagi_hasil_penarik',
        'nominal' => 3008180.00,
        'sumber_transaksi' => 'bagi_hasil',
        'referensi_id' => 'BH-2026-08',
        'pihak_terkait' => 'Penarik / Kolektor Lapangan',
        'keterangan' => 'Bagi hasil penarik periode Agustus 2026',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-08-27',
        'jenis' => 'pengeluaran',
        'kategori' => 'biaya_operasional',
        'nominal' => 1500000.00,
        'sumber_transaksi' => 'operasional',
        'referensi_id' => 'OP-2026-08',
        'pihak_terkait' => 'Operasional Jaringan & Sistem',
        'keterangan' => '5% operasional periode Agustus 2026',
        'created_by' => 'admin_salam'
    ],

    // SEPTEMBER 2026
    [
        'tanggal' => '2026-09-25',
        'jenis' => 'pemasukan',
        'kategori' => 'setoran_instalasi',
        'nominal' => 1050000.00,
        'sumber_transaksi' => 'instalasi',
        'referensi_id' => 'INST-2026-09',
        'pihak_terkait' => 'Pelanggan Baru (Setoran Instalasi)',
        'keterangan' => 'Penyetoran Instalasi (9 Pelanggan: Syaiful, Komariyah, Nano, Darto, Sudarsono, Sujimin, Apti, Nur Suharni, Aji Sarono)',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-09-26',
        'jenis' => 'pengeluaran',
        'kategori' => 'bagi_hasil_penarik',
        'nominal' => 3102400.00,
        'sumber_transaksi' => 'bagi_hasil',
        'referensi_id' => 'BH-2026-09',
        'pihak_terkait' => 'Penarik / Kolektor Lapangan',
        'keterangan' => 'Bagi hasil penarik periode September 2026',
        'created_by' => 'admin_salam'
    ],
    [
        'tanggal' => '2026-09-27',
        'jenis' => 'pengeluaran',
        'kategori' => 'biaya_operasional',
        'nominal' => 1500000.00,
        'sumber_transaksi' => 'operasional',
        'referensi_id' => 'OP-2026-09',
        'pihak_terkait' => 'Operasional Jaringan & Sistem',
        'keterangan' => '5% operasional periode September 2026',
        'created_by' => 'admin_salam'
    ],
];

// Clean table first to avoid duplicate seeds
$koneksi->query("TRUNCATE TABLE transaksi_keuangan_samiran");

$stmt = $koneksi->prepare("INSERT INTO transaksi_keuangan_samiran
    (tanggal, jenis, kategori, nominal, sumber_transaksi, referensi_id, pihak_terkait, keterangan, created_by, created_at, updated_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");

$count = 0;
foreach ($transactions as $tx) {
    $stmt->bind_param(
        'sssdsssss',
        $tx['tanggal'],
        $tx['jenis'],
        $tx['kategori'],
        $tx['nominal'],
        $tx['sumber_transaksi'],
        $tx['referensi_id'],
        $tx['pihak_terkait'],
        $tx['keterangan'],
        $tx['created_by']
    );
    if ($stmt->execute()) {
        $count++;
    } else {
        echo "Error inserting " . $tx['referensi_id'] . ": " . $stmt->error . PHP_EOL;
    }
}
$stmt->close();

echo "Successfully seeded $count transactions into transaksi_keuangan_samiran." . PHP_EOL;
