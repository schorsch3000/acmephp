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

use AcmePhp\Internal\Value\Num;
use AcmePhp\Internal\Value\Str;
use AcmePhp\Source\Source;
use AcmePhp\Source\SourceKind;

/**
 * Port of input.c: source code reader, "high-level format" conversion,
 * string/keyword/file name parsing and symbol substitution.
 *
 * Characters are handled as ints 0..255.
 *
 * @internal
 */
final class Input
{
    /**
     * @readonly
     */
    private Engine $e;
    // special characters in "high-level format"
    public const EOS = 0;
    public const SOB = 0x7B;	// '{'
    public const EOB = 0x7D;	// '}'
    public const SOL = 10;
    public const EOF = 13;

    private const LF = 10;
    private const CR = 13;
    private const BOM1 = 0xEF;
    private const BOM2 = 0xBB;
    private const BOM3 = 0xBF;

    public const NO_SYMBOL_NAME = 'Expected symbol name.';

    /**
     * last byte read ("GotByte")
     *
     * @var int<0, 255>
     */
    public int $gb = 0;

    public InputState $cur;

    /** name of source file used for resolving relative paths */
    public string $pathrefFilename = '';

    /** @var list<string> */
    public array $includePaths = [];

    /** @var int<-1, 255> last byte read from file, -1 for EOF */
    private int $fromFile = 0;

    // symbol substitution
    private string $substBuffer = '';

    private int $substPos = 0;

    private bool $substEnabled = true;

    public function __construct(
        Engine $e
    ) {
        $this->e = $e;
        $this->cur = new InputState();
    }

    /**
     * @return int<-1, 255>
     */
    private function getc(): int
    {
        $cur = $this->cur;
        if ($cur->pos < strlen($cur->data)) {
            return ord($cur->data[$cur->pos++]);
        }

        return -1;
    }

    private function reportSrcChar(int $char): void
    {
        if ($this->cur->report) {
            $this->e->report->srcChar($char, $this->cur->line);
        }
    }

