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
 * Port of alu.c: the expression parser and the operations on values.
 *
 * @internal
 */
final class Alu
{
    /**
     * @readonly
     */
    private Engine $e;
    private const GROUP_SPECIAL = 0;
    private const GROUP_MONADIC = 1;
    private const GROUP_DYADIC = 2;

    // operator ids
    private const OP_TERMINATOR = 0;
    private const OP_START_EXPRESSION = 1;
    private const OP_SUBEXPR_PAREN = 2;
    private const OP_START_LIST = 3;
    private const OP_SUBEXPR_BRACKET = 4;
    private const OP_NOT = 5;
    private const OP_NEGATE = 6;
    private const OP_LOWBYTEOF = 7;
    private const OP_HIGHBYTEOF = 8;
    private const OP_BANKBYTEOF = 9;
    private const OP_ADDRESS = 10;
    private const OP_INT = 11;
    private const OP_FLOAT = 12;
    private const OP_SIN = 13;
    private const OP_COS = 14;
    private const OP_TAN = 15;
    private const OP_ARCSIN = 16;
    private const OP_ARCCOS = 17;
    private const OP_ARCTAN = 18;
    private const OP_LEN = 19;
    private const OP_ISNUMBER = 20;
    private const OP_ISLIST = 21;
    private const OP_ISSTRING = 22;
    private const OP_REVERSE = 23;
    private const OP_CHR = 24;
    private const OP_DEC = 25;
    private const OP_HEX = 26;
    private const OP_POWEROF = 27;
    private const OP_MULTIPLY = 28;
    private const OP_DIVIDE = 29;
    private const OP_INTDIV = 30;
    private const OP_MODULO = 31;
    private const OP_SHIFTLEFT = 32;
    private const OP_ASR = 33;
    private const OP_LSR = 34;
    private const OP_ADD = 35;
    private const OP_SUBTRACT = 36;
    private const OP_EQUALS = 37;
    private const OP_LESSOREQUAL = 38;
    private const OP_LESSTHAN = 39;
    private const OP_GREATEROREQUAL = 40;
    private const OP_GREATERTHAN = 41;
    private const OP_NOTEQUAL = 42;
    private const OP_AND = 43;
    private const OP_OR = 44;
    private const OP_EOR = 45;
    private const OP_XOR = 46;
    private const OP_LIST_APPEND = 47;
    private const OP_ATINDEX = 48;

    private const PRIO_POWEROF = 37;

    /** id => [priority, group, text] */
    private const OPS = [
        self::OP_TERMINATOR => [0, self::GROUP_SPECIAL, 'end of expression'],
        self::OP_START_EXPRESSION => [2, self::GROUP_SPECIAL, 'start of expression'],
        self::OP_SUBEXPR_PAREN => [4, self::GROUP_SPECIAL, 'left parenthesis'],
        self::OP_START_LIST => [6, self::GROUP_SPECIAL, 'start list'],
        self::OP_SUBEXPR_BRACKET => [8, self::GROUP_SPECIAL, 'open index'],
        self::OP_LIST_APPEND => [14, self::GROUP_DYADIC, 'append to list'],
        self::OP_OR => [16, self::GROUP_DYADIC, 'logical or'],
        self::OP_EOR => [18, self::GROUP_DYADIC, 'exclusive or'],
        self::OP_XOR => [18, self::GROUP_DYADIC, 'exclusive or'],
        self::OP_AND => [20, self::GROUP_DYADIC, 'logical and'],
        self::OP_EQUALS => [22, self::GROUP_DYADIC, 'test for equality'],
        self::OP_NOTEQUAL => [24, self::GROUP_DYADIC, 'test for inequality'],
        self::OP_LESSOREQUAL => [26, self::GROUP_DYADIC, 'less than or equal'],
        self::OP_LESSTHAN => [26, self::GROUP_DYADIC, 'less than'],
        self::OP_GREATEROREQUAL => [26, self::GROUP_DYADIC, 'greater than or equal'],
        self::OP_GREATERTHAN => [26, self::GROUP_DYADIC, 'greater than'],
        self::OP_LOWBYTEOF => [28, self::GROUP_MONADIC, 'low byte of'],
        self::OP_HIGHBYTEOF => [28, self::GROUP_MONADIC, 'high byte of'],
        self::OP_BANKBYTEOF => [28, self::GROUP_MONADIC, 'bank byte of'],
        self::OP_SHIFTLEFT => [30, self::GROUP_DYADIC, 'shift left'],
        self::OP_ASR => [30, self::GROUP_DYADIC, 'arithmetic shift right'],
        self::OP_LSR => [30, self::GROUP_DYADIC, 'logical shift right'],
        self::OP_ADD => [32, self::GROUP_DYADIC, 'addition'],
        self::OP_SUBTRACT => [32, self::GROUP_DYADIC, 'subtraction'],
        self::OP_MULTIPLY => [34, self::GROUP_DYADIC, 'multiplication'],
        self::OP_DIVIDE => [34, self::GROUP_DYADIC, 'division'],
        self::OP_INTDIV => [34, self::GROUP_DYADIC, 'integer division'],
        self::OP_MODULO => [34, self::GROUP_DYADIC, 'modulo'],
        self::OP_NEGATE => [36, self::GROUP_MONADIC, 'negation'],
        self::OP_POWEROF => [self::PRIO_POWEROF, self::GROUP_DYADIC, 'power of'],
        self::OP_NOT => [38, self::GROUP_MONADIC, 'logical not'],
        self::OP_ATINDEX => [40, self::GROUP_DYADIC, 'indexing'],
        self::OP_ADDRESS => [42, self::GROUP_MONADIC, 'address()'],
        self::OP_INT => [42, self::GROUP_MONADIC, 'int()'],
        self::OP_FLOAT => [42, self::GROUP_MONADIC, 'float()'],
        self::OP_SIN => [42, self::GROUP_MONADIC, 'sin()'],
        self::OP_COS => [42, self::GROUP_MONADIC, 'cos()'],
        self::OP_TAN => [42, self::GROUP_MONADIC, 'tan()'],
        self::OP_ARCSIN => [42, self::GROUP_MONADIC, 'arcsin()'],
        self::OP_ARCCOS => [42, self::GROUP_MONADIC, 'arccos()'],
        self::OP_ARCTAN => [42, self::GROUP_MONADIC, 'arctan()'],
        self::OP_LEN => [42, self::GROUP_MONADIC, 'len()'],
        self::OP_ISNUMBER => [42, self::GROUP_MONADIC, 'is_number()'],
        self::OP_ISLIST => [42, self::GROUP_MONADIC, 'is_list()'],
        self::OP_ISSTRING => [42, self::GROUP_MONADIC, 'is_string()'],
        self::OP_REVERSE => [42, self::GROUP_MONADIC, 'reverse()'],
        self::OP_CHR => [42, self::GROUP_MONADIC, 'chr()'],
        self::OP_DEC => [42, self::GROUP_MONADIC, 'dec()'],
        self::OP_HEX => [42, self::GROUP_MONADIC, 'hex()'],
    ];

