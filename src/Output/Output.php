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

namespace AcmePhp\Output;

use AcmePhp\Exception\OutputException;

/**
 * One generated artifact (binary, symbol list, ...), which can be returned
 * as a string, written to a file or stream, or sent to the output buffer.
 */
final class Output
{
    /**
     * @readonly
     */
    private string $contents;
    public function __construct(string $contents)
    {
        $this->contents = $contents;
    }

    public function toString(): string
    {
        return $this->contents;
    }

    public function __toString(): string
    {
        return $this->contents;
    }

    public function length(): int
    {
        return strlen($this->contents);
    }

    /**
     * Write to a file path (created or truncated) or to an open, writable stream.
     *
     * @param mixed $target
     *
     * @throws OutputException
     */
    public function writeTo($target): void
    {
        if (is_string($target)) {
            $this->writeToPath($target);

            return;
        }

        if (!is_resource($target) || get_resource_type($target) !== 'stream') {
            throw new OutputException('Output target must be a file path or an open stream resource.');
        }

        $this->writeToStream($target);
    }

    /**
     * Send the contents to PHP's output buffer (like echo).
     */
    public function output(): void
    {
        echo $this->contents;
    }

    private function writeToPath(string $path): void
    {
        if ($path === '') {
            throw new OutputException('Output path must not be empty.');
        }

        if (@file_put_contents($path, $this->contents) !== strlen($this->contents)) {
            throw new OutputException(sprintf('Cannot write output file "%s".', $path));
        }
    }

    /**
     * @param mixed $stream
     */
    private function writeToStream($stream): void
    {
        $remaining = $this->contents;
        while ($remaining !== '') {
            $written = @fwrite($stream, $remaining);
            if ($written === false || $written === 0) {
                throw new OutputException('Cannot write to output stream.');
            }

            $remaining = (string) substr($remaining, $written);
        }
    }
}
