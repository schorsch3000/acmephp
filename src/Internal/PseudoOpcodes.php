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
use AcmePhp\Source\SourceKind;

/**
 * Port of pseudoopcodes.c and flow.c.
 *
 * @internal
 */
final class PseudoOpcodes
{
    /**
     * @readonly
     */
    private Engine $e;
    // how to handle end-of-statement after a pseudo opcode
    private const SKIP_REMAINDER = 0;
    private const ENSURE_EOS = 1;
    private const PARSE_REMAINDER = 2;
    private const AT_EOS_ANYWAY = 3;

    private const WANT_IN_OR_COMMA = "Expected ',' or IN keyword after loop variable.";



    /**
     * @readonly
     */
    private Spacetime $initmemDefinition;

    /**
     * @readonly
     */
    private Spacetime $toNameDefinition;

    /**
     * @readonly
     */
    private Spacetime $toFormatDefinition;

    /**
     * @readonly
     */
    private Spacetime $symbollistDefinition;

    /**
     * @readonly
     */
    private Spacetime $outfilestartDefinition;

    /**
     * @readonly
     */
    private Spacetime $outfilelimitDefinition;

    public function __construct(
        Engine $e
    ) {
        $this->e = $e;
        $this->initmemDefinition = new Spacetime();
        $this->toNameDefinition = new Spacetime();
        $this->toFormatDefinition = new Spacetime();
        $this->symbollistDefinition = new Spacetime();
        $this->outfilestartDefinition = new Spacetime();
        $this->outfilelimitDefinition = new Spacetime();
    }

    /**
     * Parse a pseudo opcode. Now gb = '!' (or '.').
     */
    public function parse(): void
    {
        $in = $this->e->in;
        $in->getByte();
        $then = self::SKIP_REMAINDER;
        if ($in->readAndLowerKeyword() !== 0) {
            $then = $this->dispatch($this->e->dyna);
            if ($then === null) {
                $this->e->throwError('Unknown pseudo opcode.');
                $then = self::SKIP_REMAINDER;
            }
        }

        if ($then === self::SKIP_REMAINDER) {
            $in->skipRemainder();
        } elseif ($then === self::ENSURE_EOS) {
            $in->ensureEos();
        }
    }

    /**
     * Call the handler for the pseudo opcode keyword, null if unknown.
     */
    private function dispatch(string $keyword): ?int
    {
        if (!$this->isKnown($keyword)) {
            return null;
        }

        $this->e->in->skipSpace();

        switch ($keyword) {
            case 'initmem':
                return $this->poInitmem();
            case 'to':
                return $this->poTo();
            case 'sl':
            case 'symbollist':
                return $this->poSymbollist();
            case 'outfilestart':
                return $this->poOutfilestart();
            case 'outfilestop':
            case 'outfilelimit':
                return $this->poOutfilelimit();
            case 'xor':
                return $this->poXor();
            case 'by':
            case 'byt':
            case 'byte':
            case '8':
            case '08':
                return $this->poByte();
            case 'wo':
            case 'word':
            case '16':
                return $this->poWord();
            case 'be16':
                return $this->poBe16();
            case 'le16':
                return $this->poLe16();
            case '24':
                return $this->poValue24();
            case 'be24':
                return $this->poBe24();
            case 'le24':
                return $this->poLe24();
            case '32':
                return $this->poValue32();
            case 'be32':
                return $this->poBe32();
            case 'le32':
                return $this->poLe32();
            case 'h':
            case 'hex':
                return $this->poHex();
            case 'cbm':
                return $this->poCbm();
            case 'ct':
            case 'convtab':
                return $this->poConvtab();
            case 'tx':
            case 'txt':
            case 'text':
                return $this->poText();
            case 'raw':
                return $this->poRaw();
            case 'pet':
                return $this->poPet();
            case 'scr':
                return $this->poScr();
            case 'scrxor':
                return $this->poScrxor();
            case 'bin':
            case 'binary':
                return $this->poBinary();
            case 'fi':
            case 'fill':
                return $this->poFill();
            case 'skip':
                return $this->poSkip();
            case 'align':
                return $this->poAlign();
            case 'pseudopc':
                return $this->poPseudopc();
            case 'realpc':
                return $this->poRealpc();
            case 'cpu':
                return $this->poCpu();
            case 'al':
                return $this->poAl();
            case 'as':
                return $this->poAs();
            case 'rl':
                return $this->poRl();
            case 'rs':
                return $this->poRs();
            case 'set':
                return $this->poSet();
            case 'zn':
            case 'zone':
                return $this->poZone();
            case 'sz':
            case 'subzone':
                return $this->poSubzone();
            case 'src':
            case 'source':
                return $this->poSource();
            case 'if':
                return $this->poIf();
            case 'ifdef':
                return $this->poIfdef();
            case 'ifndef':
                return $this->poIfndef();
            case 'for':
                return $this->poFor();
            case 'do':
                return $this->poDo();
            case 'while':
                return $this->poWhile();
            case 'macro':
                return $this->poMacro();
            case 'addr':
            case 'address':
                return $this->poAddress();
            case 'nowarn':
                return $this->poNowarn();
            case 'break':
                return $this->poBreak();
            case 'continue':
                return $this->poContinue();
            case 'return':
                return $this->poReturn();
            case 'debug':
                return $this->poDebug();
            case 'info':
                return $this->poInfo();
            case 'warn':
                return $this->poWarn();
            case 'error':
                return $this->poError();
            case 'serious':
                return $this->poSerious();
            case 'eof':
            case 'endoffile':
                return $this->poEndoffile();
            default:
                return null;
        }
    }

    private function isKnown(string $keyword): bool
    {
        return in_array($keyword, ['initmem', 'to', 'sl', 'symbollist', 'outfilestart', 'outfilestop', 'outfilelimit', 'xor', 'by', 'byt', 'byte', '8', '08', 'wo', 'word', '16', 'be16', 'le16', '24', 'be24', 'le24', '32', 'be32', 'le32', 'h', 'hex', 'cbm', 'ct', 'convtab', 'tx', 'txt', 'text', 'raw', 'pet', 'scr', 'scrxor', 'bin', 'binary', 'fi', 'fill', 'skip', 'align', 'pseudopc', 'realpc', 'cpu', 'al', 'as', 'rl', 'rs', 'set', 'zn', 'zone', 'sz', 'subzone', 'src', 'source', 'if', 'ifdef', 'ifndef', 'for', 'do', 'while', 'macro', 'addr', 'address', 'nowarn', 'break', 'continue', 'return', 'debug', 'info', 'warn', 'error', 'serious', 'eof', 'endoffile'], true);
    }

