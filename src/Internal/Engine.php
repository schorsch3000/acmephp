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

use AcmePhp\Diagnostic;
use AcmePhp\Internal\Value\Lst;
use AcmePhp\Internal\Value\Num;
use AcmePhp\Internal\Value\Str;
use AcmePhp\Internal\Value\Value;
use AcmePhp\Options;
use AcmePhp\Output\Output;
use AcmePhp\OutputFormat;
use AcmePhp\Result;
use AcmePhp\Severity;
use AcmePhp\Source\SourceRegistry;

/**
 * One assembler run: port of acme.c and global.c, holding all the state that
 * is global in the C version.
 *
 * @internal
 */
final class Engine
{
    /**
     * @readonly
     */
    public Options $options;
    /**
     * @readonly
     */
    public SourceRegistry $registry;
    /**
     * @var list<string>
     * @readonly
     */
    private array $entries;
    // dialects
    public const V0_85 = 0;
    public const V0_86 = 1;
    public const V0_93 = 2;
    public const V0_94_6 = 3;
    public const V0_94_8 = 4;
    public const V0_94_12 = 5;
    public const V0_95_2 = 6;
    public const V0_97 = 7;
    public const V_CURRENT = 8;
    public const V0_98 = 9;
    public const V_FUTURE = 10;

    public const DIALECTS = [
        '0.85' => self::V0_85,
        '0.86' => self::V0_86,
        '0.94.6' => self::V0_94_6,
        '0.94.8' => self::V0_94_8,
        '0.94.12' => self::V0_94_12,
        '0.95.2' => self::V0_95_2,
        '0.97' => self::V0_97,
        '0.98' => self::V0_98,
        'future' => self::V_FUTURE,
    ];

    // debug levels
    public const LEVEL_SERIOUS = -3;
    public const LEVEL_ERROR = -2;
    public const LEVEL_WARNING = -1;
    public const LEVEL_INFO = 0;
    public const LEVEL_DEBUG = 1;

    // shortcuts
    public const SHORTCUT_NONE = 0;
    public const SHORTCUT_GIVEUP = 1;
    public const SHORTCUT_RETURN = 2;
    public const SHORTCUT_BREAK = 3;
    public const SHORTCUT_CONT = 4;

    public const PASS_FIRST = 1;

    public const NO_VALUE = -1;

    public const OUTBUF_MAXSIZE = 0x1000000;

    // output formats (values of the C enum)
    public const FORMAT_APPLE = 0;
    public const FORMAT_CBM = 1;
    public const FORMAT_PLAIN = 2;

    public const FORMAT_NAMES = ['apple' => self::FORMAT_APPLE, 'cbm' => self::FORMAT_CBM, 'plain' => self::FORMAT_PLAIN];

    // power bits for symbol_set_object
    public const POWER_NONE = 0;
    public const POWER_CHANGE_VALUE = 1;
    public const POWER_CHANGE_OBJTYPE = 2;

    // exception messages
    public const NEGATIVE_SIZE = 'Negative size argument.';
    public const NO_LEFT_BRACE = "Expected '{' character.";
    public const NO_RIGHT_BRACE = "Expected '}', found EOF instead.";
    public const NUMBER_OUT_OF_RANGE = 'Number out of range.';
    public const NUMBER_OUT_OF_8B_RANGE = 'Number does not fit in 8 bits.';
    public const SYMBOL_DEFINED = 'Symbol already defined.';
    public const SYNTAX = 'Syntax error.';
    public const UNTITLED = '<untitled>';

    /**
     * Byte flags, see global.c:
     * 7: may start keyword, 6: may be in keyword, 5: upper case,
     * 4: syntax char, 3: preceding '-' are a backward anon label.
     */
    public const BYTE_FLAGS = [
        0x18, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x10, 0x10, 0x00, 0x00, 0x10, 0x00, 0x00,
        0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00,
        0x10, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x00, 0x08, 0x00, 0x00, 0x08, 0x00, 0x00, 0x10,
        0x40, 0x40, 0x40, 0x40, 0x40, 0x40, 0x40, 0x40, 0x40, 0x40, 0x10, 0x10, 0x00, 0x00, 0x00, 0x00,
        0x00, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0,
        0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0xe0, 0x00, 0x00, 0x00, 0x00, 0xc0,
        0x00, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0,
        0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0x00, 0x00, 0x10, 0x00, 0x00,
        0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0,
        0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0,
        0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0,
        0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0,
        0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0,
        0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0,
        0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0,
        0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0, 0xc0,
    ];

