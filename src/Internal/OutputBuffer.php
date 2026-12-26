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

/**
 * Port of output.c (output buffer, segments, program counter, offset
 * assembly) and encoding.c.
 *
 * @internal
 */
final class OutputBuffer
{
    /**
     * @readonly
     */
    private Engine $e;
    public const SEGMENT_FLAG_OVERLAY = 1;
    public const SEGMENT_FLAG_INVISIBLE = 2;

    public const ENCODER_RAW = 0;
    public const ENCODER_PET = 1;
    public const ENCODER_SCR = 2;
    public const ENCODER_FILE = 3;

    private ?string $buffer = null;

    private int $writeIdx = Engine::NO_VALUE;

    private int $lowestWritten = Engine::OUTBUF_MAXSIZE;

    private int $highestWritten = -1;

    private int $segmentStart = Engine::NO_VALUE;

    private int $segmentLimit = Engine::OUTBUF_MAXSIZE;

    private int $segmentFlags = 0;

    /** @var list<array{int, int}> sorted by start, then length */
    private array $segments = [];

    private int $xor = 0;

    private int $neededBufsize = Engine::NO_VALUE;

    private bool $enabled = false;

    private int $programCounter = Engine::NO_VALUE;

    private int $statementSize = 0;

    /**
     * @readonly
     */
    private PseudoPc $outermostPseudoPc;

    private PseudoPc $pseudoPc;

    public int $encoder = self::ENCODER_RAW;

    /** encoding table loaded from file (256 bytes) */
    public string $loadedTable;

    public function __construct(
        Engine $e
    ) {
        $this->e = $e;
        $this->outermostPseudoPc = new PseudoPc(null, 0);
        $this->pseudoPc = $this->outermostPseudoPc;
        $this->loadedTable = str_repeat("\0", 256);
    }

    private function segmentProblem(string $message): void
    {
        if ($this->e->strictSegments) {
            $this->e->countOrThrowValueError($message);
        } else {
            $this->e->throwFinalpassWarning($message);
        }
    }

    private function segmentListAdd(int $start, int $length): void
    {
        $position = 0;
        foreach ($this->segments as $position => [$segmentStart, $segmentLength]) {
            if (!($segmentStart < $start) && ($segmentStart !== $start || !($segmentLength < $length))) {
                array_splice($this->segments, $position, 0, [[$start, $length]]);

                return;
            }
        }

        $this->segments[] = [$start, $length];
    }

    private function segmentListCheck(int $newPc): void
    {
        foreach ($this->segments as [$start, $length]) {
            if ($start > $newPc) {
                return;
            }

            if ($start + $length > $newPc) {
                $this->segmentProblem('Segment starts inside another one, overwriting it.');

                return;
            }
        }
    }

    private function segmentListFindLimit(int $newPc): int
    {
        foreach ($this->segments as [$start]) {
            if ($start > $newPc) {
                return $start;
            }
        }

        return Engine::OUTBUF_MAXSIZE;
    }

    private function breachedLimit(int $offendingOffset): void
    {
        if ($offendingOffset >= Engine::OUTBUF_MAXSIZE) {
            $this->e->throwSeriousError('Reached memory limit.');

            return;
        }

        $this->segmentProblem('Segment reached another one, overwriting it.');
        $this->segmentLimit = $this->segmentListFindLimit($offendingOffset);
    }

    /**
     * Send low byte to output buffer ("output_byte").
     */
    public function byte(int $byte): void
    {
        if (!$this->enabled) {
            $this->complainAndUseDummyPc();
        }

        if ($this->writeIdx >= $this->segmentLimit) {
            $this->breachedLimit($this->writeIdx);
        }

        if ($this->writeIdx < $this->lowestWritten) {
            $this->lowestWritten = $this->writeIdx;
        }

        if ($this->writeIdx > $this->highestWritten) {
            $this->highestWritten = $this->writeIdx;
        }

        if ($this->e->report->open) {
            $this->e->report->binary($byte & 0xFF, $this->writeIdx);
        }

        if ($this->buffer !== null) {
            if ($this->writeIdx >= $this->neededBufsize) {
                $this->e->throwSeriousError('Output buffer overrun.');
                $this->e->giveUp();
            }

            if ($this->writeIdx >= 0) {
                $this->buffer[$this->writeIdx] = chr(($byte & 0xFF) ^ $this->xor);
            }
        }

        ++$this->writeIdx;
        ++$this->statementSize;
    }

