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
 * List of values.
 *
 * @internal
 */
final class Lst implements Value
{
    /**
     * @var list<Value>
     * @readonly
     */
    public array $items;
    /**
     * @param list<Value> $items
     */
    public function __construct(array $items)
    {
        $this->items = $items;
    }

    public function typeName(): string
    {
        return 'list';
    }

    /**
     * Only completely defined lists are defined.
     */
    public function isDefined(): bool
    {
        foreach ($this->items as $item) {
            if (!$item->isDefined()) {
                return false;
            }
        }

        return true;
    }
}