    // statement flags
    private const SF_FOUND_BLANK = 1;
    private const SF_FOUND_SYMBOL = 2;
    private const SF_ADDR_PREFIX = 4;
    private const SF_NOWARN_PREFIX = 8;

    // configuration
    public int $dialect;

    public int $pseudoopPrefix;

    public bool $warnOnIndentedLabels;

    public bool $warnOnTypeMismatch;

    public int $warnBinMask;

    public int $maxErrors;

    public int $sanityLimit;

    public bool $honorLeadingZeroes;

    public bool $strictSegments;

    public bool $allWarningsAreErrors;

    public int $debugLevel;

    public int $initialPc;

    // values where cli args (options) overrule pseudo opcodes
    public int $cliOutfileFormat;

    public int $cliOutfileStart;

    public int $cliOutfileLimit;

    public int $cliInitmem;

    public ?string $poOutputFilename = null;

    public int $poOutfileFormat = self::NO_VALUE;

    public int $poOutfileStart = self::NO_VALUE;

    public int $poOutfileLimit = self::NO_VALUE;

    public int $poInitmem = self::NO_VALUE;

    public ?string $poSymbollist = null;

    // pass state
    public int $passNumber = self::PASS_FIRST;

    public int $undefineds = 0;

    public int $symbolChanges = 0;

    public int $errors = 0;

    public int $errorsPlus = 0;

    public int $warnings = 0;

    public int $suppressedErrors = 0;

    public bool $complainAboutUndefined = false;

    public bool $throwAllErrors = false;

    public bool $isFinalPass = false;

    public bool $generateOutput = false;

    public int $shortcut = self::SHORTCUT_NONE;

    public bool $allowBreakCont = false;

    public bool $allowReturn = false;

    // sanity
    public int $macroRecursionsLeft;

    public int $sourceRecursionsLeft;

    // parser state
    private bool $inAddrBlock = false;

    private bool $inNowarnBlock = false;

    private int $statementFlags = 0;

    /** the "GlobalDynaBuf" */
    public string $dyna = '';

    /** current section ("section_now") */
    public Section $section;

    public CpuType $cpu;

    public bool $cpuAIsLong = false;

    public bool $cpuXyAreLong = false;

    /**
     * @readonly
     */
    public Input $in;

    /**
     * @readonly
     */
    public Alu $alu;

    /**
     * @readonly
     */
    public SymbolTable $sym;

    /**
     * @readonly
     */
    public Macros $macros;

    /**
     * @readonly
     */
    public OutputBuffer $out;

    /**
     * @readonly
     */
    public Mnemonics $mnemo;

    /**
     * @readonly
     */
    public PseudoOpcodes $po;

    /**
     * @readonly
     */
    public Report $report;

    /** @var list<Diagnostic> */
    private array $diagnostics = [];

    private ?string $binary = null;

