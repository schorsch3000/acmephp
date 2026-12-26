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
 * Port of "struct input": where the parser currently reads from.
 *
 * @internal
 */
final class InputState
{
    public const SRC_NONE = 0;
    public const SRC_FILE = 1;
    public const SRC_RAM = 2;

    public const STATE_SOF = 0;
    public const STATE_NORMAL = 1;
    public const STATE_AGAIN = 2;
    public const STATE_SKIPBLANKS = 3;
    public const STATE_LF = 4;
    public const STATE_CR = 5;
    public const STATE_SKIPLF = 6;
    public const STATE_COMMENT = 7;
    public const STATE_EOB = 8;
    public const STATE_EOF = 9;
    public const STATE_BOMCHECK = 10;
    public const STATE_BOMFAIL = 11;

    /** file the current code initially came from (changes during macro execution) */
    public string $file = '<none>';

    public int $line = 0;

    public int $src = self::SRC_NONE;

    public int $state = self::STATE_EOF;

    /** file contents or RAM block */
    public string $data = '';

    public int $pos = 0;

    /** copy to report file? */
    public bool $report = false;
}
