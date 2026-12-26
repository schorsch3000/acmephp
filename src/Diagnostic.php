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
final class Diagnostic
{
    /**
     * @readonly
     */
    public string $severity;
    /**
     * @readonly
     */
    public string $message;
    /**
     * @readonly
     */
    public ?string $file = null;
    /**
     * @readonly
     */
    public ?int $line = null;
    /**
     * @readonly
     */
    public ?string $section = null;
    public function __construct(string $severity, string $message, ?string $file = null, ?int $line = null, ?string $section = null)
    {
        $this->severity = $severity;
        $this->message = $message;
        $this->file = $file;
        $this->line = $line;
        $this->section = $section;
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
        switch ($this->severity) {
            case Severity::Debug:
                $type = 'Debug';
                break;
            case Severity::Info:
                $type = 'Info';
                break;
            case Severity::Warning:
                $type = 'Warning';
                break;
            case Severity::Error:
                $type = 'Error';
                break;
            case Severity::Serious:
                $type = 'Serious error';
                break;
        }
        if ($this->file === null) {
            return sprintf('%s: %s', $type, $this->message);
        }

        $section = $this->section === null ? '' : ' (' . $this->section . ')';

        return sprintf('%s - File %s, line %d%s: %s', $type, $this->file, $this->line ?? 0, $section, $this->message);
    }
}
