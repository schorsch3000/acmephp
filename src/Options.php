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
final readonly class Options
{
    /**
     * @param array<string, int|float|string> $variables    predefined global symbols
     * @param list<string>                    $includePaths name prefixes to try for "!source"/"!binary"
     */
    public function __construct(
        public Cpu $cpu = Cpu::Mos6502,
        public ?OutputFormat $outputFormat = null,
        public array $variables = [],
        public ?int $initialPc = null,
        public ?int $initMem = null,
        public ?int $outputStart = null,
        public ?int $outputEnd = null,
        public int $maxErrors = 10,
        public int $maxDepth = 64,
        public bool $symbolList = false,
        public bool $viceLabels = false,
        public bool $report = false,
        public bool $strict = false,
        public bool $strictSegments = false,
        public bool $ignoreZeroes = false,
        public bool $fullStop = false,
        public ?string $dialect = null,
        public bool $testFeatures = false,
        public bool $warnLabelIndent = true,
        public bool $warnBinaryLength = true,
        public bool $warnTypeMismatch = false,
        public int $debugLevel = 1,
        public array $includePaths = [],
        public ?string $libraryPath = null,
    ) {
    }
}
