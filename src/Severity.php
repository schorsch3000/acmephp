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

enum Severity: string
{
    /** Output of "!debug". */
    case Debug = 'debug';
    /** Output of "!info", and additional info for errors (like the location of an earlier definition). */
    case Info = 'info';
    case Warning = 'warning';
    case Error = 'error';
    /** Error that made the assembler stop immediately. */
    case Serious = 'serious';
}