    /**
     * @param list<string> $entries
     */
    public function __construct(
        Options $options,
        SourceRegistry $registry,
        array $entries
    ) {
        $this->options = $options;
        $this->registry = $registry;
        $this->entries = $entries;
        $this->dialect = $options->dialect === null ? self::V_CURRENT : self::DIALECTS[$options->dialect];
        if ($options->testFeatures) {
            $this->dialect = self::V_FUTURE;
        }

        $this->pseudoopPrefix = $options->fullStop ? 0x2E : 0x21;
        $this->warnOnIndentedLabels = $options->warnLabelIndent;
        $this->warnOnTypeMismatch = $options->warnTypeMismatch;
        $this->warnBinMask = $options->warnBinaryLength ? 3 : 0;
        $this->maxErrors = $options->maxErrors;
        $this->sanityLimit = $options->maxDepth;
        $this->honorLeadingZeroes = !$options->ignoreZeroes;
        $this->strictSegments = $options->strictSegments || $this->dialect >= self::V0_98;
        $this->allWarningsAreErrors = $options->strict;
        $this->debugLevel = $options->debugLevel;
        $this->initialPc = $options->initialPc ?? self::NO_VALUE;
        switch ($options->outputFormat) {
            case null:
                $this->cliOutfileFormat = self::NO_VALUE;
                break;
            case OutputFormat::Apple:
                $this->cliOutfileFormat = self::FORMAT_APPLE;
                break;
            case OutputFormat::Cbm:
                $this->cliOutfileFormat = self::FORMAT_CBM;
                break;
            case OutputFormat::Plain:
                $this->cliOutfileFormat = self::FORMAT_PLAIN;
                break;
        }
        $this->cliOutfileStart = $options->outputStart ?? self::NO_VALUE;
        $this->cliOutfileLimit = $options->outputEnd ?? self::NO_VALUE;
        $this->cliInitmem = $options->initMem ?? self::NO_VALUE;
        $this->macroRecursionsLeft = $this->sanityLimit;
        $this->sourceRecursionsLeft = $this->sanityLimit;

        $this->section = new Section(SymbolTable::SCOPE_GLOBAL, 'during', 'init', SymbolTable::SCOPE_GLOBAL);
        $initialCpu = CpuType::find($options->cpu);
        assert($initialCpu instanceof CpuType);
        $this->cpu = $initialCpu;

        $this->report = new Report();
        $this->in = new Input($this);
        $this->in->includePaths = $options->includePaths;
        $this->alu = new Alu($this);
        $this->sym = new SymbolTable($this);
        $this->macros = new Macros($this);
        $this->out = new OutputBuffer($this);
        $this->mnemo = new Mnemonics($this);
        $this->po = new PseudoOpcodes($this);
    }

    public function run(): Result
    {
        $success = false;

        try {
            foreach ($this->options->variables as $name => $value) {
                $this->sym->defineCli($name, $value);
            }

            $this->doActualWork();
            // any error would have made the pass give up
            $success = true;
        } catch (GiveUp $exception) {
            $success = false;
        }

        if (!$success) {
            return new Result(new Output(''), $this->diagnostics, null, null, null, null, null, false);
        }

        $symbolList = ($this->options->symbolList || $this->poSymbollist !== null) ? new Output($this->sym->symbolList()) : null;
        $viceLabels = $this->options->viceLabels ? new Output($this->sym->viceLabels()) : null;
        $report = $this->options->report ? new Output($this->report->text) : null;

        return new Result(
            new Output($this->binary ?? ''),
            $this->diagnostics,
            $symbolList,
            $viceLabels,
            $report,
            $this->poOutputFilename,
            $this->poSymbollist,
            true,
        );
    }

    private function doActualWork(): void
    {
        $this->out->init();
        $this->performPass(false, false, false);
        $undefsBefore = $this->undefineds + 1;
        while (($this->undefineds !== 0 && $this->undefineds < $undefsBefore) || $this->symbolChanges !== 0) {
            $undefsBefore = $this->undefineds;
            $this->performPass(false, false, false);
            if ($this->passNumber > $this->sanityLimit) {
                $this->throwSeriousError('Exceeded maximum number of passes, please see docs.');
                $this->giveUp();
            }
        }

        if ($this->undefineds === 0 && $this->suppressedErrors === 0) {
            // victory lap
            $this->performPass(true, false, true);
        } else {
            // there are still errors, so perform additional pass to find and show them
            $this->performPass(true, true, false);
        }
    }