    /**
     * Deliver source code from current file in shortened high-level format.
     *
     * @return int<0, 255>
     *
     * @phpstan-impure
     */
    private function getProcessedFromFile(): int
    {
        $cur = $this->cur;
        for (;;) {
            switch ($cur->state) {
                case InputState::STATE_SOF:
                    $this->fromFile = $this->getc();
                    if ($this->fromFile === self::BOM1) {
                        $cur->state = InputState::STATE_BOMCHECK;

                        break;
                    }

                    $this->reportSrcChar($this->fromFile);
                    // hashbang line
                    if ($this->fromFile === 0x23) {
                        $cur->state = InputState::STATE_COMMENT;

                        return self::EOS;
                    }

                    $cur->state = InputState::STATE_AGAIN;

                    break;
                case InputState::STATE_NORMAL:
                case InputState::STATE_AGAIN:
                    if ($cur->state === InputState::STATE_NORMAL) {
                        $this->fromFile = $this->getc();
                        $this->reportSrcChar($this->fromFile);
                    }

                    $cur->state = InputState::STATE_NORMAL;
                    $byte = $this->fromFile;
                    if ($byte === -1) {
                        $cur->state = InputState::STATE_EOF;

                        return self::EOS;
                    }

                    if ((Engine::BYTE_FLAGS[$byte] & 0x10) === 0) {
                        return $byte;
                    }

                    switch ($byte) {
                        case 0x09:
                        case 0x20:
                            $cur->state = InputState::STATE_SKIPBLANKS;

                            return 0x20;
                        case self::LF:
                            $cur->state = InputState::STATE_LF;

                            return self::EOS;
                        case self::CR:
                            $cur->state = InputState::STATE_CR;

                            return self::EOS;
                        case self::EOB:
                            $cur->state = InputState::STATE_EOB;

                            return self::EOS;
                        case 0x2F:	// '/'
                            $this->fromFile = $this->getc();
                            $this->reportSrcChar($this->fromFile);
                            if ($this->fromFile !== 0x2F) {
                                $cur->state = InputState::STATE_AGAIN;

                                return 0x2F;
                            }

                            $cur->state = InputState::STATE_COMMENT;

                            return self::EOS;
                        case 0x3B:	// ';'
                            $cur->state = InputState::STATE_COMMENT;

                            return self::EOS;
                        case 0x3A:	// ':'
                            return self::EOS;
                        default:
                            $this->e->throwError('Source file contains illegal character.');

                            return $byte;
                    }

                    // no break (unreachable)
                case InputState::STATE_SKIPBLANKS:
                    do {
                        $this->fromFile = $this->getc();
                        $this->reportSrcChar($this->fromFile);
                    } while ($this->fromFile === 0x09 || $this->fromFile === 0x20);
                    $cur->state = InputState::STATE_AGAIN;

                    break;
                case InputState::STATE_LF:
                    $cur->state = InputState::STATE_NORMAL;

                    return self::SOL;
                case InputState::STATE_CR:
                    $cur->state = InputState::STATE_SKIPLF;

                    return self::SOL;
                case InputState::STATE_SKIPLF:
                    $this->fromFile = $this->getc();
                    $this->reportSrcChar($this->fromFile);
                    $cur->state = $this->fromFile === self::LF ? InputState::STATE_NORMAL : InputState::STATE_AGAIN;

                    break;
                case InputState::STATE_COMMENT:
                    do {
                        $this->fromFile = $this->getc();
                        $this->reportSrcChar($this->fromFile);
                    } while (!in_array($this->fromFile, [-1, self::CR, self::LF], true));
                    $cur->state = InputState::STATE_AGAIN;

                    break;
                case InputState::STATE_EOB:
                    $cur->state = InputState::STATE_NORMAL;

                    return self::EOB;
                case InputState::STATE_EOF:
                    $cur->state = InputState::STATE_NORMAL;

                    return self::EOF;
                case InputState::STATE_BOMCHECK:
                    $this->fromFile = $this->getc();
                    if ($this->fromFile !== self::BOM2) {
                        $this->reportSrcChar(self::BOM1);
                        $this->reportSrcChar($this->fromFile);
                        $cur->state = InputState::STATE_AGAIN;

                        return self::BOM1;
                    }

                    $this->fromFile = $this->getc();
                    if ($this->fromFile !== self::BOM3) {
                        $this->reportSrcChar(self::BOM1);
                        $this->reportSrcChar(self::BOM2);
                        $this->reportSrcChar($this->fromFile);
                        $cur->state = InputState::STATE_BOMFAIL;

                        return self::BOM1;
                    }

                    $cur->state = InputState::STATE_NORMAL;

                    break;
                case InputState::STATE_BOMFAIL:
                    $cur->state = InputState::STATE_AGAIN;

                    return self::BOM2;
                default:
                    $this->e->bug('StrangeInputMode');
            }
        }
    }

    /**
     * @return int<0, 255>
     *
     * @phpstan-impure
     */
    private function substGetChar(): int
    {
        if ($this->substPos >= strlen($this->substBuffer)) {
            $this->e->bug('NoSubstLeft');
        }

        return ord($this->substBuffer[$this->substPos++]);
    }

    private function substCharsLeft(): bool
    {
        return $this->substPos < strlen($this->substBuffer);
    }

