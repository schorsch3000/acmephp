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

use AcmePhp\Output\Output;

/**
 * Outcome of one assembler run.
 *
 * The toString()/writeTo()/output() shortcuts act on the assembled binary.
 */
final class Result
{
    /**
     * @readonly
     */
    private Output $binary;
    /**
     * @var list<Diagnostic>
     * @readonly
     */
    private array $diagnostics = [];
    /**
     * @readonly
     */
    private ?Output $symbolList = null;
    /**
     * @readonly
     */
    private ?Output $viceLabels = null;
    /**
     * @readonly
     */
    private ?Output $report = null;
    /**
     * @readonly
     */
    private ?string $outputFilename = null;
    /**
     * @readonly
     */
    private ?string $symbolListFilename = null;
    /**
     * @readonly
     */
    private ?bool $success = null;
    /**
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(Output $binary, array $diagnostics = [], ?Output $symbolList = null, ?Output $viceLabels = null, ?Output $report = null, ?string $outputFilename = null, ?string $symbolListFilename = null, ?bool $success = null)
    {
        $this->binary = $binary;
        $this->diagnostics = $diagnostics;
        $this->symbolList = $symbolList;
        $this->viceLabels = $viceLabels;
        $this->report = $report;
        $this->outputFilename = $outputFilename;
        $this->symbolListFilename = $symbolListFilename;
        $this->success = $success;
    }

    /**
     * File name given by "!to" in the source code, if any. Nothing is
     * written there automatically.
     */
    public function outputFilename(): ?string
    {
        return $this->outputFilename;
    }

    /**
     * File name given by "!symbollist"/"!sl" in the source code, if any.
     * Nothing is written there automatically.
     */
    public function symbolListFilename(): ?string
    {
        return $this->symbolListFilename;
    }

    /**
     * False if there were errors (or warnings in strict mode).
     */
    public function isSuccess(): bool
    {
        return $this->success ?? $this->errors() === [];
    }

    /**
     * @return list<Diagnostic>
     */
    public function diagnostics(): array
    {
        return $this->diagnostics;
    }

    /**
     * @return list<Diagnostic>
     */
    public function errors(): array
    {
        return array_values(array_filter($this->diagnostics, static fn (Diagnostic $diagnostic): bool => $diagnostic->isError()));
    }

    /**
     * @return list<Diagnostic>
     */
    public function warnings(): array
    {
        return array_values(array_filter($this->diagnostics, static fn (Diagnostic $diagnostic): bool => $diagnostic->severity === Severity::Warning));
    }

    public function binary(): Output
    {
        return $this->binary;
    }

    /**
     * Symbol list in ACME format, if enabled or requested by "!symbollist".
     */
    public function symbolList(): ?Output
    {
        return $this->symbolList;
    }

    /**
     * Label dump in VICE monitor format, if enabled.
     */
    public function viceLabels(): ?Output
    {
        return $this->viceLabels;
    }

    /**
     * Assembly report (listing), if enabled.
     */
    public function report(): ?Output
    {
        return $this->report;
    }

    public function toString(): string
    {
        return $this->binary->toString();
    }

    /**
     * @param mixed $target file path or open writable stream
     */
    public function writeTo($target): void
    {
        $this->binary->writeTo($target);
    }

    public function output(): void
    {
        $this->binary->output();
    }
}
