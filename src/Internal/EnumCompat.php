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
 * Only part of the PHP 7.4 build: there, the enums Cpu, OutputFormat and
 * Severity are classes with string constants, and this class replaces
 * the enum methods from(), tryFrom() and cases().
 *
 * @internal
 */
final class EnumCompat
{
    /**
     * @param class-string $enum
     */
    public static function from(string $enum, string $value): string
    {
        $case = self::tryFrom($enum, $value);
        if ($case === null) {
            throw new \ValueError(sprintf('"%s" is not a valid backing value for enum %s', $value, $enum));
        }

        return $case;
    }

    /**
     * @param class-string $enum
     */
    public static function tryFrom(string $enum, string $value): ?string
    {
        return in_array($value, self::cases($enum), true) ? $value : null;
    }

    /**
     * @param class-string $enum
     *
     * @return list<string>
     */
    public static function cases(string $enum): array
    {
        $cases = [];
        foreach ((new \ReflectionClass($enum))->getReflectionConstants() as $constant) {
            if ($constant->isPublic() && is_string($constant->getValue())) {
                $cases[] = $constant->getValue();
            }
        }

        return $cases;
    }
}