    private function performPass(bool $isFinal, bool $isErrorPass, bool $generateOutput): void
    {
        $this->undefineds = 0;
        $this->symbolChanges = 0;
        $this->errors = 0;
        $this->errorsPlus = 0;
        $this->warnings = 0;
        $this->suppressedErrors = 0;
        $this->complainAboutUndefined = $isErrorPass;
        $this->throwAllErrors = $isErrorPass;
        $this->isFinalPass = $isFinal;
        $this->generateOutput = $generateOutput;
        $this->shortcut = self::SHORTCUT_NONE;
        $this->allowBreakCont = false;
        $this->allowReturn = false;

        if ($this->generateOutput && $this->options->report) {
            $this->report->openReport();
            $this->in->setReportEnabled(true);
        }

        $this->cpuPassInit();
        $this->out->passInit();
        $this->out->encodingPassInit();
        $this->sym->sectionPassInit();
        if ($this->initialPc !== self::NO_VALUE) {
            $this->out->programCounterSet($this->initialPc, 0);
        }

        foreach ($this->entries as $entry) {
            $source = $this->registry->find($entry, false, \AcmePhp\Source\SourceKind::Text, null);
            if (!$source instanceof \AcmePhp\Source\Source) {
                $this->diagnostics[] = new Diagnostic(Severity::Serious, sprintf('Cannot open toplevel file "%s".', $entry));
                ++$this->errors;
                $this->giveUp();
            }

            $this->parseSourceCodeFile($source->contents(), $entry);
            if ($this->shortcut === self::SHORTCUT_GIVEUP) {
                $this->giveUp();
            } elseif ($this->shortcut !== self::SHORTCUT_NONE) {
                $this->bug('IllegalShortcut1');
            }
        }

        $this->out->endOfPass();
        if ($this->errorsPlus !== 0) {
            $this->giveUp();
        }

        if ($this->generateOutput) {
            if ($this->options->report) {
                $this->in->setReportEnabled(false);
                $this->report->open = false;
            }

            $this->binary = $this->buildOutputFile();
        }

        ++$this->passNumber;
    }

    /**
     * Port of save_output_file(), without writing anything.
     */
    private function buildOutputFile(): string
    {
        $format = $this->confOutfileFormat();
        if ($format === self::NO_VALUE) {
            $format = self::FORMAT_PLAIN;
        }

        [$body, $loadAddress] = $this->out->getResult();
        $amount = strlen($body);
        $header = '';
        if ($format === self::FORMAT_CBM) {
            if ($loadAddress > 0xFFFF) {
                $this->failOutput(sprintf('Load address 0x%04x too large for cbm file format.', $loadAddress));
            }

            $header = pack('v', $loadAddress);
        } elseif ($format === self::FORMAT_APPLE) {
            if ($loadAddress > 0xFFFF) {
                $this->failOutput(sprintf('Load address 0x%04x too large for apple file format.', $loadAddress));
            }

            if ($amount > 0xFFFF) {
                $this->failOutput(sprintf('File size 0x%04x too large for apple file format.', $amount));
            }

            $header = pack('vv', $loadAddress, $amount);
        }

        return $header . $body;
    }

    /**
     * @return never
     */
    private function failOutput(string $message)
    {
        $this->diagnostics[] = new Diagnostic(Severity::Serious, $message);
        ++$this->errors;
        $this->giveUp();
    }

    private function cpuPassInit(): void
    {
        $cpu = CpuType::find($this->options->cpu);
        assert($cpu instanceof CpuType);
        $this->cpu = $cpu;
        $this->cpuAIsLong = false;
        $this->cpuXyAreLong = false;
    }

    /**
     * Change register length, or complain if the CPU does not support it.
     */
    public function setRegisterLength(bool $accumulator, bool $makeLong): void
    {
        if (($this->cpu->flags & CpuType::SUPPORTSLONGREGS) === 0 && $makeLong) {
            $this->throwError('Chosen CPU does not support long registers.');
        } elseif ($accumulator) {
            $this->cpuAIsLong = $makeLong;
        } else {
            $this->cpuXyAreLong = $makeLong;
        }
    }

    // config getters (cli values overrule pseudo opcodes)

    public function confOutfileFormat(): int
    {
        return $this->cliOutfileFormat !== self::NO_VALUE ? $this->cliOutfileFormat : $this->poOutfileFormat;
    }

    public function confOutfileStart(): int
    {
        return $this->cliOutfileStart !== self::NO_VALUE ? $this->cliOutfileStart : $this->poOutfileStart;
    }

    public function confOutfileLimit(): int
    {
        return $this->cliOutfileLimit !== self::NO_VALUE ? $this->cliOutfileLimit : $this->poOutfileLimit;
    }

    public function confInitmem(): int
    {
        if ($this->cliInitmem !== self::NO_VALUE) {
            return $this->cliInitmem;
        }

        if ($this->poInitmem !== self::NO_VALUE) {
            return $this->poInitmem;
        }

        return 0;
    }

    // messages
    /**
     * @return never
     */
    public function giveUp()
    {
        throw new GiveUp();
    }

