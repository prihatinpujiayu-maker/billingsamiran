<?php

/**
 * Helper XLSX untuk Rekapitulasi Keuangan dan Bagi Hasil Internal SAMIRAN / UKOOMED.
 * Menghasilkan file Excel (.xlsx) murni OpenXML dengan template tabel standar,
 * warna kolom rapi, auto-filter, frozen pane, dan kolom tetap tersedia lengkap meski kosong.
 */

if (!function_exists('keuXlsxEscape')) {
    function keuXlsxEscape($value): string {
        return htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('keuXlsxCol')) {
    function keuXlsxCol(int $number): string {
        $col = '';
        while ($number > 0) {
            $number--;
            $col = chr(65 + ($number % 26)) . $col;
            $number = intdiv($number, 26);
        }
        return $col;
    }
}

if (!function_exists('keuXlsxTextCell')) {
    function keuXlsxTextCell(string $cell, $value, int $style = 0): string {
        return '<c r="' . $cell . '" t="inlineStr" s="' . $style . '"><is><t xml:space="preserve">'
            . keuXlsxEscape((string) $value)
            . '</t></is></c>';
    }
}

if (!function_exists('keuXlsxNumberCell')) {
    function keuXlsxNumberCell(string $cell, $value, int $style = 0): string {
        $num = is_numeric($value) ? (float) $value : 0;
        return '<c r="' . $cell . '" t="n" s="' . $style . '"><v>' . $num . '</v></c>';
    }
}

/**
 * Stylesheet OpenXML yang mendukung:
 * - Font: Normal, Bold, Colored
 * - Fills: Header Biru (#2F80B7), Hijau (#16A34A), Merah (#DC2626), Dark Slate (#334155), Tint
 * - Format Mata Uang: "Rp" #,##0
 * - Border tipis rapi pada semua sel tabel
 */
function keuXlsxGetStylesXml(): string {
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="&quot;Rp&quot; #,##0"/></numFmts>'
        . '<fonts count="9">'
        . '<font><sz val="10"/><name val="Arial"/></font>' // 0: Normal
        . '<font><b/><color rgb="FFFFFFFF"/><sz val="13"/><name val="Arial"/></font>' // 1: Title Banner
        . '<font><i/><color rgb="FF475569"/><sz val="9.5"/><name val="Arial"/></font>' // 2: Subtitle
        . '<font><b/><color rgb="FFFFFFFF"/><sz val="10"/><name val="Arial"/></font>' // 3: Bold White
        . '<font><b/><sz val="10"/><name val="Arial"/></font>' // 4: Bold Normal
        . '<font><b/><color rgb="FF15803D"/><sz val="10"/><name val="Arial"/></font>' // 5: Bold Green
        . '<font><b/><color rgb="FFB91C1C"/><sz val="10"/><name val="Arial"/></font>' // 6: Bold Red
        . '<font><color rgb="FF64748B"/><sz val="9.5"/><name val="Arial"/></font>' // 7: Muted
        . '<font><b/><color rgb="FF0284C7"/><sz val="10"/><name val="Arial"/></font>' // 8: Bold Blue
        . '</fonts>'
        . '<fills count="12">'
        . '<fill><patternFill patternType="none"/></fill>' // 0
        . '<fill><patternFill patternType="gray125"/></fill>' // 1
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF0F2F4F"/></patternFill></fill>' // 2: Dark Navy Title
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF2F80B7"/></patternFill></fill>' // 3: Blue Section/Table Header
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF16A34A"/></patternFill></fill>' // 4: Green Header
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFDC2626"/></patternFill></fill>' // 5: Red Header
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF334155"/></patternFill></fill>' // 6: Dark Slate Header
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/></patternFill></fill>' // 7: Light Gray zebra
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCFCE7"/></patternFill></fill>' // 8: Light Green
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>' // 9: Light Red
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFEAF3FB"/></patternFill></fill>' // 10: Light Blue Tint
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFEF9C3"/></patternFill></fill>' // 11: Light Yellow
        . '</fills>'
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>' // 0: None
        . '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/></border>' // 1: Thin
        . '</borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="22">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>' // 0: Default
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 1: Title
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' // 2: Subtitle
        . '<xf numFmtId="0" fontId="3" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' // 3: Blue Header
        . '<xf numFmtId="0" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' // 4: Green Header
        . '<xf numFmtId="0" fontId="3" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' // 5: Red Header
        . '<xf numFmtId="0" fontId="3" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' // 6: Dark Slate Header
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' // 7: Cell Left Normal
        . '<xf numFmtId="0" fontId="4" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' // 8: Cell Left Bold
        . '<xf numFmtId="0" fontId="0" fillId="10" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' // 9: Cell Left Tint
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>' // 10: Num Currency Normal
        . '<xf numFmtId="164" fontId="4" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>' // 11: Num Currency Bold
        . '<xf numFmtId="164" fontId="5" fillId="8" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>' // 12: Num Currency Green Bold
        . '<xf numFmtId="164" fontId="6" fillId="9" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>' // 13: Num Currency Red Bold
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 14: Cell Center Normal
        . '<xf numFmtId="0" fontId="4" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 15: Cell Center Bold
        . '<xf numFmtId="0" fontId="5" fillId="8" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 16: Badge Green Center
        . '<xf numFmtId="0" fontId="6" fillId="9" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 17: Badge Red Center
        . '<xf numFmtId="0" fontId="7" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 18: Cell Center Muted
        . '<xf numFmtId="0" fontId="7" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>' // 19: Cell Left Muted
        . '<xf numFmtId="0" fontId="4" fillId="11" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 20: Badge Yellow Center
        . '<xf numFmtId="164" fontId="8" fillId="10" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>' // 21: Num Blue Bold
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';
}

function keuXlsxSendFile(string $tempFile, string $filenameBase): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filenameBase . '.xlsx"');
    header('Content-Length: ' . filesize($tempFile));
    header('Cache-Control: max-age=0, must-revalidate');
    header('Pragma: public');

    readfile($tempFile);
    @unlink($tempFile);
    exit;
}