    private const OPERATOR_KEYWORDS = [
        'asr' => self::OP_ASR,
        'lsr' => self::OP_LSR,
        'asl' => self::OP_SHIFTLEFT,
        'lsl' => self::OP_SHIFTLEFT,
        'div' => self::OP_INTDIV,
        'mod' => self::OP_MODULO,
        'and' => self::OP_AND,
        'or' => self::OP_OR,
        'eor' => self::OP_EOR,
        'xor' => self::OP_XOR,
    ];

    private const FUNCTIONS = [
        'addr' => self::OP_ADDRESS,
        'address' => self::OP_ADDRESS,
        'int' => self::OP_INT,
        'float' => self::OP_FLOAT,
        'len' => self::OP_LEN,
        'is_number' => self::OP_ISNUMBER,
        'is_list' => self::OP_ISLIST,
        'is_string' => self::OP_ISSTRING,
        'reverse' => self::OP_REVERSE,
        'chr' => self::OP_CHR,
        'dec' => self::OP_DEC,
        'hex' => self::OP_HEX,
        'arcsin' => self::OP_ARCSIN,
        'arccos' => self::OP_ARCCOS,
        'arctan' => self::OP_ARCTAN,
        'sin' => self::OP_SIN,
        'cos' => self::OP_COS,
        'tan' => self::OP_TAN,
    ];

    private const DIV_BY_ZERO = 'Division by zero.';
    private const FLOAT_TO_INT = 'Converted to integer for binary logic operator.';

    // parser states
    private const STATE_EXPECT_ARG_OR_MONADIC_OP = 0;
    private const STATE_EXPECT_DYADIC_OP = 1;
    private const STATE_STOP = 2;

    /** @var array<int, int> operator stack */
    private array $ops = [];

    /** @var array<int, Value> argument stack */
    private array $args = [];

    private int $state = self::STATE_STOP;

    private bool $success = false;

    private bool $isEmpty = true;

    private int $openParentheses = 0;

    private bool $isParenthesized = false;

    public function __construct(Engine $e)
    {
        $this->e = $e;
    }

    private function pushInt(int $value, int $flags = 0, int $refs = 0): void
    {
        $this->args[] = Num::int($value, $flags, $refs);
    }

    private function pushOp(int $op): void
    {
        $this->ops[] = $op;
    }

    private function isNotDefined(Symbol $symbol, string $name, int $length): void
    {
        if (!$this->e->complainAboutUndefined || $symbol->hasBeenReported) {
            return;
        }

        $symbol->hasBeenReported = true;
        $this->e->throwError('Symbol not defined (' . substr(Input::cString($name), 0, $length) . ').');
    }

    /**
     * Lookup (and create, if necessary) symbol named in dynabuf and push its value.
     *
     * @phpstan-impure
     */
    private function getSymbolValue(int $scope, int $nameLength, bool $checkPassNumber): Symbol
    {
        $symbol = $this->e->sym->find($scope);
        $symbol->hasBeenRead = true;
        if (!$symbol->object instanceof \AcmePhp\Internal\Value\Value) {
            $symbol->object = Num::undefined();
        } elseif ($checkPassNumber && $symbol->defPass !== $this->e->passNumber && $symbol->object instanceof Num) {
            // anonymous backward labels referenced before definition
            $symbol->object = $symbol->object->with(Num::UNDEFINED);
        }

        $arg = $symbol->object;
        $this->args[] = $arg;
        if ($arg instanceof Num && $arg->ntype === Num::UNDEFINED) {
            $this->isNotDefined($symbol, $this->e->dyna, $nameLength);
        }

        return $symbol;
    }

    private function parseProgramCounter(): void	// now gb = '*'
    {
        $this->e->in->getByte();
        $this->args[] = $this->e->out->programCounterAsNumber();
    }

    private function parseQuoted(int $closingQuote): void
    {
        if ($this->e->in->readStringLiteral($closingQuote)) {
            $this->pushInt(0);
            $this->state = self::STATE_STOP;

            return;
        }

        $isString = $this->e->dialect >= Engine::V0_97 && $closingQuote === 0x22;
        if ($isString) {
            $this->args[] = new Str($this->e->dyna);

            return;
        }

        if ($this->e->dyna === '') {
            $this->e->throwError('There is no character in quotes.');
            $this->pushInt(0);
            $this->state = self::STATE_STOP;

            return;
        }

        if (strlen($this->e->dyna) !== 1) {
            $this->e->throwError("There's more than one character.");
        }

        $this->pushInt($this->e->out->encodeChar(ord($this->e->dyna[0])));
    }

    private function leadingZeroFlags(int $digits, int $value, int $digitsFor8, int $digitsFor16): int
    {
        if (!$this->e->honorLeadingZeroes || $digits <= $digitsFor8) {
            return 0;
        }

        if ($digits > $digitsFor16) {
            return $value < 65536 ? Num::FORCES_24 : 0;
        }

        return $value < 256 ? Num::FORCES_16 : 0;
    }

    private function parseBinaryLiteral(): void	// now gb = '%' or 'b'
    {
        $in = $this->e->in;
        $value = 0;
        $digits = -1;
        for (;;) {
            ++$digits;
            $byte = $in->getByte();
            if ($byte === 0x30 || $byte === 0x2E) {
                $value = Int32::shiftLeft($value, 1);

                continue;
            }

            if ($byte === 0x31 || $byte === 0x23) {
                $value = Int32::shiftLeft($value, 1) | 1;

                continue;
            }

            break;
        }

        if ($digits === 0) {
            $this->e->throwError('Binary literal without any digits.');
        }

        if (($digits & $this->e->warnBinMask) !== 0) {
            $this->e->throwFinalpassWarning('Binary literal with strange number of digits.');
        }

        $this->pushInt($value, $this->leadingZeroFlags($digits, $value, 8, 16));
    }

    private function parseHexLiteral(): void	// now gb = '$' or 'x'
    {
        $in = $this->e->in;
        $value = 0;
        $digits = -1;
        for (;;) {
            ++$digits;
            $byte = $in->getByte();
            if ($byte >= 0x30 && $byte <= 0x39) {
                $value = Int32::add(Int32::shiftLeft($value, 4), $byte - 0x30);
            } elseif ($byte >= 0x61 && $byte <= 0x66) {
                $value = Int32::add(Int32::shiftLeft($value, 4), $byte - 0x61 + 10);
            } elseif ($byte >= 0x41 && $byte <= 0x46) {
                $value = Int32::add(Int32::shiftLeft($value, 4), $byte - 0x41 + 10);
            } else {
                break;
            }
        }

        if ($digits === 0) {
            $this->e->throwError('Hex literal without any digits.');
        }

        $this->pushInt($value, $this->leadingZeroFlags($digits, $value, 2, 4));
    }

    private function parseFracPart(int $integerPart): void	// now gb = first digit after decimal point
    {
        $in = $this->e->in;
        $denominator = 1.0;
        $fpval = (float) $integerPart;
        while ($in->gb >= 0x30 && $in->gb <= 0x39) {
            $fpval = 10 * $fpval + ($in->gb & 15);
            $denominator *= 10;
            $in->getByte();
        }

        $this->args[] = Num::float($fpval / $denominator);
    }