    /**
     * Generate debug/info/warning/error message.
     *
     * @param array{string, int}|null $location
     */
    public function throwMessage(int $level, string $message, ?array $location = null, ?string $section = null): void
    {
        if ($level < self::LEVEL_SERIOUS) {
            $level = self::LEVEL_SERIOUS;
        }

        switch ($level) {
            case self::LEVEL_SERIOUS:
                $this->addDiagnostic(Severity::Serious, $message, $location, $section);
                ++$this->errors;
                $this->setShortcut(self::SHORTCUT_GIVEUP);

                break;
            case self::LEVEL_ERROR:
                $this->addDiagnostic(Severity::Error, $message, $location, $section);
                ++$this->errors;
                $this->countErrorAndCheckLimit();

                break;
            case self::LEVEL_WARNING:
                if ($this->inNowarnBlock || ($this->statementFlags & self::SF_NOWARN_PREFIX) !== 0) {
                    break;
                }

                $this->addDiagnostic(Severity::Warning, $message, $location, $section);
                ++$this->warnings;
                if ($this->allWarningsAreErrors) {
                    $this->countErrorAndCheckLimit();
                }

                break;
            case self::LEVEL_INFO:
                $this->addDiagnostic(Severity::Info, $message, $location, $section);

                break;
            default:
                $this->addDiagnostic(Severity::Debug, $message, $location, $section);
        }
    }

    /**
     * @param array{string, int}|null $location
     */
    private function addDiagnostic(string $severity, string $message, ?array $location, ?string $section): void
    {
        [$file, $line] = $location ?? $this->in->location();
        $this->diagnostics[] = new Diagnostic(
            $severity,
            Input::cString($message),
            $file,
            $line,
            $section ?? $this->section->type . ' ' . $this->section->title,
        );
    }

    private function countErrorAndCheckLimit(): void
    {
        ++$this->errorsPlus;
        if ($this->errorsPlus >= $this->maxErrors) {
            $this->setShortcut(self::SHORTCUT_GIVEUP);
        }
    }

    public function throwWarning(string $message): void
    {
        $this->throwMessage(self::LEVEL_WARNING, $message);
    }

    public function throwError(string $message): void
    {
        $this->throwMessage(self::LEVEL_ERROR, $message);
    }

    public function throwSeriousError(string $message): void
    {
        $this->throwMessage(self::LEVEL_SERIOUS, $message);
    }

    public function throwFinalpassWarning(string $message): void
    {
        if ($this->isFinalPass) {
            $this->throwWarning($message);
        }
    }

    /**
     * Throw "already defined" error, then location of earlier definition as info.
     */
    public function throwRedefError(string $errorMessage, ?string $oldFile, int $oldLine, string $infoMessage): void
    {
        $this->throwError($errorMessage);
        if ($oldFile === null) {
            return;
        }

        $this->throwMessage(self::LEVEL_INFO, $infoMessage, [$oldFile, $oldLine], 'earlier section');
    }

    /**
     * @return never
     */
    public function bug(string $message)
    {
        $this->throwWarning('Bug in ACME, code follows');
        // the C version prints the code as "(0x%x:)" outside of the message format
        $this->throwSeriousError($message);
        $this->giveUp();
    }

    /**
     * Process error that might vanish if symbols change.
     */
    public function countOrThrowValueError(string $message): void
    {
        $complain = $this->dialect >= self::V0_98 ? $this->throwAllErrors : true;
        if ($complain) {
            $this->throwError($message);
        } else {
            ++$this->suppressedErrors;
        }
    }

    public function setShortcut(int $new): void
    {
        switch ($new) {
            case self::SHORTCUT_NONE:
                if ($this->shortcut === self::SHORTCUT_NONE) {
                    $this->bug('ShortcutDouble');
                }

                break;
            case self::SHORTCUT_RETURN:
            case self::SHORTCUT_BREAK:
            case self::SHORTCUT_CONT:
                if ($this->shortcut !== self::SHORTCUT_NONE) {
                    $this->bug('ShortcutDouble');
                }

                break;
        }

        $this->shortcut = $new;
    }

    // quasi symbols (values set by pseudo opcodes)

    public function quasisymbolSetInt(int &$var, int $newValue, Spacetime $definition, string $redefMessage): void
    {
        if ($var !== self::NO_VALUE) {
            if ($var === $newValue) {
                return;
            }

            if ($definition->pass === $this->passNumber) {
                $this->throwRedefError($redefMessage, $definition->file, $definition->line, 'Previous definition.');

                return;
            }

            ++$this->symbolChanges;
        }

        $var = $newValue;
        [$definition->file, $definition->line] = $this->in->location();
        $definition->pass = $this->passNumber;
    }

