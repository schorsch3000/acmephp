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

namespace AcmePhp\Internal\Value;

/**
 * Anything that can be assigned to a symbol: number, string or list.
 *
 * Values are immutable; operations create new values. This replaces the
 * struct copies of the C version.
 *
 * @internal
 */
interface Value
{
    /**
     * Type name as used in error messages ("number", "string", "list").
     */
    public function typeName(): string;

    public function isDefined(): bool;
}