    /**
     * "Get defined integer" where undefined values are allowed since 0.98.
     *
     * @phpstan-impure
     */
    private function getIntValue(): ?int
    {
        return $this->e->dialect >= Engine::V0_98 ? $this->e->alu->anyInt2() : $this->e->alu->definedInt2();
    }

    private function endAllPseudoPc(): void
    {
        while ($this->e->out->pseudoPcIsActive()) {
            $this->e->out->pseudoPcEnd();
        }
    }

    // "configuration" pseudo opcodes

    private function poInitmem(): int
    {
        $result = $this->e->alu->anyInt1();
        if (!$result instanceof \AcmePhp\Internal\Value\Num) {
            return self::SKIP_REMAINDER;
        }

        if ($result->ntype === Num::UNDEFINED) {
            return self::ENSURE_EOS;
        }

        $value = $result->intVal();
        if ($value > 255 || $value < -128) {
            $this->e->countOrThrowValueError(Engine::NUMBER_OUT_OF_8B_RANGE);
        }

        $this->e->quasisymbolSetInt($this->e->poInitmem, $value & 0xFF, $this->initmemDefinition, 'Memory already initialised.');

        return self::ENSURE_EOS;
    }

    private function poTo(): int
    {
        $e = $this->e;
        $in = $e->in;
        if ($in->readOutputFilename()) {
            return self::SKIP_REMAINDER;
        }

        $e->quasisymbolSetString($e->poOutputFilename, $e->dyna, $this->toNameDefinition, 'Output file name already chosen.');
        if ($in->acceptComma()) {
            if ($in->readAndLowerKeyword() === 0) {
                return self::SKIP_REMAINDER;
            }

            $format = Engine::FORMAT_NAMES[$e->dyna] ?? null;
            if ($format === null) {
                $e->throwError('Unknown output format.');

                return self::SKIP_REMAINDER;
            }
        } else {
            if ($e->dialect >= Engine::V0_86) {
                $e->throwWarning('Used "!to" without file format indicator.');
            }

            $format = Engine::FORMAT_CBM;
        }

        $e->quasisymbolSetInt($e->poOutfileFormat, $format, $this->toFormatDefinition, 'Output file format already chosen.');

        return self::ENSURE_EOS;
    }

    private function poSymbollist(): int
    {
        $e = $this->e;
        if ($e->in->readOutputFilename()) {
            return self::SKIP_REMAINDER;
        }

        $e->quasisymbolSetString($e->poSymbollist, $e->dyna, $this->symbollistDefinition, 'Symbol list file name already chosen.');

        return self::ENSURE_EOS;
    }

    private function poOutfilestart(): int
    {
        $start = $this->e->out->writeIndex();
        $this->e->quasisymbolSetInt($this->e->poOutfileStart, $start, $this->outfilestartDefinition, 'Start of output file already chosen.');

        return self::ENSURE_EOS;
    }

    private function poOutfilelimit(): int
    {
        $limit = $this->e->out->writeIndex();
        $this->e->quasisymbolSetInt($this->e->poOutfileLimit, $limit, $this->outfilelimitDefinition, 'End of output file already chosen.');

        return self::ENSURE_EOS;
    }

    // "real" pseudo opcodes

    private function poXor(): int
    {
        $out = $this->e->out;
        $oldValue = $out->getXor();
        $change = $this->e->alu->anyInt2();
        if ($change === null) {
            return self::SKIP_REMAINDER;
        }

        if ($change > 255 || $change < -128) {
            $this->e->countOrThrowValueError(Engine::NUMBER_OUT_OF_8B_RANGE);
            $change = 0;
        }

        $out->setXor($oldValue ^ $change);
        if ($this->e->parseOptionalBlock()) {
            $out->setXor($oldValue);
        }

        return self::ENSURE_EOS;
    }

    /**
     * @param callable(int): void $fn
     */
    private function iterate(callable $fn): int
    {
        do {
            $object = $this->e->alu->anyResult();
            if (!$object instanceof \AcmePhp\Internal\Value\Value) {
                return self::SKIP_REMAINDER;
            }

            $this->e->outputObject($object, $fn, false, 0);
        } while ($this->e->in->acceptComma());

        return self::ENSURE_EOS;
    }

    private function bigEndian(): bool
    {
        return ($this->e->cpu->flags & CpuType::ISBIGENDIAN) !== 0;
    }

    private function poByte(): int
    {
        return $this->iterate(\Closure::fromCallable([$this->e, 'output8']));
    }

    private function poWord(): int
    {
        return $this->iterate($this->bigEndian() ? \Closure::fromCallable([$this->e, 'outputBe16']) : \Closure::fromCallable([$this->e, 'outputLe16']));
    }

    private function poBe16(): int
    {
        return $this->iterate(\Closure::fromCallable([$this->e, 'outputBe16']));
    }

    private function poLe16(): int
    {
        return $this->iterate(\Closure::fromCallable([$this->e, 'outputLe16']));
    }

    private function poValue24(): int
    {
        return $this->iterate($this->bigEndian() ? \Closure::fromCallable([$this->e, 'outputBe24']) : \Closure::fromCallable([$this->e, 'outputLe24']));
    }

    private function poBe24(): int
    {
        return $this->iterate(\Closure::fromCallable([$this->e, 'outputBe24']));
    }

    private function poLe24(): int
    {
        return $this->iterate(\Closure::fromCallable([$this->e, 'outputLe24']));
    }

    private function poValue32(): int
    {
        return $this->iterate($this->bigEndian() ? \Closure::fromCallable([$this->e, 'outputBe32']) : \Closure::fromCallable([$this->e, 'outputLe32']));
    }

    private function poBe32(): int
    {
        return $this->iterate(\Closure::fromCallable([$this->e, 'outputBe32']));
    }