    /**
     * Read symbol name and set up substitution buffer with its contents.
     */
    private function substSubstitute(): void	// now gb = '?'
    {
        $this->getByte();	// eat '?'
        $parenthesized = false;
        if ($this->gb === 0x28) {
            $this->nextAndSkipSpace();
            $parenthesized = true;
        }

        $saved = $this->e->dyna;
        $symbol = null;
        if (!$this->readScopeAndSymbolName($scope)) {
            $symbol = $this->e->sym->find($scope);
            $symbol->hasBeenRead = true;
        }

        $this->e->dyna = $saved;

        $result = null;
        if ($symbol instanceof Symbol) {
            $object = $symbol->object;
            if (!$object instanceof \AcmePhp\Internal\Value\Value) {
                $this->e->throwError('Substitution symbol is undefined.');
            } elseif ($object instanceof Num) {
                if ($object->ntype !== Num::INT) {
                    $this->e->throwError('Substitution symbol is undefined or not integer.');
                } else {
                    $result = (string) $object->intVal();
                }
            } elseif ($object instanceof Str) {
                $result = $object->bytes;
            } else {
                $this->e->throwError('Substitution symbol is neither number nor string.');
            }
        }

        if ($result !== null && $parenthesized) {
            $this->skipSpace();
            if ($this->gb === 0x29) {
                $this->getByte();
            } else {
                $this->e->throwError("Substitution does not end with ')' character.");
                $result = null;
            }
        }

        // append the delimiter, otherwise it would get lost
        $this->substBuffer = ($result ?? '') . chr($this->gb);
        $this->substPos = 0;
    }

    /**
     * Deliver next byte in shortened high-level format. Not for use inside quotes.
     *
     * @phpstan-impure
     */
    public function getByte(): int
    {
        if ($this->substCharsLeft()) {
            $this->gb = $this->substGetChar();
        } else {
            $cur = $this->cur;
            if ($cur->src === InputState::SRC_RAM) {
                $this->gb = $cur->pos < strlen($cur->data) ? ord($cur->data[$cur->pos]) : self::EOF;
                ++$cur->pos;
                if ($cur->state === InputState::STATE_NORMAL) {
                    $this->reportSrcChar($this->gb);
                }
            } elseif ($cur->src === InputState::SRC_FILE) {
                $this->gb = $this->getProcessedFromFile();
            } else {
                $this->e->bug('IllegalInputSrc');
            }

            if ($this->gb === self::SOL) {
                ++$this->cur->line;
            }
        }

        // check for '?' substitutions
        if ($this->gb === 0x3F && $this->substEnabled && !$this->substCharsLeft()) {
            $this->substEnabled = false;
            $this->substSubstitute();
            $this->substEnabled = true;
            $this->gb = $this->substGetChar();
        }

        return $this->gb;
    }

    public function skipSpace(): void
    {
        if ($this->gb === 0x20) {
            $this->getByte();
        }
    }

    public function nextAndSkipSpace(): void
    {
        if ($this->getByte() === 0x20) {
            $this->getByte();
        }
    }

    /**
     * Deliver next byte in un-shortened high-level format (inside quotes).
     */
    private function getQuotedByte(): void
    {
        if ($this->substCharsLeft()) {
            $this->gb = $this->substGetChar();

            return;
        }

        $cur = $this->cur;
        if ($cur->src === InputState::SRC_RAM) {
            $this->gb = $cur->pos < strlen($cur->data) ? ord($cur->data[$cur->pos]) : self::EOF;
            ++$cur->pos;
            $this->reportSrcChar($this->gb);
        } elseif ($cur->src === InputState::SRC_FILE) {
            $fromFile = $this->getc();
            $this->reportSrcChar($fromFile);
            switch ($fromFile) {
                case -1:
                    $cur->state = InputState::STATE_EOF;
                    $this->gb = self::EOS;

                    break;
                case self::LF:
                    $cur->state = InputState::STATE_LF;
                    $this->gb = self::EOS;

                    break;
                case self::CR:
                    $cur->state = InputState::STATE_CR;
                    $this->gb = self::EOS;

                    break;
                default:
                    $this->gb = $fromFile;
            }
        } else {
            $this->e->bug('IllegalInputSrc');
        }

        if ($this->gb === self::EOS) {
            $this->e->throwError('Quotes still open at end of line.');
        }
    }

