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

namespace AcmePhp;

class Cpu
{
    public const Mos6502 = '6502';
    public const Nmos6502 = 'nmos6502';
    public const Mos6510 = '6510';
    public const Wdc65c02 = '65c02';
    public const Rockwell65c02 = 'r65c02';
    public const W65c02 = 'w65c02';
    public const Wdc65816 = '65816';
    public const Csg65ce02 = '65ce02';
    public const Csg4502 = '4502';
    public const Mega65 = 'm65';
    public const C64Dtv2 = 'c64dtv2';
}