    /**
     * @param-out string $var
     */
    public function quasisymbolSetString(?string &$var, string $newValue, Spacetime $definition, string $redefMessage): void
    {
        if ($var !== null) {
            if ($var === $newValue) {
                return;
            }

            if ($definition->pass === $this->passNumber) {
                $this->throwRedefError($redefMessage, $definition->file, $definition->line, 'Previous definition.');

                return;
            }

            ++$this->symbolChanges;
        }

        $var = $newValue;
        [$definition->file, $definition->line] = $this->in->location();
        $definition->pass = $this->passNumber;
    }

    // output of values

    /**
     * Insert object (lists are iterated).
     *
     * @param callable(int): void $fn
     */
    public function outputObject(Value $object, callable $fn, bool $acceptLongStrings, int $stringXor): void
    {
        if ($object instanceof Num) {
            if ($object->ntype === Num::UNDEFINED) {
                $fn(0);
            } elseif ($object->ntype === Num::INT) {
                $fn($object->intVal());
            } else {
                $fn(Int32::fromFloat($object->floatVal()));
            }
        } elseif ($object instanceof Lst) {
            foreach ($object->items as $item) {
                $this->outputObject($item, $fn, $acceptLongStrings, $stringXor);
            }
        } elseif ($object instanceof Str) {
            $length = strlen($object->bytes);
            if ($acceptLongStrings || $length < 2) {
                for ($i = 0; $i < $length; ++$i) {
                    $fn($stringXor ^ $this->out->encodeChar(ord($object->bytes[$i])));
                }
            } else {
                $this->throwError("There's more than one character.");
            }
        }
    }

    public function output8(int $value): void
    {
        if ($value < -0x80 || $value > 0xFF) {
            $this->countOrThrowValueError(self::NUMBER_OUT_OF_8B_RANGE);
        }

        $this->out->byte($value);
    }

    public function outputBe16(int $value): void
    {
        if ($value < -0x8000 || $value > 0xFFFF) {
            $this->countOrThrowValueError('Number does not fit in 16 bits.');
        }

        $this->out->byte($value >> 8);
        $this->out->byte($value);
    }

    public function outputLe16(int $value): void
    {
        if ($value < -0x8000 || $value > 0xFFFF) {
            $this->countOrThrowValueError('Number does not fit in 16 bits.');
        }

        $this->out->byte($value);
        $this->out->byte($value >> 8);
    }

    public function outputBe24(int $value): void
    {
        if ($value < -0x800000 || $value > 0xFFFFFF) {
            $this->countOrThrowValueError('Number does not fit in 24 bits.');
        }

        $this->out->byte($value >> 16);
        $this->out->byte($value >> 8);
        $this->out->byte($value);
    }

    public function outputLe24(int $value): void
    {
        if ($value < -0x800000 || $value > 0xFFFFFF) {
            $this->countOrThrowValueError('Number does not fit in 24 bits.');
        }

        $this->out->byte($value);
        $this->out->byte($value >> 8);
        $this->out->byte($value >> 16);
    }

    public function outputBe32(int $value): void
    {
        $this->out->byte($value >> 24);
        $this->out->byte($value >> 16);
        $this->out->byte($value >> 8);
        $this->out->byte($value);
    }

    public function outputLe32(int $value): void
    {
        $this->out->byte($value);
        $this->out->byte($value >> 8);
        $this->out->byte($value >> 16);
        $this->out->byte($value >> 24);
    }

    // parser

    /** @phpstan-impure */
    public function changeAddrBlockFlag(bool $new): bool
    {
        $old = $this->inAddrBlock;
        $this->inAddrBlock = $new;

        return $old;
    }

    /** @phpstan-impure */
    public function changeNowarnBlockFlag(bool $new): bool
    {
        $old = $this->inNowarnBlock;
        $this->inNowarnBlock = $new;

        return $old;
    }

    public function setAddrPrefix(): void
    {
        $this->statementFlags |= self::SF_ADDR_PREFIX;
    }

