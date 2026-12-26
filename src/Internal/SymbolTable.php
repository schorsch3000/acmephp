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

use AcmePhp\Internal\Value\Lst;
use AcmePhp\Internal\Value\Num;
use AcmePhp\Internal\Value\Str;
use AcmePhp\Internal\Value\Value;

/**
 * Port of symbol.c and section.c: symbols, zones and scopes.
 *
 * @internal
 */
final class SymbolTable
{
    public const SCOPE_GLOBAL = 0;

    public readonly Forest $symbols;

    private readonly Forest $zones;

    private int $nextNonglobalScope = 1;

    private readonly Section $outerSection;

    public function __construct(
        private readonly Engine $e,
    ) {
        $this->symbols = new Forest();
        $this->zones = new Forest();
        $this->outerSection = new Section(self::SCOPE_GLOBAL, 'Zone', Engine::UNTITLED, self::SCOPE_GLOBAL);
    }

    /**
     * Search for symbol named in dynabuf; create (without object) if needed.
     */
    public function find(int $scope): Symbol
    {
        [$node, $created] = $this->symbols->scan($this->e->dyna, $scope, true);
        assert($node instanceof RwNode);
        if ($created) {
            $node->body = new Symbol();
        }

        assert($node->body instanceof Symbol);

        return $node->body;
    }

    /**
     * Search for symbol named in dynabuf without creating it.
     */
    public function lookup(int $scope): ?Symbol
    {
        [$node] = $this->symbols->scan($this->e->dyna, $scope, false);
        if (!$node instanceof RwNode) {
            return null;
        }

        assert($node->body instanceof Symbol);

        return $node->body;
    }

    /**
     * Assign object to symbol, complaining if needed.
     */
    public function setObject(Symbol $symbol, Value $new, int $powers): void
    {
        $e = $this->e;
        if (!$symbol->object instanceof \AcmePhp\Internal\Value\Value) {
            $symbol->object = $new;
        } elseif ($symbol->object::class !== $new::class) {
            if (($powers & Engine::POWER_CHANGE_OBJTYPE) === 0) {
                $e->throwRedefError(Engine::SYMBOL_DEFINED, $symbol->defFile, $symbol->defLine, 'Previous definition.');
            }

            // type is changed anyway, to keep "!for" working
            $symbol->object = $new;
            $symbol->hasBeenRead = false;
        } else {
            [$symbol->object, $redefined] = self::assign($symbol->object, $new, ($powers & Engine::POWER_CHANGE_VALUE) !== 0);
            if ($redefined) {
                if ($e->dialect >= Engine::V0_98 && $symbol->defPass !== $e->passNumber) {
                    ++$e->symbolChanges;
                } else {
                    $e->throwRedefError(Engine::SYMBOL_DEFINED, $symbol->defFile, $symbol->defLine, 'Previous definition.');
                }
            }
        }

        if ($symbol->object instanceof Num && $symbol->object->refs === 1) {
            $symbol->pseudopc = $e->out->pseudoPcContext();
        }

        [$symbol->defFile, $symbol->defLine] = $e->in->location();
        $symbol->defPass = $e->passNumber;
    }

    /**
     * "assign" methods of the C types (both values have the same type).
     *
     * @return array{Value, bool} new value and "redefined"
     */
    private static function assign(Value $self, Value $new, bool $acceptChange): array
    {
        if ($self instanceof Num && $new instanceof Num) {
            $ownFlags = $self->flags;
            $otherFlags = $new->flags;
            $selfType = $self->ntype;
            if ($acceptChange) {
                $selfType = Num::UNDEFINED;
                $ownFlags &= ~Num::FITS_BYTE;
            }

            $redefined = $selfType !== Num::UNDEFINED && Alu::differs($self, $new);
            if (($ownFlags & Num::FORCEBITS) === 0) {
                $ownFlags = ($ownFlags & ~Num::FORCEBITS) | ($otherFlags & Num::FORCEBITS);
            }

            if (($ownFlags & (Num::EVER_UNDEFINED | Num::FITS_BYTE)) === Num::EVER_UNDEFINED) {
                $otherFlags &= ~Num::FITS_BYTE;
            }

            $ownFlags |= $otherFlags & (Num::FITS_BYTE | Num::EVER_UNDEFINED);

            return [$new->with(flags: $ownFlags), $redefined];
        }

        return [$new, !$acceptChange && Alu::differs($self, $new)];
    }

    /**
     * Set force bit of symbol. Changing it after reading raises an error.
     */
    public function setForceBit(Symbol $symbol, int $forceBit): void
    {
        if ($forceBit === 0) {
            $this->e->bug('ForceBitZero');
        }

        if (!$symbol->object instanceof \AcmePhp\Internal\Value\Value) {
            $this->e->bug('NullTypeObject');
        }

        $object = $symbol->object;
        if (!$object instanceof Num) {
            $this->e->throwError('Force bits can only be given to numbers.');

            return;
        }

        if (!$symbol->hasBeenRead) {
            $symbol->object = $object->with(flags: ($object->flags & ~Num::FORCEBITS) | $forceBit);

            return;
        }

        if (($object->flags & Num::FORCEBITS) !== $forceBit) {
            $this->e->throwError('Too late for postfix.');
        }
    }

    /**
     * Predefine a global symbol, like "-D SYMBOL=VALUE".
     */
    public function defineCli(string $name, int|float|string $value): void
    {
        $this->e->dyna = $name;
        $symbol = $this->find(self::SCOPE_GLOBAL);
        $symbol->defFile = '"-D SYMBOL=VALUE"';
        $symbol->defLine = 1;
        $symbol->defPass = Engine::PASS_FIRST;
        $symbol->object = match (true) {
            is_int($value) => Num::int($value),
            is_float($value) => Num::float($value),
            default => new Str($value),
        };
    }