    private static function repr(int $char): string
    {
        switch (true) {
            case $char === self::EOS:
                return 'end-of-statement';
            case $char === self::SOL:
                return 'start-of-line';
            case $char === self::EOF:
                return 'EOF';
            case $char === 0x27:
                return "\"'\"";
            case $char >= 32 && $char < 127:
                return "'" . chr($char) . "'";
            default:
                return sprintf('0x%02x', $char);
        }
    }

    private function syntaxErrorExpected(int $char): void
    {
        $this->e->throwError(sprintf('Expected %s, found %s instead.', self::repr($char), self::repr($this->gb)));
    }

    /**
     * Ensure that the remainder of the current statement is empty.
     */
    public function ensureEos(): void
    {
        $this->skipSpace();
        if ($this->gb !== self::EOS) {
            $this->syntaxErrorExpected(self::EOS);
            $this->skipRemainder();
        }
    }

    /**
     * Read string to dynabuf (appending) until closing quote is found.
     * Returns true on error (unterminated).
     *
     * @phpstan-impure
     */
    private function quotedToDynabuf(int $closingQuote): bool
    {
        $escaped = false;
        for (;;) {
            $this->getQuotedByte();
            if ($this->gb === self::EOS) {
                return true;
            }

            if ($escaped) {
                $escaped = false;
            } else {
                if ($this->gb === $closingQuote) {
                    return false;
                }

                if ($this->gb === 0x5C && $this->e->dialect >= Engine::V0_97) {
                    $escaped = true;
                }
            }

            $this->e->dyna .= chr($this->gb);
        }
    }

    private function shiftHexNibble(int &$target, int $digit): bool
    {
        if ($digit >= 0x30 && $digit <= 0x39) {
            $digit -= 0x30;
        } elseif ($digit >= 0x61 && $digit <= 0x66) {
            $digit -= 0x61 - 10;
        } elseif ($digit >= 0x41 && $digit <= 0x46) {
            $digit -= 0x41 - 10;
        } else {
            $this->e->throwError('Invalid hex digit after \\x, expected 0-9/a-f.');

            return true;
        }

        $target = (($target << 4) | $digit) & 0xFF;

        return false;
    }

    /**
     * Process backslash escapes in dynabuf. Returns true on errors.
     *
     * @phpstan-impure
     */
    public function unescapeDynabuf(): bool
    {
        $in = $this->e->dyna;
        $out = '';
        $state = 0;	// 0 = none, 1 = after backslash, 2 = hex1, 3 = hex2
        $hexByte = 0;
        $error = false;
        $length = strlen($in);
        for ($i = 0; $i < $length; ++$i) {
            $byte = ord($in[$i]);
            switch ($state) {
                case 0:
                    if ($byte === 0x5C) {
                        $state = 1;
                    } else {
                        $out .= chr($byte);
                    }

                    break;
                case 1:
                    $state = 0;
                    switch ($byte) {
                        case 0x5C:
                        case 0x27:
                        case 0x22:
                            break;
                        case 0x30:
                            $byte = 0;

                            break;
                        case 0x74:
                            $byte = 9;

                            break;
                        case 0x6E:
                            $byte = 10;

                            break;
                        case 0x72:
                            $byte = 13;

                            break;
                        case 0x78:
                            $state = 2;

                            break;
                        default:
                            $this->e->throwError('Unsupported backslash sequence.');
                            $error = true;
                    }

                    $out .= chr($byte);

                    break;
                case 2:
                    $hexByte = 0;
                    if ($this->shiftHexNibble($hexByte, $byte)) {
                        $state = 0;
                        $error = true;
                    } else {
                        $state = 3;
                    }

                    break;
                case 3:
                    if ($this->shiftHexNibble($hexByte, $byte)) {
                        $error = true;
                    } else {
                        $out[strlen($out) - 1] = chr($hexByte);
                    }

                    $state = 0;

                    break;
            }
        }

        $this->e->dyna = $out;
        if ($state === 1) {
            $this->e->bug('PartialEscapeSequence');
        } elseif ($state !== 0) {
            $this->e->throwError('Expected two hex digits after \\x sequence.');
            $error = true;
        }

        return $error;
    }

