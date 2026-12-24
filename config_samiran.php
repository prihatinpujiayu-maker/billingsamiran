<?php
/*
 | Pengaturan pembayaran Billing Samiran dan konfigurasi wilayah lama.
 | Nilai config disimpan di config_wilayah.json agar dapat diedit
 | oleh Super Admin tanpa menambah tabel atau kolom database.
 |
 | Pengaturan pembayaran mendukung beberapa metode, misalnya:
 | - 2 rekening bank
 | - 1 bank + beberapa e-wallet
 | - bank saja
 | - e-wallet saja
 |
 | Nama bank dan nama e-wallet bebas diisi.
 */

require_once __DIR__ . '/qris_storage.php';

// Pisahkan pengaturan server dari gambar dan dari berkas yang dikelola Git.
function salamFolderConfigCadangan(): array
{
    $uploads = __DIR__ . '/uploads';
    $folders = [$uploads, ...salamDirektoriQris(), $uploads . '/foto_rumah', $uploads . '/bukti_bagi_hasil'];
    return array_map(static fn($dir) => $dir . '/.billing-settings', $folders);
}

function salamPathConfigWilayah(): string
{
    // Setelah beralih, jangan kembali ke versi Git saat permission berubah.
    foreach (salamFolderConfigCadangan() as $dir) {
        if (!is_dir($dir) || is_link($dir)) continue;
        foreach (glob($dir . '/settings-*.json') ?: [] as $path) {
            if (is_file($path) && !is_link($path)) return $path;
        }
    }
    return __DIR__ . '/config_wilayah.json';
}

function salamTulisConfigWilayah(string $json): bool
{
    $path = salamPathConfigWilayah();
    $utama = __DIR__ . '/config_wilayah.json';
    if ($path === $utama && is_writable(is_file($path) ? $path : dirname($path))) {
        $bytes = @file_put_contents($path, $json, LOCK_EX);
        if ($bytes !== false) return $bytes === strlen($json);
    }

    // Hanya buat lokasi baru saat belum ada salinan aktif.
    $folders = $path === $utama ? salamFolderConfigCadangan() : [dirname($path)];
    foreach ($folders as $dir) {
        if (!is_dir(dirname($dir)) || is_link($dir)) continue;
        if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) continue;
        $lock = @fopen($dir . '/.lock', 'c');
        if (!$lock) continue;
        try {
            if (!flock($lock, LOCK_EX)) return false;
            $active = salamPathConfigWilayah();
            if ($active !== $utama && dirname($active) !== $dir) return false;
            if ($active === $utama) {
                // Jangan tampilkan daftar file. Nama acak tidak dikirim ke browser.
                if (@file_put_contents($dir . '/index.html', '') === false ||
                    @file_put_contents($dir . '/.htaccess', "Require all denied\n") === false) continue;
                $active = $dir . '/settings-' . bin2hex(random_bytes(16)) . '.json';
            }
            $tmp = $dir . '/.' . bin2hex(random_bytes(16)) . '.tmp';
            if (@file_put_contents($tmp, $json) === strlen($json) && @rename($tmp, $active)) {
                return true;
            }
            @unlink($tmp);
        } finally {
            fclose($lock);
        }
    }
    return false;
}

function salamConfigDefaultWilayah(): array
{
    return [];
}

function salamBuatConfigDefault(
    string $wilayah,
    array $metodePembayaran = [],
    string $nomorWhatsApp = '',
    ?string $catatanPembayaran = null
): array {
    return [
        'wilayah' => $wilayah,
        'nama_layanan' => 'Billing ' . $wilayah,
        'metode_pembayaran' => $metodePembayaran,
        'nomor_whatsapp' => $nomorWhatsApp,
        'catatan_pembayaran' => $catatanPembayaran
            ?? ('Konfirmasikan pembayaran kepada admin wilayah ' . $wilayah . '.'),
    ];
}

function salamBacaConfigWilayahFile(): array
{
    $path = salamPathConfigWilayah();
    if (!is_file($path)) {
        return [];
    }

    $json = file_get_contents($path);
    if ($json === false || trim($json) === '') {
        return [];
    }

    $data = json_decode($json, true);
    return is_array($data) ? $data : [];
}