    public function setNowarnPrefix(): void
    {
        $this->statementFlags |= self::SF_NOWARN_PREFIX;
    }

    /** @phpstan-impure */
    private function firstSymbolOfStatement(): bool
    {
        if (($this->statementFlags & self::SF_FOUND_SYMBOL) !== 0) {
            $this->throwError('Unknown mnemonic');
            $this->in->skipRemainder();

            return false;
        }

        $this->statementFlags |= self::SF_FOUND_SYMBOL;

        return true;
    }

    /**
     * Label definition; name must be held in dynabuf.
     */
    private function setLabel(int $scope, int $forceBit, int $powers): void
    {
        if (($this->statementFlags & self::SF_FOUND_BLANK) !== 0 && $this->warnOnIndentedLabels) {
            $this->throwFinalpassWarning('Label name not in leftmost column.');
        }

        $symbol = $this->sym->find($scope);
        $this->sym->setObject($symbol, $this->out->programCounterAsNumber(), $powers);
        if ($forceBit !== 0) {
            $this->sym->setForceBit($symbol, $forceBit);
        }

        // global labels must open new scope for cheap locals
        if ($scope === SymbolTable::SCOPE_GLOBAL) {
            $this->section->cheapScope = SymbolTable::SCOPE_GLOBAL;
        }
    }

    /**
     * Call with symbol name in dynabuf and '=' already eaten.
     * Returns true on parse error.
     *
     * @phpstan-impure
     */
    public function parseAssignment(int $scope, int $forceBit, int $powers): bool
    {
        $symbol = $this->sym->find($scope);
        $result = $this->alu->anyResult();
        if (!$result instanceof \AcmePhp\Internal\Value\Value) {
            return true;
        }

        if (($this->inAddrBlock || ($this->statementFlags & self::SF_ADDR_PREFIX) !== 0) && $result instanceof Num) {
            $result = $result->with(null, null, null, 1);
        }

        $this->sym->setObject($symbol, $result, $powers);
        if ($forceBit !== 0) {
            $this->sym->setForceBit($symbol, $forceBit);
        }

        return false;
    }

    private function parseSymbolDefinition(int $scope): void
    {
        $forceBit = $this->getForceBit();
        if ($this->in->gb === 0x3D) {
            $this->in->getByte();
            if ($this->parseAssignment($scope, $forceBit, self::POWER_NONE)) {
                $this->in->skipRemainder();
            } else {
                $this->in->ensureEos();
            }
        } else {
            $this->setLabel($scope, $forceBit, self::POWER_NONE);
        }
    }

    private function parseMnemoOrGlobalSymbolDef(): void
    {
        if ($this->mnemo->keywordIsMnemonic($this->in->readKeyword())) {
            return;
        }

        if (!$this->firstSymbolOfStatement()) {
            return;
        }

        if (strncmp($this->dyna, "\xa0", strlen("\xa0")) === 0 || strncmp($this->dyna, "\xc2\xa0", strlen("\xc2\xa0")) === 0) {
            $this->throwFinalpassWarning('Symbol name starts with a shift-space character.');
        }

        if (!$this->in->readScopeAndSymbolNameBuffered($scope)) {
            $this->parseSymbolDefinition($scope);
        }
    }

    private function parseLocalSymbolDef(): void
    {
        if (!$this->firstSymbolOfStatement()) {
            return;
        }

        if (!$this->in->readScopeAndSymbolName($scope)) {
            $this->parseSymbolDefinition($scope);
        }
    }

    private function parseBackwardAnonDef(): void
    {
        if (!$this->firstSymbolOfStatement()) {
            return;
        }

        $this->dyna = '';
        do {
            $this->dyna .= '-';
        } while ($this->in->getByte() === 0x2D);
        // backward anons change their value!
        $this->setLabel($this->section->localScope, 0, self::POWER_CHANGE_VALUE);
    }

    private function parseForwardAnonDef(): void
    {
        if (!$this->firstSymbolOfStatement()) {
            return;
        }

        $this->dyna = '+';
        while ($this->in->gb === 0x2B) {
            $this->dyna .= '+';
            $this->in->getByte();
        }

        $this->sym->fixForwardAnonName(true);
        $this->setLabel($this->section->localScope, 0, self::POWER_NONE);
    }