    /**
     * Clear dynabuf, read string literal, process escapes. Returns true on error.
     *
     * @phpstan-impure
     */
    public function readStringLiteral(int $closingQuote): bool
    {
        $this->e->dyna = '';
        if ($this->quotedToDynabuf($closingQuote)) {
            return true;
        }

        $this->getByte();	// eat closing quote
        if ($this->e->dialect >= Engine::V0_97) {
            return $this->unescapeDynabuf();
        }

        return false;
    }

    /**
     * Skip remainder of statement, for example on error.
     */
    public function skipRemainder(): void
    {
        $this->e->dyna = '';
        while ($this->gb !== self::EOS) {
            if (($this->gb === 0x22 || $this->gb === 0x27) && $this->quotedToDynabuf($this->gb)) {
                break;
            }

            $this->getByte();
        }

        $this->e->dyna = '';
    }

    /**
     * Clear dynabuf, read remainder of statement into it (keeping quotes intact).
     * The result is terminated with EOS.
     */
    public function readStatement(int $terminator): void
    {
        $this->skipSpace();
        $this->e->dyna = '';
        while ($this->gb !== $terminator && $this->gb !== self::EOS) {
            $this->e->dyna .= chr($this->gb);
            if ($this->gb === 0x22 || $this->gb === 0x27) {
                $error = $this->quotedToDynabuf($this->gb);
                $this->e->dyna .= chr($this->gb);
                if ($error) {
                    break;
                }
            }

            $this->getByte();
        }

        $this->e->dyna .= chr(self::EOS);
    }

    /**
     * Read block into dynabuf (starting with next byte). Returns true if not
     * closed (serious error has been thrown).
     *
     * @phpstan-impure
     */
    private function blockToDynabuf(): bool
    {
        $depth = 1;
        $substBackup = $this->substEnabled;
        $this->substEnabled = false;
        $this->e->dyna = '';
        do {
            $byte = $this->getByte();
            $this->e->dyna .= chr($byte);
            switch ($byte) {
                case self::EOF:
                    $this->e->throwSeriousError(Engine::NO_RIGHT_BRACE);
                    // the C version does not restore the subst flag here
                    return true;
                case 0x22:
                case 0x27:
                    $this->quotedToDynabuf($byte);
                    $this->e->dyna .= chr($this->gb);

                    break;
                case self::SOB:
                    ++$depth;

                    break;
                case self::EOB:
                    --$depth;

                    break;
            }
        } while ($depth !== 0);

        $this->substEnabled = $substBackup;

        return false;
    }

    /** @phpstan-impure */
    public function blockSkip(): bool
    {
        return $this->blockToDynabuf();
    }

    /** @phpstan-impure */
    public function blockGetCopy(): ?Block
    {
        $line = $this->cur->line;
        if ($this->blockToDynabuf()) {
            return null;
        }

        return new Block($line, $this->e->dyna . chr(self::EOS) . chr(self::EOF));
    }

    /**
     * Append to dynabuf while characters are legal for keywords.
     * Returns number of characters added.
     *
     * @phpstan-impure
     */
    private function appendKeywordToDynabuf(string $errorForZeroLength): int
    {
        $length = 0;
        while ((Engine::BYTE_FLAGS[$this->gb] & 0x40) !== 0) {
            $this->e->dyna .= chr($this->gb);
            ++$length;
            $this->getByte();
        }

        if ($length === 0) {
            $this->e->throwError($errorForZeroLength);
        }

        return $length;
    }

