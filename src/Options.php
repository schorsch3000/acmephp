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
 * Immutable snapshot of the assembler options for one run.
 */
final class Options
{
    /**
     * @readonly
     */
    public string $cpu = Cpu::Mos6502;
    /**
     * @readonly
     */
    public ?string $outputFormat = null;
    /**
     * @var array<string, int|float|string>
     * @readonly
     */
    public array $variables = [];
    /**
     * @readonly
     */
    public ?int $initialPc = null;
    /**
     * @readonly
     */
    public ?int $initMem = null;
    /**
     * @readonly
     */
    public ?int $outputStart = null;
    /**
     * @readonly
     */
    public ?int $outputEnd = null;
    /**
     * @readonly
     */
    public int $maxErrors = 10;
    /**
     * @readonly
     */
    public int $maxDepth = 64;
    /**
     * @readonly
     */
    public bool $symbolList = false;
    /**
     * @readonly
     */
    public bool $viceLabels = false;
    /**
     * @readonly
     */
    public bool $report = false;
    /**
     * @readonly
     */
    public bool $strict = false;
    /**
     * @readonly
     */
    public bool $strictSegments = false;
    /**
     * @readonly
     */
    public bool $ignoreZeroes = false;
    /**
     * @readonly
     */
    public bool $fullStop = false;
    /**
     * @readonly
     */
    public ?string $dialect = null;
    /**
     * @readonly
     */
    public bool $testFeatures = false;
    /**
     * @readonly
     */
    public bool $warnLabelIndent = true;
    /**
     * @readonly
     */
    public bool $warnBinaryLength = true;
    /**
     * @readonly
     */
    public bool $warnTypeMismatch = false;
    /**
     * @readonly
     */
    public int $debugLevel = 1;
    /**
     * @var list<string>
     * @readonly
     */
    public array $includePaths = [];
    /**
     * @readonly
     */
    public ?string $libraryPath = null;
    /**
     * @param array<string, int|float|string> $variables    predefined global symbols
     * @param list<string>                    $includePaths name prefixes to try for "!source"/"!binary"
     */
    public function __construct(string $cpu = Cpu::Mos6502, ?string $outputFormat = null, array $variables = [], ?int $initialPc = null, ?int $initMem = null, ?int $outputStart = null, ?int $outputEnd = null, int $maxErrors = 10, int $maxDepth = 64, bool $symbolList = false, bool $viceLabels = false, bool $report = false, bool $strict = false, bool $strictSegments = false, bool $ignoreZeroes = false, bool $fullStop = false, ?string $dialect = null, bool $testFeatures = false, bool $warnLabelIndent = true, bool $warnBinaryLength = true, bool $warnTypeMismatch = false, int $debugLevel = 1, array $includePaths = [], ?string $libraryPath = null)
    {
        $this->cpu = $cpu;
        $this->outputFormat = $outputFormat;
        $this->variables = $variables;
        $this->initialPc = $initialPc;
        $this->initMem = $initMem;
        $this->outputStart = $outputStart;
        $this->outputEnd = $outputEnd;
        $this->maxErrors = $maxErrors;
        $this->maxDepth = $maxDepth;
        $this->symbolList = $symbolList;
        $this->viceLabels = $viceLabels;
        $this->report = $report;
        $this->strict = $strict;
        $this->strictSegments = $strictSegments;
        $this->ignoreZeroes = $ignoreZeroes;
        $this->fullStop = $fullStop;
        $this->dialect = $dialect;
        $this->testFeatures = $testFeatures;
        $this->warnLabelIndent = $warnLabelIndent;
        $this->warnBinaryLength = $warnBinaryLength;
        $this->warnTypeMismatch = $warnTypeMismatch;
        $this->debugLevel = $debugLevel;
        $this->includePaths = $includePaths;
        $this->libraryPath = $libraryPath;
    }
}