    private function parseNumberLiteral(): void	// now gb = first digit
    {
        $in = $this->e->in;
        $intval = $in->gb & 15;
        $in->getByte();
        if ($intval === 0) {
            if ($in->gb === 0x62) {
                $this->parseBinaryLiteral();

                return;
            }

            if ($in->gb === 0x78) {
                $this->parseHexLiteral();

                return;
            }
        }

        while ($in->gb >= 0x30 && $in->gb <= 0x39) {
            $intval = Int32::add(Int32::mul(10, $intval), $in->gb & 15);
            $in->getByte();
        }

        if ($in->gb === 0x2E) {
            $in->getByte();
            $this->parseFracPart($intval);
        } else {
            $this->pushInt($intval);
        }
    }

    private function parseOctalLiteral(): void	// now gb = first octal digit
    {
        $in = $this->e->in;
        $value = 0;
        $digits = 0;
        while ($in->gb >= 0x30 && $in->gb <= 0x37) {
            $value = Int32::add(Int32::shiftLeft($value, 3), $in->gb & 7);
            ++$digits;
            $in->getByte();
        }

        $this->pushInt($value, $this->leadingZeroFlags($digits, $value, 3, 6));
    }

    private function parseFunctionCall(): void	// now gb = '('
    {
        $name = Input::toLower($this->e->dyna);
        if (isset(self::FUNCTIONS[$name])) {
            $this->pushOp(self::FUNCTIONS[$name]);
        } else {
            $this->e->throwError('Unknown function.');
            $this->state = self::STATE_STOP;
        }
    }

    /**
     * Monadic '&': either octal value or "unpseudo" operator. Returns true on error.
     *
     * @phpstan-impure
     */
    private function parseOctalOrUnpseudo(): bool	// now gb = '&'
    {
        $in = $this->e->in;
        $count = 1;
        while ($in->getByte() === 0x26) {
            ++$count;
        }

        if ($count === 1 && $in->gb >= 0x30 && $in->gb <= 0x37) {
            $this->parseOctalLiteral();

            return false;
        }

        if ($in->gb === 0x2A) {
            $this->parseProgramCounter();
            $context = $this->e->out->pseudoPcContext();
        } elseif ((Engine::BYTE_FLAGS[$in->gb] & 0x80) !== 0 || $in->gb === 0x2E || $in->gb === 0x40) {
            if ($in->readScopeAndSymbolName($scope)) {
                return true;
            }

            $symbol = $this->getSymbolValue($scope, strlen($this->e->dyna), false);
            if (!$symbol->object instanceof Num) {
                $this->e->throwError("Un-pseudopc operator '&' can only be applied to number symbols.");

                return false;
            }

            $context = $symbol->pseudopc;
        } else {
            $this->e->throwError("Expected octal value or symbol name after '&'.");

            return true;
        }

        $top = count($this->args) - 1;
        $arg = $this->args[$top];
        if ($arg instanceof Num) {
            $this->args[$top] = $this->e->out->unpseudo($arg, $context, $count);
        }

        return false;
    }

    private function eorIsObsolete(): void
    {
        if ($this->e->dialect >= Engine::V0_98) {
            $this->e->throwError('the "EOR" operator is obsolete; use "XOR" instead.');
        } else {
            $this->e->throwFinalpassWarning('"EOR" is deprecated; use "XOR" instead.');
        }
    }

    /**
     * Replace the previous operator with the newest one.
     */
    private function dropPreviousOperator(): void
    {
        $count = count($this->ops);
        $this->ops[$count - 2] = $this->ops[$count - 1];
        array_pop($this->ops);
    }

    private function handleSpecialOperator(int $previous): void
    {
        $in = $this->e->in;
        switch ($previous) {
            case self::OP_START_EXPRESSION:
                $this->success = true;
                $this->state = self::STATE_STOP;
                $this->dropPreviousOperator();

                break;
            case self::OP_SUBEXPR_PAREN:
                $this->isParenthesized = true;
                if ($in->gb === 0x29) {
                    $in->getByte();
                    array_pop($this->ops);
                    array_pop($this->ops);
                    $this->state = self::STATE_EXPECT_DYADIC_OP;
                } else {
                    ++$this->openParentheses;
                    $this->dropPreviousOperator();
                }

                break;
            case self::OP_START_LIST:
                if ($in->gb === 0x2C) {
                    $in->getByte();
                    $this->ops[count($this->ops) - 1] = self::OP_LIST_APPEND;
                } elseif ($in->gb === 0x5D) {
                    $in->getByte();
                    array_pop($this->ops);
                    array_pop($this->ops);
                    $this->state = self::STATE_EXPECT_DYADIC_OP;
                } else {
                    $this->e->throwError('Unterminated list.');
                    $this->state = self::STATE_STOP;
                    $this->dropPreviousOperator();
                }

                break;
            case self::OP_SUBEXPR_BRACKET:
                if ($in->gb === 0x5D) {
                    $in->getByte();
                    array_pop($this->ops);
                    array_pop($this->ops);
                    $this->state = self::STATE_EXPECT_DYADIC_OP;
                } else {
                    $this->e->throwError('Unterminated index spec.');
                    $this->state = self::STATE_STOP;
                    $this->dropPreviousOperator();
                }

                break;
            default:
                $this->e->bug('IllegalOperatorId');
        }
    }

    /**
     * Put dyadic operator on stack and reduce stacks as long as the
     * previous operator has a higher (or same) priority.
     */
    private function pushDyadicAndCheck(int $op): void
    {
        $this->pushOp($op);
        if ($this->state !== self::STATE_STOP) {
            $this->state = self::STATE_EXPECT_ARG_OR_MONADIC_OP;
        }

        while ($this->state === self::STATE_EXPECT_ARG_OR_MONADIC_OP) {
            $opCount = count($this->ops);
            if ($opCount < 2) {
                return;
            }

            $previous = $this->ops[$opCount - 2];
            $newest = $this->ops[$opCount - 1];
            $previousPriority = self::OPS[$previous][0];
            $newestPriority = self::OPS[$newest][0];
            if ($previousPriority < $newestPriority) {
                return;
            }

            if ($previousPriority === $newestPriority && $newestPriority === self::PRIO_POWEROF && $this->e->dialect >= Engine::V0_94_6) {
                return;	// "power of" is right-associative
            }

            switch (self::OPS[$previous][1]) {
                case self::GROUP_MONADIC:
                    $top = count($this->args) - 1;
                    if ($top < 0) {
                        $this->e->bug('ArgStackEmpty');
                    }

                    $this->args[$top] = $this->monadic($this->args[$top], $previous);
                    $this->isParenthesized = false;
                    $this->dropPreviousOperator();

                    break;
                case self::GROUP_DYADIC:
                    $top = count($this->args) - 1;
                    if ($top < 1) {
                        $this->e->bug('NotEnoughArgs');
                    }

                    $other = array_pop($this->args);
                    if ($other === null) {
                        $this->e->bug('NotEnoughArgs');
                    }
                    $this->args[$top - 1] = $this->dyadic($this->args[$top - 1], $previous, $other);
                    $this->isParenthesized = false;
                    $this->dropPreviousOperator();

                    break;
                default:
                    if ($newest !== self::OP_TERMINATOR) {
                        $this->e->bug('StrangeOperator');
                    }

                    $this->handleSpecialOperator($previous);
            }
        }
    }

