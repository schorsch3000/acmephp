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
 * printf() float formatting with C library output for special values.
 *
 * @internal
 */
final class CFormat
{
    private function __construct()
    {
    }

    /**
     * @param string $format a single float conversion like "%.30g"
     */
    public static function float(string $format, float $value): string
    {
        if (is_nan($value)) {
            // sign bit decides between "nan" and "-nan"
            return (ord(pack('E', $value)[0]) & 0x80) !== 0 ? '-nan' : 'nan';
        }

        if (is_infinite($value)) {
            return $value > 0 ? 'inf' : '-inf';
        }

        // C prints at least two exponent digits ("1e-08"), PHP only one
        return (string) preg_replace('/e([+-])(\d)$/', 'e${1}0${2}', sprintf($format, $value));
    }
}