/**
 * Export XLSX Rekapitulasi Keuangan
 * Menghasilkan file .xlsx dengan 2 sheet:
 * 1. Rekap Keuangan (Laporan lengkap dengan kartu ringkasan, rincian, dan jurnal)
 * 2. Transaksi Operasional (Tabel standar baris 1 header dengan autoFilter & frozen pane)
 */
function salamExportKeuanganXlsx(
    array $ringkasan,
    array $transaksiList,
    string $filenameBase,
    string $periodeLabel
): void {
    if (!class_exists('ZipArchive')) {
        http_response_code(500);
        exit('Export XLSX membutuhkan ekstensi PHP ZIP. Aktifkan extension=zip di php.ini server Anda.');
    }

    $stylesXml = keuXlsxGetStylesXml();

    // =========================================================================
    // SHEET 1: REKAP KEUANGAN
    // =========================================================================
    $sheet1Rows = [];
    $mergeCells1 = [];

    // Row 1: Title Banner
    $sheet1Rows[] = '<row r="1" ht="30" customHeight="1">'
        . keuXlsxTextCell('A1', 'LAPORAN REKAPITULASI KEUANGAN OPERASIONAL', 1)
        . keuXlsxTextCell('B1', '', 1) . keuXlsxTextCell('C1', '', 1) . keuXlsxTextCell('D1', '', 1)
        . keuXlsxTextCell('E1', '', 1) . keuXlsxTextCell('F1', '', 1) . keuXlsxTextCell('G1', '', 1) . keuXlsxTextCell('H1', '', 1)
        . '</row>';
    $mergeCells1[] = 'A1:H1';

    // Row 2: Subtitle
    $sheet1Rows[] = '<row r="2" ht="20" customHeight="1">'
        . keuXlsxTextCell('A2', 'Sistem Billing SAMIRAN / UKOOMED | Periode: ' . $periodeLabel . ' | Dicetak: ' . date('d F Y, H:i'), 2)
        . '</row>';
    $mergeCells1[] = 'A2:H2';

    // Row 3: Blank
    $sheet1Rows[] = '<row r="3" ht="10" customHeight="1"></row>';

    // Row 4: Section 1 Header (Blue)
    $sheet1Rows[] = '<row r="4" ht="24" customHeight="1">'
        . keuXlsxTextCell('A4', '1. RINGKASAN REKAPITULASI KEUANGAN', 3)
        . keuXlsxTextCell('B4', '', 3) . keuXlsxTextCell('C4', '', 3) . keuXlsxTextCell('D4', '', 3)
        . keuXlsxTextCell('E4', '', 3) . keuXlsxTextCell('F4', '', 3) . keuXlsxTextCell('G4', '', 3) . keuXlsxTextCell('H4', '', 3)
        . '</row>';
    $mergeCells1[] = 'A4:H4';

    // Row 5: Dua dari tiga angka utama pada halaman rekapitulasi
    $sheet1Rows[] = '<row r="5" ht="20" customHeight="1">'
        . keuXlsxTextCell('A5', 'Total Pemasukan Aktual', 9) . keuXlsxTextCell('B5', '', 9) . keuXlsxTextCell('C5', '', 9)
        . keuXlsxNumberCell('D5', $ringkasan['pemasukan']['total_aktual'] ?? 0, 11)
        . keuXlsxTextCell('E5', 'Total Pengeluaran Aktual', 7) . keuXlsxTextCell('F5', '', 7) . keuXlsxTextCell('G5', '', 7)
        . keuXlsxNumberCell('H5', $ringkasan['pengeluaran']['total_aktual'] ?? 0, 11)
        . '</row>';
    $mergeCells1[] = 'A5:C5';
    $mergeCells1[] = 'E5:G5';

    // Row 6: Selisih pemasukan dan pengeluaran pada periode terpilih.
    $sheet1Rows[] = '<row r="6" ht="20" customHeight="1">'
        . keuXlsxTextCell('A6', 'Selisih Pemasukan dan Pengeluaran', 8) . keuXlsxTextCell('B6', '', 8) . keuXlsxTextCell('C6', '', 8)
        . keuXlsxNumberCell('D6', $ringkasan['saldo_kas'] ?? 0, 21)
        . keuXlsxTextCell('E6', '', 8) . keuXlsxTextCell('F6', '', 8) . keuXlsxTextCell('G6', '', 8) . keuXlsxTextCell('H6', '', 8)
        . '</row>';
    $mergeCells1[] = 'A6:C6';
    $mergeCells1[] = 'E6:G6';

    // Row 7: Nilai rumus PIC Excel terpisah dari selisih periode.
    $sheet1Rows[] = '<row r="7" ht="20" customHeight="1">'
        . keuXlsxTextCell('A7', 'Total Penyetoran (Rumus Excel)', 8) . keuXlsxTextCell('B7', '', 8) . keuXlsxTextCell('C7', '', 8)
        . keuXlsxNumberCell('D7', $ringkasan['total_penyetoran_excel'] ?? 0, 13)
        . keuXlsxTextCell('E7', 'Berdasarkan rumus penyetoran tersendiri', 7)
        . '</row>';
    $mergeCells1[] = 'A7:C7';
    $mergeCells1[] = 'E7:H7';

    // Row 8: Rumus PIC dan batas pencocokan sumber instalasi.
    $sheet1Rows[] = '<row r="8" ht="30" customHeight="1">'
        . keuXlsxTextCell('A8', 'Catatan: pembayaran instalasi pelanggan dan setoran instalasi manual belum tertaut.', 7)
        . keuXlsxTextCell('E8', 'Rumus: Pendapatan Internet + Setoran Instalasi - Bagi Hasil Penarik - Operasional - Freelance.', 7)
        . '</row>';
    $mergeCells1[] = 'A8:D8';
    $mergeCells1[] = 'E8:H8';

    // Row 9: Blank
    $sheet1Rows[] = '<row r="9" ht="12" customHeight="1"></row>';

    // Row 10: Section 2 & 3 Headers (Green & Red)
    $sheet1Rows[] = '<row r="10" ht="24" customHeight="1">'
        . keuXlsxTextCell('A10', '2. RINCIAN PEMASUKAN TERCATAT', 4) . keuXlsxTextCell('B10', '', 4) . keuXlsxTextCell('C10', '', 4) . keuXlsxTextCell('D10', '', 4)
        . keuXlsxTextCell('E10', '3. RINCIAN PENGELUARAN TERCATAT', 5) . keuXlsxTextCell('F10', '', 5) . keuXlsxTextCell('G10', '', 5) . keuXlsxTextCell('H10', '', 5)
        . '</row>';
    $mergeCells1[] = 'A10:D10';
    $mergeCells1[] = 'E10:H10';

    // Row 11: Cat 1
    $sheet1Rows[] = '<row r="11" ht="20" customHeight="1">'
        . keuXlsxTextCell('A11', 'Pembayaran Internet Bulanan (Lunas)', 7) . keuXlsxTextCell('B11', '', 7) . keuXlsxTextCell('C11', '', 7)
        . keuXlsxNumberCell('D11', $ringkasan['pemasukan']['internet'] ?? 0, 10)
        . keuXlsxTextCell('E11', 'Biaya Operasional Tercatat', 7) . keuXlsxTextCell('F11', '', 7) . keuXlsxTextCell('G11', '', 7)
        . keuXlsxNumberCell('H11', $ringkasan['pengeluaran']['operasional'] ?? 0, 10)
        . '</row>';
    $mergeCells1[] = 'A11:C11';
    $mergeCells1[] = 'E11:G11';

    // Row 12: Cat 2
    $sheet1Rows[] = '<row r="12" ht="20" customHeight="1">'
        . keuXlsxTextCell('A12', 'Pembayaran + Setoran Biaya Instalasi (gabungan)', 7) . keuXlsxTextCell('B12', '', 7) . keuXlsxTextCell('C12', '', 7)
        . keuXlsxNumberCell('D12', $ringkasan['pemasukan']['instalasi'] ?? 0, 10)
        . keuXlsxTextCell('E12', 'Pembayaran Bagi Hasil (Penarik + Internal)', 7) . keuXlsxTextCell('F12', '', 7) . keuXlsxTextCell('G12', '', 7)
        . keuXlsxNumberCell('H12', $ringkasan['pengeluaran']['bagi_hasil'] ?? 0, 10)
        . '</row>';
    $mergeCells1[] = 'A12:C12';
    $mergeCells1[] = 'E12:G12';

    // Row 13: Cat 3
    $sheet1Rows[] = '<row r="13" ht="20" customHeight="1">'
        . keuXlsxTextCell('A13', 'Pemasukan Operasional Lainnya', 7) . keuXlsxTextCell('B13', '', 7) . keuXlsxTextCell('C13', '', 7)
        . keuXlsxNumberCell('D13', $ringkasan['pemasukan']['lainnya'] ?? 0, 10)
        . keuXlsxTextCell('E13', 'Upah Tenaga Freelance / Teknisi', 7) . keuXlsxTextCell('F13', '', 7) . keuXlsxTextCell('G13', '', 7)
        . keuXlsxNumberCell('H13', $ringkasan['pengeluaran']['freelance'] ?? 0, 10)
        . '</row>';
    $mergeCells1[] = 'A13:C13';
    $mergeCells1[] = 'E13:G13';

    // Row 14: Cat 4
    $sheet1Rows[] = '<row r="14" ht="20" customHeight="1">'
        . keuXlsxTextCell('A14', '', 7) . keuXlsxTextCell('B14', '', 7) . keuXlsxTextCell('C14', '', 7)
        . keuXlsxTextCell('D14', '', 7)
        . keuXlsxTextCell('E14', 'Pengeluaran Operasional Lainnya', 7) . keuXlsxTextCell('F14', '', 7) . keuXlsxTextCell('G14', '', 7)
        . keuXlsxNumberCell('H14', $ringkasan['pengeluaran']['lainnya'] ?? 0, 10)
        . '</row>';
    $mergeCells1[] = 'A14:C14';
    $mergeCells1[] = 'E14:G14';

    // Row 15: Subtotals
    $sheet1Rows[] = '<row r="15" ht="22" customHeight="1">'
        . keuXlsxTextCell('A15', 'Total Pemasukan Tercatat:', 8) . keuXlsxTextCell('B15', '', 8) . keuXlsxTextCell('C15', '', 8)
        . keuXlsxNumberCell('D15', $ringkasan['pemasukan']['total_aktual'] ?? 0, 12)
        . keuXlsxTextCell('E15', 'Total Pengeluaran Tercatat:', 8) . keuXlsxTextCell('F15', '', 8) . keuXlsxTextCell('G15', '', 8)
        . keuXlsxNumberCell('H15', $ringkasan['pengeluaran']['total_aktual'] ?? 0, 13)
        . '</row>';
    $mergeCells1[] = 'A15:C15';
    $mergeCells1[] = 'E15:G15';

    // Row 16: Blank
    $sheet1Rows[] = '<row r="16" ht="12" customHeight="1"></row>';

    // Row 17: Section 4 Header (Dark Slate)
    $sheet1Rows[] = '<row r="17" ht="24" customHeight="1">'
        . keuXlsxTextCell('A17', '4. CATATAN TRANSAKSI OPERASIONAL', 6)
        . keuXlsxTextCell('B17', '', 6) . keuXlsxTextCell('C17', '', 6) . keuXlsxTextCell('D17', '', 6)
        . keuXlsxTextCell('E17', '', 6) . keuXlsxTextCell('F17', '', 6) . keuXlsxTextCell('G17', '', 6) . keuXlsxTextCell('H17', '', 6)
        . '</row>';
    $mergeCells1[] = 'A17:H17';

    // Row 18: Table Headers
    $headersJurnal = ['No', 'Tanggal', 'Jenis', 'Kategori', 'Keterangan', 'Sumber / Ref', 'Pihak Terkait', 'Nominal (Rp)'];
    $headerCells = '';
    foreach ($headersJurnal as $idx => $hdr) {
        $headerCells .= keuXlsxTextCell(keuXlsxCol($idx + 1) . '18', $hdr, 3);
    }
    $sheet1Rows[] = '<row r="18" ht="26" customHeight="1">' . $headerCells . '</row>';

    // Rows 19+: Data Rows
    $currRow = 19;
    if (!empty($transaksiList)) {
        $no = 1;
        foreach ($transaksiList as $trx) {
            $jenisTransaksi = (string) ($trx['jenis_transaksi'] ?? $trx['jenis'] ?? '');
            $isMasuk = in_array($jenisTransaksi, ['pemasukan', 'masuk'], true);
            $badgeStyle = $isMasuk ? 16 : 17;
            $jenisLabel = $isMasuk ? 'Pemasukan' : 'Pengeluaran';
            $tanggalTransaksi = $trx['tanggal_transaksi'] ?? $trx['tanggal'] ?? '-';
            $kategoriTransaksi = ucwords(str_replace('_', ' ', (string) ($trx['kategori'] ?? '-')));
            $sheet1Rows[] = '<row r="' . $currRow . '" ht="22" customHeight="1">'
                . keuXlsxNumberCell('A' . $currRow, $no++, 14)
                . keuXlsxTextCell('B' . $currRow, $tanggalTransaksi, 14)
                . keuXlsxTextCell('C' . $currRow, $jenisLabel, $badgeStyle)
                . keuXlsxTextCell('D' . $currRow, $kategoriTransaksi, 7)
                . keuXlsxTextCell('E' . $currRow, $trx['keterangan'] ?? '-', 7)
                . keuXlsxTextCell('F' . $currRow, $trx['sumber_transaksi'] ?? '-', 7)
                . keuXlsxTextCell('G' . $currRow, $trx['penerima_pembayar'] ?: '-', 7)
                . keuXlsxNumberCell('H' . $currRow, $trx['nominal'] ?? 0, 10)
                . '</row>';
            $currRow++;
        }
    } else {
        // Kolom-kolom tetap tersedia lengkap dengan baris template walau kosong
        for ($k = 1; $k <= 3; $k++) {
            $sheet1Rows[] = '<row r="' . $currRow . '" ht="22" customHeight="1">'
                . keuXlsxNumberCell('A' . $currRow, $k, 18)
                . keuXlsxTextCell('B' . $currRow, '-', 18)
                . keuXlsxTextCell('C' . $currRow, '-', 18)
                . keuXlsxTextCell('D' . $currRow, '-', 19)
                . keuXlsxTextCell('E' . $currRow, $k === 1 ? '(Belum ada transaksi manual periode ini)' : '-', 19)
                . keuXlsxTextCell('F' . $currRow, '-', 19)
                . keuXlsxTextCell('G' . $currRow, '-', 19)
                . keuXlsxNumberCell('H' . $currRow, 0, 10)
                . '</row>';
            $currRow++;
        }
    }

    $cols1 = '<col min="1" max="1" width="8" customWidth="1"/>'
        . '<col min="2" max="2" width="15" customWidth="1"/>'
        . '<col min="3" max="3" width="16" customWidth="1"/>'
        . '<col min="4" max="4" width="26" customWidth="1"/>'
        . '<col min="5" max="5" width="36" customWidth="1"/>'
        . '<col min="6" max="6" width="22" customWidth="1"/>'
        . '<col min="7" max="7" width="22" customWidth="1"/>'
        . '<col min="8" max="8" width="22" customWidth="1"/>';

    $mergeXml1 = '<mergeCells count="' . count($mergeCells1) . '">';
    foreach ($mergeCells1 as $m) $mergeXml1 .= '<mergeCell ref="' . $m . '"/>';
    $mergeXml1 .= '</mergeCells>';

    $sheet1Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"/></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="18"/>'
        . '<cols>' . $cols1 . '</cols>'
        . '<sheetData>' . implode('', $sheet1Rows) . '</sheetData>'
        . $mergeXml1
        . '<pageMargins left="0.25" right="0.25" top="0.35" bottom="0.35" header="0.15" footer="0.15"/>'
        . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';

    // =========================================================================
    // SHEET 2: TRANSAKSI OPERASIONAL (Tabular standar, autoFilter, frozen pane)
    // =========================================================================
    $sheet2Rows = [];
    $sheet2Headers = ['No', 'Tanggal', 'Jenis Transaksi', 'Kategori', 'Keterangan', 'Sumber / Ref', 'Pihak Terkait / Penerima', 'Nominal (Rp)'];
    $s2Hdr = '';
    foreach ($sheet2Headers as $idx => $hdr) {
        $s2Hdr .= keuXlsxTextCell(keuXlsxCol($idx + 1) . '1', $hdr, 3);
    }
    $sheet2Rows[] = '<row r="1" ht="32" customHeight="1">' . $s2Hdr . '</row>';

    $s2Row = 2;
    if (!empty($transaksiList)) {
        $no = 1;
        foreach ($transaksiList as $trx) {
            $badgeStyle = ($trx['jenis'] ?? '') === 'masuk' ? 16 : 17;
            $jenisLabel = ($trx['jenis'] ?? '') === 'masuk' ? 'Pemasukan' : 'Pengeluaran';
            $sheet2Rows[] = '<row r="' . $s2Row . '" ht="24" customHeight="1">'
                . keuXlsxNumberCell('A' . $s2Row, $no++, 14)
                . keuXlsxTextCell('B' . $s2Row, $trx['tanggal'] ?? '-', 14)
                . keuXlsxTextCell('C' . $s2Row, $jenisLabel, $badgeStyle)
                . keuXlsxTextCell('D' . $s2Row, $trx['kategori'] ?? '-', 7)
                . keuXlsxTextCell('E' . $s2Row, $trx['keterangan'] ?? '-', 7)
                . keuXlsxTextCell('F' . $s2Row, $trx['sumber_transaksi'] ?? '-', 7)
                . keuXlsxTextCell('G' . $s2Row, $trx['penerima_pembayar'] ?: '-', 7)
                . keuXlsxNumberCell('H' . $s2Row, $trx['nominal'] ?? 0, 10)
                . '</row>';
            $s2Row++;
        }
    } else {
        $sheet2Rows[] = '<row r="2" ht="24" customHeight="1">'
            . keuXlsxNumberCell('A2', 1, 18)
            . keuXlsxTextCell('B2', '-', 18)
            . keuXlsxTextCell('C2', '-', 18)
            . keuXlsxTextCell('D2', '-', 19)
            . keuXlsxTextCell('E2', '(Belum ada transaksi manual)', 19)
            . keuXlsxTextCell('F2', '-', 19)
            . keuXlsxTextCell('G2', '-', 19)
            . keuXlsxNumberCell('H2', 0, 10)
            . '</row>';
        $s2Row = 3;
    }

    $lastRowS2 = max(2, $s2Row - 1);
    $sheet2Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="20"/>'
        . '<cols>' . $cols1 . '</cols>'
        . '<sheetData>' . implode('', $sheet2Rows) . '</sheetData>'
        . '<autoFilter ref="A1:H' . $lastRowS2 . '"/>'
        . '<pageMargins left="0.25" right="0.25" top="0.35" bottom="0.35" header="0.15" footer="0.15"/>'
        . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';

    // =========================================================================
    // WORKBOOK & PACKAGE RELS
    // =========================================================================
    $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>'
        . '<sheet name="Rekap Keuangan" sheetId="1" r:id="rId1"/>'
        . '<sheet name="Transaksi Operasional" sheetId="2" r:id="rId2"/>'
        . '</sheets>'
        . '</workbook>';

    $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';

    $rootRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $tempFile = tempnam(sys_get_temp_dir(), 'salam_keu_xlsx_');
    if ($tempFile === false) {
        http_response_code(500);
        exit('Gagal membuat file sementara.');
    }

    $zip = new ZipArchive();
    if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        @unlink($tempFile);
        http_response_code(500);
        exit('Gagal membuat file Excel.');
    }

    $zip->addFromString('[Content_Types].xml', $contentTypesXml);
    $zip->addFromString('_rels/.rels', $rootRelsXml);
    $zip->addFromString('xl/workbook.xml', $workbookXml);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
    $zip->addFromString('xl/styles.xml', $stylesXml);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1Xml);
    $zip->addFromString('xl/worksheets/sheet2.xml', $sheet2Xml);
    $zip->close();

    keuXlsxSendFile($tempFile, $filenameBase);
}

