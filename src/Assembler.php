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

namespace AcmePhp;

use AcmePhp\Exception\ConfigurationException;
use AcmePhp\Exception\SourceException;
use AcmePhp\Internal\Engine;
use AcmePhp\Internal\Int32;
use AcmePhp\Output\Output;
use AcmePhp\Source\Source;
use AcmePhp\Source\SourceKind;
use AcmePhp\Source\SourceRegistry;
use AcmePhp\Source\SourceResolver;

/**
 * Configures and runs the assembler.
 *
 * The assembler never touches the filesystem on its own: every input must be
 * registered with addSource()/addLibrarySource() or be supplied by a
 * SourceResolver. Each call to assemble() is independent; the configuration
 * can be reused.
 */
final class Assembler
{
    private const SYMBOL_PATTERN = '/^[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*$/';

    /** @var array<string, Source> */
    private array $sources = [];

    /** @var array<string, Source> */
    private array $librarySources = [];

    /** @var list<SourceResolver> */
    private array $resolvers = [];

    /** @var list<string> */
    private array $entries = [];

    /** @var array<string, int|float|string> */
    private array $variables = [];

    private Cpu $cpu = Cpu::Mos6502;

    private ?OutputFormat $outputFormat = null;

    private ?int $initialPc = null;

    private ?int $initMem = null;

    private ?int $outputStart = null;

    private ?int $outputEnd = null;

    private int $maxErrors = 10;

    private int $maxDepth = 64;

    private bool $symbolList = false;

    private bool $viceLabels = false;

    private bool $report = false;

    private bool $strict = false;

    private bool $strictSegments = false;

    private bool $ignoreZeroes = false;

    private bool $fullStop = false;

    private ?string $dialect = null;

    private bool $testFeatures = false;

    private bool $warnLabelIndent = true;

    private bool $warnBinaryLength = true;

    private bool $warnTypeMismatch = false;

    private int $debugLevel = 1;

    /** @var list<string> */
    private array $includePaths = [];

    private ?string $libraryPath = null;

    /**
     * Register a source under the name used in "!source" / "!binary" directives.
     */
    public function addSource(string $name, Source $source): self
    {
        $this->sources[$this->checkName($name)] = $source;

        return $this;
    }

    /**
     * Register a library source, used by directives with <angle/brackets>.
     */
    public function addLibrarySource(string $name, Source $source): self
    {
        $this->librarySources[$this->checkName($name)] = $source;

        return $this;
    }

    /**
     * Add a resolver for sources not registered directly. Resolvers are asked
     * in the order they were added; the first non-null answer wins.
     */
    public function addResolver(SourceResolver $resolver): self
    {
        $this->resolvers[] = $resolver;

        return $this;
    }

    /**
     * Name(s) of the top-level source(s), assembled in the given order.
     */
    public function setEntry(string $name, string ...$more): self
    {
        $this->entries = array_map($this->checkName(...), [$name, ...array_values($more)]);

        return $this;
    }

    /**
     * Predefine a global symbol, like "-D NAME=VALUE".
     * Integers in the range -2^31 .. 2^32-1 are accepted and stored as 32-bit
     * values, so 0xffffffff becomes -1, as in ACME.
     */
    public function setVariable(string $name, int|float|string $value): self
    {
        if (preg_match(self::SYMBOL_PATTERN, $name) !== 1) {
            throw new ConfigurationException(sprintf('Invalid symbol name "%s".', $name));
        }

        if (is_int($value)) {
            $value = Int32::wrap($this->checkRange($value, Int32::MIN, 0xFFFFFFFF, 'Value of symbol ' . $name));
        }

        $this->variables[$name] = $value;

        return $this;
    }

    /**
     * @param array<string, int|float|string> $variables
     */
    public function setVariables(array $variables): self
    {
        foreach ($variables as $name => $value) {
            $this->setVariable($name, $value);
        }

        return $this;
    }

    public function setCpu(Cpu|string $cpu): self
    {
        $this->cpu = is_string($cpu) ? $this->enumValue(Cpu::class, $cpu, 'CPU') : $cpu;

        return $this;
    }