    /**
     * Append optional '.'/'@' prefix and keyword characters to dynabuf.
     * Returns true on error.
     *
     * @phpstan-impure
     */
    public function appendSymbolNameToDynabuf(): bool
    {
        if ($this->gb === 0x2E || $this->gb === 0x40) {
            $this->e->dyna .= chr($this->gb);
            $this->getByte();
        } elseif ((Engine::BYTE_FLAGS[$this->gb] & 0x80) === 0) {
            $this->e->throwError(self::NO_SYMBOL_NAME);

            return true;
        }

        return $this->appendKeywordToDynabuf(self::NO_SYMBOL_NAME) === 0;
    }

    /**
     * @param-out int $scope
     *
     * @phpstan-impure
     */
    private function setScope(?int &$scope): bool
    {
        $error = false;
        $first = $this->e->dyna === '' ? 0 : ord($this->e->dyna[0]);
        if ($first === 0x2E) {
            $scope = $this->e->section->localScope;
        } elseif ($first === 0x40) {
            $scope = $this->e->sym->cheapScope();
        } else {
            $scope = SymbolTable::SCOPE_GLOBAL;
        }

        if ($this->e->dialect >= Engine::V0_98) {
            while ($this->gb === 0x2E) {
                $scope = $this->e->sym->zoneTitleToScope($scope);
                $this->e->dyna = '';
                $error = $this->appendSymbolNameToDynabuf();
            }
        }

        return $error;
    }

    /**
     * Read symbol name into dynabuf and set scope. Returns true on error.
     *
     * @param-out int $scope
     *
     * @phpstan-impure
     */
    public function readScopeAndSymbolName(?int &$scope): bool
    {
        $this->e->dyna = '';
        if ($this->appendSymbolNameToDynabuf()) {
            return true;
        }

        return $this->setScope($scope);
    }

    /**
     * For when name is already in buffer.
     *
     * @param-out int $scope
     *
     * @phpstan-impure
     */
    public function readScopeAndSymbolNameBuffered(?int &$scope): bool
    {
        return $this->setScope($scope);
    }

    /**
     * For when a part is already in buffer.
     *
     * @param-out int $scope
     *
     * @phpstan-impure
     */
    public function readScopeAndSymbolNameAppend(?int &$scope): bool
    {
        if ($this->appendKeywordToDynabuf(self::NO_SYMBOL_NAME) === 0) {
            return true;
        }

        return $this->setScope($scope);
    }

    /**
     * Clear dynabuf, read keyword into it. Returns length.
     *
     * @phpstan-impure
     */
    public function readKeyword(): int
    {
        $this->e->dyna = '';

        return $this->appendKeywordToDynabuf('Expected keyword or symbol name.');
    }

    /**
     * Clear dynabuf, read keyword into it and convert to lower case. Returns length.
     *
     * @phpstan-impure
     */
    public function readAndLowerKeyword(): int
    {
        $this->e->dyna = '';
        $length = $this->appendKeywordToDynabuf('Expected keyword.');
        $this->e->dyna = self::toLower($this->e->dyna);

        return $length;
    }

    /**
     * Like readAndLowerKeyword(), but returns the keyword ('' on error).
     *
     * @phpstan-impure
     */
    public function readAndLowerKeywordString(): string
    {
        $this->readAndLowerKeyword();

        return $this->e->dyna;
    }

    /**
     * ACME's (deliberately simple) lower case conversion: bytes <= 'Z' and,
     * because chars are signed, all bytes >= 0x80 get bit 5 set.
     */
    public static function toLower(string $text): string
    {
        $length = strlen($text);
        for ($i = 0; $i < $length; ++$i) {
            $byte = ord($text[$i]);
            if ($byte === 0) {
                return (string) substr($text, 0, $i);
            }

            if ($byte <= 0x5A || $byte >= 0x80) {
                $text[$i] = chr($byte | 0x20);
            }
        }

        return $text;
    }