/**
 * Export XLSX Bagi Hasil Internal
 * Menghasilkan file .xlsx dengan 3 sheet:
 * 1. Rekap Bagi Hasil (dasar penerimaan dan hak tetap Admin Samiran 7%)
 * 2. Rekap Bulanan (sesuai rentang filter di halaman)
 * 3. Riwayat Pembayaran (Tabel pencairan bagi hasil lengkap)
 */
function salamExportBagiHasilXlsx(
    array $hitung,
    array $riwayat,
    string $filenameBase,
    string $periodeLabel
): void {
    if (!class_exists('ZipArchive')) {
        http_response_code(500);
        exit('Export XLSX membutuhkan ekstensi PHP ZIP. Aktifkan extension=zip di php.ini server Anda.');
    }

    $totalHakBagiHasil = array_sum(array_map(static function (array $item): float {
        return (float) ($item['nominal_bagi_hasil'] ?? 0);
    }, $hitung['items'] ?? []));
    $snapshotLama = !empty($hitung['snapshot_tersimpan']) && (
        count($hitung['items'] ?? []) !== 1
        || (string) (($hitung['items'][0]['nama_penerima'] ?? '') ?: '') !== 'Admin Samiran'
        || abs((float) ($hitung['items'][0]['persentase'] ?? 0) - 7.0) > 0.001
        || abs((float) ($hitung['items'][0]['persen_operasional'] ?? 0)) > 0.001
    );
    $stylesXml = keuXlsxGetStylesXml();

    // =========================================================================
    // SHEET 1: REKAP BAGI HASIL
    // =========================================================================
    $sheet1Rows = [];
    $mergeCells1 = [];

    // Row 1: Title
    $sheet1Rows[] = '<row r="1" ht="30" customHeight="1">'
        . keuXlsxTextCell('A1', 'LAPORAN PERHITUNGAN & PEMBAGIAN HASIL INTERNAL', 1)
        . keuXlsxTextCell('B1', '', 1) . keuXlsxTextCell('C1', '', 1) . keuXlsxTextCell('D1', '', 1)
        . keuXlsxTextCell('E1', '', 1) . keuXlsxTextCell('F1', '', 1) . keuXlsxTextCell('G1', '', 1) . keuXlsxTextCell('H1', '', 1)
        . '</row>';
    $mergeCells1[] = 'A1:H1';

    // Row 2: Subtitle
    $sheet1Rows[] = '<row r="2" ht="20" customHeight="1">'
        . keuXlsxTextCell('A2', 'Sistem Billing SAMIRAN / UKOOMED | Periode: ' . $periodeLabel . ' | Dicetak: ' . date('d F Y, H:i'), 2)
        . '</row>';
    $mergeCells1[] = 'A2:H2';

    // Row 3: Blank
    $sheet1Rows[] = '<row r="3" ht="10" customHeight="1"></row>';

    // Row 4: Section 1 Header (Blue)
    $sheet1Rows[] = '<row r="4" ht="24" customHeight="1">'
        . keuXlsxTextCell('A4', $snapshotLama ? '1. RINGKASAN SNAPSHOT BAGI HASIL LAMA' : '1. DASAR PENERIMAAN & HAK TETAP ADMIN SAMIRAN (7%)', 3)
        . keuXlsxTextCell('B4', '', 3) . keuXlsxTextCell('C4', '', 3) . keuXlsxTextCell('D4', '', 3)
        . keuXlsxTextCell('E4', '', 3) . keuXlsxTextCell('F4', '', 3) . keuXlsxTextCell('G4', '', 3) . keuXlsxTextCell('H4', '', 3)
        . '</row>';
    $mergeCells1[] = 'A4:H4';

    // Row 5: Penerimaan Kotor
    $sheet1Rows[] = '<row r="5" ht="20" customHeight="1">'
        . keuXlsxTextCell('A5', 'Penerimaan Tagihan Internet', 9)
        . keuXlsxTextCell('B5', '', 9) . keuXlsxTextCell('C5', '', 9) . keuXlsxTextCell('D5', '', 9) . keuXlsxTextCell('E5', '', 9)
        . keuXlsxNumberCell('F5', $hitung['pemasukan_kotor'] ?? 0, 11)
        . keuXlsxTextCell('G5', '', 10) . keuXlsxTextCell('H5', '', 10)
        . '</row>';
    $mergeCells1[] = 'A5:E5';
    $mergeCells1[] = 'F5:H5';

    // Row 6: Persentase tetap hak Admin Samiran
    $sheet1Rows[] = '<row r="6" ht="20" customHeight="1">'
        . keuXlsxTextCell('A6', $snapshotLama ? 'Aturan Snapshot Lama' : 'Persentase Tetap Admin Samiran', 7)
        . keuXlsxTextCell('B6', '', 7) . keuXlsxTextCell('C6', '', 7) . keuXlsxTextCell('D6', '', 7) . keuXlsxTextCell('E6', '', 7)
        . keuXlsxTextCell('F6', $snapshotLama ? 'Arsip historis' : '7%', 13)
        . keuXlsxTextCell('G6', '', 10) . keuXlsxTextCell('H6', '', 10)
        . '</row>';
    $mergeCells1[] = 'A6:E6';
    $mergeCells1[] = 'F6:H6';

    // Row 7: Total hak bagi hasil Admin Samiran
    $sheet1Rows[] = '<row r="7" ht="22" customHeight="1">'
        . keuXlsxTextCell('A7', $snapshotLama ? 'Total Hak pada Snapshot Lama:' : 'Hak Bagi Hasil Admin Samiran (7%):', 8)
        . keuXlsxTextCell('B7', '', 8) . keuXlsxTextCell('C7', '', 8) . keuXlsxTextCell('D7', '', 8) . keuXlsxTextCell('E7', '', 8)
        . keuXlsxNumberCell('F7', $totalHakBagiHasil, 12)
        . keuXlsxTextCell('G7', '', 10) . keuXlsxTextCell('H7', '', 10)
        . '</row>';
    $mergeCells1[] = 'A7:E7';
    $mergeCells1[] = 'F7:H7';

    // Row 8: Blank
    $sheet1Rows[] = '<row r="8" ht="12" customHeight="1"></row>';

    // Row 9: Section 2 Header (Blue)
    $sheet1Rows[] = '<row r="9" ht="24" customHeight="1">'
        . keuXlsxTextCell('A9', $snapshotLama ? '2. ARSIP HAK SNAPSHOT SEBELUMNYA' : '2. HAK BAGI HASIL ADMIN SAMIRAN', 3)
        . keuXlsxTextCell('B9', '', 3) . keuXlsxTextCell('C9', '', 3) . keuXlsxTextCell('D9', '', 3)
        . keuXlsxTextCell('E9', '', 3) . keuXlsxTextCell('F9', '', 3) . keuXlsxTextCell('G9', '', 3) . keuXlsxTextCell('H9', '', 3)
        . '</row>';
    $mergeCells1[] = 'A9:H9';

    // Row 10: Table 2 Headers
    $hdr2 = ['No', 'Nama Penerima', 'Peran', 'Persentase', 'Hak Admin Samiran', 'Pembayaran Internet', 'Dasar Hitung', 'Status Rekap'];
    $hdr2Cells = '';
    foreach ($hdr2 as $idx => $h) {
        $hdr2Cells .= keuXlsxTextCell(keuXlsxCol($idx + 1) . '10', $h, 3);
    }
    $sheet1Rows[] = '<row r="10" ht="26" customHeight="1">' . $hdr2Cells . '</row>';

    $currRow = 11;
    if (!empty($hitung['items'])) {
        $bNo = 1;
        foreach ($hitung['items'] as $it) {
            $sheet1Rows[] = '<row r="' . $currRow . '" ht="22" customHeight="1">'
                . keuXlsxNumberCell('A' . $currRow, $bNo++, 14)
                . keuXlsxTextCell('B' . $currRow, $it['nama_penerima'] ?? '-', 8)
                . keuXlsxTextCell('C' . $currRow, $it['peran'] ?? '-', 7)
                . keuXlsxTextCell('D' . $currRow, ((float)($it['persentase'] ?? 0)) . '%', 15)
                . keuXlsxNumberCell('E' . $currRow, $it['nominal_bagi_hasil'] ?? 0, 10)
                . keuXlsxNumberCell('F' . $currRow, $hitung['pemasukan_kotor'] ?? 0, 11)
                . keuXlsxTextCell('G' . $currRow, ($hitung['filter_mode'] ?? 'periode') === 'periode' ? 'Hak 7% tiap bulan dijumlahkan' : 'Penerimaan x 7%', 10)
                . keuXlsxTextCell('H' . $currRow, 'Otomatis', 10)
                . '</row>';
            $currRow++;
        }
    } else {
        for ($k = 1; $k <= 2; $k++) {
            $sheet1Rows[] = '<row r="' . $currRow . '" ht="22" customHeight="1">'
                . keuXlsxNumberCell('A' . $currRow, $k, 18)
                . keuXlsxTextCell('B' . $currRow, $k === 1 ? '(Belum ada data bagi hasil)' : '-', 19)
                . keuXlsxTextCell('C' . $currRow, '-', 19)
                . keuXlsxTextCell('D' . $currRow, '0%', 18)
                . keuXlsxNumberCell('E' . $currRow, 0, 10)
                . keuXlsxNumberCell('F' . $currRow, 0, 10)
                . keuXlsxTextCell('G' . $currRow, '-', 18)
                . keuXlsxTextCell('H' . $currRow, '-', 18)
                . '</row>';
            $currRow++;
        }
    }

    // Blank Row
    $sheet1Rows[] = '<row r="' . $currRow . '" ht="12" customHeight="1"></row>';
    $currRow++;

    // Section 3 Header (Dark Slate)
    $s3Row = $currRow;
    $sheet1Rows[] = '<row r="' . $s3Row . '" ht="24" customHeight="1">'
        . keuXlsxTextCell('A' . $s3Row, '3. RIWAYAT PENCAIRAN AKTUAL (ARSIP)', 6)
        . keuXlsxTextCell('B' . $s3Row, '', 6) . keuXlsxTextCell('C' . $s3Row, '', 6) . keuXlsxTextCell('D' . $s3Row, '', 6)
        . keuXlsxTextCell('E' . $s3Row, '', 6) . keuXlsxTextCell('F' . $s3Row, '', 6) . keuXlsxTextCell('G' . $s3Row, '', 6) . keuXlsxTextCell('H' . $s3Row, '', 6)
        . '</row>';
    $mergeCells1[] = 'A' . $s3Row . ':H' . $s3Row;
    $currRow++;

    // Table 3 Headers
    $hdr3 = ['No', 'Tanggal Bayar', 'Penerima', 'Metode', 'Sumber Kas', 'No. Referensi / Bukti', 'Catatan', 'Nominal Dibayar (Rp)'];
    $hdr3Cells = '';
    foreach ($hdr3 as $idx => $h) {
        $hdr3Cells .= keuXlsxTextCell(keuXlsxCol($idx + 1) . $currRow, $h, 3);
    }
    $sheet1Rows[] = '<row r="' . $currRow . '" ht="26" customHeight="1">' . $hdr3Cells . '</row>';
    $currRow++;

    if (!empty($riwayat)) {
        $rNo = 1;
        foreach ($riwayat as $rw) {
            $sheet1Rows[] = '<row r="' . $currRow . '" ht="22" customHeight="1">'
                . keuXlsxNumberCell('A' . $currRow, $rNo++, 14)
                . keuXlsxTextCell('B' . $currRow, $rw['tanggal_bayar'] ?? '-', 14)
                . keuXlsxTextCell('C' . $currRow, $rw['nama_penerima'] ?? '-', 8)
                . keuXlsxTextCell('D' . $currRow, $rw['metode_pembayaran'] ?? '-', 14)
                . keuXlsxTextCell('E' . $currRow, $rw['akun_kas'] ?? 'Kas Operasional', 7)
                . keuXlsxTextCell('F' . $currRow, $rw['referensi_bukti'] ?: '-', 7)
                . keuXlsxTextCell('G' . $currRow, $rw['catatan'] ?: '-', 7)
                . keuXlsxNumberCell('H' . $currRow, $rw['nominal_bayar'] ?? 0, 12)
                . '</row>';
            $currRow++;
        }
    } else {
        for ($k = 1; $k <= 3; $k++) {
            $sheet1Rows[] = '<row r="' . $currRow . '" ht="22" customHeight="1">'
                . keuXlsxNumberCell('A' . $currRow, $k, 18)
                . keuXlsxTextCell('B' . $currRow, '-', 18)
                . keuXlsxTextCell('C' . $currRow, $k === 1 ? '(Belum ada riwayat pembayaran)' : '-', 19)
                . keuXlsxTextCell('D' . $currRow, '-', 18)
                . keuXlsxTextCell('E' . $currRow, '-', 19)
                . keuXlsxTextCell('F' . $currRow, '-', 19)
                . keuXlsxTextCell('G' . $currRow, '-', 19)
                . keuXlsxNumberCell('H' . $currRow, 0, 10)
                . '</row>';
            $currRow++;
        }
    }

    $cols1 = '<col min="1" max="1" width="8" customWidth="1"/>'
        . '<col min="2" max="2" width="22" customWidth="1"/>'
        . '<col min="3" max="3" width="18" customWidth="1"/>'
        . '<col min="4" max="4" width="14" customWidth="1"/>'
        . '<col min="5" max="5" width="22" customWidth="1"/>'
        . '<col min="6" max="6" width="22" customWidth="1"/>'
        . '<col min="7" max="7" width="26" customWidth="1"/>'
        . '<col min="8" max="8" width="22" customWidth="1"/>';

    $mergeXml1 = '<mergeCells count="' . count($mergeCells1) . '">';
    foreach ($mergeCells1 as $m) $mergeXml1 .= '<mergeCell ref="' . $m . '"/>';
    $mergeXml1 .= '</mergeCells>';

    $sheet1Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"/></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="18"/>'
        . '<cols>' . $cols1 . '</cols>'
        . '<sheetData>' . implode('', $sheet1Rows) . '</sheetData>'
        . $mergeXml1
        . '<pageMargins left="0.25" right="0.25" top="0.35" bottom="0.35" header="0.15" footer="0.15"/>'
        . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';

    // =========================================================================
    // SHEET 2: REKAP BULANAN / RENTANG TANGGAL SESUAI FILTER
    // =========================================================================
    $sheet2Rows = [];
    $s2Hdr = '';
    $rekapHeaders = ['No', 'Periode / Rentang Tanggal Bayar', 'Pembayaran Tagihan yang Masuk', 'Persentase', 'Hak Admin Samiran'];
    foreach ($rekapHeaders as $idx => $h) {
        $s2Hdr .= keuXlsxTextCell(keuXlsxCol($idx + 1) . '1', $h, 3);
    }
    $sheet2Rows[] = '<row r="1" ht="32" customHeight="1">' . $s2Hdr . '</row>';
    $s2Row = 2;
    $rekapHakBulanan = $hitung['rekap_bulanan'] ?? [];
    if (!empty($rekapHakBulanan)) {
        $bNo = 1;
        foreach ($rekapHakBulanan as $barisRekap) {
            if (($barisRekap['jenis'] ?? '') === 'tanggal_bayar') {
                $tanggalAwalRekap = salamBulananIndonesia($barisRekap['tanggal_awal'] ?? '', true);
                $tanggalAkhirRekap = salamBulananIndonesia($barisRekap['tanggal_akhir'] ?? '', true);
                $labelPeriode = 'Tanggal Bayar: ' . $tanggalAwalRekap
                    . ($tanggalAwalRekap === $tanggalAkhirRekap ? '' : ' s.d. ' . $tanggalAkhirRekap);
            } else {
                $labelPeriode = salamBulananIndonesia(($barisRekap['periode'] ?? '') . '-01', false);
            }
            $sheet2Rows[] = '<row r="' . $s2Row . '" ht="24" customHeight="1">'
                . keuXlsxNumberCell('A' . $s2Row, $bNo++, 14)
                . keuXlsxTextCell('B' . $s2Row, $labelPeriode, 8)
                . keuXlsxNumberCell('C' . $s2Row, $barisRekap['penerimaan'] ?? 0, 11)
                . keuXlsxTextCell('D' . $s2Row, '7%', 15)
                . keuXlsxNumberCell('E' . $s2Row, $barisRekap['hak_admin'] ?? 0, 12)
                . '</row>';
            $s2Row++;
        }
    } else {
        $sheet2Rows[] = '<row r="2" ht="24" customHeight="1">'
            . keuXlsxNumberCell('A2', 1, 18)
            . keuXlsxTextCell('B2', '(Tidak ada data untuk filter yang dipilih)', 19)
            . keuXlsxNumberCell('C2', 0, 10)
            . keuXlsxTextCell('D2', '7%', 18)
            . keuXlsxNumberCell('E2', 0, 10)
            . '</row>';
        $s2Row = 3;
    }
    $lastDataRowS2 = max(2, $s2Row - 1);
    if (!empty($rekapHakBulanan)) {
        $sheet2Rows[] = '<row r="' . $s2Row . '" ht="24" customHeight="1">'
            . keuXlsxTextCell('A' . $s2Row, ($hitung['filter_mode'] ?? 'periode') === 'periode' ? 'Total Periode Terpilih' : 'Total Filter Terpilih', 8)
            . keuXlsxTextCell('B' . $s2Row, '', 8)
            . keuXlsxNumberCell('C' . $s2Row, $hitung['pemasukan_kotor'] ?? 0, 11)
            . keuXlsxTextCell('D' . $s2Row, '7%', 15)
            . keuXlsxNumberCell('E' . $s2Row, $totalHakBagiHasil, 12)
            . '</row>';
        $s2Row++;
    }
    $cols2 = '<col min="1" max="1" width="8" customWidth="1"/>'
        . '<col min="2" max="2" width="32" customWidth="1"/>'
        . '<col min="3" max="3" width="28" customWidth="1"/>'
        . '<col min="4" max="4" width="14" customWidth="1"/>'
        . '<col min="5" max="5" width="24" customWidth="1"/>';
    $sheet2Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="20"/>'
        . '<cols>' . $cols2 . '</cols>'
        . '<sheetData>' . implode('', $sheet2Rows) . '</sheetData>'
        . '<autoFilter ref="A1:E' . $lastDataRowS2 . '"/>'
        . '<pageMargins left="0.25" right="0.25" top="0.35" bottom="0.35" header="0.15" footer="0.15"/>'
        . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';

    // =========================================================================
    // SHEET 3: RIWAYAT PEMBAYARAN (Tabular standar, autoFilter, frozen pane)
    // =========================================================================
    $sheet3Rows = [];
    $s3Hdr = '';
    foreach ($hdr3 as $idx => $h) {
        $s3Hdr .= keuXlsxTextCell(keuXlsxCol($idx + 1) . '1', $h, 3);
    }
    $sheet3Rows[] = '<row r="1" ht="32" customHeight="1">' . $s3Hdr . '</row>';
    $s3Row = 2;
    if (!empty($riwayat)) {
        $rNo = 1;
        foreach ($riwayat as $rw) {
            $sheet3Rows[] = '<row r="' . $s3Row . '" ht="24" customHeight="1">'
                . keuXlsxNumberCell('A' . $s3Row, $rNo++, 14)
                . keuXlsxTextCell('B' . $s3Row, $rw['tanggal_bayar'] ?? '-', 14)
                . keuXlsxTextCell('C' . $s3Row, $rw['nama_penerima'] ?? '-', 8)
                . keuXlsxTextCell('D' . $s3Row, $rw['metode_pembayaran'] ?? '-', 14)
                . keuXlsxTextCell('E' . $s3Row, $rw['akun_kas'] ?? 'Kas Operasional', 7)
                . keuXlsxTextCell('F' . $s3Row, $rw['referensi_bukti'] ?: '-', 7)
                . keuXlsxTextCell('G' . $s3Row, $rw['catatan'] ?: '-', 7)
                . keuXlsxNumberCell('H' . $s3Row, $rw['nominal_bayar'] ?? 0, 12)
                . '</row>';
            $s3Row++;
        }
    } else {
        $sheet3Rows[] = '<row r="2" ht="24" customHeight="1">'
            . keuXlsxNumberCell('A2', 1, 18)
            . keuXlsxTextCell('B2', '-', 18)
            . keuXlsxTextCell('C2', '(Belum ada riwayat pembayaran)', 19)
            . keuXlsxTextCell('D2', '-', 18)
            . keuXlsxTextCell('E2', '-', 19)
            . keuXlsxTextCell('F2', '-', 19)
            . keuXlsxTextCell('G2', '-', 19)
            . keuXlsxNumberCell('H2', 0, 10)
            . '</row>';
        $s3Row = 3;
    }
    $lastRowS3 = max(2, $s3Row - 1);
    $sheet3Xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="20"/>'
        . '<cols>' . $cols1 . '</cols>'
        . '<sheetData>' . implode('', $sheet3Rows) . '</sheetData>'
        . '<autoFilter ref="A1:H' . $lastRowS3 . '"/>'
        . '<pageMargins left="0.25" right="0.25" top="0.35" bottom="0.35" header="0.15" footer="0.15"/>'
        . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
        . '</worksheet>';

    // =========================================================================
    // WORKBOOK & PACKAGE RELS
    // =========================================================================
    $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>'
        . '<sheet name="Rekap Bagi Hasil" sheetId="1" r:id="rId1"/>'
        . '<sheet name="Rekap Bulanan" sheetId="2" r:id="rId2"/>'
        . '<sheet name="Riwayat Pembayaran" sheetId="3" r:id="rId3"/>'
        . '</sheets>'
        . '</workbook>';

    $workbookRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/>'
        . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet3.xml"/>'
        . '<Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';

    $contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet3.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';

    $rootRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $tempFile = tempnam(sys_get_temp_dir(), 'salam_bh_xlsx_');
    if ($tempFile === false) {
        http_response_code(500);
        exit('Gagal membuat file sementara.');
    }

    $zip = new ZipArchive();
    if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        @unlink($tempFile);
        http_response_code(500);
        exit('Gagal membuat file Excel.');
    }

    $zip->addFromString('[Content_Types].xml', $contentTypesXml);
    $zip->addFromString('_rels/.rels', $rootRelsXml);
    $zip->addFromString('xl/workbook.xml', $workbookXml);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRelsXml);
    $zip->addFromString('xl/styles.xml', $stylesXml);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1Xml);
    $zip->addFromString('xl/worksheets/sheet2.xml', $sheet2Xml);
    $zip->addFromString('xl/worksheets/sheet3.xml', $sheet3Xml);
    $zip->close();

    keuXlsxSendFile($tempFile, $filenameBase);
}