    private function poLe32(): int
    {
        return $this->iterate(\Closure::fromCallable([$this->e, 'outputLe32']));
    }

    private function poHex(): int
    {
        $in = $this->e->in;
        $digits = 0;
        $byte = 0;
        for (;;) {
            if ($digits === 2) {
                $this->e->out->byte($byte);
                $digits = 0;
                $byte = 0;
            }

            $char = $in->gb;
            if ($char >= 0x30 && $char <= 0x39) {
                $byte = (($byte << 4) | ($char - 0x30)) & 0xFF;
            } elseif ($char >= 0x61 && $char <= 0x66) {
                $byte = (($byte << 4) | ($char - 0x61 + 10)) & 0xFF;
            } elseif ($char >= 0x41 && $char <= 0x46) {
                $byte = (($byte << 4) | ($char - 0x41 + 10)) & 0xFF;
            } else {
                if ($digits === 1) {
                    $this->e->throwError('Hex digits are not given in pairs.');

                    return self::SKIP_REMAINDER;
                }

                switch ($char) {
                    case 0x20:
                    case 0x09:
                        $in->getByte();

                        continue 2;
                    case Input::EOS:
                        return self::AT_EOS_ANYWAY;
                    default:
                        $this->e->throwError(Engine::SYNTAX);

                        return self::SKIP_REMAINDER;
                }
            }

            ++$digits;
            $in->getByte();
        }
    }

    private function poCbm(): int
    {
        if ($this->e->dialect >= Engine::V0_94_8) {
            $this->e->throwError('"!cbm" is obsolete; use "!ct pet" instead.');
        } else {
            $this->e->out->encoder = OutputBuffer::ENCODER_PET;
            $this->e->throwFinalpassWarning('"!cbm" is deprecated; use "!ct pet" instead.');
        }

        return self::ENSURE_EOS;
    }

    /**
     * Read encoding table from file.
     */
    private function useEncodingFromFile(): int
    {
        $e = $this->e;
        $usesLib = false;
        $absolute = false;
        if ($e->in->readInputFilename($usesLib, $absolute)) {
            return self::SKIP_REMAINDER;
        }

        $localTable = str_repeat("\0", 256);
        $found = $e->in->openInput($usesLib, $absolute, SourceKind::Binary);
        if ($found !== null) {
            $data = $this->readSource($found);
            if ($data !== null) {
                if (strlen($data) < 256) {
                    $e->throwError('Conversion table incomplete.');
                }

                $localTable = substr($data . str_repeat("\0", 256), 0, 256);
            }
        }

        $out = $e->out;
        $bufferedEncoder = $out->encoder;
        $bufferedTable = $out->loadedTable;
        $out->encoder = OutputBuffer::ENCODER_FILE;
        $out->loadedTable = $localTable;
        if ($e->parseOptionalBlock()) {
            $out->encoder = $bufferedEncoder;
            $out->loadedTable = $bufferedTable;
        }

        // without block, the table is used from now on (and was copied to the outer table)
        return self::ENSURE_EOS;
    }

    private function usePredefinedEncoding(int $encoder): int
    {
        $out = $this->e->out;
        $bufferedEncoder = $out->encoder;
        $bufferedTable = $out->loadedTable;
        $out->encoder = $encoder;
        $out->loadedTable = str_repeat("\0", 256);
        if ($this->e->parseOptionalBlock()) {
            $out->encoder = $bufferedEncoder;
        }

        $out->loadedTable = $bufferedTable;

        return self::ENSURE_EOS;
    }

    private function poConvtab(): int
    {
        $in = $this->e->in;
        if ($in->gb === 0x3C || $in->gb === 0x22) {
            return $this->useEncodingFromFile();
        }

        if ($in->readAndLowerKeyword() === 0) {
            return self::SKIP_REMAINDER;
        }

        switch ($this->e->dyna) {
            case 'pet':
                return $this->usePredefinedEncoding(OutputBuffer::ENCODER_PET);
            case 'raw':
                return $this->usePredefinedEncoding(OutputBuffer::ENCODER_RAW);
            case 'scr':
                return $this->usePredefinedEncoding(OutputBuffer::ENCODER_SCR);
            case 'file':
                $in->skipSpace();
                if (!$in->expect(0x3D)) {
                    return self::SKIP_REMAINDER;
                }

                return $this->useEncodingFromFile();
        }

        $this->e->throwError('Unknown encoding.');

        return $this->usePredefinedEncoding($this->e->out->encoder);
    }

    private function encodeString(int $innerEncoder, int $xor): int
    {
        $e = $this->e;
        $in = $e->in;
        $out = $e->out;
        $outerEncoder = $out->encoder;
        $out->encoder = $innerEncoder;
        if ($e->dialect >= Engine::V0_97) {
            do {
                $object = $e->alu->anyResult();
                if (!$object instanceof \AcmePhp\Internal\Value\Value) {
                    $in->skipRemainder();

                    break;
                }

                $e->outputObject($object, \Closure::fromCallable([$e, 'output8']), true, $xor);
            } while ($in->acceptComma());
        } else {
            do {
                if ($in->gb === 0x22) {
                    if ($in->readStringLiteral(0x22)) {
                        break;
                    }

                    $length = strlen($e->dyna);
                    for ($offset = 0; $offset < $length; ++$offset) {
                        $e->output8($xor ^ $out->encodeChar(ord($e->dyna[$offset])));
                    }
                } else {
                    $object = $e->alu->anyResult();
                    if (!$object instanceof \AcmePhp\Internal\Value\Value) {
                        $in->skipRemainder();

                        break;
                    }

                    $e->outputObject($object, \Closure::fromCallable([$e, 'output8']), true, $xor);
                }
            } while ($in->acceptComma());
        }

        $out->encoder = $outerEncoder;

        return self::ENSURE_EOS;
    }

    private function poText(): int
    {
        return $this->encodeString($this->e->out->encoder, 0);
    }

    private function poRaw(): int
    {
        return $this->encodeString(OutputBuffer::ENCODER_RAW, 0);
    }

    private function poPet(): int
    {
        return $this->encodeString(OutputBuffer::ENCODER_PET, 0);
    }

