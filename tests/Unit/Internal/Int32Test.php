<?php

declare(strict_types=1);

namespace AcmePhp\Tests\Unit\Internal;

use AcmePhp\Internal\Int32;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Expected values were produced by C code compiled with gcc on x86-64,
 * using volatile operands so nothing is constant-folded.
 */
final class Int32Test extends TestCase
{
    /**
     * @return iterable<string, array{int, int}>
     */
    public static function wrapProvider(): iterable
    {
        yield 'zero' => [0, 0];
        yield 'max' => [2147483647, 2147483647];
        yield 'min' => [-2147483648, -2147483648];
        yield 'max + 1' => [2147483648, -2147483648];
        yield 'unsigned max' => [0xFFFFFFFF, -1];
        yield 'min - 1' => [-2147483649, 2147483647];
        yield '2^32' => [0x100000000, 0];
        yield 'large' => [0x123456789ABC, 0x56789ABC];
    }

    #[DataProvider('wrapProvider')]
    public function testWrap(int $input, int $expected): void
    {
        self::assertSame($expected, Int32::wrap($input));
    }

    public function testArithmeticWrapsLikeC(): void
    {
        self::assertSame(-2147483648, Int32::add(2147483647, 1));
        self::assertSame(2147483647, Int32::sub(-2147483648, 1));
        self::assertSame(0, Int32::mul(65536, 65536));
        self::assertSame(-67153019, Int32::mul(123456789, 987654321));
        self::assertSame(-2147483648, Int32::negate(-2147483648));
        self::assertSame(-1, Int32::not(0));
    }

    public function testDivisionTruncatesTowardZero(): void
    {
        self::assertSame(-3, Int32::div(-7, 2));
        self::assertSame(-1, Int32::mod(-7, 2));
        self::assertSame(-3, Int32::div(7, -2));
        self::assertSame(1, Int32::mod(7, -2));
        self::assertSame(-2147483648, Int32::div(-2147483648, -1));
        self::assertSame(0, Int32::mod(-2147483648, -1));
    }

    public function testPow(): void
    {
        self::assertSame(1, Int32::pow(0, 0));
        self::assertSame(1, Int32::pow(12345, 0));
        self::assertSame(0, Int32::pow(0, 5));
        self::assertSame(1024, Int32::pow(2, 10));
        self::assertSame(-2147483648, Int32::pow(2, 31));
        self::assertSame(0, Int32::pow(2, 32));
        self::assertSame(-1, Int32::pow(-1, 3));
        // 3^40 mod 2^32, interpreted as signed
        self::assertSame(Int32::wrap((int) bcmod(bcpow('3', '40'), '4294967296')), Int32::pow(3, 40));
    }

    public function testShiftCountIsMaskedToFiveBits(): void
    {
        self::assertSame(1, Int32::shiftLeft(1, 32));
        self::assertSame(2, Int32::shiftLeft(1, 33));
        self::assertSame(-2147483648, Int32::shiftLeft(1, -1));
        self::assertSame(-2147483648, Int32::shiftLeft(1, 31));
        self::assertSame(0, Int32::shiftLeft(3, 31) & 0x7FFFFFFF);
    }

    public function testShiftRight(): void
    {
        self::assertSame(-4, Int32::shiftRightArithmetic(-16, 2));
        self::assertSame(-4, Int32::shiftRightArithmetic(-16, 34));
        self::assertSame(4, Int32::shiftRightArithmetic(16, 2));
        self::assertSame(1073741820, Int32::shiftRightLogical(-16, 2));
        self::assertSame(-16, Int32::shiftRightLogical(-16, 0));
        self::assertSame(1, Int32::shiftRightLogical(-1, 31));
    }

    /**
     * @return iterable<string, array{float, int}>
     */
    public static function floatProvider(): iterable
    {
        yield 'truncate positive' => [2.9, 2];
        yield 'truncate negative' => [-2.9, -2];
        yield 'max fraction' => [2147483647.9, 2147483647];
        yield 'min fraction' => [-2147483648.9, -2147483648];
        yield 'too large' => [3e9, -2147483648];
        yield 'too small' => [-3e9, -2147483648];
        yield 'nan' => [NAN, -2147483648];
        yield 'infinity' => [INF, -2147483648];
    }

    #[DataProvider('floatProvider')]
    public function testFromFloat(float $input, int $expected): void
    {
        self::assertSame($expected, Int32::fromFloat($input));
    }
}
