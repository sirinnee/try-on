<?php

declare(strict_types=1);

namespace Confirmi\Tests\Domain;

use Confirmi\Domain\Phone\TunisianPhoneNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TunisianPhoneNumberTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function validNumbers(): iterable
    {
        yield 'plain' => ['98123456', '98123456'];
        yield 'with spaces' => ['98 123 456', '98123456'];
        yield 'with +216' => ['+216 55 123 456', '55123456'];
        yield 'with 00216' => ['0021622123456', '22123456'];
        yield 'arabic digits' => ['٩٨١٢٣٤٥٦', '98123456'];
        yield 'landline' => ['71 234 567', '71234567'];
    }

    #[DataProvider('validNumbers')]
    public function testItReadsValidNumbers(string $raw, string $digits): void
    {
        self::assertSame($digits, TunisianPhoneNumber::tryFrom($raw)?->digits);
    }

    public function testItRejectsNumbersThatAreNotTunisian(): void
    {
        self::assertNull(TunisianPhoneNumber::tryFrom('12345678'));
        self::assertNull(TunisianPhoneNumber::tryFrom('9812345'));
        self::assertNull(TunisianPhoneNumber::tryFrom('+33 6 12 34 56 78'));
    }

    public function testItFindsANumberInsideAMessage(): void
    {
        $phone = TunisianPhoneNumber::findIn('aslema nheb robe taille M, num 98.123.456 merci');

        self::assertSame('98123456', $phone?->digits);
        self::assertTrue($phone->isMobile());
        self::assertSame('21698123456', $phone->international());
        self::assertSame('+216 98 123 456', $phone->display());
    }

    public function testALandlineIsNotMobile(): void
    {
        self::assertFalse(TunisianPhoneNumber::tryFrom('74123456')?->isMobile());
    }
}