    private function poScr(): int
    {
        return $this->encodeString(OutputBuffer::ENCODER_SCR, 0);
    }

    private function poScrxor(): int
    {
        $xor = $this->e->alu->anyInt2();
        if ($xor === null) {
            return self::SKIP_REMAINDER;
        }

        if ($this->e->in->expect(0x2C)) {
            return $this->encodeString(OutputBuffer::ENCODER_SCR, $xor & 0xFF);
        }

        return self::SKIP_REMAINDER;
    }

    /**
     * @param array{string, \AcmePhp\Source\Source} $found
     *
     * @phpstan-impure
     */
    private function readSource(array $found): ?string
    {
        try {
            return $found[1]->contents();
        } catch (\AcmePhp\Exception\SourceException $exception) {
            $this->e->throwError($exception->getMessage());

            return null;
        }
    }

    /**
     * Back end for "!binary".
     */
    private function includeFile(string $data, int $size, int $offset): void
    {
        $out = $this->e->out;
        if ($size >= 0 && !$this->e->generateOutput) {
            // no need to read actual data, use zeroes instead
            while ($size !== 0) {
                $out->byte(0);
                --$size;
            }

            return;
        }

        $position = max(0, $offset);
        $length = strlen($data);
        while ($size !== 0) {
            if ($position >= $length) {
                break;
            }

            $out->byte(ord($data[$position++]));
            --$size;
        }

        if ($size > 0) {
            $this->e->throwWarning('Padding with zeroes.');
            do {
                $out->byte(0);
            } while (--$size !== 0);
        }
    }

    private function poBinary(): int
    {
        $e = $this->e;
        $in = $e->in;
        $usesLib = false;
        $absolute = false;
        if ($in->readInputFilename($usesLib, $absolute)) {
            return self::SKIP_REMAINDER;
        }

        $found = $in->openInput($usesLib, $absolute, SourceKind::Binary);
        if ($found === null) {
            return self::SKIP_REMAINDER;
        }

        $size = Engine::NO_VALUE;
        $skip = 0;
        if ($in->acceptComma()) {
            if ($in->gb !== 0x2C && $in->gb !== Input::EOS) {
                $value = $this->getIntValue();
                if ($value === null) {
                    return self::SKIP_REMAINDER;
                }

                $size = $value;
                if ($size < 0) {
                    $e->throwSeriousError(Engine::NEGATIVE_SIZE);

                    return self::SKIP_REMAINDER;
                }
            }

            if ($in->acceptComma() && $in->gb !== Input::EOS) {
                $value = $this->getIntValue();
                if ($value === null) {
                    return self::SKIP_REMAINDER;
                }

                $skip = $value;
            }
        }

        $data = $this->readSource($found);
        if ($data === null) {
            return self::SKIP_REMAINDER;
        }

        $this->includeFile($data, $size, $skip);

        return self::ENSURE_EOS;
    }

    private function poFill(): int
    {
        $amount = $this->getIntValue();
        if ($amount === null) {
            return self::SKIP_REMAINDER;
        }

        $fillValue = 0;
        if ($this->e->in->acceptComma()) {
            $value = $this->e->alu->anyInt2();
            if ($value === null) {
                return self::SKIP_REMAINDER;
            }

            $fillValue = $value;
        }

        // a negative amount would make the C version loop ~4G times
        while ($amount-- !== 0) {
            $this->e->output8($fillValue);
            if ($amount < 0 && $this->e->shortcut === Engine::SHORTCUT_GIVEUP) {
                break;
            }
        }

        return self::ENSURE_EOS;
    }

    private function poSkip(): int
    {
        $amount = $this->getIntValue();
        if ($amount === null) {
            return self::SKIP_REMAINDER;
        }

        if ($amount < 0) {
            $this->e->throwSeriousError(Engine::NEGATIVE_SIZE);

            return self::SKIP_REMAINDER;
        }

        $this->e->out->skip($amount);

        return self::ENSURE_EOS;
    }

    private function poAlign(): int
    {
        $e = $this->e;
        $fill = $e->cpu->defaultAlignValue;
        $andResult = $e->alu->definedInt2();
        if ($andResult === null) {
            return self::SKIP_REMAINDER;
        }

        if (!$e->in->expect(0x2C)) {
            return self::SKIP_REMAINDER;
        }

        $equalResult = $e->alu->definedInt2();
        if ($equalResult === null) {
            return self::SKIP_REMAINDER;
        }

        if ($e->in->acceptComma()) {
            $value = $e->alu->anyInt2();
            if ($value === null) {
                return self::SKIP_REMAINDER;
            }

            $fill = $value;
        }

        $pc = $e->out->programCounterValue();
        while ((($pc++) & $andResult) !== $equalResult) {
            $e->output8($fill);
            if ($e->shortcut === Engine::SHORTCUT_GIVEUP) {
                break;	// the C version would loop (almost) forever
            }
        }

        return self::ENSURE_EOS;
    }

    private function oldOffsetAssembly(): void
    {
        if ($this->e->dialect >= Engine::V0_94_8) {
            $this->e->throwError('"!pseudopc/!realpc" are obsolete; use "!pseudopc {}" instead.');
        } elseif ($this->e->dialect >= Engine::V0_86) {
            $this->e->throwFinalpassWarning('"!pseudopc/!realpc" are deprecated; use "!pseudopc {}" instead.');
        }
    }

    private function poPseudopc(): int
    {
        $e = $this->e;
        $newPc = $e->alu->definedInt2();
        if ($newPc === null) {
            return self::SKIP_REMAINDER;
        }

        if ($newPc < 0) {
            $e->throwError('Program counter cannot be negative.');
            $newPc = $e->cpu->dummyPc;
        }

        $e->out->pseudoPcStart($newPc);
        if ($e->parseOptionalBlock()) {
            if ($e->out->pseudoPcIsActive()) {
                $e->out->pseudoPcEnd();
            }
        } else {
            $this->oldOffsetAssembly();
        }

        return self::ENSURE_EOS;
    }

    private function poRealpc(): int
    {
        $this->oldOffsetAssembly();
        $this->endAllPseudoPc();

        return self::ENSURE_EOS;
    }