    private function expectArgumentOrMonadicOperator(): void
    {
        $in = $this->e->in;
        $in->skipSpace();
        $op = null;
        $expectDyadic = false;
        switch ($in->gb) {
            case 0x2B:	// '+' anonymous forward label
                $this->e->dyna = '';
                do {
                    $this->e->dyna .= '+';
                } while ($in->getByte() === 0x2B);
                $length = strlen($this->e->dyna);
                $this->e->sym->fixForwardAnonName(false);
                $this->getSymbolValue($this->e->section->localScope, $length, false);
                $expectDyadic = true;

                break;
            case 0x2D:	// '-' negation or anonymous backward label
                $negate = false;
                $this->e->dyna = '';
                do {
                    $this->e->dyna .= '-';
                    $negate = !$negate;
                } while ($in->getByte() === 0x2D);
                $in->skipSpace();
                if ((Engine::BYTE_FLAGS[$in->gb] & 0x08) !== 0) {
                    $this->getSymbolValue($this->e->section->localScope, strlen($this->e->dyna), true);
                    $expectDyadic = true;

                    break;
                }

                if ($negate) {
                    $this->pushOp(self::OP_NEGATE);
                }

                break;
            case 0x21:	// '!'
                $op = self::OP_NOT;

                break;
            case 0x3C:	// '<'
                $op = self::OP_LOWBYTEOF;

                break;
            case 0x3E:	// '>'
                $op = self::OP_HIGHBYTEOF;

                break;
            case 0x5E:	// '^'
                $op = self::OP_BANKBYTEOF;

                break;
            case 0x5B:	// '[' start of list literal
                $this->args[] = new Lst([]);
                $in->nextAndSkipSpace();
                if ($in->gb === 0x5D) {
                    $in->getByte();
                    $expectDyadic = true;
                } else {
                    $this->pushOp(self::OP_START_LIST);
                    $this->pushDyadicAndCheck(self::OP_LIST_APPEND);
                }

                break;
            case 0x28:	// '('
                $op = self::OP_SUBEXPR_PAREN;

                break;
            case 0x22:	// '"'
            case 0x27:	// "'"
                $this->parseQuoted($in->gb);
                $expectDyadic = true;

                break;
            case 0x25:	// '%'
                $this->parseBinaryLiteral();
                $expectDyadic = true;

                break;
            case 0x26:	// '&'
                if (!$this->parseOctalOrUnpseudo()) {
                    $expectDyadic = true;
                } else {
                    $this->state = self::STATE_STOP;
                }

                break;
            case 0x24:	// '$'
                $this->parseHexLiteral();
                $expectDyadic = true;

                break;
            case 0x2A:	// '*'
                $this->parseProgramCounter();
                $expectDyadic = true;

                break;
            case 0x2E:	// '.' local symbol or fractional part
                $in->getByte();
                if ($in->gb >= 0x30 && $in->gb <= 0x39) {
                    $this->parseFracPart(0);
                    $expectDyadic = true;

                    break;
                }

                $this->e->dyna = '.';
                if (!$in->readScopeAndSymbolNameAppend($scope)) {
                    $this->getSymbolValue($scope, strlen($this->e->dyna), false);
                    $expectDyadic = true;
                } else {
                    $this->state = self::STATE_STOP;
                }

                break;
            case 0x40:	// '@' cheap local symbol
                if (!$in->readScopeAndSymbolName($scope)) {
                    $this->getSymbolValue($scope, strlen($this->e->dyna), false);
                    $expectDyadic = true;
                } else {
                    $this->state = self::STATE_STOP;
                }

                break;
            default:
                if ($in->gb >= 0x30 && $in->gb <= 0x39) {
                    $this->parseNumberLiteral();
                    $expectDyadic = true;

                    break;
                }

                if ((Engine::BYTE_FLAGS[$in->gb] & 0x80) !== 0) {
                    $length = $in->readKeyword();
                    $name = $this->e->dyna;
                    if ($length === 3
                        && (ord($name[0]) | 32) === 0x6E
                        && (ord($name[1]) | 32) === 0x6F
                        && (ord($name[2]) | 32) === 0x74) {
                        $this->pushOp(self::OP_NOT);
                    } elseif ($in->gb === 0x28) {
                        $this->parseFunctionCall();
                    } elseif (!$in->readScopeAndSymbolNameBuffered($scope)) {
                        $this->getSymbolValue($scope, strlen($this->e->dyna), false);
                        $expectDyadic = true;
                    } else {
                        $this->state = self::STATE_STOP;
                    }

                    break;
                }

                // illegal character: end of expression (empty or erroneous)
                $this->pushInt(0);
                if ($this->ops[count($this->ops) - 1] === self::OP_START_EXPRESSION) {
                    $this->pushDyadicAndCheck(self::OP_TERMINATOR);
                } else {
                    $this->e->throwError(Engine::SYNTAX);
                    $this->state = self::STATE_STOP;
                }

                return;
        }

        if ($op !== null) {
            $in->getByte();
            $this->pushOp($op);
        } elseif ($expectDyadic && $this->state !== self::STATE_STOP) {
            $this->state = self::STATE_EXPECT_DYADIC_OP;
        }

        $this->isEmpty = false;
    }

    private function expectDyadicOperator(): void
    {
        $in = $this->e->in;
        $in->skipSpace();
        $op = self::OP_TERMINATOR;
        $eat = true;	// "get byte and push" vs. "push"
        switch ($in->gb) {
            case 0x5E:
                $op = self::OP_POWEROF;

                break;
            case 0x2B:
                $op = self::OP_ADD;

                break;
            case 0x2D:
                $op = self::OP_SUBTRACT;

                break;
            case 0x2A:
                $op = self::OP_MULTIPLY;

                break;
            case 0x2F:
                $op = self::OP_DIVIDE;

                break;
            case 0x25:
                $op = self::OP_MODULO;

                break;
            case 0x26:
                $op = self::OP_AND;

                break;
            case 0x7C:
                $op = self::OP_OR;

                break;
            case 0x3D:	// "=" and "=="
                $op = self::OP_EQUALS;
                if ($in->getByte() === 0x3D) {
                    $in->getByte();
                }

                $eat = false;

                break;
            case 0x5B:	// indexing
                $in->getByte();
                $this->pushDyadicAndCheck(self::OP_ATINDEX);
                $this->pushOp(self::OP_SUBEXPR_BRACKET);

                return;
            case 0x21:	// "!="
                if ($in->getByte() === 0x3D) {
                    $op = self::OP_NOTEQUAL;

                    break;
                }

                $this->e->throwError('Found "!", did you mean "!="?');
                $this->state = self::STATE_STOP;

                return;
            case 0x3C:	// "<", "<=", "<<", "<>"
                switch ($in->getByte()) {
                    case 0x3D:
                        $op = self::OP_LESSOREQUAL;

                        break;
                    case 0x3C:
                        $op = self::OP_SHIFTLEFT;

                        break;
                    case 0x3E:
                        $op = self::OP_NOTEQUAL;

                        break;
                    default:
                        $op = self::OP_LESSTHAN;
                        $eat = false;
                }

                break;
            case 0x3E:	// ">", ">=", ">>", ">>>", "><"
                switch ($in->getByte()) {
                    case 0x3D:
                        $op = self::OP_GREATEROREQUAL;

                        break;
                    case 0x3C:
                        $op = self::OP_NOTEQUAL;

                        break;
                    case 0x3E:
                        $op = self::OP_ASR;
                        if ($in->getByte() !== 0x3E) {
                            $eat = false;
                        } else {
                            $op = self::OP_LSR;
                        }

                        break;
                    default:
                        $op = self::OP_GREATERTHAN;
                        $eat = false;
                }

                break;
            default:
                if ((Engine::BYTE_FLAGS[$in->gb] & 0x80) !== 0) {
                    $in->readAndLowerKeyword();
                    if (isset(self::OPERATOR_KEYWORDS[$this->e->dyna])) {
                        $op = self::OPERATOR_KEYWORDS[$this->e->dyna];
                        $eat = false;

                        break;
                    }

                    $this->e->throwError('Unknown operator.');
                    $this->state = self::STATE_STOP;

                    return;
                }

                $op = self::OP_TERMINATOR;
                $eat = false;
        }

        if ($eat) {
            $in->getByte();
        }

        $this->pushDyadicAndCheck($op);
    }