    private function complainAndUseDummyPc(): void
    {
        $this->e->throwError('Program counter undefined.');
        $this->programCounterSet($this->e->cpu->dummyPc, 0);
    }

    private function pcNotSet(): bool
    {
        return $this->programCounter === Engine::NO_VALUE;
    }

    /**
     * Skip bytes without starting a new segment ("!skip").
     */
    public function skip(int $size): void
    {
        if ($size < 1) {
            return;
        }

        if ($this->pcNotSet()) {
            $this->complainAndUseDummyPc();
        }

        $this->writeIdx += $size;
        $this->statementSize += $size;
    }

    /** @phpstan-impure */
    public function writeIndex(): int
    {
        if ($this->pcNotSet()) {
            $this->complainAndUseDummyPc();
        }

        return $this->writeIdx;
    }

    /** @phpstan-impure */
    public function programCounterAsNumber(): Num
    {
        if ($this->pcNotSet()) {
            $this->complainAndUseDummyPc();
        }

        return Num::int($this->programCounter, 0, 1);
    }

    /** @phpstan-impure */
    public function programCounterValue(): int
    {
        return $this->programCounterAsNumber()->intVal();
    }

    public function init(): void
    {
        $this->segments = [];
        $this->neededBufsize = Engine::NO_VALUE;
    }

    public function passInit(): void
    {
        if ($this->e->generateOutput) {
            if ($this->neededBufsize === Engine::NO_VALUE) {
                $this->e->bug('OutbufNoSize');
            }

            if ($this->neededBufsize > Engine::OUTBUF_MAXSIZE) {
                $this->e->throwSeriousError('Output buffer size exceeds maximum.');
                $this->e->giveUp();
            }

            $this->buffer = str_repeat(chr($this->e->confInitmem() & 0xFF), $this->neededBufsize);
        } else {
            $this->buffer = null;
        }

        $this->writeIdx = Engine::NO_VALUE;
        $this->lowestWritten = Engine::OUTBUF_MAXSIZE;
        $this->highestWritten = -1;
        $this->segmentStart = Engine::NO_VALUE;
        $this->segmentLimit = Engine::OUTBUF_MAXSIZE;
        $this->segmentFlags = 0;
        $this->segments = [];
        $this->xor = 0;
        $this->enabled = false;
        $this->programCounter = Engine::NO_VALUE;
        $this->statementSize = 0;
        $this->pseudoPc = $this->outermostPseudoPc;
    }

    private function endSegment(): void
    {
        if ($this->segmentStart === Engine::NO_VALUE || ($this->segmentFlags & self::SEGMENT_FLAG_INVISIBLE) !== 0) {
            return;
        }

        $amount = $this->writeIdx - $this->segmentStart;
        if ($amount === 0) {
            return;
        }

        $this->segmentListAdd($this->segmentStart, $amount);
    }

    public function endOfPass(): void
    {
        $this->endSegment();
        $bufsize = $this->highestWritten >= $this->lowestWritten ? $this->highestWritten + 1 : 0;
        $artificialLimit = $this->e->confOutfileLimit();
        if ($artificialLimit !== Engine::NO_VALUE && $artificialLimit > $bufsize) {
            $bufsize = $artificialLimit;
        }

        if ($this->e->passNumber !== Engine::PASS_FIRST && $this->neededBufsize !== $bufsize) {
            ++$this->e->symbolChanges;
        }

        $this->neededBufsize = $bufsize;
    }

    private function startSegment(int $addressChange, int $segmentFlags): void
    {
        $this->endSegment();
        $this->writeIdx += $addressChange;
        if ($this->writeIdx < 0) {
            $this->e->throwSeriousError('Tried to write to negative address.');

            return;
        }

        if ($this->writeIdx >= Engine::OUTBUF_MAXSIZE) {
            $this->e->throwSeriousError('Reached memory limit.');

            return;
        }

        $this->segmentStart = $this->writeIdx;
        $this->segmentFlags = $segmentFlags;
        $this->enabled = true;
        if (($segmentFlags & self::SEGMENT_FLAG_OVERLAY) === 0) {
            $this->segmentListCheck($this->segmentStart);
        }

        $this->segmentLimit = $this->segmentListFindLimit($this->segmentStart);
    }