    private function poCpu(): int
    {
        $e = $this->e;
        $buffer = $e->cpu;
        if ($e->in->readAndLowerKeyword() !== 0) {
            $new = CpuType::find($e->dyna);
            if ($new instanceof \AcmePhp\Internal\CpuType) {
                $e->cpu = $new;
            } else {
                $e->throwError('Unknown processor.');
            }
        }

        if ($e->parseOptionalBlock()) {
            $e->cpu = $buffer;
        }

        return self::ENSURE_EOS;
    }

    private function setRegisterLength(bool $accumulator, bool $makeLong): int
    {
        $e = $this->e;
        $longBefore = $accumulator ? $e->cpuAIsLong : $e->cpuXyAreLong;
        $e->setRegisterLength($accumulator, $makeLong);
        if ($e->parseOptionalBlock()) {
            $e->setRegisterLength($accumulator, $longBefore);
        }

        return self::ENSURE_EOS;
    }

    private function poAl(): int
    {
        return $this->setRegisterLength(true, true);
    }

    private function poAs(): int
    {
        return $this->setRegisterLength(true, false);
    }

    private function poRl(): int
    {
        return $this->setRegisterLength(false, true);
    }

    private function poRs(): int
    {
        return $this->setRegisterLength(false, false);
    }

    private function poSet(): int
    {
        $e = $this->e;
        $in = $e->in;
        $in->skipSpace();
        if ($in->readScopeAndSymbolName($scope)) {
            return self::SKIP_REMAINDER;
        }

        $forceBit = $e->getForceBit();
        if (!$in->expect(0x3D)) {
            return self::SKIP_REMAINDER;
        }

        if ($e->parseAssignment($scope, $forceBit, Engine::POWER_CHANGE_VALUE | Engine::POWER_CHANGE_OBJTYPE)) {
            return self::SKIP_REMAINDER;
        }

        return self::ENSURE_EOS;
    }

    private function poZone(): int
    {
        $e = $this->e;
        $in = $e->in;
        $entryValues = clone $e->section;
        $title = Engine::UNTITLED;
        if ((Engine::BYTE_FLAGS[$in->gb] & 0x40) !== 0) {
            $in->readKeyword();
            $title = $e->dyna;
            $scope = $e->sym->zoneTitleToScope(SymbolTable::SCOPE_GLOBAL);
            if ($e->dialect < Engine::V0_98) {
                $scope = $e->sym->newScope();
            }
        } else {
            $scope = $e->sym->newScope();
        }

        $e->sym->sectionNew($e->section, 'Zone', $title, $scope);
        if ($e->parseOptionalBlock()) {
            $e->section->copyFrom($entryValues);
        }

        return self::ENSURE_EOS;
    }

    private function poSubzone(): int
    {
        if ($this->e->dialect >= Engine::V0_94_8) {
            $this->e->throwError('"!subzone {}" is obsolete; use "!zone {}" instead.');
        } else {
            $this->e->throwFinalpassWarning('"!subzone {}" is deprecated; use "!zone {}" instead.');
        }

        return $this->poZone();
    }

    private function poSource(): int
    {
        $e = $this->e;
        $in = $e->in;
        $usesLib = false;
        $absolute = false;
        if ($in->readInputFilename($usesLib, $absolute)) {
            return self::SKIP_REMAINDER;
        }

        if (--$e->sourceRecursionsLeft < 0) {
            $e->throwSeriousError('Too deeply nested. Recursive "!source"?');

            return self::SKIP_REMAINDER;
        }

        $found = $in->openInput($usesLib, $absolute, SourceKind::Text);
        if ($found !== null) {
            $data = $this->readSource($found);
            if ($data !== null) {
                $e->parseSourceCodeFile($data, $found[0]);
            }
        }

        ++$e->sourceRecursionsLeft;

        return self::ENSURE_EOS;
    }

    /**
     * Parse symbol name and return whether symbol has a defined value.
     *
     * @phpstan-impure
     */
    private function checkIfdefCondition(): bool
    {
        $e = $this->e;
        $in = $e->in;
        $in->skipSpace();
        if ($in->readScopeAndSymbolName($scope)) {
            return false;
        }

        $symbol = $e->sym->lookup($scope);
        if (!$symbol instanceof \AcmePhp\Internal\Symbol) {
            return false;
        }

        $symbol->hasBeenRead = true;
        if (!$symbol->object instanceof \AcmePhp\Internal\Value\Value) {
            $e->bug('ObjectHasNullType');
        }

        return $symbol->object->isDefined();
    }

    private const IF_IF = 0;
    private const IF_IFDEF = 1;
    private const IF_IFNDEF = 2;
    private const IF_ELSE = 3;

