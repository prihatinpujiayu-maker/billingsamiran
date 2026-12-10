<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__) . '/helpers_samiran.php';

final class AddressParsingTest extends TestCase
{
    #[DataProvider('legacyAddressExamples')]
    public function testLegacyRtRwDetailsAreSeparatedFromAreaName(
        string $input,
        string $expectedArea,
        string $expectedDetail
    ): void {
        self::assertSame(
            ['alamat' => $expectedArea, 'detail_alamat' => $expectedDetail],
            salamPisahkanAlamatDetail($input)
        );
    }

    public static function legacyAddressExamples(): iterable
    {
        yield 'comma separated RT/RW' => [
            'NGAGLIK RT01, RW07, SAMIRAN, SELO, BOYOLALI',
            'NGAGLIK',
            'RT01, RW07, SAMIRAN, SELO, BOYOLALI',
        ];
        yield 'letter O in old RT number' => [
            'NGABLAK RT O1/04',
            'NGABLAK',
            'RT O1/04',
        ];
        yield 'slash-only RT/RW notation' => [
            'PLALANGAN 01/01',
            'PLALANGAN',
            '01/01',
        ];
        yield 'RT and RW notation' => [
            'KUNCEN RT 01 RW 01',
            'KUNCEN',
            'RT 01 RW 01',
        ];
    }

    public function testExplicitDetailAddressTakesPrecedenceOverLegacySuffix(): void
    {
        self::assertSame(
            ['alamat' => 'NGAGLIK', 'detail_alamat' => 'Dekat balai desa'],
            salamPisahkanAlamatDetail('NGAGLIK RT01 RW07', 'Dekat balai desa')
        );
    }

    public function testAreaWithoutRtRwIsKeptIntact(): void
    {
        self::assertSame(
            ['alamat' => 'KUNCEN', 'detail_alamat' => ''],
            salamPisahkanAlamatDetail('KUNCEN')
        );
    }
}
