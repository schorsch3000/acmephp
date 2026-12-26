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
 * Per-run lookup of sources: configured map first, then the resolvers in order.
 *
 * Results (including misses) are cached, so every pass sees identical data and
 * resolvers are asked at most once per name.
 *
 * @internal
 */
final class SourceRegistry
{
    /**
     * @var array<string, Source>
     * @readonly
     */
    private array $sources;
    /**
     * @var array<string, Source>
     * @readonly
     */
    private array $librarySources;
    /**
     * @var list<SourceResolver>
     * @readonly
     */
    private array $resolvers;
    /** @var array<string, Source> */
    private array $bound = [];

    /** @var array<string, true> */
    private array $missing = [];

    /**
     * @param array<string, Source> $sources        plain sources by name
     * @param array<string, Source> $librarySources library sources by name (without brackets)
     * @param list<SourceResolver>  $resolvers
     */
    public function __construct(array $sources, array $librarySources, array $resolvers)
    {
        $this->sources = $sources;
        $this->librarySources = $librarySources;
        $this->resolvers = $resolvers;
    }

    public static function key(string $name, bool $isLibrary): string
    {
        return $isLibrary ? '<' . $name . '>' : $name;
    }

    /**
     * Whether the name is configured or has already been bound, without asking resolvers.
     */
    public function has(string $name, bool $isLibrary = false): bool
    {
        return isset($this->bound[self::key($name, $isLibrary)])
            || isset(($isLibrary ? $this->librarySources : $this->sources)[$name]);
    }

    public function find(string $name, bool $isLibrary, string $kind, ?string $requestedBy): ?Source
    {
        $key = self::key($name, $isLibrary);
        if (isset($this->bound[$key])) {
            return $this->bound[$key];
        }

        if (isset($this->missing[$key])) {
            return null;
        }

        $source = ($isLibrary ? $this->librarySources : $this->sources)[$name] ?? null;
        if (!$source instanceof Source) {
            $source = $this->askResolvers(new SourceRequest($name, $isLibrary, $kind, $requestedBy, $this->bound));
        }

        if (!$source instanceof Source) {
            $this->missing[$key] = true;

            return null;
        }

        return $this->bound[$key] = $source;
    }

    /**
     * @return array<string, Source>
     */
    public function bound(): array
    {
        return $this->bound;
    }

    private function askResolvers(SourceRequest $request): ?Source
    {
        foreach ($this->resolvers as $resolver) {
            $source = $resolver->resolve($request);
            if ($source instanceof Source) {
                return $source;
            }
        }

        return null;
    }
}
