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
 * Report listing generator (Johann Klasek's patch in ACME).
 *
 * @internal
 */
final class Report
{
    private const ASCBUFSIZE = 1024;
    private const BINBUFSIZE = 9;

    /** report "file" is open */
    public bool $open = false;

    public bool $newInput = false;

    public string $text = '';

    /** persistent buffer like in C; emptiness checks read stale bytes */
    private string $asc;

    private int $ascUsed = 0;

    /** @var list<int> */
    private array $bin = [];

    private int $binAddress = 0;

    private int $prevChar = 0;

    public function __construct()
    {
        $this->asc = str_repeat("\0", self::ASCBUFSIZE);
    }

    public function openReport(): void
    {
        $this->open = true;
        $this->text = '';
    }

    public function printLine(int $lineNumber): void
    {
        // suppress empty lines
        if ($this->bin === [] && ($this->asc[0] === "\0" || ($this->asc[0] === ' ' && $this->asc[1] === "\0"))) {
            $this->ascUsed = 0;

            return;
        }

        $out = sprintf('%6d  ', $lineNumber);
        $hexAddress = $this->bin === [] ? '' : sprintf('%04x', $this->binAddress);
        $hexdump = '';
        foreach ($this->bin as $byte) {
            $hexdump .= sprintf('%02x', $byte);
        }

        if (count($this->bin) === self::BINBUFSIZE) {
            $hexdump = substr($hexdump, 0, 2 * (self::BINBUFSIZE - 1)) . '...';
        }

        $out .= sprintf('%-4s %-19s', $hexAddress, $hexdump);
        if ($this->ascUsed === self::ASCBUFSIZE) {
            --$this->ascUsed;
        }

        $this->asc[$this->ascUsed] = "\0";
        // the C version prints a C string, so it stops at a NUL byte
        $this->text .= $out . Input::cString($this->asc) . "\n";
        $this->ascUsed = 0;
        $this->bin = [];
    }

    public function inputChange(string $prefix, string $filename): void
    {
        $this->text .= "\n; ******** " . $prefix . $filename . "\n";
        $this->newInput = true;
    }

    /**
     * @param int $char byte value, or -1 for EOF
     */
    public function srcChar(int $char, int $currentLine): void
    {
        if ($char === -1) {
            $char = 10;
        }

        $char &= 0xFF;
        if ($this->newInput) {
            $this->newInput = false;
            $this->prevChar = 0;
        }

        if ($this->prevChar === 10) {
            $this->printLine($currentLine - 1);
        }

        if ($char !== 10 && $char !== 13 && $this->ascUsed < self::ASCBUFSIZE) {
            $this->asc[$this->ascUsed++] = chr($char);
        }

        $this->prevChar = $char;
    }

    public function binary(int $byte, int $writeIndex): void
    {
        if ($this->bin === []) {
            $this->binAddress = $writeIndex;
        }

        if (count($this->bin) < self::BINBUFSIZE) {
            $this->bin[] = $byte & 0xFF;
        }
    }
}
