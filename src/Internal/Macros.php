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

use AcmePhp\Internal\Value\Value;

/**
 * Port of macro.c.
 *
 * @internal
 */
final class Macros
{
    /**
     * @readonly
     */
    private Engine $e;
    /**
     * @readonly
     */
    private Forest $macros;

    private string $userMacroName = '';

    private string $internalName = '';

    public function __construct(
        Engine $e
    ) {
        $this->e = $e;
        $this->macros = new Forest();
    }

    /**
     * Read macro scope and title. Title goes to userMacroName and (with
     * separator for the argument types) to internalName.
     *
     * @phpstan-impure
     */
    private function getScopeAndTitle(): int
    {
        $in = $this->e->in;
        $scope = SymbolTable::SCOPE_GLOBAL;
        $in->skipSpace();
        $in->readScopeAndSymbolName($scope);
        $this->userMacroName = $this->e->dyna;
        $this->internalName = $this->e->dyna . ' ';
        $in->skipSpace();

        return $scope;
    }

    /**
     * @return array{RwNode|null, bool}
     *
     * @phpstan-impure
     */
    private function searchForMacro(int $scope, bool $create): array
    {
        $this->e->dyna = $this->internalName;

        return $this->macros->scan($this->internalName, $scope, $create);
    }

    /**
     * Parse "!macro" (only called in first pass). Returns true on error.
     *
     * @phpstan-impure
     */
    public function parseDefinition(): bool
    {
        $e = $this->e;
        $in = $e->in;
        $scope = $this->getScopeAndTitle();
        $e->dyna = '';
        if ($in->gb !== Input::SOB) {
            do {
                if ($in->gb === 0x7E) {	// '~'
                    $this->internalName .= 'r';
                    $e->dyna .= '~';
                    $in->nextAndSkipSpace();
                } else {
                    $this->internalName .= 'v';
                }

                $in->appendSymbolNameToDynabuf();
                $comma = $in->acceptComma();
                if ($comma) {
                    $e->dyna .= ',';
                }
            } while ($comma);
            if ($in->gb !== Input::SOB) {
                $e->throwSeriousError(Engine::NO_LEFT_BRACE);

                return true;
            }
        }

        $formalParameters = $e->dyna . chr(Input::EOS);
        [$node, $created] = $this->searchForMacro($scope, true);
        assert($node instanceof RwNode);
        if (!$created) {
            $original = $node->body;
            assert($original instanceof Macro);
            $e->throwRedefError('Macro already defined.', $original->file, $original->line, 'Initial definition.');
        }

        [$file, $line] = $in->location();
        $body = $in->blockGetCopy();
        if (!$body instanceof \AcmePhp\Internal\Block) {
            return true;
        }

        $node->body = new Macro($file, $line, $this->userMacroName, $formalParameters, $body);

        return false;
    }

    /**
     * Parse macro call ("+MACROTITLE").
     */
    public function parseCall(): void	// now gb = first char of macro name
    {
        $e = $this->e;
        $in = $e->in;
        if (--$e->macroRecursionsLeft < 0) {
            $e->throwSeriousError('Too deeply nested. Recursive macro calls?');
            $e->giveUp();
        }

        $scope = $this->getScopeAndTitle();
        /** @var list<Symbol|Value> $args */
        $args = [];
        if ($in->gb !== Input::EOS) {
            do {
                if ($in->gb === 0x7E) {
                    $this->internalName .= 'r';
                    $in->nextAndSkipSpace();
                    $symbolScope = SymbolTable::SCOPE_GLOBAL;
                    $in->readScopeAndSymbolName($symbolScope);
                    $args[] = $e->sym->find($symbolScope);
                } else {
                    $this->internalName .= 'v';
                    $value = $e->alu->anyResult();
                    if (!$value instanceof \AcmePhp\Internal\Value\Value) {
                        $in->skipRemainder();
                        ++$e->macroRecursionsLeft;

                        return;
                    }

                    $args[] = $value;
                }
            } while ($in->acceptComma());
        }

        [$node] = $this->searchForMacro($scope, false);
        if (!$node instanceof RwNode) {
            $e->throwError('Macro not defined (or wrong signature).');
            $in->skipRemainder();
            ++$e->macroRecursionsLeft;

            return;
        }

        $macro = $node->body;
        assert($macro instanceof Macro);
        $saved = $in->newRam();
        $in->macroParams($macro->file, $macro->line, $macro->parameters);
        $outerMessageSum = $e->warnings + $e->errors;
        $outerSection = $e->section;
        $newSection = new Section(0, '', '', 0);
        $e->sym->sectionNew($newSection, 'Macro', $macro->name);
        $newSection->cheapScope = SymbolTable::SCOPE_GLOBAL;
        // assign arguments
        $in->getByte();
        if ($in->gb !== Input::EOS) {
            $index = 0;
            do {
                $symbolScope = SymbolTable::SCOPE_GLOBAL;
                if ($in->gb === 0x7E) {
                    $in->getByte();
                    $in->readScopeAndSymbolName($symbolScope);
                    [$symbolNode, $created] = $e->sym->symbols->scan($e->dyna, $symbolScope, true);
                    assert($symbolNode instanceof RwNode);
                    if (!$created && $e->passNumber === Engine::PASS_FIRST) {
                        $e->throwError('Macro parameter twice.');
                    }

                    $symbolNode->body = $args[$index];
                } else {
                    $in->readScopeAndSymbolName($symbolScope);
                    $symbol = $e->sym->find($symbolScope);
                    $value = $args[$index];
                    assert($value instanceof Value);
                    $symbol->object = $value;
                }

                ++$index;
            } while ($in->acceptComma());
        }

        $breakContAllowed = $e->allowBreakCont;
        $returnAllowed = $e->allowReturn;
        $e->allowBreakCont = false;
        $e->allowReturn = true;
        $in->macroBody($macro->body->body);
        if (!$e->parseUntilEobOrEof() && $in->gb !== Input::EOB) {
            $e->bug('IllegalBlockTerminator');
        }

        switch ($e->shortcut) {
            case Engine::SHORTCUT_NONE:
            case Engine::SHORTCUT_GIVEUP:
                break;
            case Engine::SHORTCUT_RETURN:
                $e->setShortcut(Engine::SHORTCUT_NONE);

                break;
            default:
                $e->bug('IllegalShortcut3');
        }

        $e->allowReturn = $returnAllowed;
        $e->allowBreakCont = $breakContAllowed;
        $e->section = $outerSection;
        $in->back($saved);
        if ($outerMessageSum !== $e->warnings + $e->errors) {
            $e->throwMessage(Engine::LEVEL_INFO, '...called from here.');
        }

        $in->ensureEos();
        ++$e->macroRecursionsLeft;
    }
}
