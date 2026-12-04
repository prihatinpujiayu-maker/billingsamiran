<?php
/**
 * Perhitungan siklus bulanan pelanggan berdasarkan tanggal pendaftaran.
 * `waktu` tetap menjadi penanda bulan periode (tanggal 1) agar laporan lama
 * dan filter bulan tetap kompatibel.
 */

function salamBillingParseDate(?string $value): ?DateTimeImmutable
{
    $value = trim((string) $value);
    if ($value === '') return null;

    foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y'] as $format) {
        $date = DateTimeImmutable::createFromFormat($format, $value);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
            return $date;
        }
    }

    try {
        return new DateTimeImmutable($value);
    } catch (Throwable $e) {
        return null;
    }
}

function salamBillingAnchorDate(array $pelanggan): DateTimeImmutable
{
    foreach (['tanggal_daftar', 'tanggal_pasang', 'waktu'] as $field) {
        $date = salamBillingParseDate(isset($pelanggan[$field]) ? (string) $pelanggan[$field] : null);
        if ($date !== null) return $date;
    }

    return new DateTimeImmutable('today');
}

function salamBillingPeriodMonth(string $value): DateTimeImmutable
{
    $ym = substr(trim($value), 0, 7);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $ym . '-01');
    if ($date === false) {
        throw new InvalidArgumentException('Tanggal periode tagihan tidak valid.');
    }
    return $date;
}

function salamBillingAnniversary(DateTimeImmutable $anchor, DateTimeImmutable $month): DateTimeImmutable
{
    $firstOfMonth = $month->modify('first day of this month');
    $day = min((int) $anchor->format('j'), (int) $firstOfMonth->format('t'));
    return $firstOfMonth->setDate(
        (int) $firstOfMonth->format('Y'),
        (int) $firstOfMonth->format('n'),
        $day
    );
}

function salamBillingEndDate(array $pelanggan, string $periode): string
{
    $anchor = salamBillingAnchorDate($pelanggan);
    $periodMonth = salamBillingPeriodMonth($periode);
    $nextMonth = $periodMonth->modify('first day of next month');
    return salamBillingAnniversary($anchor, $nextMonth)->modify('-1 day')->format('Y-m-d');
}

function salamBillingInvoiceCode(array $pelanggan, string $periode): string
{
    $address = (string) ($pelanggan['alamat'] ?? '');
    $code = function_exists('salamKodeWilayah') ? salamKodeWilayah($address) : 'XXX';
    $month = salamBillingPeriodMonth($periode);
    return $code . '/INV/' . str_pad((string) ((int) ($pelanggan['id'] ?? 0)), 5, '0', STR_PAD_LEFT)
        . '/' . $month->format('m/Y');
}