    /**
     * Check file name in dynabuf. Returns true on error.
     *
     * @phpstan-impure
     */
    private function readFilenameSharedEnd(bool &$absolute): bool
    {
        if ($this->e->dyna === '') {
            $this->e->throwError('No file name given.');

            return true;
        }

        $absolute = $this->e->dyna[0] === '/';

        return false;
    }

    /**
     * Parse string and return in dynabuf. Returns true on error.
     *
     * @phpstan-impure
     */
    private function getString(): bool
    {
        if ($this->e->dialect >= Engine::V0_97) {
            $object = $this->e->alu->anyResult();
            if (!$object instanceof \AcmePhp\Internal\Value\Value) {
                return true;
            }

            if ($object instanceof Str) {
                $this->e->dyna = $object->bytes;

                return false;
            }

            $this->e->throwError('Expression did not return a string.');

            return true;
        }

        if ($this->gb !== 0x22) {
            $this->e->throwError('Quotes not found.');

            return true;
        }

        return $this->readStringLiteral(0x22);
    }

    /**
     * Read a file name for an input file (library access via <...> allowed).
     * The name is left in dynabuf. Returns true on error.
     *
     * @phpstan-impure
     */
    public function readInputFilename(bool &$usesLib, bool &$absolute): bool
    {
        $this->skipSpace();
        if ($this->gb === 0x3C) {
            $usesLib = true;
            if ($this->readStringLiteral(0x3E)) {
                return true;
            }
        } else {
            $usesLib = false;
            if ($this->getString()) {
                return true;
            }
        }

        return $this->readFilenameSharedEnd($absolute);
    }

    /** @phpstan-impure */
    public function acceptComma(): bool
    {
        $this->skipSpace();
        if ($this->gb !== 0x2C) {
            return false;
        }

        $this->nextAndSkipSpace();

        return true;
    }

    /** @phpstan-impure */
    public function expect(int $char): bool
    {
        if ($this->gb === $char) {
            $this->getByte();

            return true;
        }

        $this->syntaxErrorExpected($char);

        return false;
    }

    public function forceEof(): void
    {
        $this->cur->state = InputState::STATE_EOF;
    }

    public function setReportEnabled(bool $enabled): void
    {
        $this->cur->report = $enabled;
    }

    /**
     * "default search path": directory of current file (since 0.98), else "".
     */
    private function defaultPath(): string
    {
        if ($this->e->dialect < Engine::V0_98) {
            return '';
        }

        $position = strrpos($this->pathrefFilename, '/');

        return $position === false ? '' : (string) substr($this->pathrefFilename, 0, $position + 1);
    }

    /**
     * Read a file name for an output file ("!to" and "!sl").
     * The full name is left in dynabuf. Returns true on error.
     *
     * @phpstan-impure
     */
    public function readOutputFilename(): bool
    {
        $this->skipSpace();
        if ($this->gb === 0x3C) {
            $this->e->throwError('Writing to library not supported.');

            return true;
        }

        if ($this->getString()) {
            return true;
        }

        $absolute = false;
        if ($this->readFilenameSharedEnd($absolute)) {
            return true;
        }

        $this->e->dyna = ($absolute ? '' : $this->defaultPath()) . self::cString($this->e->dyna);

        return false;
    }

    /**
     * Content up to the first NUL byte, like a C string.
     */
    public static function cString(string $text): string
    {
        $nul = strpos($text, "\0");

        return $nul === false ? $text : (string) substr($text, 0, $nul);
    }

    /**
     * @return array{string, int}
     */
    public function location(): array
    {
        return [$this->cur->file, $this->cur->line];
    }

    // input change stuff

    private function reportFlush(): void
    {
        if ($this->cur->report) {
            $this->e->report->printLine($this->cur->line);
        }
    }

    private function reportInputChange(string $prefix, string $filename): void
    {
        if ($this->cur->report) {
            $this->e->report->inputChange($prefix, $filename);
        }
    }