    private function unsupportedOperation(?Value $optional, int $op, Value $arg): void
    {
        if ($optional instanceof \AcmePhp\Internal\Value\Value) {
            if (self::OPS[$op][1] !== self::GROUP_DYADIC) {
                $this->e->bug('OperatorIsNotDyadic');
            }
        } elseif (self::OPS[$op][1] !== self::GROUP_MONADIC) {
            $this->e->bug('OperatorIsNotMonadic');
        }

        $message = 'Operation not supported: Cannot apply "' . self::OPS[$op][2] . '" to "';
        if ($optional instanceof \AcmePhp\Internal\Value\Value) {
            $message .= $optional->typeName() . '" and "';
        }

        $this->e->throwError($message . $arg->typeName() . '".');
    }

    // monadic operators

    /** @phpstan-impure */
    private function monadic(Value $self, int $op): Value
    {
        if ($self instanceof Num) {
            switch ($op) {
                case self::OP_ADDRESS:
                    return $self->with(null, null, null, 1);
                case self::OP_ISNUMBER:
                    return Num::int(1);
                case self::OP_ISLIST:
                case self::OP_ISSTRING:
                    return Num::int(0);
                default:
                    switch ($self->ntype) {
                        case Num::UNDEFINED:
                            return $this->undefMonadic($self, $op);
                        case Num::INT:
                            return $this->intMonadic($self, $op);
                        default:
                            return $this->floatMonadic($self, $op);
                    }
            }
        }

        if ($self instanceof Lst) {
            switch ($op) {
                case self::OP_LEN:
                    return Num::int(count($self->items));
                case self::OP_ISLIST:
                    return Num::int(1);
                case self::OP_ISNUMBER:
                case self::OP_ISSTRING:
                    return Num::int(0);
                case self::OP_REVERSE:
                    return new Lst(array_reverse($self->items));
            }

            $this->unsupportedOperation(null, $op, $self);

            return $self;
        }

        assert($self instanceof Str);
        switch ($op) {
            case self::OP_LEN:
                return Num::int(strlen($self->bytes));
            case self::OP_ISNUMBER:
            case self::OP_ISLIST:
                return Num::int(0);
            case self::OP_ISSTRING:
                return Num::int(1);
            case self::OP_REVERSE:
                return new Str(strrev($self->bytes));
        }

        $this->unsupportedOperation(null, $op, $self);

        return $self;
    }

    private function undefMonadic(Num $self, int $op): Value
    {
        switch ($op) {
            case self::OP_INT:
            case self::OP_FLOAT:
                return $self->with(null, null, null, 0);
            case self::OP_SIN:
            case self::OP_COS:
            case self::OP_TAN:
            case self::OP_ARCSIN:
            case self::OP_ARCCOS:
            case self::OP_ARCTAN:
                return $self->with(null, $self->flags & ~Num::FITS_BYTE, null, 0);
            case self::OP_NOT:
            case self::OP_NEGATE:
                return $self->with(null, $self->flags & ~Num::FITS_BYTE, null, -$self->refs);
            case self::OP_LOWBYTEOF:
            case self::OP_HIGHBYTEOF:
            case self::OP_BANKBYTEOF:
                return $self->with(null, ($self->flags | Num::FITS_BYTE) & ~Num::FORCEBITS, null, 0);
            case self::OP_CHR:
                ++$this->e->undefineds;

                return new Str("\0");
            case self::OP_DEC:
            case self::OP_HEX:
                ++$this->e->undefineds;

                return new Str('');
        }

        $this->unsupportedOperation(null, $op, $self);

        return $self;
    }

    private function intMonadic(Num $self, int $op): Value
    {
        $value = $self->intVal();
        switch ($op) {
            case self::OP_INT:
                return $self->with(null, null, null, 0);
            case self::OP_FLOAT:
                return new Num(Num::FLOAT, $self->flags, (float) $value, 0);
            case self::OP_SIN:
            case self::OP_COS:
            case self::OP_TAN:
            case self::OP_ARCSIN:
            case self::OP_ARCCOS:
            case self::OP_ARCTAN:
                return $this->floatMonadic(new Num(Num::FLOAT, $self->flags, (float) $value, $self->refs), $op);
            case self::OP_NOT:
                return new Num(Num::INT, $self->flags & ~Num::FITS_BYTE, Int32::not($value), -$self->refs);
            case self::OP_NEGATE:
                return new Num(Num::INT, $self->flags & ~Num::FITS_BYTE, Int32::negate($value), -$self->refs);
            case self::OP_LOWBYTEOF:
                return new Num(Num::INT, ($self->flags | Num::FITS_BYTE) & ~Num::FORCEBITS, $value & 255, 0);
            case self::OP_HIGHBYTEOF:
                return new Num(Num::INT, ($self->flags | Num::FITS_BYTE) & ~Num::FORCEBITS, ($value >> 8) & 255, 0);
            case self::OP_BANKBYTEOF:
                return new Num(Num::INT, ($self->flags | Num::FITS_BYTE) & ~Num::FORCEBITS, ($value >> 16) & 255, 0);
            case self::OP_CHR:
                if ($value < -128 || $value > 255) {
                    $result = new Str(chr($value & 0xFF));
                    $this->e->throwError('Argument out of range.');

                    return $result;
                }

                return new Str(chr($value & 0xFF));
            case self::OP_DEC:
                return new Str(sprintf('%d', $value));
            case self::OP_HEX:
                return new Str(sprintf('%x', $value));
        }

        $this->unsupportedOperation(null, $op, $self);

        return $self->with(null, null, null, 0);
    }

    /**
     * @param callable(float): float $fn
     */
    private function floatRanged(float $value, callable $fn): float
    {
        if ($value >= -1 && $value <= 1) {
            return $fn($value);
        }

        $this->e->throwError('Argument out of range.');

        return 0.0;
    }

