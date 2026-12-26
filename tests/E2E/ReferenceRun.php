<?php

declare(strict_types=1);

namespace AcmePhp\Tests\E2E;

final readonly class ReferenceRun
{
    /**
     * @param list<string> $diagnostics
     */
    public function __construct(
        public int $exitCode,
        public array $diagnostics,
        public ?string $binary,
        public ?string $symbolList = null,
        public ?string $viceLabels = null,
        public ?string $report = null,
    ) {
    }
}
