<?php

declare(strict_types=1);

namespace AcmePhp\Tests\E2E;

final class ReferenceRun
{
    /**
     * @readonly
     */
    public int $exitCode;
    /**
     * @var list<string>
     * @readonly
     */
    public array $diagnostics;
    /**
     * @readonly
     */
    public ?string $binary;
    /**
     * @readonly
     */
    public ?string $symbolList = null;
    /**
     * @readonly
     */
    public ?string $viceLabels = null;
    /**
     * @readonly
     */
    public ?string $report = null;
    /**
     * @param list<string> $diagnostics
     */
    public function __construct(int $exitCode, array $diagnostics, ?string $binary, ?string $symbolList = null, ?string $viceLabels = null, ?string $report = null)
    {
        $this->exitCode = $exitCode;
        $this->diagnostics = $diagnostics;
        $this->binary = $binary;
        $this->symbolList = $symbolList;
        $this->viceLabels = $viceLabels;
        $this->report = $report;
    }
}
