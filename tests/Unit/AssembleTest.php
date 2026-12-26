<?php

declare(strict_types=1);

namespace AcmePhp\Tests\Unit;

use AcmePhp\Assembler;
use AcmePhp\Cpu;
use AcmePhp\OutputFormat;
use AcmePhp\Result;
use AcmePhp\Severity;
use AcmePhp\Source\Source;
use AcmePhp\Source\SourceKind;
use AcmePhp\Source\SourceRequest;
use AcmePhp\Source\SourceResolver;
use PHPUnit\Framework\TestCase;

/**
 * Assembles small programs through the public API.
 */
final class AssembleTest extends TestCase
{
    private static function assemble(string $code, ?callable $configure = null): Result
    {
        $assembler = (new Assembler())->addSource('main.a', Source::text($code))->setEntry('main.a');
        if ($configure !== null) {
            $configure($assembler);
        }

        return $assembler->assemble();
    }

    /**
     * @return list<string>
     */
    private static function messages(Result $result): array
    {
        return array_map(\Closure::fromCallable('strval'), $result->diagnostics());
    }

    public function testSimpleProgram(): void
    {
        $result = self::assemble("\t*=\$0801\n\tlda #\$01\n\tsta \$d020\n-\tdex\n\tbne -\n\trts\n");

        self::assertTrue($result->isSuccess(), implode("\n", self::messages($result)));
        self::assertSame('a9018d20d0cad0fd60', bin2hex($result->toString()));
    }

    /**
     * @return iterable<string, array{OutputFormat|null, string, string}>
     */
    public static function formatProvider(): iterable
    {
        yield 'plain' => [OutputFormat::Plain, '!to "x", cbm', 'ea'];
        yield 'cbm' => [OutputFormat::Cbm, '', '0010ea'];
        yield 'apple' => [OutputFormat::Apple, '', '00100100ea'];
        yield 'from !to' => [null, '!to "x", apple', '00100100ea'];
        yield 'default' => [null, '', 'ea'];
    }

    /**

     * @dataProvider formatProvider

     */
    public function testOutputFormats(?string $format, string $to, string $expected): void
    {
        $result = self::assemble("\t{$to}\n\t*=\$1000\n\tnop\n", static fn (Assembler $assembler): Assembler => $assembler->setOutputFormat($format));

        self::assertTrue($result->isSuccess(), implode("\n", self::messages($result)));
        self::assertSame($expected, bin2hex($result->toString()));
    }

    public function testToGivesOutputFilename(): void
    {
        $result = self::assemble("\t!to \"game.prg\", cbm\n\t!sl \"game.sym\"\n\t*=\$1000\n\trts\n");

        self::assertSame('game.prg', $result->outputFilename());
        self::assertSame('game.sym', $result->symbolListFilename());
        self::assertNotNull($result->symbolList(), '!sl enables the symbol list');
    }

    public function testVariables(): void
    {
        $result = self::assemble(
            "\t*=\$1000\n\t!by SINGLE, VALUE, len(NAME), int(RATIO * 2)\n",
            static fn (Assembler $assembler): Assembler => $assembler
                ->setVariable('SINGLE', 1)
                ->setVariables(['VALUE' => 0x42, 'NAME' => 'abc', 'RATIO' => 1.5]),
        );

        self::assertTrue($result->isSuccess(), implode("\n", self::messages($result)));
        self::assertSame('01420303', bin2hex($result->toString()));
    }

    public function testSourceAndBinaryFromConfiguredSources(): void
    {
        $handle = fopen('php://memory', 'w+b');
        self::assertNotFalse($handle);
        fwrite($handle, "\x01\x02\x03\x04");
        rewind($handle);

        $result = self::assemble(
            "\t*=\$1000\n\t!src \"lib/inc.a\"\n\t!bin \"data.bin\", 2, 1\n",
            static fn (Assembler $assembler): Assembler => $assembler
                ->addSource('lib/inc.a', Source::text("\tnop\n"))
                ->addSource('data.bin', Source::handle($handle)),
        );

        self::assertTrue($result->isSuccess(), implode("\n", self::messages($result)));
        self::assertSame('ea0203', bin2hex($result->toString()));
    }

    public function testResolverIsAskedForUnknownSources(): void
    {
        $resolver = new class implements SourceResolver {
            /** @var list<SourceRequest> */
            public array $requests = [];

            public function resolve(SourceRequest $request): ?Source
            {
                $this->requests[] = $request;

                // no match() here: Rector's downgrade to PHP 7.4 breaks it inside an anonymous class
                $sources = ['inc.a' => Source::text("\t!bin \"data.bin\"\n"), 'data.bin' => Source::binary("\xAA")];

                return $sources[$request->name] ?? null;
            }
        };

        $result = self::assemble("\t*=\$1000\n\t!src \"inc.a\"\n", static fn (Assembler $assembler): Assembler => $assembler->addResolver($resolver));

        self::assertTrue($result->isSuccess(), implode("\n", self::messages($result)));
        self::assertSame('aa', bin2hex($result->toString()));
        // asked once per name, although every pass includes the files
        self::assertCount(2, $resolver->requests);
        [$inc, $data] = $resolver->requests;
        self::assertSame(SourceKind::Text, $inc->kind);
        self::assertSame('main.a', $inc->requestedBy);
        self::assertSame(['main.a'], array_keys($inc->bound));
        self::assertSame(SourceKind::Binary, $data->kind);
        self::assertSame('inc.a', $data->requestedBy);
    }

