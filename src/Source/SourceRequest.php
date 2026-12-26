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

namespace AcmePhp\Source;

/**
 * A source the assembler needs but which is not in the configured source map.
 */
final class SourceRequest
{
    /**
     * @var string
     * @readonly
     */
    public string $name;
    /**
     * @var bool
     * @readonly
     */
    public bool $isLibrary;
    /**
     * @var SourceKind
     * @readonly
     */
    public string $kind;
    /**
     * @var string|null
     * @readonly
     */
    public ?string $requestedBy;
    /**
     * @var array<string, Source>
     * @readonly
     */
    public array $bound;
    /**
     * @param string                $name        file name exactly as written in the source, without quotes or brackets
     * @param bool                  $isLibrary   true for <library/file.a>, false for "file.a"
     * @param SourceKind            $kind        whether the source is included as code or as binary data
     * @param string|null           $requestedBy name of the source containing the directive, null for the entry point
     * @param array<string, Source> $bound       all sources bound so far in this run, by name (library names in <brackets>)
     */
    public function __construct(string $name, bool $isLibrary, string $kind, ?string $requestedBy, array $bound)
    {
        $this->name = $name;
        $this->isLibrary = $isLibrary;
        $this->kind = $kind;
        $this->requestedBy = $requestedBy;
        $this->bound = $bound;
    }
}
