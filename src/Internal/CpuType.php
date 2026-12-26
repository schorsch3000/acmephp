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
 * Port of "struct cpu_type".
 *
 * @internal
 */
final class CpuType
{
    /**
     * @readonly
     */
    public string $mnemonics;
    /**
     * @readonly
     */
    public int $flags;
    /**
     * @readonly
     */
    public int $dummyPc = 0x200;
    /**
     * @readonly
     */
    public int $defaultAlignValue = 234;
    public const INDIRECTJMPBUGGY = 1;
    public const SUPPORTSLONGREGS = 2;
    public const B8_AND_AB_NEED_0_ARG = 4;
    public const ISBIGENDIAN = 8;
    public const DECIMALSUBTRACTBUGGY = 16;
    public const WARN_ABOUT_FF_PTR = 32;

    private const TYPES = [
        '6502' => ['6502', self::WARN_ABOUT_FF_PTR | self::INDIRECTJMPBUGGY],
        'nmos6502' => ['nmos6502', self::WARN_ABOUT_FF_PTR | self::INDIRECTJMPBUGGY | self::B8_AND_AB_NEED_0_ARG],
        '6510' => ['nmos6502', self::WARN_ABOUT_FF_PTR | self::INDIRECTJMPBUGGY | self::B8_AND_AB_NEED_0_ARG],
        'c64dtv2' => ['c64dtv2', self::WARN_ABOUT_FF_PTR | self::INDIRECTJMPBUGGY | self::B8_AND_AB_NEED_0_ARG],
        '65c02' => ['65c02', self::WARN_ABOUT_FF_PTR],
        'r65c02' => ['r65c02', self::WARN_ABOUT_FF_PTR],
        'w65c02' => ['w65c02', self::WARN_ABOUT_FF_PTR],
        '65816' => ['65816', self::SUPPORTSLONGREGS],
        '65ce02' => ['65ce02', self::DECIMALSUBTRACTBUGGY],
        '4502' => ['4502', self::DECIMALSUBTRACTBUGGY],
        'm65' => ['m65', self::WARN_ABOUT_FF_PTR],
    ];

    /** @var array<int|string, CpuType> (numeric names become int keys) */
    private static array $instances = [];

    private function __construct(string $mnemonics, int $flags, int $dummyPc = 0x200, int $defaultAlignValue = 234)
    {
        /** name of the mnemonic set, see Mnemonics */
        $this->mnemonics = $mnemonics;
        $this->flags = $flags;
        $this->dummyPc = $dummyPc;
        $this->defaultAlignValue = $defaultAlignValue;
    }

    /**
     * Lookup by name (already lower case), null if unknown.
     */
    public static function find(string $name): ?self
    {
        if (!isset(self::TYPES[$name])) {
            return null;
        }

        [$mnemonics, $flags] = self::TYPES[$name];

        return self::$instances[$mnemonics] ??= new self($mnemonics, $flags);
    }
}
