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
 * Port of ACME's "RAM tree" forests (tree.c): 256 binary trees selected by an
 * 8-bit hash. The exact structure is reproduced because it determines the
 * order of symbol list output.
 *
 * @internal
 */
final class Forest
{
    /** @var array<int, RwNode> */
    private array $roots = [];

    /**
     * Hash of a name as computed by make_hash() (chars are signed in C).
     */
    public static function hash(string $name): int
    {
        $tmp = 0;
        $length = strlen($name);
        for ($i = 0; $i < $length; ++$i) {
            $byte = ord($name[$i]);
            if ($byte >= 0x80) {
                $byte |= 0xFFFFFF00;
            }

            $tmp = ((($tmp << 7) | ($tmp >> 25)) & 0xFFFFFFFF) ^ $byte;
        }

        return $tmp;
    }

    /**
     * Search node; create it if wanted.
     *
     * @return array{RwNode|null, bool} node and "was created"
     */
    public function scan(string $name, int $scope, bool $create): array
    {
        $hash = (self::hash($name) ^ $scope) & 0xFFFFFFFF;
        $index = $hash;
        $index ^= $index >> 16;
        $index ^= $index >> 8;
        $index &= 255;

        $parent = null;
        $goesGreater = false;
        $node = $this->roots[$index] ?? null;
        while ($node instanceof RwNode) {
            if ($hash > $node->hash) {
                $parent = $node;
                $goesGreater = true;
                $node = $node->greaterThan;

                continue;
            }

            if ($hash === $node->hash && $scope === $node->scope && $name === $node->name) {
                return [$node, false];
            }

            $parent = $node;
            $goesGreater = false;
            $node = $node->lessThanOrEqual;
        }

        if (!$create) {
            return [null, false];
        }

        $new = new RwNode($hash, $scope, $name);
        if (!$parent instanceof RwNode) {
            $this->roots[$index] = $new;
        } elseif ($goesGreater) {
            $parent->greaterThan = $new;
        } else {
            $parent->lessThanOrEqual = $new;
        }

        return [$new, true];
    }

    /**
     * Visit all nodes with the given scope, in ACME's dump order.
     *
     * @param callable(RwNode): void $callback
     */
    public function dump(int $scope, callable $callback): void
    {
        // the C loop counts down, but walks the table upwards
        for ($index = 0; $index <= 255; ++$index) {
            if (isset($this->roots[$index])) {
                $this->dumpTree($this->roots[$index], $scope, $callback);
            }
        }
    }

    /**
     * @param callable(RwNode): void $callback
     */
    private function dumpTree(RwNode $node, int $scope, callable $callback): void
    {
        // iterative pre-order: node, greater, less-or-equal
        $stack = [$node];
        while ($stack !== []) {
            $current = array_pop($stack);
            if ($current->scope === $scope) {
                $callback($current);
            }

            if ($current->lessThanOrEqual instanceof RwNode) {
                $stack[] = $current->lessThanOrEqual;
            }

            if ($current->greaterThan instanceof RwNode) {
                $stack[] = $current->greaterThan;
            }
        }
    }
}