function salamNormalisasiNomorConfig(?string $value): string
{
    $digits = preg_replace('/\D+/', '', (string) $value) ?? '';
    if ($digits === '') {
        return '';
    }

    if (str_starts_with($digits, '00')) {
        $digits = substr($digits, 2);
    }

    if (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    } elseif (str_starts_with($digits, '8')) {
        $digits = '62' . $digits;
    }

    return $digits;
}

function salamNormalisasiJenisMetode(?string $value): string
{
    $jenis = strtolower(trim((string) $value));
    $jenis = str_replace(['-', '_', ' '], '', $jenis);

    if (in_array($jenis, ['qris', 'qrindonesianstandard'], true)) {
        return 'qris';
    }

    return in_array($jenis, ['ewallet', 'dompetdigital'], true)
        ? 'ewallet'
        : 'bank';
}

/**
 * Mengubah format metode pembayaran baru maupun format config lama
 * menjadi array seragam:
 * [
 *   ['jenis' => 'bank|ewallet|qris', 'nama' => '', 'nomor' => '', 'atas_nama' => '']
 * ]
 */
function salamNormalisasiMetodePembayaran(array $config): array
{
    $hasil = [];

    if (isset($config['metode_pembayaran']) && is_array($config['metode_pembayaran'])) {
        foreach ($config['metode_pembayaran'] as $metode) {
            if (!is_array($metode)) {
                continue;
            }

            $jenis = salamNormalisasiJenisMetode(
                $metode['jenis'] ?? $metode['tipe'] ?? $metode['type'] ?? 'bank'
            );
            if ($jenis === 'qris') {
                $hasil[] = [
                    'jenis' => 'qris',
                    'nama' => 'QRIS',
                    'nomor' => '',
                    'atas_nama' => '',
                ];
                continue;
            }

            $nama = trim((string) (
                $metode['nama']
                ?? $metode['nama_bank']
                ?? $metode['nama_ewallet']
                ?? ''
            ));
            $nomor = trim((string) (
                $metode['nomor']
                ?? $metode['nomor_rekening']
                ?? $metode['nomor_ewallet']
                ?? ''
            ));
            $atasNama = trim((string) ($metode['atas_nama'] ?? ''));

            if ($nama === '' && $nomor === '' && $atasNama === '') {
                continue;
            }

            $hasil[] = [
                'jenis' => $jenis,
                'nama' => $nama,
                'nomor' => $nomor,
                'atas_nama' => $atasNama,
            ];
        }

        return array_values($hasil);
    }

    // Kompatibilitas config lama: satu bank dan/atau satu e-wallet.
    $namaBank = trim((string) ($config['nama_bank'] ?? ''));
    $nomorRekening = trim((string) ($config['nomor_rekening'] ?? ''));
    $namaEwallet = trim((string) ($config['nama_ewallet'] ?? ''));
    $nomorEwallet = trim((string) ($config['nomor_ewallet'] ?? ''));
    $atasNama = trim((string) ($config['atas_nama'] ?? ''));

    if ($namaBank !== '' || $nomorRekening !== '') {
        $hasil[] = [
            'jenis' => 'bank',
            'nama' => $namaBank,
            'nomor' => $nomorRekening,
            'atas_nama' => $atasNama,
        ];
    }

    if ($namaEwallet !== '' || $nomorEwallet !== '') {
        $hasil[] = [
            'jenis' => 'ewallet',
            'nama' => $namaEwallet,
            'nomor' => $nomorEwallet,
            'atas_nama' => $atasNama,
        ];
    }

    return array_values($hasil);
}

