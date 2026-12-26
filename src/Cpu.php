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

/**
 * Target processors, named like ACME's "--cpu" / "!cpu" arguments.
 */
enum Cpu: string
{
    case Mos6502 = '6502';
    case Nmos6502 = 'nmos6502';
    /** Alias of nmos6502 (6502 including undocumented opcodes). */
    case Mos6510 = '6510';
    case Wdc65c02 = '65c02';
    case Rockwell65c02 = 'r65c02';
    case W65c02 = 'w65c02';
    case Wdc65816 = '65816';
    case Csg65ce02 = '65ce02';
    case Csg4502 = '4502';
    case Mega65 = 'm65';
    case C64Dtv2 = 'c64dtv2';
}