    /**
     * Output file format, like "--format". If not set, the format given by
     * "!to" in the source is used, or "plain" if there is none.
     */
    public function setOutputFormat(OutputFormat|string|null $format): self
    {
        $this->outputFormat = is_string($format) ? $this->enumValue(OutputFormat::class, $format, 'output format') : $format;

        return $this;
    }

    /**
     * Initial program counter, like "--setpc".
     */
    public function setInitialPc(?int $pc): self
    {
        $this->initialPc = $pc === null ? null : $this->checkRange($pc, 0, 0xFFFFFF, 'Program counter');

        return $this;
    }

    /**
     * Byte value for unused memory, like "--initmem".
     */
    public function setInitMem(?int $value): self
    {
        $this->initMem = $value === null ? null : $this->checkRange($value, -128, 255, 'Init memory value') & 0xFF;

        return $this;
    }

    /**
     * Start and end+1 of the output, like "--from-to".
     */
    public function setOutputRange(?int $start, ?int $end): self
    {
        if (($start === null) !== ($end === null)) {
            throw new ConfigurationException('Output range needs both start and end, or neither.');
        }

        if ($start !== null && $end !== null) {
            $this->checkRange($start, 0, 0xFFFFFF, 'Output start');
            $this->checkRange($end, $start, 0x1000000, 'Output end');
        }

        $this->outputStart = $start;
        $this->outputEnd = $end;

        return $this;
    }

    /**
     * Number of errors after which assembly stops, like "--maxerrors".
     */
    public function setMaxErrors(int $maxErrors): self
    {
        $this->maxErrors = $this->checkRange($maxErrors, 1, Int32::MAX, 'Max errors');

        return $this;
    }

    /**
     * Recursion limit for macro calls and "!source", like "--maxdepth".
     */
    public function setMaxDepth(int $maxDepth): self
    {
        $this->maxDepth = $this->checkRange($maxDepth, 1, Int32::MAX, 'Max depth');

        return $this;
    }

    public function enableSymbolList(bool $enable = true): self
    {
        $this->symbolList = $enable;

        return $this;
    }

    public function enableViceLabels(bool $enable = true): self
    {
        $this->viceLabels = $enable;

        return $this;
    }

    public function enableReport(bool $enable = true): self
    {
        $this->report = $enable;

        return $this;
    }

    /**
     * Treat all warnings like errors, like "--strict".
     */
    public function setStrict(bool $strict = true): self
    {
        $this->strict = $strict;

        return $this;
    }

    /**
     * Turn segment overlap warnings into errors, like "--strict-segments".
     */
    public function setStrictSegments(bool $strictSegments = true): self
    {
        $this->strictSegments = $strictSegments;

        return $this;
    }

    /**
     * Do not determine number size by leading zeroes, like "--ignore-zeroes".
     */
    public function setIgnoreZeroes(bool $ignoreZeroes = true): self
    {
        $this->ignoreZeroes = $ignoreZeroes;

        return $this;
    }

    /**
     * Use '.' instead of '!' as pseudo opcode prefix, like "--fullstop".
     */
    public function setFullStop(bool $fullStop = true): self
    {
        $this->fullStop = $fullStop;

        return $this;
    }

    /**
     * Behave like a different ACME version, like "--dialect".
     * Known versions: 0.85, 0.86, 0.94.6, 0.94.8, 0.94.12, 0.95.2, 0.97, 0.98
     * and "future". null means the current version.
     */
    public function setDialect(?string $version): self
    {
        if ($version !== null && !isset(Engine::DIALECTS[$version])) {
            throw new ConfigurationException(sprintf(
                'Unknown dialect "%s", valid: %s.',
                $version,
                implode(', ', array_keys(Engine::DIALECTS)),
            ));
        }

        $this->dialect = $version;

        return $this;
    }

    /**
     * Enable experimental features, like "--test".
     */
    public function enableTestFeatures(bool $enable = true): self
    {
        $this->testFeatures = $enable;

        return $this;
    }

    /**
     * Warn about indented labels; "-Wno-label-indent" disables it.
     */
    public function warnLabelIndent(bool $enable = true): self
    {
        $this->warnLabelIndent = $enable;

        return $this;
    }

    /**
     * Warn about strange lengths of binary literals; "-Wno-bin-len" disables it.
     */
    public function warnBinaryLength(bool $enable = true): self
    {
        $this->warnBinaryLength = $enable;

        return $this;
    }

