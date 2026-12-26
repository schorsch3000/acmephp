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
 * Zone or macro section (scope for local symbols).
 *
 * @internal
 */
final class Section
{
    public int $localScope;
    public string $type;
    public string $title;
    public int $cheapScope;
    public function __construct(int $localScope, string $type, string $title, int $cheapScope)
    {
        $this->localScope = $localScope;
        $this->type = $type;
        $this->title = $title;
        $this->cheapScope = $cheapScope;
    }

    public function copyFrom(Section $other): void
    {
        $this->localScope = $other->localScope;
        $this->type = $other->type;
        $this->title = $other->title;
        $this->cheapScope = $other->cheapScope;
    }
}
