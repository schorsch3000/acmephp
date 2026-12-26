<?php

/*
 * acmephp - a PHP port of ACME, the crossassembler for 6502 and related CPUs.
 *
 * ACME: Copyright (C) 1998-2026 Marco Baye
 * PHP port: Copyright (C) 2026 Dirk Heilig
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version. See the LICENSE file for details.
 */

declare(strict_types=1);

namespace AcmePhp\Internal;

/**
 * 32-bit two's complement integer arithmetic, matching ACME's intval_t
 * ("signed int") as compiled by gcc on x86/x86-64.
 *
 * PHP integers are 64 bits wide and silently turn into floats on overflow,
 * so every integer operation of the assembler must go through these helpers
 * to produce the same results as the C version.
 *
 * Shift counts are masked to 5 bits, because that is what the x86 shift
 * instructions do at runtime (C leaves shifts >= 32 undefined).
 *
 * @internal
 */
final class Int32
{
    public const MIN = -2147483648;
    public const MAX = 2147483647;

    private function __construct()
    {
    }

    /**
     * Reduce any PHP integer to the signed 32-bit range (wraparound).
     */
    public static function wrap(int $value): int
    {
        return (($value & 0xFFFFFFFF) ^ 0x80000000) - 0x80000000;
    }

    public static function add(int $left, int $right): int
    {
        return self::wrap($left + $right);
    }

    public static function sub(int $left, int $right): int
    {
        return self::wrap($left - $right);
    }

    public static function mul(int $left, int $right): int
    {
        // both operands are 32-bit, so the exact product fits in 64 bits
        return self::wrap($left * $right);
    }

    /**
     * Integer division, truncating toward zero like C.
     * The caller must check for a zero divisor (ACME reports an error then).
     */
    public static function div(int $left, int $right): int
    {
        // INT_MIN / -1 traps in C; 64-bit PHP handles it, wrap gives INT_MIN
        return self::wrap(intdiv($left, $right));
    }

    /**
     * Remainder with the sign of the dividend, like C.
     * The caller must check for a zero divisor.
     */
    public static function mod(int $left, int $right): int
    {
        return self::wrap($left % $right);
    }

    /**
     * Port of ACME's my_pow(): square-and-multiply, wrapping at every step.
     * The caller must reject negative exponents.
     */
    public static function pow(int $mantissa, int $exponent): int
    {
        $result = 1;
        while ($exponent !== 0) {
            if (($exponent & 1) !== 0) {
                $result = self::mul($result, $mantissa);
            }

            $mantissa = self::mul($mantissa, $mantissa);
            $exponent >>= 1;
        }

        return $result;
    }

    public static function shiftLeft(int $value, int $count): int
    {
        return self::wrap($value << ($count & 31));
    }

    /**
     * Arithmetic shift right (sign-extending), ACME operator ">>".
     */
    public static function shiftRightArithmetic(int $value, int $count): int
    {
        return self::wrap($value) >> ($count & 31);
    }

    /**
     * Logical shift right (zero-filling), ACME operator ">>>".
     */
    public static function shiftRightLogical(int $value, int $count): int
    {
        return self::wrap(($value & 0xFFFFFFFF) >> ($count & 31));
    }

    public static function not(int $value): int
    {
        return self::wrap(~$value);
    }

    public static function negate(int $value): int
    {
        return self::wrap(-$value);
    }

    /**
     * Float to int conversion like C's (int) cast on x86 (cvttsd2si):
     * truncates toward zero; NaN and out-of-range values give INT_MIN.
     */
    public static function fromFloat(float $value): int
    {
        if (is_nan($value) || $value <= -2147483649.0 || $value >= 2147483648.0) {
            return self::MIN;
        }

        return (int) $value;
    }
}