    public function getXor(): int
    {
        return $this->xor;
    }

    public function setXor(int $xor): void
    {
        $this->xor = $xor & 0xFF;
    }

    /**
     * Set program counter to defined value, starting a new segment.
     */
    public function programCounterSet(int $newPc, int $segmentFlags): void
    {
        $change = $newPc - $this->programCounter;
        $this->programCounter = $newPc;
        $this->startSegment($change, $segmentFlags);
    }

    public function statementSize(): int
    {
        return $this->statementSize;
    }

    public function endStatement(): void
    {
        $this->programCounter += $this->statementSize;
        $this->statementSize = 0;
    }

    /**
     * @return array{string, int} body and load address
     */
    public function getResult(): array
    {
        if ($this->buffer === null) {
            $this->e->bug('OutbufNone');
        }

        $start = $this->e->confOutfileStart();
        if ($start === Engine::NO_VALUE) {
            $start = $this->lowestWritten;
        }

        $limit = $this->e->confOutfileLimit();
        if ($limit === Engine::NO_VALUE) {
            $limit = $this->highestWritten + 1;
        }

        if ($limit <= $start) {
            return ['', 0];
        }

        return [(string) substr($this->buffer, $start, $limit - $start), $start];
    }

    // pseudopc stuff

    public function pseudoPcStart(int $newPc): void
    {
        if ($this->pcNotSet()) {
            $this->complainAndUseDummyPc();
        }

        $this->pseudoPc = new PseudoPc($this->pseudoPc, $newPc - $this->programCounter);
        $this->programCounter = $newPc;
    }

    public function pseudoPcEnd(): void
    {
        $this->programCounter -= $this->pseudoPc->offset;
        $outer = $this->pseudoPc->outer;
        if (!$outer instanceof \AcmePhp\Internal\PseudoPc) {
            $this->e->bug('PseudoPCContext');
        }

        $this->pseudoPc = $outer;
    }

    /**
     * Un-pseudopc a value by given number of levels.
     */
    public function unpseudo(Num $target, ?PseudoPc $context, int $levels): Num
    {
        if ($target->ntype === Num::UNDEFINED) {
            return $target;
        }

        if ($target->ntype === Num::FLOAT) {
            $this->e->throwError("Un-pseudopc operator '&' does not work on floats.");

            return $target;
        }

        if (!$context instanceof PseudoPc) {
            $this->e->throwError("Un-pseudopc operator '&' only works on addresses.");

            return $target;
        }

        $value = $target->intVal();
        while ($levels-- > 0) {
            if ($context === $this->outermostPseudoPc || !$context instanceof PseudoPc) {
                $this->e->throwError("Un-pseudopc operator '&' has no !pseudopc context.");

                break;
            }

            $value = Int32::sub($value, $context->offset);
            $context = $context->outer;
        }

        return $target->with(null, null, $value);
    }

    public function pseudoPcContext(): PseudoPc
    {
        return $this->pseudoPc;
    }

    public function pseudoPcIsActive(): bool
    {
        return $this->pseudoPc !== $this->outermostPseudoPc;
    }

    // encoding

    public function encodingPassInit(): void
    {
        $this->encoder = self::ENCODER_RAW;
    }

    public function encodeChar(int $byte): int
    {
        $byte &= 0xFF;
        switch ($this->encoder) {
            case self::ENCODER_PET:
                if ($byte >= 0x41 && $byte <= 0x5A) {
                    return $byte | 0x80;
                }

                if ($byte >= 0x61 && $byte <= 0x7A) {
                    return $byte - 32;
                }

                return $byte;
            case self::ENCODER_SCR:
                if ($byte >= 0x61 && $byte <= 0x7A) {
                    return $byte - 96;
                }

                if ($byte >= 0x5B && $byte <= 0x5F) {
                    return $byte - 64;
                }

                if ($byte === 0x60) {
                    return 64;
                }

                if ($byte === 0x40) {
                    return 0;
                }

                return $byte;
            case self::ENCODER_FILE:
                return ord($this->loadedTable[$byte]);
            default:
                return $byte;
        }
    }
}