    private function floatMonadic(Num $self, int $op): Value
    {
        $value = $self->floatVal();
        $flags = $self->flags & ~Num::FITS_BYTE;
        switch ($op) {
            case self::OP_INT:
                return new Num(Num::INT, $self->flags, Int32::fromFloat($value), 0);
            case self::OP_FLOAT:
                return $self->with(null, null, null, 0);
            case self::OP_SIN:
                return new Num(Num::FLOAT, $flags, sin($value), 0);
            case self::OP_COS:
                return new Num(Num::FLOAT, $flags, cos($value), 0);
            case self::OP_TAN:
                return new Num(Num::FLOAT, $flags, tan($value), 0);
            case self::OP_ARCSIN:
                return new Num(Num::FLOAT, $flags, $this->floatRanged($value, \Closure::fromCallable('asin')), 0);
            case self::OP_ARCCOS:
                return new Num(Num::FLOAT, $flags, $this->floatRanged($value, \Closure::fromCallable('acos')), 0);
            case self::OP_ARCTAN:
                return new Num(Num::FLOAT, $flags, atan($value), 0);
            case self::OP_NEGATE:
                return new Num(Num::FLOAT, $flags, -$value, -$self->refs);
            case self::OP_NOT:
            case self::OP_LOWBYTEOF:
            case self::OP_HIGHBYTEOF:
            case self::OP_BANKBYTEOF:
            case self::OP_CHR:
                return $this->intMonadic(new Num(Num::INT, $self->flags, Int32::fromFloat($value), $self->refs), $op);
        }

        $this->unsupportedOperation(null, $op, $self);

        return $self->with(null, null, null, 0);
    }

    // dyadic operators

    /** @phpstan-impure */
    private function dyadic(Value $self, int $op, Value $other): Value
    {
        if ($self instanceof Num) {
            if (!$other instanceof Num) {
                $this->unsupportedOperation($self, $op, $other);

                return $self;
            }

            if ($self->ntype === Num::UNDEFINED || $other->ntype === Num::UNDEFINED) {
                return $this->undefDyadic($self, $op, $other);
            }

            if ($self->ntype === Num::INT) {
                return $this->intDyadic($self, $op, $other);
            }

            return $this->floatDyadic($self, $op, $other);
        }

        if ($self instanceof Lst) {
            return $this->listDyadic($self, $op, $other);
        }

        assert($self instanceof Str);

        return $this->stringDyadic($self, $op, $other);
    }

    private function undefDyadic(Num $self, int $op, Num $other): Value
    {
        $refs = 0;
        $flags = $self->flags;
        switch ($op) {
            case self::OP_POWEROF:
            case self::OP_MULTIPLY:
            case self::OP_DIVIDE:
            case self::OP_INTDIV:
            case self::OP_MODULO:
            case self::OP_SHIFTLEFT:
            case self::OP_ASR:
            case self::OP_LSR:
                break;
            case self::OP_SUBTRACT:
                $refs = $self->refs - $other->refs;

                break;
            case self::OP_LESSOREQUAL:
            case self::OP_LESSTHAN:
            case self::OP_GREATEROREQUAL:
            case self::OP_GREATERTHAN:
            case self::OP_NOTEQUAL:
            case self::OP_EQUALS:
                $flags = ($flags | Num::FITS_BYTE) & ~Num::FORCEBITS;
                $flags |= $other->flags & Num::EVER_UNDEFINED;

                return new Num(Num::UNDEFINED, $flags, $self->val, 0);
            case self::OP_EOR:
                $this->eorIsObsolete();
                // fall through
            case self::OP_XOR:
            case self::OP_AND:
            case self::OP_OR:
            case self::OP_ADD:
                $refs = $self->refs + $other->refs;

                break;
            default:
                $this->unsupportedOperation($self, $op, $other);

                return $self;
        }

        $flags |= $other->flags & Num::FORCEBITS;
        $flags &= ~Num::FITS_BYTE;
        $flags |= $other->flags & Num::EVER_UNDEFINED;

        return new Num(Num::UNDEFINED, $flags, $self->val, $refs);
    }

    private static function afterComparison(Num $self, Num $other, bool $result): Num
    {
        $flags = (($self->flags | $other->flags) & Num::EVER_UNDEFINED) | Num::FITS_BYTE;

        return new Num(Num::INT, $flags, $result ? 1 : 0, 0);
    }

    /**
     * Fix result flags and refs after dyadic operation.
     * @param float|int $value
     */
    private static function afterDyadic(int $ntype, $value, Num $self, Num $other, int $refs): Num
    {
        $flags = $self->flags | ($other->flags & (Num::EVER_UNDEFINED | Num::FORCEBITS));
        $flags &= ~Num::FITS_BYTE;

        return new Num($ntype, $flags, $value, $refs);
    }

    private function intDyadic(Num $self, int $op, Num $other): Value
    {
        if ($other->ntype === Num::FLOAT) {
            switch ($op) {
                case self::OP_POWEROF:
                case self::OP_MULTIPLY:
                case self::OP_DIVIDE:
                case self::OP_INTDIV:
                case self::OP_ADD:
                case self::OP_SUBTRACT:
                case self::OP_EQUALS:
                case self::OP_LESSOREQUAL:
                case self::OP_LESSTHAN:
                case self::OP_GREATEROREQUAL:
                case self::OP_GREATERTHAN:
                case self::OP_NOTEQUAL:
                    return $this->floatDyadic($self->with(Num::FLOAT, null, (float) $self->intVal()), $op, $other);
                case self::OP_LSR:
                case self::OP_AND:
                case self::OP_OR:
                case self::OP_EOR:
                case self::OP_XOR:
                    $this->e->throwFinalpassWarning(self::FLOAT_TO_INT);
                    // fall through
                case self::OP_MODULO:
                case self::OP_SHIFTLEFT:
                case self::OP_ASR:
                    $other = $other->with(Num::INT, null, Int32::fromFloat($other->floatVal()));

                    break;
                default:
                    $this->unsupportedOperation($self, $op, $other);

                    return $self;
            }
        }

        $a = $self->intVal();
        $b = $other->intVal();
        $refs = 0;
        switch ($op) {
            case self::OP_POWEROF:
                if ($b >= 0) {
                    $result = Int32::pow($a, $b);
                } else {
                    $this->e->throwError('Exponent is negative.');
                    $result = 0;
                }

                break;
            case self::OP_MULTIPLY:
                $result = Int32::mul($a, $b);

                break;
            case self::OP_DIVIDE:
            case self::OP_INTDIV:
                if ($b !== 0) {
                    $result = Int32::div($a, $b);

                    break;
                }

                $this->e->throwError(self::DIV_BY_ZERO);
                $result = 0;

                break;
            case self::OP_MODULO:
                if ($b !== 0) {
                    $result = Int32::mod($a, $b);
                } else {
                    $this->e->throwError(self::DIV_BY_ZERO);
                    $result = 0;
                }

                break;
            case self::OP_ADD:
                $result = Int32::add($a, $b);
                $refs = $self->refs + $other->refs;

                break;
            case self::OP_SUBTRACT:
                $result = Int32::sub($a, $b);
                $refs = $self->refs - $other->refs;

                break;
            case self::OP_SHIFTLEFT:
                $result = Int32::shiftLeft($a, $b);

                break;
            case self::OP_ASR:
                $result = Int32::shiftRightArithmetic($a, $b);

                break;
            case self::OP_LSR:
                $result = Int32::shiftRightLogical($a, $b);

                break;
            case self::OP_LESSOREQUAL:
                return self::afterComparison($self, $other, $a <= $b);
            case self::OP_LESSTHAN:
                return self::afterComparison($self, $other, $a < $b);
            case self::OP_GREATEROREQUAL:
                return self::afterComparison($self, $other, $a >= $b);
            case self::OP_GREATERTHAN:
                return self::afterComparison($self, $other, $a > $b);
            case self::OP_NOTEQUAL:
                return self::afterComparison($self, $other, $a !== $b);
            case self::OP_EQUALS:
                return self::afterComparison($self, $other, $a === $b);
            case self::OP_AND:
                $result = $a & $b;
                $refs = $self->refs + $other->refs;

                break;
            case self::OP_OR:
                $result = $a | $b;
                $refs = $self->refs + $other->refs;

                break;
            case self::OP_EOR:
                $this->eorIsObsolete();
                // fall through
            case self::OP_XOR:
                $result = $a ^ $b;
                $refs = $self->refs + $other->refs;

                break;
            default:
                $this->unsupportedOperation($self, $op, $other);

                return $self;
        }

        return self::afterDyadic(Num::INT, $result, $self, $other, $refs);
    }

