<?php

function salamImportHeaderKey($value): string
{
    $value = trim((string) $value);

    if (str_starts_with($value, "\xEF\xBB\xBF")) {
        $value = substr($value, 3);
    }

    if (function_exists('iconv')) {
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
        if ($ascii !== false) {
            $value = $ascii;
        }
    }

    $value = strtolower($value);
    return preg_replace('/[^a-z0-9]+/', '', $value) ?? '';
}

function salamImportNominal($value): ?float
{
    $raw = trim((string) $value);

    if ($raw === '') {
        return null;
    }

    $raw = preg_replace('/[^0-9,.-]/', '', $raw) ?? '';

    if ($raw === '' || $raw === '-' || $raw === '.' || $raw === ',') {
        return null;
    }

    $hasDot = str_contains($raw, '.');
    $hasComma = str_contains($raw, ',');

    if ($hasDot && $hasComma) {
        $lastDot = strrpos($raw, '.');
        $lastComma = strrpos($raw, ',');

        if ($lastComma > $lastDot) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        } else {
            $raw = str_replace(',', '', $raw);
        }
    } elseif ($hasDot && preg_match('/^-?\d{1,3}(\.\d{3})+$/', $raw)) {
        $raw = str_replace('.', '', $raw);
    } elseif ($hasComma && preg_match('/^-?\d{1,3}(,\d{3})+$/', $raw)) {
        $raw = str_replace(',', '', $raw);
    } elseif ($hasComma) {
        $raw = str_replace(',', '.', $raw);
    }

    return is_numeric($raw) ? (float) $raw : null;
}

