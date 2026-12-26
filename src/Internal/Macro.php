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
final readonly class Macro
{
    public function __construct(
        public string $file,
        public int $line,
        /** original name, used as section title */
        public string $name,
        /** formal parameters, comma-separated, terminated with EOS */
        public string $parameters,
        public Block $body,
    ) {
    }
}
