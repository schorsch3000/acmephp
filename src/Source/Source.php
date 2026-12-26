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

use AcmePhp\Exception\SourceException;

/**
 * One input for the assembler: source code or binary data.
 *
 * ACME itself does not distinguish text from binary files; any source can be
 * used by "!source" as well as by "!binary". The factory methods only document
 * the intent.
 *
 * Contents are read lazily, exactly once, and then kept in memory. This makes
 * multipass assembly work with non-seekable streams and lets the same Source
 * be reused for further assembler runs.
 */
final class Source
{
    /**
     * @readonly
     */
    private string $origin;
    private ?string $contents = null;
    /**
     * @readonly
     */
    private ?string $path = null;
    /**
     * @var resource|null
     * @readonly
     */
    private $handle = null;
    /**
     * @param mixed $handle
     */
    private function __construct(string $origin, ?string $contents = null, ?string $path = null, $handle = null)
    {
        $this->origin = $origin;
        $this->contents = $contents;
        $this->path = $path;
        $this->handle = $handle;
    }

    /**
     * Assembler source code given as a string.
     */
    public static function text(string $code): self
    {
        return new self(SourceOrigin::Text, $code);
    }

    /**
     * Binary data given as a string.
     */
    public static function binary(string $bytes): self
    {
        return new self(SourceOrigin::Binary, $bytes);
    }

    /**
     * A file on disk. It is opened only when the assembler first needs it.
     */
    public static function path(string $path): self
    {
        if ($path === '') {
            throw new SourceException('Source path must not be empty.');
        }

        return new self(SourceOrigin::Path, null, $path);
    }

    /**
     * An open, readable stream. It is read from its current position to EOF
     * when the assembler first needs it. The handle is not closed.
     *
     * @param mixed $handle
     */
    public static function handle($handle): self
    {
        if (!is_resource($handle) || get_resource_type($handle) !== 'stream') {
            throw new SourceException('Source handle must be an open stream resource.');
        }

        return new self(SourceOrigin::Handle, null, null, $handle);
    }

    public function origin(): string
    {
        return $this->origin;
    }

    /**
     * Human readable description, used in diagnostics.
     */
    public function describe(): string
    {
        switch ($this->origin) {
            case SourceOrigin::Path:
                return 'file "' . $this->path . '"';
            case SourceOrigin::Handle:
                return 'stream';
            case SourceOrigin::Text:
                return 'text';
            case SourceOrigin::Binary:
                return 'binary data';
        }
    }

    /**
     * @throws SourceException if a path or stream cannot be read
     */
    public function contents(): string
    {
        return $this->contents ??= $this->load();
    }

    private function load(): string
    {
        if ($this->path !== null) {
            return $this->loadPath($this->path);
        }

        return $this->loadHandle();
    }

    private function loadPath(string $path): string
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new SourceException(sprintf('Cannot read source file "%s".', $path));
        }

        $data = @file_get_contents($path);
        if ($data === false) {
            throw new SourceException(sprintf('Cannot read source file "%s".', $path));
        }

        return $data;
    }

    private function loadHandle(): string
    {
        $handle = $this->handle;
        if (!is_resource($handle)) {
            throw new SourceException('Source stream has been closed before it was read.');
        }

        $data = @stream_get_contents($handle);
        if ($data === false) {
            throw new SourceException('Cannot read source stream.');
        }

        return $data;
    }
}
