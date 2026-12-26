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

namespace AcmePhp\Internal\Value;

/**
 * Number: undefined, int (32-bit) or float.
 *
 * @internal
 */
final class Num implements Value
{
    /**
     * @readonly
     */
    public int $ntype;
    /**
     * @readonly
     */
    public int $flags;
    /**
     * @readonly
     * @var float|int
     */
    public $val;
    /**
     * @readonly
     */
    public int $refs;
    public const UNDEFINED = 0;
    public const INT = 1;
    public const FLOAT = 2;

    // flag bits
    public const FORCES_8 = 1;
    public const FORCES_16 = 2;
    public const FORCES_24 = 4;
    public const FORCEBITS = 7;
    public const FITS_BYTE = 8;
    public const EVER_UNDEFINED = 16;

    /**
     * @param float|int $val
     */
    public function __construct(int $ntype, int $flags, $val, int $refs)
    {
        $this->ntype = $ntype;
        $this->flags = $flags;
        $this->val = $val;
        $this->refs = $refs;
    }

    public static function int(int $value, int $flags = 0, int $refs = 0): self
    {
        return new self(self::INT, $flags, $value, $refs);
    }

    public static function float(float $value, int $flags = 0, int $refs = 0): self
    {
        return new self(self::FLOAT, $flags, $value, $refs);
    }

    public static function undefined(int $flags = self::EVER_UNDEFINED, int $refs = 0): self
    {
        return new self(self::UNDEFINED, $flags, 0, $refs);
    }

    public function typeName(): string
    {
        return 'number';
    }

    public function isDefined(): bool
    {
        return $this->ntype !== self::UNDEFINED;
    }

    public function intVal(): int
    {
        return is_int($this->val) ? $this->val : 0;
    }

    public function floatVal(): float
    {
        return (float) $this->val;
    }

    /**
     * @param float|int|null $val
     */
    public function with(?int $ntype = null, ?int $flags = null, $val = null, ?int $refs = null): self
    {
        return new self($ntype ?? $this->ntype, $flags ?? $this->flags, $val ?? $this->val, $refs ?? $this->refs);
    }
}