function salamUrlFileQrCodePembayaran(array $config): string
{
    $path = salamPathFileQrCodePembayaran($config);
    if ($path === '') return '';
    $file = basename($path);
    $kode = substr($file, 0, 16);
    $link = salamNamaQrisDariKode($kode) === $file
        ? '/qris.php?q=' . $kode
        : '/qris.php?file=' . rawurlencode($file);
    // Gunakan alamat publik aplikasi saat dashboard dibuka lewat jaringan lokal.
    $base = rtrim(trim((string) getenv('BILLING_SAMIRAN_PUBLIC_URL')), '/');
    if ($base !== '') {
        if (!filter_var($base, FILTER_VALIDATE_URL) || !str_starts_with($base, 'https://')
            || strpbrk($base, '?#@') !== false) return '';
        return $base . $link;
    }
    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (preg_match('/\A[a-z0-9.-]+(?::\d{1,5})?\z/i', $host) !== 1) {
        return '';
    }

    $scriptPath = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($scriptPath !== '' && preg_match('/\A\/[a-z0-9._\/-]*\z/i', $scriptPath) !== 1) {
        $scriptPath = '';
    }
    $basePath = $scriptPath === '' ? '' : rtrim(str_replace('\\', '/', dirname($scriptPath)), '/.');
    if ($basePath === '/' || $basePath === '.') {
        $basePath = '';
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    $scheme = $isHttps ? 'https' : 'http';
    return $scheme . '://' . $host . $basePath . $link;
}

function salamConfigMemilikiDataPembayaranLama(array $config): bool
{
    foreach ([
        'jenis_pembayaran',
        'nama_bank',
        'nomor_rekening',
        'nama_ewallet',
        'nomor_ewallet',
        'atas_nama',
    ] as $key) {
        if (array_key_exists($key, $config)) {
            return true;
        }
    }

    return false;
}

/**
 * Membaca field form dengan format:
 * metode_jenis[]
 * metode_nama[]
 * metode_nomor[]
 * metode_atas_nama[]
 */
function salamAmbilMetodePembayaranDariForm(array $values): array
{
    if (array_key_exists('metode_pembayaran', $values)) {
        return salamNormalisasiMetodePembayaran([
            'metode_pembayaran' => is_array($values['metode_pembayaran'])
                ? $values['metode_pembayaran']
                : [],
        ]);
    }

    $jenisList = is_array($values['metode_jenis'] ?? null)
        ? $values['metode_jenis']
        : [];
    $namaList = is_array($values['metode_nama'] ?? null)
        ? $values['metode_nama']
        : [];
    $nomorList = is_array($values['metode_nomor'] ?? null)
        ? $values['metode_nomor']
        : [];
    $atasNamaList = is_array($values['metode_atas_nama'] ?? null)
        ? $values['metode_atas_nama']
        : [];

    $jumlah = max(
        count($jenisList),
        count($namaList),
        count($nomorList),
        count($atasNamaList)
    );

    $metode = [];
    for ($i = 0; $i < $jumlah; $i++) {
        $metode[] = [
            'jenis' => $jenisList[$i] ?? 'bank',
            'nama' => $namaList[$i] ?? '',
            'nomor' => $nomorList[$i] ?? '',
            'atas_nama' => $atasNamaList[$i] ?? '',
        ];
    }

    return salamNormalisasiMetodePembayaran([
        'metode_pembayaran' => $metode,
    ]);
}

function salamBangunInfoPembayaran(array $config): string
{
    $metodePembayaran = salamNormalisasiMetodePembayaran($config);
    $nomorWhatsApp = salamNormalisasiNomorConfig($config['nomor_whatsapp'] ?? '');
    $catatan = trim((string) ($config['catatan_pembayaran'] ?? ''));

    $bank = [];
    $ewallet = [];
    $qrisDipilih = false;
    foreach ($metodePembayaran as $metode) {
        if ($metode['jenis'] === 'qris') {
            $qrisDipilih = true;
            continue;
        }

        $pemilik = $metode['atas_nama'] !== '' ? ' ' . $metode['atas_nama'] : '';
        if ($metode['jenis'] === 'ewallet') {
            $ewallet[] = (count($ewallet) + 1) . ') ' . $metode['nama']
                . ' (' . $metode['nomor'] . ')' . $pemilik;
        } else {
            $bank[] = (count($bank) + 1) . ') Bank ' . $metode['nama']
                . "\nNo. rek " . $metode['nomor'] . $pemilik;
        }
    }

    $utama = [];
    if ($bank !== []) {
        $utama[] = "Untuk transfer bisa melalui:\n" . implode("\n", $bank);
    }
    if ($catatan !== '') {
        $utama[] = $catatan;
    }
    if ($qrisDipilih) {
        $urlQris = salamUrlFileQrCodePembayaran($config);
        if ($urlQris !== '') {
            $utama[] = "*Bayar via QRIS*\n" . $urlQris;
        } else {
            $utama[] = 'Pembayaran melalui QRIS dipilih, tetapi gambar kode QRIS belum tersedia. Silakan hubungi admin.';
        }
    }
    if ($nomorWhatsApp !== '') {
        $utama[] = 'Konfirmasikan pembayaran ke nomor wa.me/' . $nomorWhatsApp;
    }

    $bagian = $utama === [] ? [] : [implode("\n\n", $utama)];
    if ($ewallet !== []) {
        $bagian[] = "Pembayaran bulanan bisa melalui e-wallet seperti:\n" . implode("\n", $ewallet);
    }

    return $bagian === []
        ? 'Hubungi admin Billing untuk informasi pembayaran.'
        : implode("\n--------------------------------------------\n", $bagian);
}

/**
 * Menambahkan field lama pada hasil baca supaya halaman lama yang masih
 * memanggil nama_bank/nama_ewallet tidak langsung error.
 */
function salamTambahkanFieldKompatibilitas(array $config): array
{
    $config['nama_bank'] = '';
    $config['nomor_rekening'] = '';
    $config['nama_ewallet'] = '';
    $config['nomor_ewallet'] = '';
    $config['atas_nama'] = '';

    foreach ($config['metode_pembayaran'] ?? [] as $metode) {
        if (($metode['jenis'] ?? '') === 'bank' && $config['nama_bank'] === '') {
            $config['nama_bank'] = (string) ($metode['nama'] ?? '');
            $config['nomor_rekening'] = (string) ($metode['nomor'] ?? '');
            $config['atas_nama'] = (string) ($metode['atas_nama'] ?? '');
        }

        if (($metode['jenis'] ?? '') === 'ewallet' && $config['nama_ewallet'] === '') {
            $config['nama_ewallet'] = (string) ($metode['nama'] ?? '');
            $config['nomor_ewallet'] = (string) ($metode['nomor'] ?? '');
            if ($config['atas_nama'] === '') {
                $config['atas_nama'] = (string) ($metode['atas_nama'] ?? '');
            }
        }
    }

    return $config;
}

function salamSemuaConfigWilayah(): array
{
    $defaults = salamConfigDefaultWilayah();
    $saved = salamBacaConfigWilayahFile();
    $merged = $defaults;

    foreach ($saved as $rawKey => $value) {
        if (!is_array($value)) {
            continue;
        }

        $key = function_exists('salamNormalisasiKunci')
            ? salamNormalisasiKunci((string) $rawKey)
            : strtolower(preg_replace('/[^a-z0-9]+/i', '', (string) $rawKey) ?? '');

        if ($key === '') {
            continue;
        }

        $wilayah = trim((string) ($value['wilayah'] ?? $rawKey));
        if (function_exists('salamNamaWilayahDariAlamat')) {
            $wilayah = salamNamaWilayahDariAlamat($wilayah);
        } elseif (function_exists('salamNormalisasiAlamatInput')) {
            $wilayah = salamNormalisasiAlamatInput($wilayah);
        } else {
            $wilayah = strtoupper($wilayah);
        }

        if ($wilayah === '') {
            continue;
        }
        $key = function_exists('salamNormalisasiKunci')
            ? salamNormalisasiKunci($wilayah)
            : strtolower(preg_replace('/[^a-z0-9]+/i', '', $wilayah) ?? '');
        if ($key === '') {
            continue;
        }

        $base = $merged[$key] ?? salamBuatConfigDefault($wilayah);

        // Migrasi config lama hanya bila field pembayaran memang ada di file JSON.
        if (array_key_exists('metode_pembayaran', $value)) {
            $value['metode_pembayaran'] = salamNormalisasiMetodePembayaran($value);
        } elseif (salamConfigMemilikiDataPembayaranLama($value)) {
            $value['metode_pembayaran'] = salamNormalisasiMetodePembayaran($value);
        }

        $merged[$key] = array_merge($base, $value, ['wilayah' => $wilayah]);
    }

    foreach ($merged as $key => &$config) {
        $namaWilayah = trim((string) ($config['wilayah'] ?? strtoupper($key)));
        if ($namaWilayah === '') {
            $namaWilayah = strtoupper($key);
        }

        if (trim((string) ($config['nama_layanan'] ?? '')) === '') {
            $config['nama_layanan'] = 'Billing ' . $namaWilayah;
        }

        $config['metode_pembayaran'] = salamNormalisasiMetodePembayaran($config);
        $config['nomor_whatsapp'] = salamNormalisasiNomorConfig($config['nomor_whatsapp'] ?? '');
        $config['catatan_pembayaran'] = trim((string) ($config['catatan_pembayaran'] ?? ''));
        $config['info_pembayaran'] = salamBangunInfoPembayaran($config);
        $config = salamTambahkanFieldKompatibilitas($config);
    }
    unset($config);

    return $merged;
}

function salamSimpanConfigWilayah(string $wilayah, array $values): bool
{
    if (function_exists('salamNamaWilayahDariAlamat')) {
        $wilayah = salamNamaWilayahDariAlamat($wilayah);
        $key = salamNormalisasiKunci($wilayah);
    } elseif (function_exists('salamNormalisasiAlamatInput')) {
        $wilayah = salamNormalisasiAlamatInput($wilayah);
        $key = salamNormalisasiKunci($wilayah);
    } else {
        $wilayah = strtoupper(trim($wilayah));
        $key = strtolower(preg_replace('/[^a-z0-9]+/i', '', $wilayah) ?? '');
    }

    if ($wilayah === '' || $key === '') {
        return false;
    }

    $saved = salamBacaConfigWilayahFile();
    $current = is_array($saved[$key] ?? null) ? $saved[$key] : [];

    $formMengirimMetode = array_key_exists('metode_pembayaran', $values)
        || array_key_exists('metode_jenis', $values)
        || array_key_exists('metode_nama', $values)
        || array_key_exists('metode_nomor', $values)
        || array_key_exists('metode_atas_nama', $values);

    if ($formMengirimMetode) {
        $metodePembayaran = salamAmbilMetodePembayaranDariForm($values);
    } elseif (salamConfigMemilikiDataPembayaranLama($values)) {
        $metodePembayaran = salamNormalisasiMetodePembayaran($values);
    } else {
        $metodePembayaran = salamNormalisasiMetodePembayaran($current);
    }

    // Bersihkan field pembayaran versi lama dari JSON.
    foreach ([
        'jenis_pembayaran',
        'nama_bank',
        'nomor_rekening',
        'nama_ewallet',
        'nomor_ewallet',
        'atas_nama',
    ] as $legacyKey) {
        unset($current[$legacyKey]);
    }

    $saved[$key] = array_merge($current, [
        'wilayah' => $wilayah,
        'nama_layanan' => trim((string) (
            $values['nama_layanan']
            ?? $current['nama_layanan']
            ?? ('Billing ' . $wilayah)
        )),
        'metode_pembayaran' => $metodePembayaran,
        'qris_image' => trim((string) (
            $values['qris_image']
            ?? $current['qris_image']
            ?? ''
        )),
        'nomor_whatsapp' => salamNormalisasiNomorConfig(
            $values['nomor_whatsapp'] ?? $current['nomor_whatsapp'] ?? ''
        ),
        'teks_tagihan' => trim((string) ($values['teks_tagihan'] ?? $current['teks_tagihan'] ?? '')),
        'teks_resi' => trim((string) ($values['teks_resi'] ?? $current['teks_resi'] ?? '')),
        'catatan_pembayaran' => trim((string) (
            $values['catatan_pembayaran']
            ?? $current['catatan_pembayaran']
            ?? ''
        )),
    ]);

    $json = json_encode(
        $saved,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    if ($json === false) {
        return false;
    }

    return salamTulisConfigWilayah($json . PHP_EOL);
}

function salamPastikanConfigWilayah(string $wilayah): bool
{
    $key = function_exists('salamNormalisasiKunci')
        ? salamNormalisasiKunci($wilayah)
        : strtolower(preg_replace('/[^a-z0-9]+/i', '', $wilayah) ?? '');

    if ($key === '') {
        return false;
    }

    $saved = salamBacaConfigWilayahFile();
    if (isset($saved[$key]) && is_array($saved[$key])) {
        return true;
    }

    return salamSimpanConfigWilayah($wilayah, [
        'nama_layanan' => 'Billing ' . strtoupper(trim($wilayah)),
        'metode_pembayaran' => [],
        'catatan_pembayaran' => 'Konfirmasikan pembayaran kepada admin wilayah '
            . strtoupper(trim($wilayah)) . '.',
    ]);
}

function salamTemplatePesanDefault(): array
{
    return [
        'teks_tagihan' => "Pelanggan Yth.\nBapak/Ibu/Sdr : {nama}\n"
            . "--------------------------------------------\n{rincian}\n"
            . "--------------------------------------------\n{pembayaran}\n"
            . "--------------------------------------------\n"
            . "Abaikan informasi ini jika Anda telah melakukan pembayaran. Terima kasih.",
        'teks_resi' => "Halo Bapak/Ibu {nama},\n\nPembayaran {layanan} telah dikonfirmasi.\n\n"
            . "{rincian}\n\nTerima kasih.",
    ];
}

function salamTemplatePesanBilling(string $jenis, array $config): string
{
    $teks = trim((string) ($config[$jenis] ?? ''));
    return $teks !== '' ? $teks : salamTemplatePesanDefault()[$jenis];
}

function salamKontakResi(array $config): string
{
    $nomor = salamNormalisasiNomorConfig($config['nomor_whatsapp'] ?? '');
    return $nomor === '' ? '' : 'https://wa.me/'.$nomor;
}

function salamPetugasResi(array $item): string
{
    $nama = trim((string)($item['petugas'] ?? ''));
    return in_array($nama, ['Data lama', '-'], true) ? '' : $nama;
}

function salamPesanResi(array $data, array $item, array $config, ?array $alokasiDipilih = null): string
{
    $template = salamTemplatePesanBilling('teks_resi', $config);
    if (!str_contains($template, '{rincian}')) $template .= "\n{rincian}";
    $alokasi = $alokasiDipilih ?? ($item['alokasi'] ?? []);
    $id = $alokasi[0]['resi_id'] ?? $item['id'] ?? null;
    $lines = ['Bukti pembayaran internet'.($id ? ' #P-'.$id : ''), 'ID Pelanggan: '.$data['id_pelanggan']];
    $paket = trim((string)($data['paket'] ?? ''));
    if ($paket !== '' && $paket !== '-') $lines[] = 'Paket: '.$paket;
    if (!empty($item['tanggal_bayar'])) $lines[] = 'Tanggal bayar: '.salamBulananIndonesia($item['tanggal_bayar'],true);
    $petugas = salamPetugasResi($item);
    if ($petugas !== '') $lines[] = 'Petugas: '.$petugas;
    if ($alokasi) {
        foreach ($alokasi as $bagian) {
            $lines[] = salamBulananIndonesia(substr((string)$bagian['periode'],0,7).'-01',false).': '.salamRupiah($bagian['nominal'])
                . ($bagian['sisa'] > 0 ? ' (kurang '.salamRupiah($bagian['sisa']).')' : ' (Lunas)');
        }
        $lines[] = 'Total pembayaran periode terpilih: '.salamRupiah(array_sum(array_column($alokasi,'nominal')));
    } else {
        $lines[] = 'Periode: '.salamBulananIndonesia(substr((string)$data['periode'],0,7).'-01',false);
        $lines[] = 'Tagihan: '.salamRupiah($item['tagihan'] ?? $data['tagihan']);
        $lines[] = 'Diterima: '.salamRupiah($item['nominal']);
        $lines[] = 'Sisa saat transaksi: '.salamRupiah($item['sisa']);
        $lines[] = 'Status saat transaksi: '.($item['sisa'] > 0 ? 'Kurang Bayar' : 'Lunas');
    }
    $kontak = salamKontakResi($config);
    if ($kontak !== '' && !str_contains($template, $kontak)) {
        $lines[] = "\nUntuk konfirmasi lebih lanjut, hubungi admin melalui WhatsApp:\n".$kontak;
    }
    return strtr($template, [
        '{nama}'=>$data['nama'], '{layanan}'=>salamNamaLayananUntukAlamat($data['alamat'] ?? ''),
        '{rincian}'=>implode("\n",$lines),
    ]);
}

function salamConfigPembayaranBilling(): array
{
    $config = salamSemuaConfigWilayah()['samiran']
        ?? salamBuatConfigDefault('SAMIRAN', [], '', '');

    if ($config['nama_layanan'] === 'Billing SAMIRAN' || $config['nama_layanan'] === '') {
        $config['nama_layanan'] = 'Reguler CLEON';
    }
    $config['info_pembayaran'] = salamBangunInfoPembayaran($config);

    return $config;
}

function salamConfigUntukAlamat(?string $alamat): array
{
    return salamConfigPembayaranBilling();
}

function salamNamaLayananUntukAlamat(?string $alamat): string
{
    return salamConfigUntukAlamat($alamat)['nama_layanan'];
}

function salamInfoPembayaranUntukAlamat(?string $alamat): string
{
    return salamConfigUntukAlamat($alamat)['info_pembayaran'];
}

// Tetap tersedia agar kode lama yang memanggil konstanta ini tidak error.
if (!defined('SALAM_INFO_PEMBAYARAN')) {
    define('SALAM_INFO_PEMBAYARAN', salamConfigPembayaranBilling()['info_pembayaran']);
}