    /**
     * Enable type checking, like "-Wtype-mismatch".
     */
    public function warnTypeMismatch(bool $enable = true): self
    {
        $this->warnTypeMismatch = $enable;

        return $this;
    }

    /**
     * Maximum level of "!debug" messages to show, like "--debuglevel".
     */
    public function setDebugLevel(int $level): self
    {
        $this->debugLevel = $level;

        return $this;
    }

    /**
     * Add a name prefix to try when a "!source"/"!binary" name is not found,
     * like "-I PATH". Only registered sources and resolvers are consulted.
     */
    public function addIncludePath(string $path): self
    {
        $this->includePaths[] = $path;

        return $this;
    }

    /**
     * Library path, like "--libpath". It is only used to name library files
     * in messages and the report ("PATH/cbm/kernal.a" instead of
     * "<cbm/kernal.a>"); library files are still only taken from
     * addLibrarySource() and resolvers.
     */
    public function setLibraryPath(?string $path): self
    {
        $this->libraryPath = $path;

        return $this;
    }

    public function options(): Options
    {
        return new Options(
            cpu: $this->cpu,
            outputFormat: $this->outputFormat,
            variables: $this->variables,
            initialPc: $this->initialPc,
            initMem: $this->initMem,
            outputStart: $this->outputStart,
            outputEnd: $this->outputEnd,
            maxErrors: $this->maxErrors,
            maxDepth: $this->maxDepth,
            symbolList: $this->symbolList,
            viceLabels: $this->viceLabels,
            report: $this->report,
            strict: $this->strict,
            strictSegments: $this->strictSegments,
            ignoreZeroes: $this->ignoreZeroes,
            fullStop: $this->fullStop,
            dialect: $this->dialect,
            testFeatures: $this->testFeatures,
            warnLabelIndent: $this->warnLabelIndent,
            warnBinaryLength: $this->warnBinaryLength,
            warnTypeMismatch: $this->warnTypeMismatch,
            debugLevel: $this->debugLevel,
            includePaths: $this->includePaths,
            libraryPath: $this->libraryPath,
        );
    }

    /**
     * Run the assembler. Problems in the assembled code are returned as
     * diagnostics in the Result; exceptions are thrown only for invalid
     * configuration.
     */
    public function assemble(): Result
    {
        if ($this->entries === []) {
            throw new ConfigurationException('No entry source set, call setEntry() first.');
        }

        $options = $this->options();
        $registry = new SourceRegistry($this->sources, $this->librarySources, $this->resolvers);
        $diagnostics = [];
        foreach ($this->entries as $entry) {
            $source = $registry->find($entry, false, SourceKind::Text, null);
            if (!$source instanceof Source) {
                $diagnostics[] = new Diagnostic(Severity::Serious, sprintf('Cannot open input file "%s".', $entry));

                continue;
            }

            try {
                $source->contents();
            } catch (SourceException $exception) {
                $diagnostics[] = new Diagnostic(Severity::Serious, $exception->getMessage());
            }
        }

        if ($diagnostics !== []) {
            return new Result(new Output(''), $diagnostics);
        }

        return (new Engine($options, $registry, $this->entries))->run();
    }

    private function checkName(string $name): string
    {
        if ($name === '' || str_contains($name, "\0")) {
            throw new ConfigurationException('Source name must be non-empty and must not contain NUL bytes.');
        }

        return $name;
    }

    private function checkRange(int $value, int $min, int $max, string $what): int
    {
        if ($value < $min || $value > $max) {
            throw new ConfigurationException(sprintf('%s must be in range %d..%d, got %d.', $what, $min, $max, $value));
        }

        return $value;
    }

    /**
     * @template T of \BackedEnum
     *
     * @param class-string<T> $enum
     *
     * @return T
     */
    private function enumValue(string $enum, string $value, string $what): \BackedEnum
    {
        $case = $enum::tryFrom(strtolower($value));
        if ($case === null) {
            $valid = implode(', ', array_map(static fn (\BackedEnum $case): string => (string) $case->value, $enum::cases()));

            throw new ConfigurationException(sprintf('Unknown %s "%s", valid: %s.', $what, $value, $valid));
        }

        return $case;
    }
}