    private function ifElse(int $mode): int
    {
        $e = $this->e;
        $in = $e->in;
        $skipTheRest = false;
        for (;;) {
            $conditionMet = true;
            switch ($mode) {
                case self::IF_IF:
                    if ($skipTheRest) {
                        $in->readStatement(Input::SOB);
                    } else {
                        $result = $e->alu->definedInt2();
                        if ($result === null) {
                            return self::SKIP_REMAINDER;
                        }

                        $conditionMet = $result !== 0;
                    }

                    if ($in->gb !== Input::SOB) {
                        $e->throwSeriousError(Engine::NO_LEFT_BRACE);

                        return self::SKIP_REMAINDER;
                    }

                    break;
                case self::IF_IFDEF:
                    $conditionMet = $this->checkIfdefCondition();

                    break;
                case self::IF_IFNDEF:
                    $conditionMet = !$this->checkIfdefCondition();

                    break;
            }

            $in->skipSpace();
            if ($conditionMet && !$skipTheRest) {
                $skipTheRest = true;
                if ($in->gb === Input::SOB) {
                    if ($e->parseUntilEobOrEof()) {
                        return self::SKIP_REMAINDER;
                    }

                    if ($in->gb !== Input::EOB) {
                        $e->throwSeriousError(Engine::NO_RIGHT_BRACE);

                        return self::SKIP_REMAINDER;
                    }
                } else {
                    return self::PARSE_REMAINDER;
                }
            } elseif ($in->gb === Input::SOB) {
                if ($in->blockSkip()) {
                    return self::SKIP_REMAINDER;
                }
            } else {
                return self::SKIP_REMAINDER;
            }

            // now gb = '}'
            $in->nextAndSkipSpace();
            if ($mode === self::IF_ELSE) {
                if ($in->gb !== Input::EOS) {
                    $e->throwError('Expected end-of-statement after ELSE block.');
                }

                return self::SKIP_REMAINDER;
            }

            if ($in->gb === Input::EOS) {
                return self::AT_EOS_ANYWAY;
            }

            if ($in->readAndLowerKeyword() === 0) {
                return self::SKIP_REMAINDER;
            }

            if ($e->dyna === 'elif' || $e->dyna === 'elseif') {
                $mode = self::IF_IF;

                continue;
            }

            if ($e->dyna !== 'else') {
                $e->throwError("Expected end-of-statement or ELIF/ELSE keyword after '}'.");

                return self::SKIP_REMAINDER;
            }

            $in->skipSpace();
            if ($in->gb === Input::SOB) {
                $mode = self::IF_ELSE;

                continue;
            }

            $keyword = $in->readAndLowerKeywordString();
            if ($keyword === '') {
                return self::SKIP_REMAINDER;
            }

            switch ($keyword) {
                case 'if':
                    $mode = self::IF_IF;

                    break;
                case 'ifdef':
                    $mode = self::IF_IFDEF;

                    break;
                case 'ifndef':
                    $mode = self::IF_IFNDEF;

                    break;
                default:
                    $e->throwError("Expected '{' or IF/IFDEF/IFNDEF keyword after ELSE keyword.");

                    return self::SKIP_REMAINDER;
            }
        }
    }

    private function poIf(): int
    {
        return $this->ifElse(self::IF_IF);
    }

    private function poIfdef(): int
    {
        return $this->ifElse(self::IF_IFDEF);
    }

    private function poIfndef(): int
    {
        return $this->ifElse(self::IF_IFNDEF);
    }

    // loops (flow.c)

    private function parseRamBlock(Block $block): void
    {
        $e = $this->e;
        $e->in->setRam($block->line, $block->body);
        if (!$e->parseUntilEobOrEof() && $e->in->gb !== Input::EOB) {
            $e->bug('IllegalBlockTerminator');
        }
    }

    /**
     * Handle break/continue/return/serious errors in loops.
     * Returns whether to leave the loop.
     *
     * @phpstan-impure
     */
    private function checkLoopShortcuts(): bool
    {
        $e = $this->e;
        switch ($e->shortcut) {
            case Engine::SHORTCUT_NONE:
                return false;
            case Engine::SHORTCUT_GIVEUP:
            case Engine::SHORTCUT_RETURN:
                return true;
            case Engine::SHORTCUT_BREAK:
                $e->setShortcut(Engine::SHORTCUT_NONE);

                return true;
            case Engine::SHORTCUT_CONT:
                $e->setShortcut(Engine::SHORTCUT_NONE);

                return false;
        }

        $e->bug('IllegalShortcut2');
    }

    private function poFor(): int
    {
        $e = $this->e;
        $in = $e->in;
        $in->skipSpace();
        if ($in->readScopeAndSymbolName($scope)) {
            return self::SKIP_REMAINDER;
        }

        $forceBit = $e->getForceBit();
        $symbol = $e->sym->find($scope);
        $iterable = null;
        $first = 0;
        $increment = 1;
        $addrRefs = 0;
        $newAlgorithm = false;
        if ($in->acceptComma()) {
            $start = $e->alu->definedInt1();
            if (!$start instanceof \AcmePhp\Internal\Value\Num) {
                return self::SKIP_REMAINDER;
            }

            $addrRefs = $start->refs;
            if ($in->acceptComma()) {
                $newAlgorithm = true;
                if ($e->dialect < Engine::V0_94_12) {
                    $e->throwFinalpassWarning('Found new "!for" syntax.');
                }

                $first = $start->intVal();
                $end = $e->alu->definedInt1();
                if (!$end instanceof \AcmePhp\Internal\Value\Num) {
                    return self::SKIP_REMAINDER;
                }

                if ($e->warnOnTypeMismatch && $end->refs !== $addrRefs) {
                    $e->throwFinalpassWarning("Wrong type for loop's END value - must match type of START value.");
                }

                if ($first <= $end->intVal()) {
                    $iterations = 1 + $end->intVal() - $first;
                } else {
                    $iterations = 1 + $first - $end->intVal();
                    $increment = -1;
                }
            } else {
                if ($e->dialect >= Engine::V0_94_12) {
                    $e->throwFinalpassWarning('Found old "!for" syntax.');
                }

                if ($start->intVal() < 0) {
                    $e->throwSeriousError('Loop count is negative.');

                    return self::SKIP_REMAINDER;
                }

                $first = 1;
                $iterations = $start->intVal();
            }
        } else {
            if ($in->gb !== 0x69 && $in->gb !== 0x49) {
                $e->throwError(self::WANT_IN_OR_COMMA);

                return self::SKIP_REMAINDER;
            }

            $in->readAndLowerKeyword();
            if ($e->dyna !== 'in') {
                $e->throwError(self::WANT_IN_OR_COMMA);

                return self::SKIP_REMAINDER;
            }

            if ($forceBit !== 0) {
                $e->throwError('Force bits can only be given to counters, not when iterating over string/list contents.');
            }

            $iterable = $e->alu->anyResult();
            if (!$iterable instanceof \AcmePhp\Internal\Value\Value) {
                return self::SKIP_REMAINDER;
            }

            if ($iterable instanceof \AcmePhp\Internal\Value\Lst) {
                $iterations = count($iterable->items);
            } elseif ($iterable instanceof \AcmePhp\Internal\Value\Str) {
                $iterations = strlen($iterable->bytes);
            } else {
                $e->throwError('Given object is not iterable.');
                $iterations = 0;
            }
        }

        if ($in->gb !== Input::SOB) {
            $e->throwSeriousError(Engine::NO_LEFT_BRACE);

            return self::SKIP_REMAINDER;
        }

        $block = $in->blockGetCopy();
        if (!$block instanceof \AcmePhp\Internal\Block) {
            return self::SKIP_REMAINDER;
        }

        // flow_forloop()
        $saved = $in->newRam();
        $in->setRam($block->line, '');
        $breakContBuffer = $e->allowBreakCont;
        $e->allowBreakCont = true;
        if (!$iterable instanceof \AcmePhp\Internal\Value\Value) {
            $this->countingFor($symbol, $forceBit, $addrRefs, $first, $increment, $iterations, $newAlgorithm, $block);
        } else {
            $this->iteratingFor($symbol, $iterable, $iterations, $block);
        }

        $e->allowBreakCont = $breakContBuffer;
        $in->back($saved);
        $in->getByte();	// gb was '}'

        return self::ENSURE_EOS;
    }