    /**
     * Fix name of anonymous forward label (held in dynabuf) so it references
     * the *next* anonymous forward label definition.
     */
    public function fixForwardAnonName(bool $increment): void
    {
        $e = $this->e;
        $counter = $this->find($e->section->localScope);
        if (!$counter->object instanceof \AcmePhp\Internal\Value\Value) {
            $counter->object = Num::int(0);
            $counter->defPass = $e->passNumber;
        } elseif (!$counter->object instanceof Num) {
            $e->bug('ForwardAnonCounterNotInt');
        }

        $object = $counter->object;
        if ($counter->defPass !== $e->passNumber) {
            $object = $object->with(val: 0);
            $counter->object = $object;
            $counter->defPass = $e->passNumber;
        }

        $number = $object->intVal();
        if ($increment) {
            $counter->object = $object->with(val: $number + 1);
        }

        $number &= PHP_INT_MAX;	// "unsigned long"
        do {
            $e->dyna .= chr(0x61 + ($number & 15));
            $number >>= 4;
        } while ($number !== 0);
    }

    public function symbolList(): string
    {
        $text = '';
        $this->symbols->dump(self::SCOPE_GLOBAL, function (RwNode $node) use (&$text): void {
            $symbol = $node->body;
            assert($symbol instanceof Symbol);
            $object = $symbol->object;
            if (!$object instanceof Num) {
                return;
            }

            if ($this->e->warnOnTypeMismatch && $object->refs === 1) {
                $text .= '!addr';
            }

            $text .= "\t" . $node->name;
            $text .= match ($object->flags & Num::FORCEBITS) {
                Num::FORCES_16 => "+2\t= ",
                Num::FORCES_16 | Num::FORCES_24, Num::FORCES_24 => "+3\t= ",
                default => "\t= ",
            };
            $text .= match ($object->ntype) {
                Num::UNDEFINED => ' _UNDEFINED_',
                Num::INT => sprintf('$%x', $object->intVal() & 0xFFFFFFFF),
                default => CFormat::float('%.30f', $object->floatVal()),
            };
            if (($object->flags & Num::EVER_UNDEFINED) !== 0) {
                $text .= "\t; forward";
            }

            if (!$symbol->hasBeenRead) {
                $text .= "\t; unused";
            }

            $text .= "\n";
        });

        return $text;
    }

    public function viceLabels(): string
    {
        /** @param callable(Symbol, Num): bool $filter */
        $dumper = function (callable $filter): string {
            $text = '';
            $this->symbols->dump(self::SCOPE_GLOBAL, static function (RwNode $node) use (&$text, $filter): void {
                $symbol = $node->body;
                assert($symbol instanceof Symbol);
                $object = $symbol->object;
                if ($object instanceof Num && $object->ntype === Num::INT && $filter($symbol, $object) === true) {
                    $text .= sprintf("al C:%04x .%s\n", $object->intVal() & 0xFFFFFFFF, $node->name);
                }
            });

            return $text;
        };

        return $dumper(static fn (Symbol $symbol, Num $object): bool => !$symbol->hasBeenRead && $object->refs !== 1)
            . "\n"
            . $dumper(static fn (Symbol $symbol, Num $object): bool => $symbol->hasBeenRead && $object->refs !== 1)
            . "\n"
            . $dumper(static fn (Symbol $symbol, Num $object): bool => $object->refs === 1);
    }

    // section stuff

    public function newScope(): int
    {
        return $this->nextNonglobalScope++;
    }

    /**
     * Write given info into given section and activate it.
     */
    public function sectionNew(Section $section, string $type, string $title, ?int $localScope = null): void
    {
        $section->localScope = $localScope ?? $this->newScope();
        $section->cheapScope = $this->e->section->cheapScope;
        $section->type = $type;
        $section->title = $title;
        $this->e->section = $section;
    }

    public function cheapScope(): int
    {
        $section = $this->e->section;
        if ($section->cheapScope === self::SCOPE_GLOBAL) {
            $section->cheapScope = $this->newScope();
        }

        return $section->cheapScope;
    }

    public function sectionPassInit(): void
    {
        $this->nextNonglobalScope = 1;
        $this->sectionNew($this->outerSection, 'Zone', Engine::UNTITLED);
        $this->outerSection->cheapScope = self::SCOPE_GLOBAL;
    }

    /**
     * Lookup zone title (held in dynabuf) and return its scope.
     */
    public function zoneTitleToScope(int $scope): int
    {
        [$node, $created] = $this->zones->scan($this->e->dyna, $scope, true);
        assert($node instanceof RwNode);
        if ($created) {
            $node->body = ['pass' => $this->e->passNumber - 1, 'scope' => 0];
        }

        /** @var array{pass: int, scope: int} $zone */
        $zone = $node->body;
        // same scope numbers in all passes, so get a new scope exactly once per pass
        if ($zone['pass'] !== $this->e->passNumber) {
            $zone = ['pass' => $this->e->passNumber, 'scope' => $this->newScope()];
            $node->body = $zone;
        }

        return $zone['scope'];
    }

    /**
     * For debugging and tests: value of a global symbol.
     */
    public function globalValue(string $name): Num|Str|Lst|null
    {
        [$node] = $this->symbols->scan($name, self::SCOPE_GLOBAL, false);
        if (!$node instanceof RwNode || !$node->body instanceof Symbol) {
            return null;
        }

        $object = $node->body->object;

        return $object instanceof Num || $object instanceof Str || $object instanceof Lst ? $object : null;
    }
}
