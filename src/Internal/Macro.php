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
 * @internal
 */
final class Macro
{
    /**
     * @readonly
     */
    public string $file;
    /**
     * @readonly
     */
    public int $line;
    /**
     * @readonly
     */
    public string $name;
    /**
     * @readonly
     */
    public string $parameters;
    /**
     * @readonly
     */
    public Block $body;
    public function __construct(string $file, int $line, string $name, string $parameters, Block $body)
    {
        $this->file = $file;
        $this->line = $line;
        /** original name, used as section title */
        $this->name = $name;
        /** formal parameters, comma-separated, terminated with EOS */
        $this->parameters = $parameters;
        $this->body = $body;
    }
}
