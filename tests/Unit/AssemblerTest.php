<?php

declare(strict_types=1);

namespace AcmePhp\Tests\Unit;

use AcmePhp\Assembler;
use AcmePhp\Cpu;
use AcmePhp\Exception\ConfigurationException;
use AcmePhp\OutputFormat;
use AcmePhp\Severity;
use AcmePhp\Source\Source;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AssemblerTest extends TestCase
{
    public function testDefaults(): void
    {
        $options = (new Assembler())->options();

        self::assertSame(Cpu::Mos6502, $options->cpu);
        self::assertNull($options->outputFormat);
        self::assertSame([], $options->variables);
        self::assertNull($options->initialPc);
        self::assertFalse($options->symbolList);
    }

    public function testOptionsAreCollected(): void
    {
        $options = (new Assembler())
            ->setCpu('6510')
            ->setOutputFormat(OutputFormat::Cbm)
            ->setInitialPc(0x0801)
            ->setInitMem(-1)
            ->setOutputRange(0x0801, 0x1000)
            ->setMaxErrors(3)
            ->setMaxDepth(16)
            ->enableSymbolList()
            ->enableViceLabels()
            ->enableReport()
            ->options();

        self::assertSame(Cpu::Mos6510, $options->cpu);
        self::assertSame(OutputFormat::Cbm, $options->outputFormat);
        self::assertSame(0x0801, $options->initialPc);
        self::assertSame(0xFF, $options->initMem);
        self::assertSame(0x0801, $options->outputStart);
        self::assertSame(0x1000, $options->outputEnd);
        self::assertSame(3, $options->maxErrors);
        self::assertSame(16, $options->maxDepth);
        self::assertTrue($options->symbolList);
        self::assertTrue($options->viceLabels);
        self::assertTrue($options->report);
    }

    public function testFlags(): void
    {
        $options = (new Assembler())
            ->setStrict()
            ->setStrictSegments()
            ->setIgnoreZeroes()
            ->setFullStop()
            ->setDialect('0.94.12')
            ->enableTestFeatures()
            ->warnLabelIndent(false)
            ->warnBinaryLength(false)
            ->warnTypeMismatch()
            ->options();

        self::assertTrue($options->strict);
        self::assertTrue($options->strictSegments);
        self::assertTrue($options->ignoreZeroes);
        self::assertTrue($options->fullStop);
        self::assertSame('0.94.12', $options->dialect);
        self::assertTrue($options->testFeatures);
        self::assertFalse($options->warnLabelIndent);
        self::assertFalse($options->warnBinaryLength);
        self::assertTrue($options->warnTypeMismatch);
    }

    public function testInvalidDialectIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        (new Assembler())->setDialect('latest');
    }

    public function testEnumStringsAreCaseInsensitive(): void
    {
        $options = (new Assembler())->setCpu('65C02')->setOutputFormat('CBM')->options();

        self::assertSame(Cpu::Wdc65c02, $options->cpu);
        self::assertSame(OutputFormat::Cbm, $options->outputFormat);
    }

    public function testUnknownCpuIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Unknown CPU "z80"');
        (new Assembler())->setCpu('z80');
    }

    public function testVariablesSingleAndArray(): void
    {
        $options = (new Assembler())
            ->setVariable('DEBUG', 1)
            ->setVariables(['VERSION' => 3, 'NAME' => 'foo', 'RATIO' => 1.5, 'ALL' => 0xFFFFFFFF])
            ->setVariable('DEBUG', 0)
            ->options();

        self::assertSame(['DEBUG' => 0, 'VERSION' => 3, 'NAME' => 'foo', 'RATIO' => 1.5, 'ALL' => -1], $options->variables);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSymbolProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'digit first' => ['1abc'];
        yield 'local' => ['.local'];
        yield 'cheap local' => ['@cheap'];
        yield 'space' => ['a b'];
    }

    #[DataProvider('invalidSymbolProvider')]
    public function testInvalidSymbolNamesAreRejected(string $name): void
    {
        $this->expectException(ConfigurationException::class);
        (new Assembler())->setVariable($name, 1);
    }

    public function testOutOfRangeVariableIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        (new Assembler())->setVariable('BIG', 0x100000000);
    }

    public function testOutputRangeNeedsBothValues(): void
    {
        $this->expectException(ConfigurationException::class);
        (new Assembler())->setOutputRange(0x1000, null);
    }

    public function testOutputRangeEndMustNotPrecedeStart(): void
    {
        $this->expectException(ConfigurationException::class);
        (new Assembler())->setOutputRange(0x2000, 0x1000);
    }

    public function testInvalidSourceNameIsRejected(): void
    {
        $this->expectException(ConfigurationException::class);
        (new Assembler())->addSource('', Source::text(''));
    }

    public function testAssembleWithoutEntryThrows(): void
    {
        $this->expectException(ConfigurationException::class);
        (new Assembler())->assemble();
    }

    public function testMissingEntryGivesSeriousError(): void
    {
        $result = (new Assembler())->setEntry('main.a')->assemble();

        self::assertFalse($result->isSuccess());
        self::assertCount(1, $result->errors());
        self::assertSame(Severity::Serious, $result->errors()[0]->severity);
        self::assertSame('Serious error: Cannot open input file "main.a".', (string) $result->errors()[0]);
        self::assertSame('', $result->toString());
    }

    public function testUnreadableEntryGivesSeriousError(): void
    {
        $result = (new Assembler())
            ->addSource('main.a', Source::path('/nonexistent/acmephp/main.a'))
            ->setEntry('main.a')
            ->assemble();

        self::assertFalse($result->isSuccess());
        self::assertStringContainsString('/nonexistent/acmephp/main.a', $result->errors()[0]->message);
    }

    public function testLibrarySourceIsNotUsedForPlainEntry(): void
    {
        $result = (new Assembler())
            ->addLibrarySource('main.a', Source::text('nop'))
            ->setEntry('main.a')
            ->assemble();

        self::assertFalse($result->isSuccess());
    }
}