    private function countingFor(Symbol $symbol, int $forceBit, int $addrRefs, int $first, int $increment, int $iterations, bool $newAlgorithm, Block $block): void
    {
        $e = $this->e;
        $e->sym->setObject($symbol, Num::int(0, 0, $addrRefs), Engine::POWER_CHANGE_VALUE);
        if ($forceBit !== 0) {
            $e->sym->setForceBit($symbol, $forceBit);
        }

        $loopVar = $symbol->object;
        assert($loopVar instanceof Num);
        $symbol->hasBeenRead = true;
        $counter = $first;
        while ($iterations !== 0) {
            $symbol->object = $loopVar->with(null, null, $counter);
            $this->parseRamBlock($block);
            $counter = Int32::add($counter, $increment);
            $iterations = Int32::sub($iterations, 1);
            if ($this->checkLoopShortcuts()) {
                break;
            }
        }

        if ($newAlgorithm) {
            $symbol->object = $loopVar->with(null, null, $counter);
        }
    }

    private function iteratingFor(Symbol $symbol, \AcmePhp\Internal\Value\Value $iterable, int $iterations, Block $block): void
    {
        $e = $this->e;
        $index = 0;
        while ($iterations !== 0) {
            if ($iterable instanceof \AcmePhp\Internal\Value\Lst) {
                $item = $iterable->items[$index];
            } else {
                assert($iterable instanceof \AcmePhp\Internal\Value\Str);
                $item = Num::int($e->out->encodeChar(ord($iterable->bytes[$index])));
            }

            ++$index;
            $e->sym->setObject($symbol, $item, Engine::POWER_CHANGE_VALUE | Engine::POWER_CHANGE_OBJTYPE);
            $this->parseRamBlock($block);
            --$iterations;
            if ($this->checkLoopShortcuts()) {
                break;
            }
        }
    }

    /**
     * Read a loop condition ("while ..." / "until ..."); returns
     * [line, body or null, invert].
     *
     * @return array{int, string|null, bool}
     *
     * @phpstan-impure
     */
    private function storeDoLoopCondition(int $terminator): array
    {
        $e = $this->e;
        $in = $e->in;
        $line = $in->cur->line;
        if ($in->gb === $terminator) {
            return [$line, null, false];
        }

        $invert = false;
        if ($in->readAndLowerKeyword() !== 0) {
            if ($e->dyna === 'until') {
                $invert = true;
            } elseif ($e->dyna !== 'while') {
                $e->throwError('Expected WHILE or UNTIL keyword, or an empty loop condition.');

                return [$line, null, false];
            }

            $in->readStatement($terminator);

            return [$line, $e->dyna, $invert];
        }

        return [$line, null, false];
    }

    /**
     * @param array{int, string|null, bool} $condition
     *
     * @phpstan-impure
     */
    private function checkCondition(array $condition): bool
    {
        $e = $this->e;
        [$line, $body, $invert] = $condition;
        if ($body === null) {
            return true;
        }

        $e->in->setRam($line, $body);
        $e->in->getByte();
        $result = $e->alu->definedInt2();
        if ($result === null) {
            return false;
        }

        if ($e->in->gb !== Input::EOS) {
            $e->throwSeriousError('Unexpected char when evaluating loop condition.');

            return false;
        }

        return $invert ? $result === 0 : $result !== 0;
    }

    /**
     * @param array{int, string|null, bool} $head
     * @param array{int, string|null, bool} $tail
     */
    private function doWhile(array $head, Block $block, array $tail): void
    {
        $e = $this->e;
        $saved = $e->in->newRam();
        $breakContBuffer = $e->allowBreakCont;
        $e->allowBreakCont = true;
        for (;;) {
            if (!$this->checkCondition($head)) {
                break;
            }

            $this->parseRamBlock($block);
            if ($this->checkLoopShortcuts()) {
                break;
            }

            if (!$this->checkCondition($tail)) {
                break;
            }
        }

        $e->allowBreakCont = $breakContBuffer;
        $e->in->back($saved);
    }

    private function poDo(): int
    {
        $e = $this->e;
        $in = $e->in;
        $in->skipSpace();
        $head = $this->storeDoLoopCondition(Input::SOB);
        if ($in->gb !== Input::SOB) {
            $e->throwSeriousError(Engine::NO_LEFT_BRACE);

            return self::SKIP_REMAINDER;
        }

        $block = $in->blockGetCopy();
        if (!$block instanceof \AcmePhp\Internal\Block) {
            return self::SKIP_REMAINDER;
        }

        $in->nextAndSkipSpace();
        $tail = $this->storeDoLoopCondition(Input::EOS);
        $this->doWhile($head, $block, $tail);

        return self::AT_EOS_ANYWAY;
    }

    private function poWhile(): int
    {
        $e = $this->e;
        $in = $e->in;
        $in->skipSpace();
        $line = $in->cur->line;
        $in->readStatement(Input::SOB);
        $head = [$line, $e->dyna, false];
        if ($in->gb !== Input::SOB) {
            $e->throwSeriousError(Engine::NO_LEFT_BRACE);

            return self::SKIP_REMAINDER;
        }

        $block = $in->blockGetCopy();
        if (!$block instanceof \AcmePhp\Internal\Block) {
            return self::SKIP_REMAINDER;
        }

        $this->doWhile($head, $block, [0, null, false]);
        $in->getByte();

        return self::ENSURE_EOS;
    }

