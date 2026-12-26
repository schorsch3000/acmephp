<?php

declare(strict_types=1);

namespace AcmePhp\Tests\Unit;

use AcmePhp\Diagnostic;
use AcmePhp\Output\Output;
use AcmePhp\Result;
use AcmePhp\Severity;
use PHPUnit\Framework\TestCase;

final class ResultTest extends TestCase
{
    public function testDiagnosticsAreSplit(): void
    {
        $warning = new Diagnostic(Severity::Warning, 'Label name not in leftmost column.', 'main.a', 3);
        $error = new Diagnostic(Severity::Error, 'Symbol not defined.', 'main.a', 7);
        $result = new Result(new Output(''), [$warning, $error]);

        self::assertFalse($result->isSuccess());
        self::assertSame([$warning, $error], $result->diagnostics());
        self::assertSame([$warning], $result->warnings());
        self::assertSame([$error], $result->errors());
    }

    public function testWarningsOnlyIsSuccess(): void
    {
        $result = new Result(new Output('x'), [new Diagnostic(Severity::Warning, 'w')]);

        self::assertTrue($result->isSuccess());
    }

    public function testBinaryShortcuts(): void
    {
        $result = new Result(new Output("\xa9\x00"));

        self::assertSame("\xa9\x00", $result->toString());
        self::assertSame("\xa9\x00", $result->binary()->toString());
        self::assertNull($result->symbolList());
        self::assertNull($result->viceLabels());
        self::assertNull($result->report());

        $this->expectOutputString("\xa9\x00");
        $result->output();
    }

    public function testWriteToDelegatesToBinary(): void
    {
        $handle = fopen('php://memory', 'w+b');
        self::assertNotFalse($handle);

        (new Result(new Output('bin')))->writeTo($handle);

        rewind($handle);
        self::assertSame('bin', stream_get_contents($handle));
    }

    public function testOptionalOutputs(): void
    {
        $result = new Result(new Output(''), [], new Output('sym'), new Output('vice'), new Output('rep'));

        self::assertSame('sym', ($nullsafeVariable1 = $result->symbolList()) ? $nullsafeVariable1->toString() : null);
        self::assertSame('vice', ($nullsafeVariable2 = $result->viceLabels()) ? $nullsafeVariable2->toString() : null);
        self::assertSame('rep', ($nullsafeVariable3 = $result->report()) ? $nullsafeVariable3->toString() : null);
    }

    public function testDiagnosticFormatting(): void
    {
        self::assertSame(
            'Error - File main.a, line 7: Symbol not defined.',
            (string) new Diagnostic(Severity::Error, 'Symbol not defined.', 'main.a', 7),
        );
        self::assertSame(
            'Serious error - File main.a, line 2 (Zone <untitled>): Too deeply nested.',
            (string) new Diagnostic(Severity::Serious, 'Too deeply nested.', 'main.a', 2, 'Zone <untitled>'),
        );
        self::assertSame('Warning: w', (string) new Diagnostic(Severity::Warning, 'w'));
    }
}