    private function floatDyadic(Num $self, int $op, Num $other): Value
    {
        if ($other->ntype === Num::INT) {
            switch ($op) {
                case self::OP_POWEROF:
                case self::OP_MULTIPLY:
                case self::OP_DIVIDE:
                case self::OP_INTDIV:
                case self::OP_ADD:
                case self::OP_SUBTRACT:
                case self::OP_LESSOREQUAL:
                case self::OP_LESSTHAN:
                case self::OP_GREATEROREQUAL:
                case self::OP_GREATERTHAN:
                case self::OP_NOTEQUAL:
                case self::OP_EQUALS:
                    $other = $other->with(Num::FLOAT, null, (float) $other->intVal());

                    break;
                case self::OP_MODULO:
                case self::OP_LSR:
                case self::OP_AND:
                case self::OP_OR:
                case self::OP_EOR:
                case self::OP_XOR:
                case self::OP_SHIFTLEFT:
                case self::OP_ASR:
                    break;
                default:
                    $this->unsupportedOperation($self, $op, $other);

                    return $self;
            }
        }

        $a = $self->floatVal();
        $refs = 0;
        $ntype = Num::FLOAT;
        switch ($op) {
            case self::OP_POWEROF:
                $result = $a ** $other->floatVal();

                break;
            case self::OP_MULTIPLY:
                $result = $a * $other->floatVal();

                break;
            case self::OP_DIVIDE:
                if ($other->floatVal() !== 0.0) {
                    $result = $a / $other->floatVal();
                } else {
                    $this->e->throwError(self::DIV_BY_ZERO);
                    $result = 0.0;
                }

                break;
            case self::OP_INTDIV:
                if ($other->floatVal() !== 0.0) {
                    $result = Int32::fromFloat($a / $other->floatVal());
                } else {
                    $this->e->throwError(self::DIV_BY_ZERO);
                    $result = 0;
                }

                $ntype = Num::INT;

                break;
            case self::OP_LSR:
            case self::OP_AND:
            case self::OP_OR:
            case self::OP_EOR:
            case self::OP_XOR:
                $this->e->throwFinalpassWarning(self::FLOAT_TO_INT);
                // fall through
            case self::OP_MODULO:
                return $this->intDyadic($self->with(Num::INT, null, Int32::fromFloat($a)), $op, $other);
            case self::OP_ADD:
                $result = $a + $other->floatVal();
                $refs = $self->refs + $other->refs;

                break;
            case self::OP_SUBTRACT:
                $result = $a - $other->floatVal();
                $refs = $self->refs - $other->refs;

                break;
            case self::OP_SHIFTLEFT:
                $count = $other->ntype === Num::FLOAT ? Int32::fromFloat($other->floatVal()) : $other->intVal();
                $result = $a * (2.0 ** $count);

                break;
            case self::OP_ASR:
                $count = $other->ntype === Num::FLOAT ? Int32::fromFloat($other->floatVal()) : $other->intVal();
                $result = $a / Int32::shiftLeft(1, $count);

                break;
            case self::OP_LESSOREQUAL:
                return self::afterComparison($self, $other, $a <= $other->floatVal());
            case self::OP_LESSTHAN:
                return self::afterComparison($self, $other, $a < $other->floatVal());
            case self::OP_GREATEROREQUAL:
                return self::afterComparison($self, $other, $a >= $other->floatVal());
            case self::OP_GREATERTHAN:
                return self::afterComparison($self, $other, $a > $other->floatVal());
            case self::OP_NOTEQUAL:
                return self::afterComparison($self, $other, $a !== $other->floatVal());
            case self::OP_EQUALS:
                return self::afterComparison($self, $other, $a === $other->floatVal());
            default:
                $this->unsupportedOperation($self, $op, $other);

                return $self;
        }

        return self::afterDyadic($ntype, $result, $self, $other, $refs);
    }

    /**
     * Check index for lists and strings. Returns null on error.
     */
    private function validIndex(int $length, Value $self, int $op, Value $other): ?int
    {
        if (!$other instanceof Num) {
            $this->unsupportedOperation($self, $op, $other);

            return null;
        }

        if ($other->ntype === Num::UNDEFINED) {
            $this->e->throwError('Index is undefined.');

            return null;
        }

        $index = $other->ntype === Num::FLOAT ? Int32::fromFloat($other->floatVal()) : $other->intVal();
        if ($index < 0) {
            $index += $length;
        }

        if ($index < 0 || $index >= $length) {
            $this->e->throwError('Index out of range.');

            return null;
        }

        return $index;
    }

    private function listDyadic(Lst $self, int $op, Value $other): Value
    {
        switch ($op) {
            case self::OP_LIST_APPEND:
                return new Lst(array_merge($self->items, [$other]));
            case self::OP_ATINDEX:
                $index = $this->validIndex(count($self->items), $self, $op, $other);

                return $index === null ? $self : $self->items[$index];
            case self::OP_ADD:
                if ($other instanceof Lst) {
                    return new Lst(array_merge($self->items, $other->items));
                }

                break;
            case self::OP_EQUALS:
                if ($other instanceof Lst) {
                    return Num::int(self::differs($self, $other) ? 0 : 1);
                }

                break;
            case self::OP_NOTEQUAL:
                if ($other instanceof Lst) {
                    return Num::int(self::differs($self, $other) ? 1 : 0);
                }

                break;
        }

        $this->unsupportedOperation($self, $op, $other);

        return $self;
    }

    private function stringDyadic(Str $self, int $op, Value $other): Value
    {
        switch ($op) {
            case self::OP_ATINDEX:
                $index = $this->validIndex(strlen($self->bytes), $self, $op, $other);

                return $index === null ? $self : Num::int($this->e->out->encodeChar(ord($self->bytes[$index])));
            case self::OP_ADD:
                if ($other instanceof Str) {
                    return new Str($self->bytes . $other->bytes);
                }

                break;
            case self::OP_EQUALS:
                if ($other instanceof Str) {
                    return Num::int($self->bytes === $other->bytes ? 1 : 0);
                }

                break;
            case self::OP_NOTEQUAL:
                if ($other instanceof Str) {
                    return Num::int($self->bytes === $other->bytes ? 0 : 1);
                }

                break;
        }

        $this->unsupportedOperation($self, $op, $other);

        return $self;
    }