    public function testUnregisteredFilesAreNeverOpened(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'acmephp');
        self::assertNotFalse($path);
        file_put_contents($path, "\tnop\n");

        try {
            $result = self::assemble("\t*=\$1000\n\t!src \"{$path}\"\n");
        } finally {
            unlink($path);
        }

        self::assertFalse($result->isSuccess());
        self::assertSame(
            ['Error - File main.a, line 2 (Zone <untitled>): Cannot open input file "' . $path . '".'],
            self::messages($result),
        );
    }

    public function testLibrarySources(): void
    {
        $code = "\t*=\$1000\n\t!src <cbm/x.a>\n\t!warn \"lib\"\n";
        $configure = static fn (Assembler $assembler): Assembler => $assembler->addLibrarySource('cbm/x.a', Source::text("\t!warn \"inside\"\n"));

        $plain = self::assemble($code, $configure);
        self::assertSame('Warning - File <cbm/x.a>, line 1 (Zone <untitled>): !warn: inside', self::messages($plain)[0]);

        $named = self::assemble($code, static fn (Assembler $assembler): Assembler => $configure($assembler)->setLibraryPath('/usr/share/acme'));
        self::assertSame('Warning - File /usr/share/acme/cbm/x.a, line 1 (Zone <untitled>): !warn: inside', self::messages($named)[0]);
    }

    public function testIncludePaths(): void
    {
        $result = self::assemble(
            "\t*=\$1000\n\t!src \"x.a\"\n",
            static fn (Assembler $assembler): Assembler => $assembler
                ->addSource('include/x.a', Source::text("\tnop\n"))
                ->addIncludePath('include'),
        );

        self::assertTrue($result->isSuccess(), implode("\n", self::messages($result)));
        self::assertSame('ea', bin2hex($result->toString()));
    }

    public function testSymbolListViceLabelsAndReport(): void
    {
        $result = self::assemble(
            "\t*=\$1000\nstart\tnop\nvalue = 5\n\tlda #value\n",
            static fn (Assembler $assembler): Assembler => $assembler->enableSymbolList()->enableViceLabels()->enableReport(),
        );

        // order follows ACME's symbol tree, as verified against the C version
        self::assertSame("\tvalue\t= \$5\n\tstart\t= \$1000\t; unused\n", ($nullsafeVariable1 = $result->symbolList()) ? $nullsafeVariable1->toString() : null);
        self::assertSame("\nal C:0005 .value\n\nal C:1000 .start\n", ($nullsafeVariable2 = $result->viceLabels()) ? $nullsafeVariable2->toString() : null);
        self::assertStringContainsString('1001 a905', (string) (($nullsafeVariable3 = $result->report()) ? $nullsafeVariable3->toString() : null));
    }

    public function testStrictModeFailsOnWarnings(): void
    {
        $code = "\t*=\$1000\n\t!warn \"careful\"\n";

        self::assertTrue(self::assemble($code)->isSuccess());
        $strict = self::assemble($code, static fn (Assembler $assembler): Assembler => $assembler->setStrict());
        self::assertFalse($strict->isSuccess());
        self::assertSame([], $strict->errors());
        self::assertCount(1, $strict->warnings());
        self::assertSame('', $strict->toString());
    }

    public function testErrorsAndInfos(): void
    {
        $result = self::assemble("\t*=\$1000\nx = 1\nx = 2\n");

        self::assertFalse($result->isSuccess());
        self::assertSame(
            [
                'Error - File main.a, line 3 (Zone <untitled>): Symbol already defined.',
                'Info - File main.a, line 2 (earlier section): Previous definition.',
            ],
            self::messages($result),
        );
        self::assertSame(Severity::Info, $result->diagnostics()[1]->severity);
        self::assertCount(1, $result->errors());
    }

    public function testMultipleEntriesAndCpu(): void
    {
        $result = (new Assembler())
            ->addSource('a.a', Source::text("\t*=\$1000\n\tstz \$12\n"))
            ->addSource('b.a', Source::text("\tbra *\n"))
            ->setEntry('a.a', 'b.a')
            ->setCpu(Cpu::Wdc65c02)
            ->assemble();

        self::assertTrue($result->isSuccess(), implode("\n", self::messages($result)));
        self::assertSame('641280fe', bin2hex($result->toString()));
    }

    public function testRunsAreIndependent(): void
    {
        $handle = fopen('php://memory', 'w+b');
        self::assertNotFalse($handle);
        fwrite($handle, "\t*=\$1000\nlabel\t!wo label\n");
        rewind($handle);
        $assembler = (new Assembler())->addSource('main.a', Source::handle($handle))->setEntry('main.a');

        $first = $assembler->assemble();
        $second = $assembler->assemble();

        self::assertTrue($second->isSuccess(), implode("\n", self::messages($second)));
        self::assertSame('0010', bin2hex($first->toString()));
        self::assertSame($first->toString(), $second->toString());
    }

    public function testMacrosZonesAndLoops(): void
    {
        $code = <<<'ASM'
                *=$1000
                !macro twice .v {
                    !by .v, .v
                }
                !zone a {
            .l      +twice 1
                }
                !zone b {
            .l      +twice 2
                }
                !for i, 1, 3 { !by i }
                !for c in "AB" { !by c }
            ASM;
        $result = self::assemble($code);

        self::assertTrue($result->isSuccess(), implode("\n", self::messages($result)));
        self::assertSame('01010202010203' . '4142', bin2hex($result->toString()));
    }
}