function salamImportXmlDecode(string $value): string
{
    $value = preg_replace('/<[^>]+>/', '', $value) ?? '';
    return html_entity_decode($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function salamImportArchiveRead(string $path, string $entry): string|false
{
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();

        if ($zip->open($path) === true) {
            $data = $zip->getFromName($entry);
            $zip->close();
            return $data;
        }
    }

    if (class_exists('PharData')) {
        try {
            $archive = new PharData($path);

            if (isset($archive[$entry])) {
                return $archive[$entry]->getContent();
            }
        } catch (Throwable $e) {
            return false;
        }
    }

    return false;
}

function salamImportSharedStrings(string $path): array
{
    $shared = [];
    $sharedRaw = salamImportArchiveRead($path, 'xl/sharedStrings.xml');

    if ($sharedRaw === false) {
        return $shared;
    }

    preg_match_all(
        '/<(?:[A-Za-z0-9_]+:)?si\b[^>]*>(.*?)<\/(?:[A-Za-z0-9_]+:)?si>/si',
        $sharedRaw,
        $siMatches
    );

    foreach ($siMatches[1] ?? [] as $siXml) {
        preg_match_all(
            '/<(?:[A-Za-z0-9_]+:)?t\b[^>]*>(.*?)<\/(?:[A-Za-z0-9_]+:)?t>/si',
            $siXml,
            $textMatches
        );

        $value = '';
        foreach ($textMatches[1] ?? [] as $text) {
            $value .= salamImportXmlDecode($text);
        }
        $shared[] = $value;
    }

    return $shared;
}

function salamImportWorkbookSheets(string $path): array
{
    $workbookRaw = salamImportArchiveRead($path, 'xl/workbook.xml');
    $relsRaw = salamImportArchiveRead($path, 'xl/_rels/workbook.xml.rels');

    if ($workbookRaw === false || $relsRaw === false) {
        return ['Import Pelanggan' => 'xl/worksheets/sheet1.xml'];
    }

    $rels = [];
    preg_match_all('/<Relationship\b([^>]*)\/?\s*>/si', $relsRaw, $relMatches, PREG_SET_ORDER);

    foreach ($relMatches as $match) {
        $attrs = (string) ($match[1] ?? '');
        if (
            preg_match('/\bId=["\']([^"\']+)["\']/i', $attrs, $idMatch)
            && preg_match('/\bTarget=["\']([^"\']+)["\']/i', $attrs, $targetMatch)
        ) {
            $target = str_replace('\\', '/', $targetMatch[1]);
            $target = ltrim($target, '/');
            if (!str_starts_with($target, 'xl/')) {
                $target = 'xl/' . ltrim($target, './');
            }
            $rels[$idMatch[1]] = $target;
        }
    }

    $sheets = [];
    preg_match_all('/<(?:[A-Za-z0-9_]+:)?sheet\b([^>]*)\/?\s*>/si', $workbookRaw, $sheetMatches, PREG_SET_ORDER);

    foreach ($sheetMatches as $match) {
        $attrs = (string) ($match[1] ?? '');
        if (
            preg_match('/\bname=["\']([^"\']+)["\']/i', $attrs, $nameMatch)
            && preg_match('/(?:\br:id|\bid)=["\']([^"\']+)["\']/i', $attrs, $ridMatch)
        ) {
            $name = html_entity_decode($nameMatch[1], ENT_QUOTES | ENT_XML1, 'UTF-8');
            $rid = $ridMatch[1];
            if (isset($rels[$rid])) {
                $sheets[$name] = $rels[$rid];
            }
        }
    }

    if (!$sheets) {
        $sheets['Import Pelanggan'] = 'xl/worksheets/sheet1.xml';
    }

    return $sheets;
}

function salamImportReadSheetRows(
    string $path,
    string $entry,
    array $shared,
    int $maxRows,
    ?array &$cellTypes = null
): array {
    $sheetRaw = salamImportArchiveRead($path, $entry);

    if ($sheetRaw === false) {
        return [];
    }

    $rows = [];
    preg_match_all(
        '/<(?:[A-Za-z0-9_]+:)?row\b[^>]*>(.*?)<\/(?:[A-Za-z0-9_]+:)?row>/si',
        $sheetRaw,
        $rowMatches
    );

    foreach ($rowMatches[1] ?? [] as $rowXml) {
        $row = [];
        $types = [];

        // Match self-closing cells first so an empty cell cannot absorb the next cell's value.
        preg_match_all(
            '/<(?:[A-Za-z0-9_]+:)?c\b([^>]*)\/\s*>|<(?:[A-Za-z0-9_]+:)?c\b([^>]*)>(.*?)<\/(?:[A-Za-z0-9_]+:)?c>/si',
            $rowXml,
            $cellMatches,
            PREG_SET_ORDER
        );

        foreach ($cellMatches as $cellMatch) {
            $attrs = (string) (
                ($cellMatch[1] ?? '') !== ''
                    ? $cellMatch[1]
                    : ($cellMatch[2] ?? '')
            );
            $body = (string) ($cellMatch[3] ?? '');

            if (!preg_match('/\br=["\']([A-Z]+)\d+["\']/i', $attrs, $refMatch)) {
                continue;
            }

            $letters = strtoupper($refMatch[1]);
            $column = 0;
            for ($i = 0, $length = strlen($letters); $i < $length; $i++) {
                $column = ($column * 26) + (ord($letters[$i]) - 64);
            }
            $index = $column - 1;

            $type = '';
            if (preg_match('/\bt=["\']([^"\']+)["\']/i', $attrs, $typeMatch)) {
                $type = strtolower($typeMatch[1]);
            }

            $value = '';
            if ($body !== '') {
                if ($type === 'inlinestr') {
                    preg_match_all(
                        '/<(?:[A-Za-z0-9_]+:)?t\b[^>]*>(.*?)<\/(?:[A-Za-z0-9_]+:)?t>/si',
                        $body,
                        $textMatches
                    );
                    foreach ($textMatches[1] ?? [] as $text) {
                        $value .= salamImportXmlDecode($text);
                    }
                } elseif (preg_match(
                    '/<(?:[A-Za-z0-9_]+:)?v\b[^>]*>(.*?)<\/(?:[A-Za-z0-9_]+:)?v>/si',
                    $body,
                    $valueMatch
                )) {
                    $raw = salamImportXmlDecode($valueMatch[1]);
                    if ($type === 's') {
                        $value = $shared[(int) $raw] ?? '';
                    } elseif ($type === 'b') {
                        $value = $raw === '1' ? '1' : '0';
                    } else {
                        $value = $raw;
                    }
                }
            }

            $row[$index] = $value;
            $types[$index] = preg_match('/<(?:[A-Za-z0-9_]+:)?f\b/i', $body) ? 'formula' : $type;
        }

        if ($row) {
            ksort($row);
            $max = max(array_keys($row));
            $dense = array_fill(0, $max + 1, '');
            foreach ($row as $index => $value) {
                $dense[$index] = $value;
            }
            $rows[] = $dense;
            if ($cellTypes !== null) {
                $cellTypes[] = $types;
            }

            if (count($rows) > $maxRows + 1) {
                break;
            }
        }
    }

    return $rows;
}

function salamImportFindSheetEntry(array $sheets, array $acceptedNames): ?string
{
    $wanted = array_map('salamImportHeaderKey', $acceptedNames);

    foreach ($sheets as $name => $entry) {
        if (in_array(salamImportHeaderKey($name), $wanted, true)) {
            return $entry;
        }
    }

    return null;
}

function salamImportNormalizeDate($value): ?string
{
    $raw = trim((string) $value);
    if ($raw === '') {
        return null;
    }

    if (is_numeric($raw) && (float) $raw > 20000) {
        $timestamp = (int) round(((float) $raw - 25569) * 86400);
        return gmdate('Y-m-d', $timestamp);
    }

    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m)) {
        $year = (int) $m[1];
        $month = (int) $m[2];
        $day = (int) $m[3];
        return checkdate($month, $day, $year) ? $raw : null;
    }

    if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $raw, $m)) {
        $day = (int) $m[1];
        $month = (int) $m[2];
        $year = (int) $m[3];
        return checkdate($month, $day, $year)
            ? sprintf('%04d-%02d-%02d', $year, $month, $day)
            : null;
    }

    return null;
}

function salamImportNormalizeStatus(string $value): ?string
{
    $key = salamImportHeaderKey($value);
    if ($key === 'lunas') {
        return 'Lunas';
    }
    if ($key === 'belumlunas' || $key === 'belumbayar') {
        return 'Belum Lunas';
    }
    return null;
}