    /**
     * Parse block, beginning with next byte. End reason (EOB or EOF) is in gb
     * afterwards. Returns true for shortcut.
     *
     * @phpstan-impure
     */
    public function parseUntilEobOrEof(): bool
    {
        $in = $this->in;
        $in->getByte();
        while ($in->gb !== Input::EOB && $in->gb !== Input::EOF) {
            $this->statementFlags = 0;
            do {
                $byte = $in->gb;
                if ($byte === $this->pseudoopPrefix) {
                    $this->po->parse();
                } else {
                    switch ($byte) {
                        case Input::EOS:
                            break;
                        case 0x20:
                            $this->statementFlags |= self::SF_FOUND_BLANK;
                            $in->getByte();

                            break;
                        case Input::SOL:
                            $in->getByte();

                            break;
                        case 0x2D:	// '-'
                            $this->parseBackwardAnonDef();

                            break;
                        case 0x2B:	// '+'
                            $in->getByte();
                            if ($in->gb === 0x2E || $in->gb === 0x40 || (self::BYTE_FLAGS[$in->gb] & 0x40) !== 0) {
                                $this->macros->parseCall();
                            } else {
                                $this->parseForwardAnonDef();
                            }

                            break;
                        case 0x2A:	// '*'
                            $this->po->setPc();

                            break;
                        case 0x2E:	// '.'
                        case 0x40:	// '@'
                            $this->parseLocalSymbolDef();

                            break;
                        default:
                            if ((self::BYTE_FLAGS[$byte] & 0x80) !== 0) {
                                $this->parseMnemoOrGlobalSymbolDef();
                            } else {
                                $this->throwError(self::SYNTAX);
                                $in->skipRemainder();
                            }
                    }
                }
            } while ($in->gb !== Input::EOS);
            $this->out->endStatement();
            if ($this->shortcut !== self::SHORTCUT_NONE) {
                return true;
            }

            $in->getByte();
        }

        return false;
    }

    /**
     * Skip space. If gb is '{', parse block and return true.
     *
     * @phpstan-impure
     */
    public function parseOptionalBlock(): bool
    {
        $this->in->skipSpace();
        if ($this->in->gb !== Input::SOB) {
            return false;
        }

        if ($this->parseUntilEobOrEof()) {
            $this->in->skipRemainder();
        } else {
            if ($this->in->gb !== Input::EOB) {
                $this->throwSeriousError(self::NO_RIGHT_BRACE);

                return true;
            }

            $this->in->getByte();
        }

        return true;
    }

    /**
     * Parse a whole source code file. Returns true for shortcut.
     *
     * @phpstan-impure
     */
    public function parseSourceCodeFile(string $data, string $filename): bool
    {
        $pathref = $this->in->pathrefFilename;
        $this->in->pathrefFilename = $filename;
        $saved = $this->in->newFile($filename, $data);
        $breakContAllowed = $this->allowBreakCont;
        $returnAllowed = $this->allowReturn;
        $this->allowBreakCont = false;
        $this->allowReturn = false;
        $shortcut = false;
        do {
            if ($this->parseUntilEobOrEof()) {
                $shortcut = true;

                break;
            }

            if ($this->in->gb === Input::EOB) {
                $this->throwError("Expected EOF, found '}' instead.");
            }
        } while ($this->in->gb !== Input::EOF);

        $this->allowReturn = $returnAllowed;
        $this->allowBreakCont = $breakContAllowed;
        $this->in->back($saved);
        $this->in->pathrefFilename = $pathref;

        return $shortcut;
    }

    /**
     * Read optional postfix (+1, +2, +3).
     *
     * @phpstan-impure
     */
    public function getForceBit(): int
    {
        $forceBit = 0;
        if ($this->in->gb === 0x2B) {
            $byte = $this->in->getByte();
            switch ($byte) {
                case 0x31:
                    $forceBit = Num::FORCES_8;
                    break;
                case 0x32:
                    $forceBit = Num::FORCES_16;
                    break;
                case 0x33:
                    $forceBit = Num::FORCES_24;
                    break;
                default:
                    $forceBit = 0;
                    break;
            }
            if ($forceBit !== 0) {
                $this->in->getByte();
            } else {
                $this->throwError('Illegal postfix.');
            }
        }

        $this->in->skipSpace();

        return $forceBit;
    }
}