    /**
     * Check if new value differs from old (types must be equal).
     * Undefined numbers are not considered different.
     */
    public static function differs(Value $self, Value $other): bool
    {
        if ($self instanceof Num && $other instanceof Num) {
            if ($self->ntype === Num::UNDEFINED || $other->ntype === Num::UNDEFINED) {
                return false;
            }

            if ($self->ntype === Num::INT && $other->ntype === Num::INT) {
                return $self->val !== $other->val;
            }

            // !== compares float values (0.0 and -0.0 are identical, NAN is not)
            return $self->floatVal() !== $other->floatVal();
        }

        if ($self instanceof Lst && $other instanceof Lst) {
            if (count($self->items) !== count($other->items)) {
                return true;
            }

            foreach ($self->items as $index => $item) {
                $otherItem = $other->items[$index];
                if (get_class($item) !== get_class($otherItem) || self::differs($item, $otherItem)) {
                    return true;
                }
            }

            return false;
        }

        if ($self instanceof Str && $other instanceof Str) {
            return $self->bytes !== $other->bytes;
        }

        return true;
    }

    /**
     * Value as text for user messages ("print" method of the C types).
     */
    public static function printValue(Value $value): string
    {
        if ($value instanceof Num) {
            switch ($value->ntype) {
                case Num::UNDEFINED:
                    return '<UNDEFINED NUMBER>';
                case Num::INT:
                    return sprintf('%d (0x%x)', $value->intVal(), $value->intVal());
                default:
                    return CFormat::float('%.30g', $value->floatVal());
            }
        }

        if ($value instanceof Lst) {
            return '[' . implode(', ', array_map(\Closure::fromCallable([self::class, 'printValue']), $value->items)) . ']';
        }

        assert($value instanceof Str);

        return Input::cString($value->bytes);
    }

    // parsing entry points

    private function fixResult(Value $value): Value
    {
        if (!$value instanceof Num) {
            return $value;
        }

        $flags = $value->flags;
        if (($flags & Num::FORCES_24) !== 0) {
            $flags &= ~(Num::FORCES_16 | Num::FORCES_8);
        } elseif (($flags & Num::FORCES_16) !== 0) {
            $flags &= ~Num::FORCES_8;
        }

        $val = $value->ntype === Num::UNDEFINED ? 0 : $value->val;

        return new Num($value->ntype, $flags, $val, $value->refs);
    }

    /**
     * Parse expression. Returns null on parse error.
     *
     * @phpstan-impure
     */
    private function parseExpression(int $maxOpenParens): ?Value
    {
        // save state, because the C version is not re-entrant here either,
        // but PHP callbacks could make it re-entrant in the future
        $this->isEmpty = true;
        $this->openParentheses = 0;
        $this->isParenthesized = false;
        $this->success = false;
        $this->ops = [self::OP_START_EXPRESSION];
        $this->args = [];
        $this->state = self::STATE_EXPECT_ARG_OR_MONADIC_OP;
        do {
            if ($this->state === self::STATE_EXPECT_ARG_OR_MONADIC_OP) {
                $this->expectArgumentOrMonadicOperator();
            } elseif ($this->state === self::STATE_EXPECT_DYADIC_OP) {
                $this->expectDyadicOperator();
            }
        } while ($this->state !== self::STATE_STOP);

        if (!$this->success) {
            return null;
        }

        if (count($this->args) !== 1) {
            $this->e->bug('ArgStackNotEmpty');
        }

        if (count($this->ops) !== 1) {
            $this->e->bug('OperatorStackNotEmpty');
        }

        if ($this->openParentheses > $maxOpenParens) {
            $this->e->throwError("Too many '('.");

            return null;
        }

        $result = $this->args[0];
        if ($this->isEmpty) {
            $this->e->throwError('No value given.');

            return Num::undefined();
        }

        if (!$result->isDefined()) {
            ++$this->e->undefineds;
        }

        return $this->fixResult($result);
    }

    /** @phpstan-impure */
    private function convertToInt(Value $result): Num
    {
        if ($result instanceof Num) {
            if ($result->ntype === Num::FLOAT) {
                return new Num(Num::INT, $result->flags, Int32::fromFloat($result->floatVal()), $result->refs);
            }

            return $result;
        }

        if ($result instanceof Str) {
            if (strlen($result->bytes) !== 1) {
                $this->e->throwError('String length is not 1.');
            }

            $byte = $result->bytes === '' ? 0 : ord($result->bytes[0]);

            return Num::int($this->e->out->encodeChar($byte));
        }

        $this->e->throwError('Expression did not return a number.');

        return Num::undefined();
    }

    /**
     * Int value along with flags and refs. Returns null on parse error.
     *
     * @phpstan-impure
     */
    public function anyInt1(): ?Num
    {
        $result = $this->parseExpression(0);

        return $result instanceof \AcmePhp\Internal\Value\Value ? $this->convertToInt($result) : null;
    }

    /**
     * Just the int value (0 if undefined). Returns null on parse error.
     *
     * @phpstan-impure
     */
    public function anyInt2(): ?int
    {
        return ($nullsafeVariable1 = $this->anyInt1()) ? $nullsafeVariable1->intVal() : null;
    }

    /**
     * Defined int value. Returns null on parse error or if undefined
     * (serious error has then been thrown).
     *
     * @phpstan-impure
     */
    public function definedInt1(): ?Num
    {
        $saved = $this->e->complainAboutUndefined;
        $this->e->complainAboutUndefined = true;
        $result = $this->parseExpression(0);
        $this->e->complainAboutUndefined = $saved;
        if (!$result instanceof \AcmePhp\Internal\Value\Value) {
            $this->e->throwSeriousError('Value not defined.');

            return null;
        }

        $number = $this->convertToInt($result);
        if ($number->ntype === Num::UNDEFINED) {
            $this->e->throwSeriousError('Value not defined.');

            return null;
        }

        return $number;
    }

    /** @phpstan-impure */
    public function definedInt2(): ?int
    {
        return ($nullsafeVariable2 = $this->definedInt1()) ? $nullsafeVariable2->intVal() : null;
    }

    /**
     * Int value plus "open parentheses" and "is parenthesized" info.
     *
     * @return array{Num, int, bool}|null
     *
     * @phpstan-impure
     */
    public function addrModeInt(int $maxOpenParens): ?array
    {
        $result = $this->parseExpression($maxOpenParens);
        if (!$result instanceof \AcmePhp\Internal\Value\Value) {
            return null;
        }

        $openParentheses = $this->openParentheses;
        $isParenthesized = $this->isParenthesized;

        return [$this->convertToInt($result), $openParentheses, $isParenthesized];
    }

    /**
     * Any result (number, string, list). Returns null on parse error.
     *
     * @phpstan-impure
     */
    public function anyResult(): ?Value
    {
        return $this->parseExpression(0);
    }
}