    /**
     * Save current input, then switch to new source code file.
     *
     * @return array{InputState, int<0, 255>}
     *
     * @phpstan-impure
     */
    public function newFile(string $filename, string $data): array
    {
        $this->reportFlush();
        $saved = [clone $this->cur, $this->gb];
        $this->cur->file = $filename;
        $this->cur->line = 1;
        $this->cur->src = InputState::SRC_FILE;
        $this->cur->state = InputState::STATE_SOF;
        $this->cur->data = $data;
        $this->cur->pos = 0;
        $this->reportInputChange('Source: ', $filename);

        return $saved;
    }

    /**
     * Save current input, then switch to RAM.
     *
     * @return array{InputState, int<0, 255>}
     *
     * @phpstan-impure
     */
    public function newRam(): array
    {
        $this->reportFlush();
        $saved = [clone $this->cur, $this->gb];
        $this->cur->src = InputState::SRC_RAM;
        $this->cur->data = '';
        $this->cur->pos = 0;

        return $saved;
    }

    public function setRam(int $line, string $body): void
    {
        $this->cur->line = $line;
        $this->cur->data = $body;
        $this->cur->pos = 0;
        $this->setReportEnabled(false);
    }

    public function macroParams(string $file, int $line, string $params): void
    {
        $this->cur->file = $file;
        $this->cur->line = $line;
        $this->cur->data = $params;
        $this->cur->pos = 0;
        $this->cur->state = InputState::STATE_NORMAL;
        $this->reportInputChange('macro from ', $file);
    }

    public function macroBody(string $body): void
    {
        $this->cur->data = $body;
        $this->cur->pos = 0;
        $this->cur->state = InputState::STATE_NORMAL;
    }

    /**
     * @param array{InputState, int<0, 255>} $saved
     */
    public function back(array $saved): void
    {
        $this->reportFlush();
        $this->cur = clone $saved[0];
        $this->gb = $saved[1];
        switch ($this->cur->src) {
            case InputState::SRC_NONE:
                $this->reportInputChange('done', '');
                break;
            case InputState::SRC_FILE:
                $this->reportInputChange('Source: ', $this->cur->file);
                break;
            default:
                $this->reportInputChange('back', '');
                break;
        }
    }

    /**
     * Find an input file. The file name is expected in dynabuf.
     * On success, returns full name and source; on failure, throws error and returns null.
     *
     * @return array{string, Source}|null
     *
     * @phpstan-impure
     */
    public function openInput(bool $usesLib, bool $absolute, string $kind): ?array
    {
        $name = self::cString($this->e->dyna);
        if ($usesLib) {
            $source = $this->e->registry->find($name, true, $kind, $this->pathrefFilename);
            if ($source instanceof Source) {
                $libraryPath = $this->e->options->libraryPath;
                if ($libraryPath === null) {
                    return ['<' . $name . '>', $source];
                }

                if ($libraryPath !== '' && substr_compare($libraryPath, '/', -strlen('/')) !== 0) {
                    $libraryPath .= '/';
                }

                return [$libraryPath . $name, $source];
            }
        } else {
            $candidates = [($absolute ? '' : $this->defaultPath()) . $name];
            foreach ($this->includePaths as $path) {
                if ($path !== '' && substr_compare($path, '/', -strlen('/')) !== 0) {
                    $path .= '/';
                }

                $candidates[] = $path . $name;
            }

            foreach ($candidates as $candidate) {
                if ($this->e->registry->has($candidate)) {
                    $source = $this->e->registry->find($candidate, false, $kind, $this->pathrefFilename);
                    if ($source instanceof Source) {
                        return [$candidate, $source];
                    }
                }
            }

            $source = $this->e->registry->find($candidates[0], false, $kind, $this->pathrefFilename);
            if ($source instanceof Source) {
                return [$candidates[0], $source];
            }
        }

        $this->e->throwError(sprintf($usesLib ? 'Cannot open input file <%s>.' : 'Cannot open input file "%s".', $name));

        return null;
    }
}