    private function poMacro(): int
    {
        $e = $this->e;
        $in = $e->in;
        if ($e->passNumber === Engine::PASS_FIRST) {
            if ($e->macros->parseDefinition()) {
                return self::SKIP_REMAINDER;
            }
        } else {
            while ($in->gb !== Input::SOB) {
                $in->getByte();
            }

            if ($in->blockSkip()) {
                $e->bug('Pass2Macro');
            }
        }

        $in->getByte();

        return self::ENSURE_EOS;
    }

    private function poAddress(): int
    {
        $e = $this->e;
        $buffer = $e->changeAddrBlockFlag(true);
        if ($e->parseOptionalBlock()) {
            $e->changeAddrBlockFlag($buffer);

            return self::ENSURE_EOS;
        }

        $e->changeAddrBlockFlag($buffer);
        $e->setAddrPrefix();

        return self::PARSE_REMAINDER;
    }

    private function poNowarn(): int
    {
        $e = $this->e;
        $buffer = $e->changeNowarnBlockFlag(true);
        if ($e->parseOptionalBlock()) {
            $e->changeNowarnBlockFlag($buffer);

            return self::ENSURE_EOS;
        }

        $e->changeNowarnBlockFlag($buffer);
        $e->setNowarnPrefix();

        return self::PARSE_REMAINDER;
    }

    private function poBreak(): int
    {
        if ($this->e->allowBreakCont) {
            $this->e->setShortcut(Engine::SHORTCUT_BREAK);
        } else {
            $this->e->throwError('!break not within a loop.');
        }

        return self::ENSURE_EOS;
    }

    private function poContinue(): int
    {
        if ($this->e->allowBreakCont) {
            $this->e->setShortcut(Engine::SHORTCUT_CONT);
        } else {
            $this->e->throwError('!continue not within a loop.');
        }

        return self::ENSURE_EOS;
    }

    private function poReturn(): int
    {
        if ($this->e->allowReturn) {
            $this->e->setShortcut(Engine::SHORTCUT_RETURN);
        } else {
            $this->e->throwError('!return not within a macro.');
        }

        return self::ENSURE_EOS;
    }

    private function throwSrcString(int $level, string $prefix): int
    {
        $e = $this->e;
        $in = $e->in;
        $message = $prefix;
        if ($e->dialect >= Engine::V0_97) {
            do {
                $object = $e->alu->anyResult();
                if (!$object instanceof \AcmePhp\Internal\Value\Value) {
                    return self::SKIP_REMAINDER;
                }

                $message .= Alu::printValue($object);
            } while ($in->acceptComma());
        } else {
            do {
                if ($in->gb === 0x22) {
                    if ($in->readStringLiteral(0x22)) {
                        break;
                    }

                    $message .= Input::cString($e->dyna);
                } else {
                    $object = $e->alu->anyResult();
                    if (!$object instanceof \AcmePhp\Internal\Value\Value) {
                        return self::SKIP_REMAINDER;
                    }

                    $message .= Alu::printValue($object);
                }
            } while ($in->acceptComma());
        }

        $e->throwMessage($level, $message);

        return self::ENSURE_EOS;
    }

    private function poDebug(): int
    {
        $e = $this->e;
        $level = $e->alu->definedInt2();
        if ($level === null) {
            return self::SKIP_REMAINDER;
        }

        if (!$e->in->expect(0x2C)) {
            return self::SKIP_REMAINDER;
        }

        if ($level > $e->debugLevel) {
            return self::SKIP_REMAINDER;
        }

        return $this->throwSrcString($level, '!debug: ');
    }

    private function poInfo(): int
    {
        return $this->throwSrcString(Engine::LEVEL_INFO, '!info: ');
    }

    private function poWarn(): int
    {
        return $this->throwSrcString(Engine::LEVEL_WARNING, '!warn: ');
    }

    private function poError(): int
    {
        return $this->throwSrcString(Engine::LEVEL_ERROR, '!error: ');
    }

    private function poSerious(): int
    {
        $this->throwSrcString(Engine::LEVEL_SERIOUS, '!serious: ');

        return self::AT_EOS_ANYWAY;
    }

    private function poEndoffile(): int
    {
        $this->e->in->ensureEos();
        $this->e->in->forceEof();

        return self::AT_EOS_ANYWAY;
    }

    /**
     * "*= EXPRESSION" sets the program counter. Now gb = '*'.
     */
    public function setPc(): void
    {
        $e = $this->e;
        $in = $e->in;
        $in->nextAndSkipSpace();
        if (!$in->expect(0x3D)) {
            $in->skipRemainder();

            return;
        }

        $newPc = $e->alu->definedInt2();
        if ($newPc === null) {
            $in->skipRemainder();

            return;
        }

        $segmentFlags = 0;
        $doOutfilestart = false;
        while ($in->acceptComma()) {
            if ($in->readAndLowerKeyword() === 0) {
                $in->skipRemainder();

                return;
            }

            switch ($e->dyna) {
                case 'overlay':
                    $segmentFlags |= OutputBuffer::SEGMENT_FLAG_OVERLAY;

                    break;
                case 'invisible':
                    $segmentFlags |= OutputBuffer::SEGMENT_FLAG_INVISIBLE;

                    break;
                case 'outfilestart':
                    $doOutfilestart = true;

                    break;
                default:
                    $e->throwError('Unknown "*=" segment modifier.');
                    $in->skipRemainder();

                    return;
            }
        }

        if ($e->out->pseudoPcIsActive()) {
            if ($e->dialect >= Engine::V0_94_8) {
                // setting pc does not disable pseudopc
            } elseif ($e->dialect >= Engine::V0_93) {
                $e->throwWarning('Offset assembly still active at end of segment.');
                $this->endAllPseudoPc();
            } else {
                $e->throwWarning('Offset assembly still active at end of segment. Switched it off.');
                $this->endAllPseudoPc();
            }
        }

        if ($newPc < 0) {
            $e->throwError('Program counter cannot be negative.');
            $newPc = $e->cpu->dummyPc;
            $segmentFlags |= OutputBuffer::SEGMENT_FLAG_OVERLAY;
        }

        $e->out->programCounterSet($newPc, $segmentFlags);
        if ($doOutfilestart) {
            $this->poOutfilestart();
        }

        $in->ensureEos();
    }
}
