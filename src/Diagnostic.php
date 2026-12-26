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
 * One warning or error produced during assembly.
 */
final readonly class Diagnostic implements \Stringable
{
    public function __construct(
        public Severity $severity,
        public string $message,
        public ?string $file = null,
        public ?int $line = null,
        public ?string $section = null,
    ) {
    }

    public function isError(): bool
    {
        return $this->severity === Severity::Error || $this->severity === Severity::Serious;
    }

    /**
     * Formatted like ACME's own messages, e.g.
     * 'Error - File main.a, line 3 (Zone <untitled>): Value not defined.'
     */
    public function __toString(): string
    {
        $type = match ($this->severity) {
            Severity::Debug => 'Debug',
            Severity::Info => 'Info',
            Severity::Warning => 'Warning',
            Severity::Error => 'Error',
            Severity::Serious => 'Serious error',
        };
        if ($this->file === null) {
            return sprintf('%s: %s', $type, $this->message);
        }

        $section = $this->section === null ? '' : ' (' . $this->section . ')';

        return sprintf('%s - File %s, line %d%s: %s', $type, $this->file, $this->line ?? 0, $section, $this->message);
    }
}
